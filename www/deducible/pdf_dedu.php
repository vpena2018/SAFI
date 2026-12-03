<?php
//FECHA                    DEVELOPER                  INCIDENTE
//2026-11-16               Moises Gamez               INC-20261116 Desarrollar pantallas y logica de DEDUCIBLES


require_once __DIR__ . '/modelo.php';
require_once dirname(__DIR__) . '/include/framework.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

function generarPDFTest()
{
    $pdf = new Dompdf();

    $pdf->loadHtml('<h1>Hello SAFI!</h1>');

    $pdf->setPaper('A4');

    $pdf->render();
    /*
    $pdf->stream('test.pdf', [
        'Attachment' => true
    ]);*/
    return $pdf->output();
}
function generarPDF($cid)
{
    try {
        $logoPath = dirname(__DIR__) . '/img/logo.png';
        $logoHtml = '';

        if (file_exists($logoPath)) {

            $logoBase64 = base64_encode(file_get_contents($logoPath));

            $logoHtml = '
                <img src="data:image/png;base64,' . $logoBase64 . '"
                    style="width: 110px; height: auto;">
            ';
        }

        $encabezado = getEncabezado($cid);
        $detalles = getDetalle($cid);

        // Configure Dompdf
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'Helvetica');

        $dompdf = new Dompdf($options);

        // Escape HTML values
        $esc = function ($value) {
            return htmlspecialchars(
                (string) ($value ?? ''),
                ENT_QUOTES,
                'UTF-8'
            );
        };

        // Header information
        $lote = $esc($encabezado['num_lote'] ?? '');
        $fecha = $esc(formato_fecha_de_mysql($encabezado['fecha']) ?? '');
        $estado = $esc($encabezado['estado'] ?? '');
        $proveedor = $esc($encabezado['proveedor'] ?? '');
        $tipo = $esc($encabezado['codigo_alterno'] ?? '');
        $tienda = $esc($encabezado['tienda'] ?? '');
        $moneda = $esc($encabezado['moneda'] ?? '');
        $poliza = $esc($encabezado['anio'] ?? '');

        // Informacion de firma
        $solicitante = getUsuarioPorFiltroSql(" id = " . $encabezado["id_usuario"]);
        $aprobador = getUsuarioPorFiltroSql(" tienda_id = " . $encabezado["id_tienda"] . " and grupo_id = 23");

        $sol_nombre = "";
        $sol_puesto = "";
        $apb_nombre = "";
        $apb_puesto = "";

        //Datos del solicitante
        if ($solicitante) {
            $sol_nombre = $solicitante["nombre"];
            $sol_puesto = $solicitante["puesto"];
        }

        //Datos del aprobador
        if ($aprobador) {
            $apb_nombre = $aprobador["nombre"];
            $apb_puesto = $aprobador["puesto"];
        }

        //Tipo de moneda
        //$currency = ((string) $encabezado['codigo_alterno'] === 'Dolar' ? '$. ' : 'L. ');
        $currency = ((string) $moneda === 'Dolar' ? '$ ' : 'L ');

        // Build detail rows
        $filas = '';
        $total = 0;
        $lineas = 0;
        foreach ($detalles as $index => $det) {

            $monto = (float) ($det['monto'] ?? 0);
            $total += $monto;

            $filas .= '
                <tr>
                    <td class="center">' . ($index + 1) . '</td>
                    <td>' . $esc($det['cod_deducible'] ?? '') . '</td>
                    <td>' . $esc($det['num_reclamo'] ?? '') . '</td>
                    <td>' . $esc($det['cod_vehiculo'] ?? '') . '</td>
                    <td>' . $esc($det['descripcion'] ?? '') . '</td>
                    <td class="right">' . $currency . number_format($monto, 2) . '</td>
                </tr>
            ';
            $lineas++;
        }

        // HTML document
        $html = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">

            <style>

                @page {
                    margin: 30px;
                }

                body {
                    position: relative;
                    font-family: Helvetica, sans-serif;
                    font-size: 10px;
                    color: #333;
                }

                .title {
                    text-align: center;
                    font-size: 18px;
                    font-weight: bold;
                    margin-bottom: 10px;
                }

                .subtitle {
                    text-align: center;
                    font-size: 16px;
                    font-weight: bold;
                    margin-bottom: 20px;
                }

                .title-table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-bottom: 20px;
                }

                .title-table td {
                    border: none;
                    vertical-align: middle;
                }

                .logo-cell {
                    width: 25%;
                    text-align: left;
                }

                .title-cell {
                    width: 50%;
                    text-align: center;
                    font-size: 18px;
                    font-weight: bold;
                }

                .empty-cell {
                    width: 25%;
                }

                .header-table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-bottom: 20px;
                }

                .header-table td {
                    padding: 7px;
                    border: 1px solid #ddd;
                }

                .label {
                    font-weight: bold;
                    background-color: #f2f2f2;
                    width: 18%;
                }

                .detail-table {
                    width: 100%;
                    border-collapse: collapse;
                }

                .detail-table th {
                    background-color: #34495e;
                    color: white;
                    padding: 8px;
                    text-align: left;
                }

                .detail-table td {
                    padding: 7px;
                    border: 1px solid #ddd;
                }

                .center {
                    text-align: center;
                }

                .right {
                    text-align: right;
                }

                .total {
                    font-weight: bold;
                    background-color: #f2f2f2;
                }

                .footer {
                    margin-top: 25px;
                    text-align: right;
                    font-size: 12px;
                    font-weight: bold;
                }
                
                .my_foooter {
                    position: absolute;
                    bottom: 10px;                    
                    width: 100%;
                    height: 35px;
                }

            </style>
        </head>

        <body>

            <table class="title-table">
                <tr>
                    <td class="logo-cell">
                        ' . $logoHtml . '
                    </td>

                    <td class="title-cell">
                        INVERSIONES GLOBALES S.A. DE C.V.
                    </td>

                    <td class="empty-cell">
                    </td>
                </tr>
            </table>

            <table class="header-table">

                <tr>
                    <td class="label">Lote</td>
                    <td>' . $lote . '</td>

                    <td class="label">Fecha</td>
                    <td>' . $fecha . '</td>
                </tr>

                <tr>
                    <td class="label">Estado</td>
                    <td>' . $estado . '</td>

                    <td class="label">Aseguradora</td>
                    <td>' . $proveedor . '</td>
                </tr>

                <tr>
                    <td class="label">Deducible</td>
                    <td>' . $tipo . '</td>

                    <td class="label">Moneda</td>
                    <td>' . $moneda . '</td>
                </tr>

                <tr>
                    <td class="label">Tienda</td>
                    <td>' . $tienda . '</td>

                    <td class="label">Periodo Poliza</td>
                    <td>' . $poliza . '</td>
                </tr>

            </table>

            <table class="detail-table">

                <thead>
                    <tr>
                        <th width="5%">#</th>
                        <th width="10%">Código</th>
                        <th width="10%">#Reclamo</th>
                        <th width="9%">Vehículo</th>
                        <th width="50%">Descripción</th>
                        <th width="9%">Monto</th>
                    </tr>
                </thead>

                <tbody>
                    ' . $filas . '
                </tbody>

                <tfoot>
                    <tr class="total">
                        <td colspan="5" class="right">
                            TOTAL
                        </td>
                        <td class="right">
                            ' . $currency . number_format($total, 2) . '
                        </td>
                    </tr>
                </tfoot>

            </table>
                      

           <div class="my_foooter">
            <table class="title-table">
                    <tr>
                        <td style="text-align: center;">
                            ' . '______________________________________________________________' . '
                        </td>

                        <td style="text-align: center;">
                            ' . '______________________________________________________________' . '
                        </td>
                    </tr>
                    <tr>
                        <td style="text-align: center;">
                            ' . $sol_nombre . '
                        </td>

                        <td style="text-align: center;">
                            ' . $apb_nombre . '
                        </td>
                    </tr>
                    <tr>
                        <td style="text-align: center;">
                            ' . $sol_puesto . '
                        </td>

                        <td style="text-align: center;">
                            ' . $apb_puesto . '
                        </td>
                    </tr>
                </table>
            </div>

        </body>
        </html>';

        // Generate PDF
        $dompdf->loadHtml($html, 'UTF-8');

        $dompdf->setPaper('A4', 'portrait');

        $dompdf->render();

        // Return PDF binary content
        return $dompdf->output();

    } catch (Throwable $e) {

        error_log('PDF Error: ' . $e->getMessage());

        throw $e;
    }
}

try {

    $cid = 0;
    if (isset($_POST['cid']))
        $cid = (int) $_POST['cid'];

    $pdf = generarPDF($cid);
    $filename = 'deducible_' .
        preg_replace(
            '/[^a-zA-Z0-9_-]/',
            '_',
            'L789999'
        ) . '.pdf';

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: private, max-age=0, must-revalidate');

    echo $pdf;
    exit;
} catch (Exception $e) {

}