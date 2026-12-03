<?php
//FECHA                    DEVELOPER                  INCIDENTE
//2026-11-16               Moises Gamez               INC-20261116 Desarrollar pantallas y logica de DEDUCIBLES

require_once dirname(__DIR__) . '/include/framework.php';
require_once dirname(__DIR__) . '/include/bootstrap/bootstrap_helper.php';
require_once __DIR__ . '/modelo.php';

//Si tiene permiso de crear o ver deducibles
pagina_permiso(203);

//Desabilitar objetos
$disable_1 = "";

//cmd es el tipo de commando crud: (c -> create record, u -> update)
$cmd = "";
$cid = 0;

if (isset($_REQUEST["cmd"])) {
    $cmd = (string) $_REQUEST["cmd"];
    if ((strcmp($cmd, "c") !== 0) && (strcmp($cmd, "u") !== 0 && (strcmp($cmd, "r") !== 0))) {
        echo bootstrap_component("alert", "warning", "(Nivel #1): No se reconoce el tipo de llamada para la interfaz!");
        return;
    }
} else {
    echo bootstrap_component("alert", "warning", "(Nivel #2): No se reconoce el tipo de llamada para la interfaz!");
    return;
}

//si nos mandan un codigo valido de registro
if (isset($_REQUEST["cid"])) {
    $cid = (int) $_REQUEST["cid"];
}

//si es crear registro o actualizar no deben modificar el estado por defecto es: SOLICITADO
if ($cmd === "c" || $cmd === "u") {
    $disable_1 = " my-disabled ";
}


?>

<style>
    input[type="number"] {
        text-align: right;
        width: 150px;
        /* optional: set a fixed width */
        padding: 5px;
        font-size: 16px;
    }
</style>

<div class="card-body">
    <div class="section-title">
        <i class="fas fa-info-circle text-primary mr-1"></i>
        Información general
    </div>
    <form id="frmEncaDedu">
        <div class="row">
            <input id="cid" name="cid" type="hidden" value="<?php echo $cid; ?>">
            <input id="cmd" name="cmd" type="hidden" value="<?php echo $cmd; ?>">
            <input id="tmpFile" name="tmpFile" type="hidden" value="">
            <div class="col-sm">
                <?php
                echo campo("lotex", "Lote", 'text', '', ' ', ' onkeypress="buscarfiltro(event,\'btn-filtro\');"');
                ?>
            </div>
            <div class="col-sm">
                <?php echo campo("fechax", "Fecha", 'date', '', ' ', ' '); ?>
            </div>
            <div class="col-sm">
                <?php
                echo campo("estadox", "Estado", 'select', valores_combobox_db('vw_estados_deducible', 1, 'nombre', '', '', 'Todo'), $disable_1, ' onkeypress="buscarfiltro(event,\'btn-filtro\');"');
                ?>
            </div>
            <div class="col-sm">
                <?php
                echo campo("proveedorx", "Aseguradora", 'select', valores_combobox_db('vw_proveedor_seguros', '', 'descripcion2', '', '', 'Todo'), ' ', ' onkeypress="buscarfiltro(event,\'btn-filtro\');"');
                ?>
            </div>

        </div>
        <div class="row">
            <div class="col-sm">
                <?php
                echo campo("tipodedux", "Deducible", 'select', valores_combobox_db('vw_tipo_deducibles', '', 'descripcion2', '', '', 'Todo'), ' ', ' onkeypress="buscarfiltro(event,\'btn-filtro\');"');
                ?>
            </div>
            <div class="col-sm">
                <?php
                echo campo("monedax", "Moneda", 'select', valores_combobox_db('vw_estados_moneda', '', 'nombre', '', '', 'Todo'), ' ', ' onkeypress="buscarfiltro(event,\'btn-filtro\');"');
                ?>
            </div>
            <div class="col-sm">
                <?php
                echo campo("aniox", "Periodo Poliza", 'text', '', ' ', ' onkeypress="buscarfiltro(event,\'btn-filtro\');"');
                ?>
            </div>
        </div>
        <hr />
        <!-- DETALLE -->
        <div class="d-flex justify-content-between align-items-center mb-3">

            <div class="section-title mb-0">
                <i class="fas fa-list text-primary mr-1"></i>
                Detalle del documento
            </div>

            <button type="button" class="btn btn-primary btn-sm btn-add" onclick="agregarFila();">
                <i class="fas fa-plus mr-1"></i>
                Agregar línea
            </button>

        </div>
        <div class="row">
            <div class="table-responsive" style="height:300px;overflow-y: auto;">
                <table class="table table-bordered table-hover table-sm" id="tablaDetalle">

                    <thead class="thead-light">
                        <tr>
                            <th style="width:5%">#</th>
                            <th style="width:10%">CodigoDeducible</th>
                            <th style="width:10%">#Reclamo</th>
                            <th style="width:10%">Vehiculo</th>
                            <th style="width:55%">Descripcion</th>
                            <th style="width:55%;text-align:right">Monto</th>
                            <th style="width:5%"></th>
                        </tr>
                    </thead>

                    <tbody id="detalleBody">
                    </tbody>
                    <tr>
                        <td align="right" colspan="5"><span class="badge badge-info p-2">TOTAL:</span> </td>
                        <td align="right"><span id="totalDocumento">L 0.00</span></td>
                    </tr>

                </table>
            </div>
        </div>
        <!-- RESUMEN 
        <div class="row justify-content-end ">
            <div class="col-md-3 col-sm-5">
                <div class="total-box">
                    <small>TOTAL: <span id="totalDocumento">L 0.00</span> </small>
                    <pre class="mt-1 p-0" id="cantidadLineas">0 líneas registradas</pre>
                </div>

            </div>

        </div>
        -->
        <!-- BOTONES -->
        <div class="footer-actions d-flex justify-content-end">
            <div class="form-group mr-2">
                <div id="uploadResult" class="mt-1"></div>
            </div>
            <div class="form-group mr-2">
                <input type="file" class="form-control-file" id="pdf_file" accept=".pdf,application/pdf">

                <small class="badge badge-danger">
                    Solo archivos PDF son permitidos.
                </small>
            </div>

            <div class="form-group mr-2">
                <button type="button" class="btn btn-light btn-sm" onclick="limpiarFormulario()">
                    <i class="fas fa-eraser mr-1"></i>
                    Limpiar
                </button>
            </div>

            <div class="form-group">
                <button id="btnGuardarDedu" name="btnGuardarDedu" type="button" class="btn btn-success btn-sm"
                    onclick="guardarDocumento()">
                    <i class="fas fa-save mr-1"></i>
                    Guardar documento
                </button>
            </div>
        </div>
    </form>
</div>
</div>

<!--
<script src="deducible/script_dedu.js"></script>
-->
<script src="<?= htmlspecialchars(asset_url('deducible/script_dedu.js')) ?>" defer></script>