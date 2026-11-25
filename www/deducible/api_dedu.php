<?php

require_once __DIR__ . '/modelo.php';

// Always return JSON
header('Content-Type: application/json; charset=utf-8');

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

// Parametros de la solicitud
$cmd = strtolower(trim($_REQUEST['cmd'] ?? ''));
$cid = (int) $_REQUEST['cid'];

$codigo_vehiculo = trim($_REQUEST['cv'] ?? '');

// El despachador de operaciones CRUD
try {

    switch ($cmd) {

        // CREATE
        case 'c':
            $documento = json_decode($_POST['documento'], true);
            $file = $_FILES['archivo'];
            $result = guardarDeducible($documento, $file);
            api_response($result['pcode'], $result['pcmsg'], $result['pdata'], $result['pfile']);
            break;

        // READ
        case 'r':

            //Usuario solicita buscar el codigo de carro
            if (!empty($codigo_vehiculo)) {
                $carro = carroExiste($codigo_vehiculo, 'php');

                if ($carro) {
                    api_response(1, 'Posible vehiculo encontrado.', $carro);
                }

                api_response(0, 'Vehiculo no encontrado.');
            }

            //El usuario solicita informacion del documento ya existe el CID

            $cid = (int) $_POST['cid'];

            if ($cid > 0) {
                $documento = getDocumento($cid);
                if ($documento) {
                    //$file = $documento['encabezado']['archivo'];
                    api_response(1, 'Deducible encontrado.', $documento);
                } else {
                    api_response(0, 'Deducible no encontrado.');
                }
            }

            break;

        // UPDATE
        case 'u':

            //Para actulizar pantalla de deduccibles
            $documento = json_decode($_POST['documento'], true);
            $file = $_FILES['archivo'];
            if ($documento) {
                $result = actualizarDeducible($documento, $file);
                api_response($result['pcode'], $result['pcmsg'], $result['pdata'], $result['pfile']);
            }

            //Para autorizar deducibles de Jefes de Operaciones(SPS/TGU)
            $documentos = json_decode($_POST['documentos'], true);
            $estado = (int) $_POST['estado'] ?? 0;
            if ($documentos && $estado > 0) {
                $result = autotizarDeducible($documentos, $estado);
                api_response($result['pcode'], $result['pcmsg'], $result['pdata'], null);
            }

            break;

        // PERMISIONS
        case 'p':
            $permiso = (int) $_POST['permiso'];
            if ($permiso > 0) {
                $res = tienePermiso($permiso);
                api_response($res['pcode'], $res['pcmsg'], $res['pdata'], null);
            }

            break;

        default:

            api_response(0, 'Invalid CRUD operation.');

    }

} catch (Throwable $e) {

    // Log the actual error internally
    //error_log($e->getMessage());

    api_response(0, 'An unexpected error occurred.');

}
