<?php
//FECHA                    DEVELOPER                  INCIDENTE
//2026-11-16               Moises Gamez               INC-20261116 Desarrollar pantallas y logica de DEDUCIBLES

$modelPath = dirname(__DIR__) . '/include/framework.php';

function asset_url(string $relativePath): string
{
    $fullPath = __DIR__ . '/' . ltrim($relativePath, '/');
    $version = file_exists($fullPath) ? filemtime($fullPath) : time();
    return $relativePath . '?v=' . $version;
}

if (file_exists($modelPath)) {
    require_once $modelPath;
    //echo "Model loaded successfully!";
} else {
    die("Model not found: " . $modelPath);
}

function getDatosGrid($filtro)
{
    $sql = "select * from vw_deducible_encabezado where 1=1 $filtro order by fecha desc";
    return sql_select($sql);
}

function getEsAutorizador($usuario_id, $grupo_id, $tienda_id)
{
    $usuario_id = (int) $usuario_id;
    $grupo_id = (int) $grupo_id;
    $tienda_id = (int) $tienda_id;
    $mes = 'No';

    $sql = "SELECT fnAutorizaDeducible($usuario_id, $grupo_id, $tienda_id) autoriza";
    $res = sql_select($sql);
    if ($res && $row = $res->fetch_assoc()) {
        $mes = (string) $row["autoriza"];
    }
    return $mes;
}

function getEncabezado($cid)
{

    $cid = (int) $cid;
    $sql = "select * from vw_deducible_encabezado where id = $cid limit 1";

    $res = sql_select($sql);
    if ($res && $row = $res->fetch_assoc()) {
        return [
            'id' => $row['id'],
            'fecha' => $row['fecha'],
            'num_lote' => $row['num_lote'],
            'id_estado' => $row['id_estado'],
            'estado' => $row['estado'],
            'id_proveedor' => $row['id_proveedor'],
            'proveedor' => $row['proveedor'],
            'id_tipodedu' => $row['id_tipodedu'],
            'codigo_alterno' => $row['codigo_alterno'],
            'id_tienda' => $row['id_tienda'],
            'tienda' => $row['tienda'],
            'sap_almacen' => $row['sap_almacen'],
            'monto' => $row['monto'],
            'id_moneda' => $row['id_moneda'],
            'moneda' => $row['moneda'],
            'anio' => $row['anio'],
            'id_usuario' => $row['id_usuario'],
            'usuario' => $row['usuario'],
            'descripcion2' => $row['descripcion2'],
            'total' => $row['total'],
            'archivo' => $row['archivo'],
            'observaciones' => $row['observaciones'],
            'sap_sinc' => $row['sap_sinc'],
            'procesado_sap' => $row['procesado_sap']
        ];
    }

    return [];
}

function getUsuarioPorFiltroSql($filtro)
{
    $filtro = (string) $filtro;
    $sql = "select * from vw_perfil_usuario where $filtro limit 1";
    $res = sql_select($sql);

    if ($res && $row = $res->fetch_assoc()) {
        return [
            'id' => $row['id'],
            'usuario' => $row['usuario'],
            'nombre' => $row['nombre'],
            'email' => $row['email'],
            'grupo_id' => $row['grupo_id'],
            'puesto' => $row['puesto'],
            'tienda_id' => $row['tienda_id'],
            'tienda' => $row['tienda']
        ];
    }

    return [];
}

function getDetalle($cid)
{
    $cid = (int) $cid;
    $sql = "select * from deducible_detalle where id_enca = $cid";
    return sql_select($sql);
}

function validarSession()
{
    //Validar informacion de session del usuario
    if (
        empty($_SESSION['usuario_id']) ||
        empty($_SESSION['tienda_id'])
    ) {
        throw new Exception('Sesion de usuario invalida.');
    }
}

function borrarDetalle($cid)
{
    $cid = (int) $cid;
    $sql = "DELETE FROM deducible_detalle where id_enca =  $cid";
    sql_delete($sql);
}

function carroExiste($codigo_alterno, $tipo = "php") //Si $tipo es php devuelve un arreglo php sino json
{
    $carro = [];
    $sql = "select id, codigo_alterno, nombre, marca, anio, 
                   modelo, color, cilindrada, placa, tipo_vehiculo 
            from producto 
            where habilitado = 1 and codigo_grupo = 131
           and codigo_alterno = '$codigo_alterno'";
    $res = sql_select($sql);

    if ($res && $row = $res->fetch_assoc()) {
        $carro = [
            'id' => $row['id'],
            'codigo_alterno' => $row['codigo_alterno'],
            'nombre' => $row['marca'],
            'anio' => $row['anio'],
            'modelo' => $row['modelo'],
            'color' => $row['color'],
            'cilindrada' => $row['cilindrada'],
            'placa' => $row['placa'],
            'tipo_vehiculo' => $row['tipo_vehiculo']
        ];
    }

    if ((string) $tipo === 'json')
        $carro = json_encode($carro);

    return $carro;

}

