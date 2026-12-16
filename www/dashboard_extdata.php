<?php
require_once('include/dashboards/main_dashboard.php');

if (isset($_GET['cmd'])) {
    $cmd = (string) $_GET['cmd'];
    // Aquí puedes agregar la lógica para manejar el comando recibido
}

if ($cmd === 'r1') {
    $html = "<div class='table-responsive' style='height:500px;overflow-y: auto;'>";
    $html .= "<table id='tbResumen' class='table table-striped table-sm'>";
    $html .= "<thead class='thead-dark'>";
    $html .= "<tr>";
    $html .= "<th style='width:10%'>Vehículo</th>";
    $html .= "<th style='width:10%'>Descripción</th>";
    $html .= "<th style='width:10%'>Marca</th>";
    $html .= "<th style='width:10%'>Placa</th>";
    $html .= "<th style='width:10%'>Kilometraje</th>";
    $html .= "<th style='width:10%'>Fecha</th>";
    $html .= "<th style='width:10%'>Días</th>";
    $html .= "<th style='width:30%'>Observaciones</th>";
    $html .= "</tr>";
    $html .= "</thead>";
    $html .= "<tbody>";
    $html .= tblCarrosTaller();
    $html .= "</tbody>";
    $html .= "</table>";
    $html .= "</div>";
    echo $html;
}
if ($cmd === 'r2') {
    $html = "<div class='table-responsive' style='height:500px;overflow-y: auto;'>";
    $html .= "<table id='tbResumen' class='table table-striped table-sm'>";
    $html .= "<thead class='thead-dark'>";
    $html .= "<tr>";
    $html .= "<th style='width:10%'>Vehículo</th>";
    $html .= "<th style='width:10%'>Descripción</th>";
    $html .= "<th style='width:10%'>Marca</th>";
    $html .= "<th style='width:10%'>Placa</th>";
    $html .= "<th style='width:10%'>Kilometraje</th>";
    $html .= "<th style='width:10%'>Fecha</th>";
    $html .= "<th style='width:10%'>Días</th>";
    $html .= "<th style='width:30%'>Observaciones</th>";
    $html .= "</tr>";
    $html .= "</thead>";
    $html .= "<tbody>";
    $html .= tblCarrosTallerPendientes();
    $html .= "</tbody>";
    $html .= "</table>";
    $html .= "</div>";
    echo $html;
}

if ($cmd === 'r3') {
    $html = "<div class='table-responsive' style='height:500px;overflow-y: auto;'>";
    $html .= "<table id='tbResumen' class='table table-striped table-sm'>";
    $html .= "<thead class='thead-dark'>";
    $html .= "<tr>";
    $html .= "<th style='width:10%'>Vehículo</th>";
    $html .= "<th style='width:10%'>Descripción</th>";
    $html .= "<th style='width:10%'>Marca</th>";
    $html .= "<th style='width:10%'>Placa</th>";
    $html .= "<th style='width:10%'>Kilometraje</th>";
    $html .= "<th style='width:10%'>Fecha</th>";
    $html .= "<th style='width:10%'>Días</th>";
    $html .= "<th style='width:30%'>Observaciones</th>";
    $html .= "</tr>";
    $html .= "</thead>";
    $html .= "<tbody>";
    $html .= tblCarrosTallerAprobados();
    $html .= "</tbody>";
    $html .= "</table>";
    $html .= "</div>";
    echo $html;
}

if ($cmd == 'r4') {
    $html = "<div class='table-responsive' style='height:500px;overflow-y: auto;'>";
    $html .= "<table id='tbResumen' class='table table-striped table-sm'>";
    $html .= "<thead class='thead-dark'>";
    $html .= "<tr>";
    $html .= "<th style='width:10%'>Vehículo</th>";
    $html .= "<th style='width:10%'>Descripción</th>";
    $html .= "<th style='width:10%'>Marca</th>";
    $html .= "<th style='width:10%'>Placa</th>";
    $html .= "<th style='width:10%'>Kilometraje</th>";
    $html .= "<th style='width:10%'>Fecha</th>";
    $html .= "<th style='width:10%'>Días</th>";
    $html .= "<th style='width:30%'>Observaciones</th>";
    $html .= "</tr>";
    $html .= "</thead>";
    $html .= "<tbody>";
    $html .= tblCarrosTallerEnProceso();
    $html .= "</tbody>";
    $html .= "</table>";
    $html .= "</div>";
    echo $html;
}

