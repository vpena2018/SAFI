<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header_remove('X-Powered-By');

// Carga las funciones compartidas para archivos, configuración y errores JSON.
require_once __DIR__ . '/include/library.php';
$tipo = $_REQUEST['tipo'] ?? '';
$response = (string) $_REQUEST['response'] ?? '';

$arr_salida = [
    'pcode' => 0,
    'pmessage' => 'Error',
    'data' => []
];

try {
    // Carga la configuración privada del servidor y comprueba que haya un token configurado.
    $env = loadEnv(__DIR__ . '/.env');
    $expectedToken = $env['API_TOKEN'] ?? '';
    if ($expectedToken === '') {
        $arr_salida['pcode'] = 0;
        $arr_salida['pmessage'] = 'Error: API_TOKEN no configurado en Servidor A.';
        $arr_salida['data'] = [];
        //jsonError(500, 'API_TOKEN no configurado en Servidor A.');
        servirDocumento(500, $arr_salida);
        exit;
    }

    // Valida el token recibido para evitar que clientes no autorizados consulten el endpoint.
    $headers = array_change_key_case(getallheaders() ?: [], CASE_LOWER);
    $providedToken = $headers['x-api-token'] ?? '';

    if ($providedToken === '' || !hash_equals($expectedToken, $providedToken)) {
        $arr_salida['pcode'] = 0;
        $arr_salida['pmessage'] = 'Error: Token de autenticación inválido o ausente.';
        $arr_salida['data'] = [];
        //jsonError(401, 'Token de autenticación inválido o ausente.');

        servirDocumento(401, $arr_salida);
        exit;
    }

    //cuando se recibe la respuesta 'synchronized', es que viene del servidor B.
    //esto quiere decir que debemos procesar la sincronización de tablas de estado de archivos en el servidor A.
    if (isset($response) && $response === 'synchronized') {
        $arr_salida['pcode'] = 0;
        $arr_salida['pmessage'] = 'Error al momento de sincronizar!';
        $arr_salida['data'] = [];

        //file_put_contents("response.txt", "Entro a synchronized: " . $response);
        $rawBody = file_get_contents('php://input');
        $data = json_decode($rawBody, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            servirDocumento(400, [
                'pcode' => 0,
                'pmessage' => 'JSON inválido.',
                'data' => [],
            ]);
            exit;
        }

        //file_put_contents("datarecibida.txt", print_r($data, true));
        foreach ($data as $item) {
            //Logica de otros tipos de archivos de momento solo DEDUCIBLE
            $deducibles = $item['DEDUCIBLE'] ?? null;

            if (is_array($deducibles)) {
                $cantDeducibles = procesarDeducible($deducibles);
            }
        }

        //Si todo esta bien
        $arr_salida['pcode'] = 1;
        $arr_salida['pmessage'] = 'Datos sincronizados en SAFI!';
        $arr_salida['data'] = ['syncDeducibles' => $cantDeducibles];
        servirDocumento(200, $arr_salida);
    } else {
        switch ($tipo) {
            case 'DEDU':
                //Factura del deducible
                $documento_deducible['detalle_deducible'] = getDataDeducible();
                //Apilar cada documento en el arreglo de datos
                $arr_salida['pcode'] = 1;
                $arr_salida['pmessage'] = 'OK';
                array_push($arr_salida['data'], $documento_deducible);
                servirDocumento(200, $arr_salida);
                break;
            default:
                $arr_salida['pcode'] = 0;
                $arr_salida['pmessage'] = 'Error: Tipo de documento no soportado.';
                $arr_salida['data'] = [];
                servirDocumento(400, $arr_salida);
                exit;
            //    jsonError(400, 'Tipo de documento no soportado.');
        }
    }

} catch (Throwable $e) {
    // Convierte cualquier excepción no gestionada en una respuesta JSON de error.
    //jsonError(500, 'Error interno en Servidor A: ' . $e->getMessage());
    $arr_salida['pcode'] = 0;
    $arr_salida['pmessage'] = 'Error: ' . $e->getMessage();
    $arr_salida['data'] = [];
    servirDocumento(500, $arr_salida);
}