function guardarArchivo($file)
{
    $response = [
        'pcode' => 0,
        'pcmsg' => 'Error',
        'pdata' => [],
        'pfile' => ""
    ];

    try {
        //Revisar estado del archivo subido
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('Error uploading file.');
        }
        // Maximo file size: 10 MB
        if ($file['size'] > 10 * 1024 * 1024) {
            throw new Exception('Tamaño mazimo permitido es 10 MB.');
        }

        // Validar tipo MIME 
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);

        if ($mime !== 'application/pdf') {
            throw new Exception('Archivo invalido PDF.');
        }
        // Destino del archivo
        $uploadDir = dirname(__DIR__) . '/uploa_d/deducible/';

        //Revisar si el directorio existe sino crearlo
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0755, true)) {
                throw new Exception('El directorio no existe, se intento crear y fue imposible.');
            }
        }

        // Generate archivo unico
        $filename = 'deducible_' . date('Ymd_His') . '_' .
            bin2hex(random_bytes(4)) . '.pdf';

        $destination = $uploadDir . $filename;

        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            throw new Exception('No se pudo alamacenar el arhivo PDF.');
        }

        // Download URL
        $url = 'uploa_d/deducible/' . rawurlencode($filename);

        $response = [
            'pcode' => 1,
            'pcmsg' => 'Archivo almacenado exitosamente.',
            'pdata' => [],
            'pfile' => $url
        ];

    } catch (Exception $e) {
        $response['pcmsg'] = "Error al intentar subir el arhivo!, " . $e->getMessage();
    }

    return $response;
}

function guardarDeducible($documento, $file)
{
    $response = [
        'pcode' => 0,
        'pcmsg' => 'Error',
        'pdata' => [],
        'pfile' => ""
    ];

    try {

        //Validar informacion de session del usuario
        validarSession();

        if ($documento) {
            $encabezado = $documento['encabezado'] ?? [];
            $detalles = $documento['detalles'] ?? [];

            if (empty($encabezado) || !is_array($encabezado)) {
                throw new Exception('Informacion de encabezado deducible es requerida.');
            }

            if (empty($detalles) || !is_array($detalles)) {
                throw new Exception('Detalle deducible es requerida.');
            }

            $usuario = (int) $_SESSION['usuario_id'];
            $tienda = (int) $_SESSION['tienda_id'];

            $response = guardarArchivo($file);

            $urlArchivo = 'none';
            if ($response['pcode'] === 1) {
                $urlArchivo = $response['pfile'];
            }

            $sql_encabezado = "insert into deducible_encabezado(fecha, num_lote, id_estado, id_proveedor, 
                               id_tipodedu, id_tienda, id_usuario, id_moneda, anio, archivo) values(
                               '{$encabezado["fecha"]}', '{$encabezado["lote"]}', {$encabezado["estado"]},
                               {$encabezado["proveedor"]}, {$encabezado["tipodedu"]},{$tienda},
                               {$usuario}, {$encabezado["moneda"]},'{$encabezado["anio"]}','{$urlArchivo}'
                               )";
            //insertar encabezado
            $id_enca = sql_insert($sql_encabezado);
            if ($id_enca > 0) {

                //insertar el detalle del encabezado
                $sql_detalle = "";
                $total_detalles = 0;
                foreach ($detalles as $det) {
                    $sql_detalle = "insert into deducible_detalle(id_enca, cod_deducible, num_reclamo, cod_vehiculo, descripcion, monto, id_usuario) values(
                                {$id_enca}, '{$det["codigo"]}', '{$det["numero"]}', '{$det["vehiculo"]}', '{$det["descripcion"]}', {$det["monto"]}, {$usuario}                   
                               )";
                    sql_insert($sql_detalle);
                    $total_detalles++;
                }
                //si todo salio bien entonces respondemos como exitoso
                $response['pcode'] = 1;
                $response['pcmsg'] = "Registro deducibles EXITOSO!";
                $response['pdata'] = [
                    'id_enca' => $id_enca,
                    'total_detalles' => $total_detalles
                ];
                $response['pfile'] = $urlArchivo;
            } else {
                $response['pcmsg'] = "Error al intentar registrar/crear informacion general(encabezado)!";
            }

        } else {
            throw new Exception('Estructura de documento deducible incorrecta.');
        }
    } catch (Exception $e) {
        $response['pcmsg'] = "Error al intentar registrar el deducible!, " . $e->getMessage();
    }

    return $response;
}

