<?php
// Always return JSON
header('Content-Type: application/json; charset=utf-8');

include_once 'include/framework.php';

// Standard API response
$response = [
    'pcode' => 0,
    'pcmsg' => '',
    'pdata' => [],
    'pfile' => ""
];

/**
 * Enviar JSON response y terminar la ejecucion
 */
function api_response($code, $message, $data = [], $file = "")
{
    echo json_encode([
        'pcode' => (int) $code,
        'pcmsg' => $message,
        'pdata' => $data,
        'pfile' => $file
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

// Validar la session de usuario
if (
    !isset($_SESSION['usuario_id']) ||
    !isset($_SESSION['usuario'])
) {
    api_response(0, 'No tienes permiso de ejecutar esta solicitud.');
}

//De momento solo un comando, un campo y una tabla son esperados en la solicitud
$cmd = strtolower(trim($_REQUEST['cmd'] ?? '')); //El tipo de comando solicitado
$field = strtolower(trim($_REQUEST['fld'] ?? '')); //El campo solicitado
$tabla = strtolower(trim($_REQUEST['tbl'] ?? '')); //La tabla solicitada
$cid = strtolower(trim($_REQUEST['cid'] ?? '')); //El ID del cliente solicitado

if ($cmd === 'buscar' && $field == 'id_estado' && $tabla == 'ventas' && !empty($cid)) {
    $estado = intval(get_dato_sql($tabla, $field, " where id=" . $cid));
    $pr_venta = (float) get_dato_sql('ventas', 'precio_venta', " where id=" . $cid);
    $version = (int) get_dato_sql('ventas', 'version', " where id=" . $cid);
    api_response(1, 'Estado obtenido correctamente', ['estado' => $estado, 'precio_venta' => $pr_venta, 'version' => $version]);
}

?>