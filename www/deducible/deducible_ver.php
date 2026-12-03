<?php
//FECHA                    DEVELOPER                  INCIDENTE
//2026-11-16               Moises Gamez               INC-20261116 Desarrollar pantallas y logica de DEDUCIBLES

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');

require_once dirname(__DIR__) . '/include/framework.php';
require_once __DIR__ . '/modelo.php';
require_once dirname(__DIR__) . '/include/bootstrap/bootstrap_helper.php';
pagina_permiso(203);


$accion = $_REQUEST['a'] ?? "";
$estado = 0;
$tipo_entidad = "1";
if (isset($_REQUEST['t'])) {
    $tipo_entidad = sanear_int($_REQUEST['t']);
}

//Esta funcion nos devuelve si es el usuario es un jefe de operaciones y autoriza = Si, caso contrario devuelve No
//$autoriza_documento = getEsAutorizador($_SESSION["usuario_id"], 23, $_SESSION["tienda_id"]);
$autoriza_documento = tiene_permiso(205);

try {
    if ((string) $accion === "v") {
        // sleep(3);
        $stud_arr[0]["pcode"] = 0;
        $stud_arr[0]["pmsg"] = "No se encontraron Datos";
        $stud_arr[0]["pdata"] = "";
        $stud_arr[0]["pmas"] = 0;


        $pagina = 1;
        $offset = 0;
        $haymas = 0;
        $filtros = "";

        // Variables del query para la grid o tabla HTML.
        if (isset($_REQUEST['pg'])) {
            $pagina = sanear_int($_REQUEST['pg']);
        }

        // Mapea cada parámetro del formulario a su columna y tipo de dato.
        $filtros_simples = [
            'lote' => ['num_lote', 'text', 'sanear_string'],
            'tienda' => ['id_tienda', 'int', 'sanear_int'],
            'tipodedu' => ['id_deducible', 'int', 'sanear_int'],
        ];
        foreach ($filtros_simples as $parametro => [$columna, $tipo_sql, $sanear]) {
            if (isset($_REQUEST[$parametro])) {
                $tmpval = $sanear($_REQUEST[$parametro]);
                if (!es_nulo($tmpval)) {
                    $filtros .= " and {$columna} = " . GetSQLValue($tmpval, $tipo_sql);
                }
            }
        }

        if (isset($_REQUEST['estado'])) {
            $estado = sanear_int($_REQUEST['estado']) ?? 0;
            $tmpval = sanear_int($_REQUEST['estado']);
            if (!es_nulo($tmpval)) {
                $filtros .= " and id_estado = " . GetSQLValue($tmpval, 'int');
            }
        }
        if (isset($_REQUEST['moneda'])) {
            $tmpval = sanear_int($_REQUEST['moneda']);
            if (!es_nulo($tmpval)) {
                $filtros .= " and id_moneda = " . GetSQLValue($tmpval, 'int');
            }
        }
        if ($pagina >= 1) {
            $offset = $pagina * app_reg_por_pag;
        }

        if (isset($_REQUEST['rfdesde'])) {
            $fdesde = sanear_date($_REQUEST['rfdesde']);
        } else {
            $fdesde = '';
        }
        if (isset($_REQUEST['rfhasta'])) {
            $fhasta = sanear_date($_REQUEST['rfhasta']);
        } else {
            $fhasta = '';
        }
        if (!es_nulo($fdesde) && !es_nulo($fhasta)) {
            $filtros .= " and fecha BETWEEN '$fdesde' AND '$fhasta' ";
        }

        $datos = "";
        $result = getDatosGrid($filtros);

        if ($result !== false) {
            if ($result->num_rows > 0) {
                //muestra encabezado de columna para el usuario autorizador y si el estado es solicitado = 1
                $th = "";
                if ($autoriza_documento) {
                    $th = '<th>Autorizar</th>';
                }

                $datos .= '<table id="tabla_dedu"  class="table table-striped table-hover table-sm"  style="width:100%">
            <thead class="thead-dark">
                <tr>                  
                    <th>ID</th>' . $th . '                       
                    <th>Fecha</th>
                    <th>Lote</th>
                    <th>Estado</th>
                    <th>Proveedor</th>
                    <th>TipoDeducible</th>     
                    <th>Tienda</th>     
                    <th>Moneda</th>                     
                    <th>Monto</th> 
                    <th></th> 
                </tr>
            </thead>
            <tbody id="tablabody">';

                if ($result->num_rows >= app_reg_por_pag) {
                    $haymas = 1;
                }

                //Agregar celda a la tabla para que muestre un check box al usuario autorizador, y si el estado es solicitado = 1
                $td = "";
                if ($autoriza_documento) {
                    $td = '<td style="text-align: center;">' . '<input type="checkbox" class="form-check-input autoriza">' . '</td>';
                }



                while ($row = $result->fetch_assoc()) {

                    if ($row["estado"] === 'Solicitado') {
                        $estado = bootstrap_component('badge', 'warning', $row["estado"]);
                    } elseif ($row["estado"] === 'Autorizado') {
                        $estado = bootstrap_component('badge', 'success', $row["estado"]);
                    } else {
                        $estado = bootstrap_component('badge', 'danger', $row["estado"]);
                    }

                    $btn = "btn-outline-secondary";

                    $sinArchivo = in_array((string) $row["archivo"], ['', 'none'], true);
                    $estadoFinal = in_array($row["estado"], ['Autorizado', 'Anulado'], true);
                    /*
                                        $aseguradora = '<a href="' . $row["archivo"] . '" class="ml-1 btn btn-sm btn-outline-primary " target="_blank" el="noopener noreferrer">' . '⬇️ ASEGURADORA' . '</a>';
                                        if ((string) $row["archivo"] === '' || (string) $row["archivo"] === 'none') {
                                            $aseguradora = bootstrap_component('badge', 'danger', 'SIN ARCHIVO DE POLIZA');
                                        }

                                        //dejamos como disabled el checkbox para el usuario autorizador
                                        if ($autoriza_documento && ((string) $row["archivo"] === '' || (string) $row["archivo"] === 'none'))
                                            $td = '<td style="text-align: center;">' . '<input type="checkbox" class="form-check-input autoriza my-disabled "><label class="form-check-label">Sin poliza</label>' . '</td>';
                                        else
                                            $td = '<td style="text-align: center;">' . '<input type="checkbox" class="form-check-input autoriza">' . '</td>';

                                        if ($row["estado"] === 'Autorizado' || $row["estado"] === 'Anulado')
                                            $td = '<td style="text-align: center;">' . '<input type="checkbox" checked class="form-check-input autoriza my-disabled ">' . '</td>';
                                        */
                    // Archivo de aseguradora
                    $aseguradora = $sinArchivo
                        ? bootstrap_component('badge', 'danger', 'SIN ARCHIVO DE POLIZA')
                        : '<a href="' . $row["archivo"] . '" class="ml-1 btn btn-sm btn-outline-primary" target="_blank" rel="noopener noreferrer">⬇️ ASEGURADORA</a>';

                    // Checkbox de autorización
                    $clase = ($estadoFinal || ($autoriza_documento && $sinArchivo))
                        ? 'my-disabled'
                        : '';

                    $checked = $estadoFinal ? 'checked' : '';

                    $label = ($autoriza_documento && $sinArchivo && !$estadoFinal)
                        ? '<label class="form-check-label">Sin poliza</label>'
                        : '';

                    $td = '<td style="text-align:center;">
    <input type="checkbox" ' . $checked . ' class="form-check-input autoriza ' . $clase . '">
    ' . $label . '
</td>';

                    $datos .= '<tr>';
                    $datos .= '<td align="center"><a  href="#" onclick="forma_abrir(\'Editar Deducible\',\'' . $row["id"] . '\',\'r\'); return false;" class="btn ' . $btn . ' ">' . $row["id"] . '</a></td>';
                    $datos .= $td;
                    $datos .= '<td align="center">' . (formato_fecha_de_mysql($row["fecha"])) . '</td>';
                    $datos .= '<td>' . $row["num_lote"] . '</td>';
                    $datos .= '<td>' . $estado . '</td>';
                    $datos .= '<td>' . $row["proveedor"] . '</td>';
                    $datos .= '<td>' . $row["descripcion2"] . '</td>';
                    $datos .= '<td>' . $row["tienda"] . '</td>';
                    $datos .= '<td> ' . $row["moneda"] . '</td>';
                    $datos .= '<td align="right">' . number_format(((float) $row["total"]), 2, '.', ',') . '</td>';
                    $datos .= '<td><a  href="#" onclick="deducible_pdf(\'' . $row["id"] . '\'); return false;" class="btn btn-sm btn-outline-primary " target="_blank" el="noopener noreferrer">' . '⬇️ REPORTE' . '</a>' .
                        $aseguradora . '</td>';
                    $datos .= '</tr>';
                }

                $datos .= ' </tbody>
           
            </table>';

                $stud_arr[0]["pcode"] = 1;
                $stud_arr[0]["pmsg"] = "";
                $stud_arr[0]["pdata"] = $datos;
                $stud_arr[0]["pmas"] = $haymas;

            }

        }

        salida_json($stud_arr);
        exit;

    }
} catch (Exception $e) {
    file_put_contents("ErrorDeducible.txt", $e->getMessage());
}