function actualizarDeducible($documento, $file)
{
    $response = [
        'pcode' => 0,
        'pcmsg' => 'Error',
        'pdata' => [],
        'pfile' => ""
    ];

    try {

        if ($documento) {
            $encabezado = $documento['encabezado'] ?? [];
            $detalles = $documento['detalles'] ?? [];

            if (empty($encabezado) || !is_array($encabezado)) {
                throw new Exception('Informacion de encabezado deducible es requerida.');
            }

            if (empty($detalles) || !is_array($detalles)) {
                throw new Exception('Detalle deducible es requerida.');
            }

            $usuario = (int) $_SESSION['usuario_id'];
            $tienda = (int) $_SESSION['tienda_id'];
            $cid = (int) $encabezado["id"];

            if ($cid < 0) {
                throw new Exception('Error: El ID deducible no se encuentra.');
            }

            //capturamos el archivo
            $response = guardarArchivo($file);

            $urlArchivo = 'none';
            if ($response['pcode'] === 1) {
                $urlArchivo = $response['pfile'];
            } else {
                if ($encabezado["archivo"] !== '' && $encabezado["archivo"] !== 'none') {
                    $urlArchivo = $encabezado["archivo"];
                }
            }

            //esto lo hago por si el usuario borro lineas, agrego mas o modifico: reseteo el detalle
            borrarDetalle($cid);

            //actualizar el encabezado
            $enca_update = "update deducible_encabezado set fecha = '{$encabezado["fecha"]}', num_lote = '{$encabezado["lote"]}', id_estado = {$encabezado["estado"]}, 
                            id_proveedor = {$encabezado["proveedor"]}, id_tipodedu = {$encabezado["tipodedu"]}, id_tienda = {$tienda}, id_usuario = {$usuario},
                            id_moneda = {$encabezado["moneda"]}, anio = '{$encabezado["anio"]}', archivo = '{$urlArchivo}' where id = $cid";

            //si el update encabezado falla entonces no seguir
            if (!sql_update($enca_update)) {
                throw new Exception('Error al intentar actualizar el informacion general(Encabezado).');
            }

            //insertamos los registros
            $total_detalles = 0;
            foreach ($detalles as $det) {
                $sql_detalle = "insert into deducible_detalle(id_enca, cod_deducible, num_reclamo, cod_vehiculo, descripcion, monto, id_usuario) values(
                                {$cid}, '{$det["codigo"]}', '{$det["numero"]}', '{$det["vehiculo"]}', '{$det["descripcion"]}', {$det["monto"]}, {$usuario}                   
                               )";
                sql_insert($sql_detalle);
                $total_detalles++;
            }

            //si todo salio bien entonces respondemos como exitoso
            $response['pcode'] = 1;
            $response['pcmsg'] = "Registro deducibles EXITOSO!";
            $response['pdata'] = [
                'id_enca' => $cid,
                'total_detalles' => $total_detalles
            ];
            $response['pfile'] = $urlArchivo;

        } else {
            throw new Exception('Estructura de documento deducible incorrecta.');
        }
    } catch (Exception $e) {
        $response['pcmsg'] = "Error al intentar actualizar el deducible!, " . $e->getMessage();
    }

    return $response;
}

function getDocumento($cid)
{
    $encabezado = getEncabezado($cid);
    $r_detalle = [];
    $detalle = getDetalle($cid);
    if ($detalle) {
        while ($row = $detalle->fetch_assoc()) {
            $r_detalle[] = $row;
        }
    }
    return [
        'encabezado' => $encabezado,
        'detalle' => $r_detalle
    ];
}

function autotizarDeducible($documentos, $estado)
{
    $response = [
        'pcode' => 0,
        'pcmsg' => 'Error',
        'pdata' => [],
        'pfile' => ""
    ];

    try {
        if (empty($documentos) || !is_array($documentos)) {
            throw new Exception('No se proporcionaron deducibles para autorizar.');
        }

        $total_docus = 0;
        foreach ($documentos as $doc) {
            $codigo = (int) $doc["codigo"];
            $sql_enca = "update deducible_encabezado set id_estado = 2 where id = $codigo";
            sql_update($sql_enca);
            $total_docus++;
        }

        //si todo salio bien entonces respondemos como exitoso
        $response['pcode'] = 1;
        $response['pcmsg'] = "Deducibles autorizados con EXITO!";
        $response['pdata'] = [
            'documentos' => $documentos,
            'total_docus' => $total_docus
        ];
    } catch (Exception $e) {
        $response['pcmsg'] = "Error al intentar autorizar deducibles!, " . $e->getMessage();
    }
    return $response;
}

function tienePermiso($permiso)
{
    $response = [
        'pcode' => 0,
        'pcmsg' => 'Error',
        'pdata' => [
            'tiene_permiso' => 0,
            'msg' => 'No tiene permiso'
        ],
        'pfile' => ""
    ];

    if (tiene_permiso($permiso)) {
        $response = [
            'pcode' => 1,
            'pcmsg' => 'Acceso consedido',
            'pdata' => [
                'tiene_permiso' => 1,
                'msg' => 'Tiene permiso'
            ],
            'pfile' => ""
        ];
    }

    return $response;
}
?>