if ($cmd == 'r5') {
    $html = "<div class='table-responsive' style='height:500px;overflow-y: auto;'>";
    $html .= "<table id='tbResumen' class='table table-striped table-sm'>";
    $html .= "<thead class='thead-dark'>";
    $html .= "<tr>";
    $html .= "<th style='width:10%'>Vehículo</th>";
    $html .= "<th style='width:10%'>Descripción</th>";
    $html .= "<th style='width:10%'>Marca</th>";
    $html .= "<th style='width:10%'>Placa</th>";
    $html .= "<th style='width:10%'>Kilometraje</th>";
    $html .= "<th style='width:10%'>Fecha</th>";
    $html .= "<th style='width:10%'>Días</th>";
    $html .= "<th style='width:30%'>Observaciones</th>";
    $html .= "</tr>";
    $html .= "</thead>";
    $html .= "<tbody>";
    $html .= tblCarrosTallerEnParo();
    $html .= "</tbody>";
    $html .= "</table>";
    $html .= "</div>";
    echo $html;
}

if ($cmd == 'r6') {
    $html = "<div class='table-responsive' style='height:500px;overflow-y: auto;'>";
    $html .= "<table id='tbResumen' class='table table-striped table-sm'>";
    $html .= "<thead class='thead-dark'>";
    $html .= "<tr>";
    $html .= "<th style='width:10%'>Vehículo</th>";
    $html .= "<th style='width:10%'>Descripción</th>";
    $html .= "<th style='width:10%'>Marca</th>";
    $html .= "<th style='width:10%'>Placa</th>";
    $html .= "<th style='width:10%'>Kilometraje</th>";
    $html .= "<th style='width:10%'>Fecha</th>";
    $html .= "<th style='width:10%'>Días</th>";
    $html .= "<th style='width:30%'>Observaciones</th>";
    $html .= "</tr>";
    $html .= "</thead>";
    $html .= "<tbody>";
    $html .= tblCarrosTallerExternos();
    $html .= "</tbody>";
    $html .= "</table>";
    $html .= "</div>";
    echo $html;
}

if ($cmd == 'r7') {
    $marca = isset($_GET['marca']) ? $_GET['marca'] : '';
    echo getTblDetalleCarro($marca);
}
?>

<script>
    // Aquí puedes agregar código JavaScript si es necesario
    $(document).ready(function () {
        var lang = {
            "sProcessing": "Procesando...",
            "sLengthMenu": "Mostrar _MENU_ registros",
            "sZeroRecords": "No se encontraron resultados",
            "sEmptyTable": "Ningún dato disponible en esta tabla",
            "sInfo": "Mostrando registros del _START_ al _END_ de un total de _TOTAL_ registros",
            "sInfoEmpty": "Mostrando registros del 0 al 0 de un total de 0 registros",
            "sInfoFiltered": "(filtrado de un total de _MAX_ registros)",
            "sInfoPostFix": "",
            "sSearch": "Buscar:",
            "sUrl": "",
            "sInfoThousands": ",",
            "sLoadingRecords": "Cargando...",
            "oPaginate": {
                "sFirst": "Primero",
                "sLast": "Último",
                "sNext": "Siguiente",
                "sPrevious": "Anterior"
            },
            "oAria": {
                "sSortAscending": ": Activar para ordenar la columna de manera ascendente",
                "sSortDescending": ": Activar para ordenar la columna de manera descendente"
            },
            "buttons": {
                "copy": "Copiar",
                "colvis": "Visibilidad"
            }
        }
        $('#tbResumen').DataTable({
            "language": lang,
            dom: 'Bfrtip',
            buttons: [
                {
                    extend: 'excelHtml5',
                    text: 'Exportar a Excel',
                    filename: 'reporte_datos_' + Date.now().toString(),
                    sheetName: 'Datos'
                }
            ]
        });
    });
</script>