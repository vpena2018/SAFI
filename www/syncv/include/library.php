<?php
declare(strict_types=1);
date_default_timezone_set('America/Tegucigalpa');
require_once(dirname(__DIR__, 2) . '/include/config.php');

$conn = null;
function connectDb(): mysqli
{
    global $conn;
    if ($conn === null) {
        $conn = new mysqli(db_ip, db_user, db_pw, db_name);
        if (!mysqli_connect_errno()) {
            $conn->set_charset("utf8");
        } else {
            jsonError(400, 'Error de comunicacion con el servidor.');
            exit;
        }
    }
    return $conn;
}


/**
 * Lee un archivo (de texto o binario) y devuelve sus datos.
 *
 * `contenido` contiene los bytes originales del archivo; si se va a incluir
 * en JSON, debe codificarse, por ejemplo, con base64_encode().
 *
 * @param string $path Ruta del archivo que se desea leer.
 * @return array{nombre: string, mime: string, contenido: string}
 * @throws RuntimeException Si el archivo no existe, no es legible o falla su lectura.
 */
function getFile(string $path): array
{
    if (!is_file($path) || !is_readable($path)) {
        throw new RuntimeException("El archivo no existe o no se puede leer: {$path}");
    }

    $contenido = file_get_contents($path);
    if ($contenido === false) {
        throw new RuntimeException("No se pudo leer el archivo: {$path}");
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($path);

    return [
        'nombre' => basename($path),
        'mime' => $mime !== false ? $mime : 'application/octet-stream',
        'contenido' => base64_encode($contenido),
    ];
}

/**
 * Obtiene los datos deducibles que ya han sido procesados en SAP y tienen archivos asociados.
 * @return array
 */
function getDataDeducible(): array
{
    // Aquí se debe implementar la lógica para obtener los datos deducibles.
    // Por ahora, se devuelve un array vacío como ejemplo.
    $documento = [];
    //Solo registros ya recibidos y procesados en SAP
    $sql = "select id, sap_docentry, archivo from deducible_encabezado
            where sap_sinc is not null and procesado_sap = 1
            and sap_docentry is not null
            and (archivo is not null and archivo <>'none' and length(trim(archivo))>0)
            and file_sinc = 0 and sap_absolutentry is null";
    $res = connectDb()->query($sql);
    if ($res !== false) {
        while ($res && $row = $res->fetch_assoc()) {
            //aqui armamos la estructura del documento con encabezado y detalle
            array_push($documento, [
                'id_safi' => $row['id'] ?? null,
                'docentry' => $row['sap_docentry'] ?? null,
                'archivos' => [
                    getFile(dirname(__DIR__, 2) . '/' . $row['archivo'] ?? '')
                ]
            ]);
        }
    }
    return $documento;
}
/**
 * Actualiza el estado de sincronización de archivos de un deducible en la base de datos.
 *
 * @param int $id Identificador del deducible a actualizar.
 * @param string $absolutentry Valor absoluto de la entrada SAP asociada al deducible.
 * @return bool
 */
function updateDeducibleFileSinc(int $id, string $absolutentry): bool
{
    try {
        $sql = "update deducible_encabezado set file_sinc=1, sap_absolutentry='$absolutentry' where id = $id";
        file_put_contents('query.log', $sql . "\n", FILE_APPEND);
        $res = connectDb()->query($sql);
        return $res !== false;
    } catch (Exception $e) {
        file_put_contents('error.log', $e->getMessage() . "\n", FILE_APPEND);
        return false;
    }
}


/**
 * Carga variables clave=valor de un archivo .env y elimina comillas externas.
 * Ignora líneas vacías y comentarios que comienzan con #.
 *
 * @param string $path Ruta al archivo .env.
 * @return array<string, string> Variables indexadas por nombre.
 * @throws RuntimeException Si el archivo no existe o no puede leerse.
 */
function loadEnv(string $path): array
{
    if (!is_file($path) || !is_readable($path)) {
        throw new RuntimeException("No se puede leer el archivo .env en: {$path}");
    }

    $vars = [];
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        [$name, $value] = array_pad(explode('=', $line, 2), 2, '');
        $name = trim($name);
        $value = trim($value);
        if (
            (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, "'") && str_ends_with($value, "'"))
        ) {
            $value = substr($value, 1, -1);
        }
        $vars[$name] = $value;
    }

    return $vars;
}

/**
 * Envía un error en formato JSON y termina la ejecución del endpoint.
 *
 * @param int $statusCode Código HTTP que se devolverá.
 * @param string $message Descripción del error.
 */
function jsonError(int $statusCode, string $message): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Envía un documento en formato multipart y termina la ejecución del endpoint.
 *
 * @param array $documento Documento con metadatos y archivos binarios.
 */
function servirDocumento($statusCode, array $documento): void
{
    // Separa los metadatos de los archivos: el JSON lleva el documento y los binarios
    // se envían como partes independientes del cuerpo multipart.

    $documentoLimpio = $documento;
    /*
    foreach ($documentoLimpio['Documento']['Detalle'] as &$item) {
        unset($item['archivos']);
    }
    unset($item);
*/
    // Genera un boundary único para delimitar las partes de la respuesta multipart.
    $boundary = '----PhpBoundary' . bin2hex(random_bytes(16));
    $crlf = "\r\n";

    $body = '';

    // Construye la primera parte multipart con los metadatos del documento en JSON.
    $jsonPayload = json_encode($documentoLimpio, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $body .= "--{$boundary}{$crlf}";
    $body .= "Content-Disposition: form-data; name=\"documento\"{$crlf}";
    $body .= "Content-Type: application/json; charset=utf-8{$crlf}{$crlf}";
    $body .= $jsonPayload . $crlf;

    $body .= "--{$boundary}--{$crlf}";

    // Cierra el multipart y envía el cuerpo completo con su boundary y longitud.
    http_response_code($statusCode);
    header("Content-Type: multipart/form-data; boundary={$boundary}");
    header('Content-Length: ' . strlen($body));
    echo $body;
}

function procesarDeducible(array $deducibles): int
{
    $actualizados = 0;
    foreach ($deducibles as $dedu) {
        if (!is_array($dedu)) {
            continue;
        }

        //$id = filter_var($dedu['id_safi'] ?? null, FILTER_VALIDATE_INT);
        $id = (int) $dedu['id_safi'] ?? 0;
        $absolutentry = (string) $dedu['absolutentry'] ?? '';

        /*
                        if ($id <= 0 || !is_string($absolutentry) || $absolutentry === '') {
                            continue; // Mejor contar errores o rechazar el lote, según el contrato.
                        }*/

        file_put_contents("datarecibida.txt", "Prueba antes de update: " . $id . ', ' . $absolutentry . "\n", FILE_APPEND);
        if (updateDeducibleFileSinc($id, $absolutentry)) {
            $actualizados++;
        }

    }
    guadarBitacora('api_transfer_files.php', 'Datos sincronizados desde api foranea: ' . $actualizados, json_encode($deducibles, JSON_UNESCAPED_UNICODE));
    return $actualizados;
}

function guadarBitacora(string $pantalla, string $mensaje, string $json)
{
    $sql = "INSERT INTO bitacora_fallos (pantalla, mensaje, raw_data) VALUES ('$pantalla', '$mensaje', '$json')";
    $res = connectDb()->query($sql);
}