?>


<div class="card-body">


    <div class="botones_accion d-print-none ">
        <form id="forma" name="forma">
            <fieldset id="fs_forma">
                <div class="row">

                    <div class="col-sm">
                        <?php
                        echo campo("lote", "Lote", 'text', '', ' ', ' onkeypress="buscarfiltro(event,\'btn-filtro\');"');
                        ?>
                    </div>

                    <div class="col-sm">
                        <?php
                        echo campo("tienda", "Tienda", 'select', valores_combobox_db('tienda', $_SESSION['tienda_id'], 'nombre', '', '', 'Todas'), ' ', ' onkeypress="buscarfiltro(event,\'btn-filtro\');"');
                        ?>
                    </div>

                    <div class="col-sm">
                        <?php
                        echo campo("tipodedu", "Deducible", 'select', valores_combobox_db('vw_tipo_deducibles', '', 'descripcion2', '', '', 'Todo'), ' ', ' onkeypress="buscarfiltro(event,\'btn-filtro\');"');
                        ?>
                    </div>

                    <div class="col-sm">
                        <?php
                        echo campo("estado", "Estado", 'select', valores_combobox_db('vw_estados_deducible', 1, 'nombre', '', '', 'Todo'), ' ', ' onkeypress="buscarfiltro(event,\'btn-filtro\');"');
                        ?>
                    </div>

                </div>

                <div class="row">
                    <div class="col-sm">
                        <?php
                        echo campo("moneda", "Moneda", 'select', valores_combobox_db('vw_estados_moneda', '', 'nombre', '', '', 'Todo'), ' ', ' onkeypress="buscarfiltro(event,\'btn-filtro\');"');
                        ?>
                    </div>
                    <div class="col-sm text-right">
                        <div class="dropdown">
                            <a class="btn btn-light dropdown-toggle" href="#" role="button" id="rango_fechas"
                                data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                Fechas
                            </a>
                            <div class="dropdown-menu" aria-labelledby="rango_fechas">
                                <a class="dropdown-item" href="#" onclick="rf_fechas('hoy'); return false;">Hoy</a>
                                <a class="dropdown-item" href="#" onclick="rf_fechas('semana'); return false;">Esta
                                    Semana</a>
                                <a class="dropdown-item" href="#" onclick="rf_fechas('mes'); return false;">Este Mes</a>
                                <a class="dropdown-item" href="#" onclick="rf_fechas('anio'); return false;">Este
                                    Año</a>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm">
                        <?php echo campo("rfdesde", "Fecha Desde", 'date', '', ' ', ' '); ?>
                    </div>
                    <div class="col-sm">
                        <?php echo campo("rfhasta", "Fecha Hasta", 'date', '', ' ', ' '); ?>
                    </div>
                    <script>rf_fechas('hoy');</script>

                    <div class="col-sm">
                        <a id="btn-filtro" href="#"
                            onclick="procesar_tabla_datatable('tabladedu','tabla_dedu','deducible/deducible_ver.php?a=v','Deducibles registrados'); return false;"
                            class="btn btn-info mr-2 mb-2"><i class="fa fa-search"></i>
                            <?php echo "Buscar"; ?>
                        </a>
                        <?php if (tiene_permiso(205)): ?>
                            <a id="btn-autorizar" href="#" onclick="autorizar(); return false; "
                                class="btn btn-secondary mr-2 mb-2"><i class="fa fa-check"></i>
                                <?php echo "Autorizar"; ?>
                            </a>
                        <?php endif; ?>
                    </div>


                </div>

                <input id="usuario_id" name="usuario_id" type="hidden" value="<?php echo $_SESSION["usuario_id"]; ?>">
                <input id="grupo_id" name="grupo_id" type="hidden" value="<?php echo $_SESSION["grupo_id"]; ?>">
                <input id="tienda_id" name="tienda_id" type="hidden" value="<?php echo $_SESSION["tienda_id"]; ?>">
            </fieldset>
        </form>
    </div>





    <div id="tabladedu" class="table-responsive ">


    </div>
    <div class="botones_accion d-print-none ">
        <div id="cargando" class="oculto" align="center"> <img src="img/load.gif" /></div>
        <!-- <a id="cargando_mas" href="#" onclick="procesar_tabla('tabla_lavado'); return false;" class="btn btn-sm btn-info mr-2 mb-2"><i class="fa fa-angle-double-down"></i>  <?php echo "Cargar " . app_reg_por_pag . " Mas"; ?></a> -->
    </div>


    <!--
    <script src="deducible/script_dedu.js"></script>
                        -->
    <script src="<?= htmlspecialchars(asset_url('deducible/script_dedu.js')) ?>" defer></script>
    <?php if (tiene_permiso(206)): ?>

        <script>
            $(document).ready(function () {

                $("#btn-filtro").trigger("click");

                $('#pagina-botones').html(`
                    <a href="#"
                    onclick="forma_abrir('Registrar Nuevo Deducible','0','c'); return false;"
                    class="btn btn-secondary mr-2 mb-2 xfrm">

                        <i class="fa fa-plus"></i> Nuevo

                    </a>
                `);

                $("#estado").on("change", function () {
                    const estado = $(this).val();
                    if ((estado === "2" || estado === 2) || (estado === "5" || estado === 5)) {
                        $("#btn-autorizar").hide();
                    }
                });

            });
        </script>

    <?php endif; ?>
</div>