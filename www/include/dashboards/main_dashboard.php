<?php
require_once('include/framework.php');

function ocultarRowDiv($permiso = 1)
{
    $css = "";
    if (!tiene_permiso($permiso))
        $css .= "visibility : hidden";
    return $css;
}
function getHtmlMessageRestriction(): string
{
    return '<div class="card-body">
            <p>&nbsp;</p>
            <p>&nbsp;</p>
            <p>&nbsp;</p>
            <p ><div class="text-center mb-4 login-titulo">
            <img src="img/logo.png" alt="" class="   mb-2 mt-2"  width="200" >

            </div></p>
            <p>&nbsp;</p>
            <p>&nbsp;</p>
            <p>&nbsp;</p>
            </div>
            ';
}

function getResumenServicios()
{
    return sql_select("SELECT 
                        count(*) AS total
                        ,SUM(if(id_estado<=2,1,0)) AS pendiente
                        ,SUM(if(id_estado=3,1,0)) AS aprobada
                        ,SUM(if(id_estado=4,1,0)) AS enproceso
                        ,SUM(if(id_estado=7,1,0)) AS paro
                        ,SUM(if(id_estado=8 or id_estado=9 ,1,0)) AS externo
                            FROM servicio
                            WHERE id_tienda=" . $_SESSION['tienda_id'] . " AND id_estado<20
  ");
}
function getResumenRepuestos()
{
    return sql_select("SELECT 
                        count(*) AS total
                        ,SUM(if(servicio_detalle.producto_tipo=3,1,0)) AS actividad
                        ,SUM(if(servicio_detalle.producto_tipo=2,1,0)) AS repuesto
                    
                        FROM servicio_detalle
                        LEFT OUTER JOIN servicio ON (servicio_detalle.id_servicio=servicio.id) 
                        WHERE servicio.id_tienda=" . $_SESSION['tienda_id'] . " AND servicio.id_estado<>20
                        and servicio_detalle.estado <2
  ");
}

function getResumenAverias()
{
    return sql_select("SELECT 
      count(*) AS total
      ,SUM(if(averia_detalle.producto_tipo=3,1,0)) AS actividad
      ,SUM(if(averia_detalle.producto_tipo=2,1,0)) AS repuesto
    
         FROM averia_detalle
         LEFT OUTER JOIN averia ON (averia_detalle.id_maestro=averia.id) 
         WHERE averia.id_tienda=" . $_SESSION['tienda_id'] . " AND averia.id_estado<>20
         and averia_detalle.estado <2
  
    ");
}

function getResumenEstados()
{
    return sql_select("SELECT 
                       t1.id_vendedor,
                       t3.usuario vendedor, 
                       t1.id_estado cod_estado, 
                       upper(t2.nombre) estado, COUNT(*) AS cantidad 
                        FROM ventas t1, ventas_estado t2, usuario t3
                        WHERE t1.id_estado = t2.id
                        AND t1.id_vendedor = t3.id
                        AND t1.id_estado IN(5, 7, 8, 9, 11, 17)
                        GROUP BY t1.id_vendedor,t3.usuario,t1.id_estado, t2.nombre
");
}

function returnTbResEstados()
{
    $html = "";
    $result = getResumenEstados();
    if ($result != false) {
        foreach ($result as $row) {
            $html .= "<tr>";
            $html .= "<td>" . $row["vendedor"] . "</td>";
            $html .= "<td>" . $row["estado"] . "</td>";
            $html .= "<td>" . $row["cantidad"] . "</td>";
            $html .= "</tr>";
        }
    } else {
        $html .= "<tr>";
        $html .= "<td colspan='3' class='text-center'>";
        $html .= "No hay registros disponibles.";
        $html .= "</td>";
        $html .= "</tr>";
    }
    return $html;
}

function getCarrosTaller()
{
    $tienda_id = $_SESSION['tienda_id'];
    $sql = "SELECT p.codigo_alterno vehiculo, p.nombre descripcion, p.marca, p.placa, s.kilometraje, s.fecha, DATEDIFF(CURDATE(),s.fecha) Dias, s.observaciones
            FROM servicio s
            LEFT OUTER JOIN producto p ON s.id_producto=p.id
            WHERE id_tienda=" . $tienda_id . " AND id_estado<20
            ORDER BY p.marca";
    return sql_select($sql);
}

function tblCarrosTaller()
{
    $html = "";
    $result = getCarrosTaller();
    if ($result != false) {
        foreach ($result as $row) {
            $html .= "<tr>";
            $html .= "<td>" . $row["vehiculo"] . "</td>";
            $html .= "<td>" . $row["descripcion"] . "</td>";
            $html .= "<td>" . $row["marca"] . "</td>";
            $html .= "<td>" . $row["placa"] . "</td>";
            $html .= "<td>" . $row["kilometraje"] . "</td>";
            $html .= "<td>" . $row["fecha"] . "</td>";
            $html .= "<td>" . $row["Dias"] . "</td>";
            $html .= "<td>" . strtoupper($row["observaciones"]) . "</td>";
            $html .= "</tr>";
        }
    } else {
        $html .= "<tr>";
        $html .= "<td colspan='6' class='text-center'>";
        $html .= "No hay registros disponibles.";
        $html .= "</td>";
        $html .= "</tr>";
    }
    return $html;
}

function getCarrosTallerPendientes()
{
    $tienda_id = $_SESSION['tienda_id'];
    $sql = "SELECT p.codigo_alterno vehiculo, p.nombre descripcion, p.marca, p.placa, s.kilometraje, s.fecha, DATEDIFF(CURDATE(),s.fecha) Dias,s.observaciones
            FROM servicio s
            LEFT OUTER JOIN producto p ON s.id_producto=p.id
            WHERE id_tienda=" . $tienda_id . " AND id_estado<20 AND id_estado<=2
            ORDER BY p.marca";
    return sql_select($sql);
}

function tblCarrosTallerPendientes()
{
    $html = "";
    $result = getCarrosTallerPendientes();
    if ($result != false) {
        foreach ($result as $row) {
            $html .= "<tr>";
            $html .= "<td>" . $row["vehiculo"] . "</td>";
            $html .= "<td>" . $row["descripcion"] . "</td>";
            $html .= "<td>" . $row["marca"] . "</td>";
            $html .= "<td>" . $row["placa"] . "</td>";
            $html .= "<td>" . $row["kilometraje"] . "</td>";
            $html .= "<td>" . $row["fecha"] . "</td>";
            $html .= "<td>" . $row["Dias"] . "</td>";
            $html .= "<td>" . strtoupper($row["observaciones"]) . "</td>";
            $html .= "</tr>";
        }
    } else {
        $html .= "<tr>";
        $html .= "<td colspan='6' class='text-center'>";
        $html .= "No hay registros disponibles.";
        $html .= "</td>";
        $html .= "</tr>";
    }
    return $html;
}

function getCarrosTallerAprobados()
{
    $tienda_id = $_SESSION['tienda_id'];
    $sql = "SELECT p.codigo_alterno vehiculo, p.nombre descripcion, p.marca, p.placa, s.kilometraje, s.fecha, DATEDIFF(CURDATE(),s.fecha) Dias,s.observaciones
            FROM servicio s
            LEFT OUTER JOIN producto p ON s.id_producto=p.id
            WHERE id_tienda=" . $tienda_id . " AND id_estado<20 AND id_estado=3
            ORDER BY p.marca";
    return sql_select($sql);
}

function tblCarrosTallerAprobados()
{
    $html = "";
    $result = getCarrosTallerAprobados();
    if ($result != false) {
        foreach ($result as $row) {
            $html .= "<tr>";
            $html .= "<td>" . $row["vehiculo"] . "</td>";
            $html .= "<td>" . $row["descripcion"] . "</td>";
            $html .= "<td>" . $row["marca"] . "</td>";
            $html .= "<td>" . $row["placa"] . "</td>";
            $html .= "<td>" . $row["kilometraje"] . "</td>";
            $html .= "<td>" . $row["fecha"] . "</td>";
            $html .= "<td>" . $row["Dias"] . "</td>";
            $html .= "<td>" . strtoupper($row["observaciones"]) . "</td>";
            $html .= "</tr>";
        }
    } else {
        $html .= "<tr>";
        $html .= "<td colspan='6' class='text-center'>";
        $html .= "No hay registros disponibles.";
        $html .= "</td>";
        $html .= "</tr>";
    }
    return $html;
}

function getCarrosTallerEnProceso()
{
    $tienda_id = $_SESSION['tienda_id'];
    $sql = "SELECT p.codigo_alterno vehiculo, p.nombre descripcion, p.marca, p.placa, s.kilometraje, s.fecha, DATEDIFF(CURDATE(),s.fecha) Dias, s.observaciones
            FROM servicio s
            LEFT OUTER JOIN producto p ON s.id_producto=p.id
            WHERE id_tienda=" . $tienda_id . " AND id_estado<20 AND id_estado=4
            ORDER BY p.marca";
    return sql_select($sql);
}

function tblCarrosTallerEnProceso()
{
    $html = "";
    $result = getCarrosTallerEnProceso();
    if ($result != false) {
        foreach ($result as $row) {
            $html .= "<tr>";
            $html .= "<td>" . $row["vehiculo"] . "</td>";
            $html .= "<td>" . $row["descripcion"] . "</td>";
            $html .= "<td>" . $row["marca"] . "</td>";
            $html .= "<td>" . $row["placa"] . "</td>";
            $html .= "<td>" . $row["kilometraje"] . "</td>";
            $html .= "<td>" . $row["fecha"] . "</td>";
            $html .= "<td>" . $row["Dias"] . "</td>";
            $html .= "<td>" . strtoupper($row["observaciones"]) . "</td>";
            $html .= "</tr>";
        }
    } else {
        $html .= "<tr>";
        $html .= "<td colspan='6' class='text-center'>";
        $html .= "No hay registros disponibles.";
        $html .= "</td>";
        $html .= "</tr>";
    }
    return $html;
}

function getCarrosTallerEnParo()
{
    $tienda_id = $_SESSION['tienda_id'];
    $sql = "SELECT p.codigo_alterno vehiculo, p.nombre descripcion, p.marca, p.placa, s.kilometraje, s.fecha, DATEDIFF(CURDATE(),s.fecha) Dias, s.observaciones
            FROM servicio s
            LEFT OUTER JOIN producto p ON s.id_producto=p.id
            WHERE id_tienda=" . $tienda_id . " AND id_estado<20 AND id_estado=7
            ORDER BY p.marca";
    return sql_select($sql);
}

function tblCarrosTallerEnParo()
{
    $html = "";
    $result = getCarrosTallerEnParo();
    if ($result != false) {
        foreach ($result as $row) {
            $html .= "<tr>";
            $html .= "<td>" . $row["vehiculo"] . "</td>";
            $html .= "<td>" . $row["descripcion"] . "</td>";
            $html .= "<td>" . $row["marca"] . "</td>";
            $html .= "<td>" . $row["placa"] . "</td>";
            $html .= "<td>" . $row["kilometraje"] . "</td>";
            $html .= "<td>" . $row["fecha"] . "</td>";
            $html .= "<td>" . $row["Dias"] . "</td>";
            $html .= "<td>" . strtoupper($row["observaciones"]) . "</td>";
            $html .= "</tr>";
        }
    } else {
        $html .= "<tr>";
        $html .= "<td colspan='6' class='text-center'>";
        $html .= "No hay registros disponibles.";
        $html .= "</td>";
        $html .= "</tr>";
    }
    return $html;
}

function getCarrosTallerExternos()
{
    $tienda_id = $_SESSION['tienda_id'];
    $sql = "SELECT p.codigo_alterno vehiculo, p.nombre descripcion, p.marca, p.placa, s.kilometraje, s.fecha, DATEDIFF(CURDATE(),s.fecha) Dias, s.observaciones
            FROM servicio s
            LEFT OUTER JOIN producto p ON s.id_producto=p.id
            WHERE id_tienda=" . $tienda_id . " AND id_estado<20 AND id_estado in(8,9)
            ORDER BY p.marca";
    return sql_select($sql);
}

function tblCarrosTallerExternos()
{
    $html = "";
    $result = getCarrosTallerExternos();
    if ($result != false) {
        foreach ($result as $row) {
            $html .= "<tr>";
            $html .= "<td>" . $row["vehiculo"] . "</td>";
            $html .= "<td>" . $row["descripcion"] . "</td>";
            $html .= "<td>" . $row["marca"] . "</td>";
            $html .= "<td>" . $row["placa"] . "</td>";
            $html .= "<td>" . $row["kilometraje"] . "</td>";
            $html .= "<td>" . $row["fecha"] . "</td>";
            $html .= "<td>" . $row["Dias"] . "</td>";
            $html .= "<td>" . strtoupper($row["observaciones"]) . "</td>";
            $html .= "</tr>";
        }
    } else {
        $html .= "<tr>";
        $html .= "<td colspan='6' class='text-center'>";
        $html .= "No hay registros disponibles.";
        $html .= "</td>";
        $html .= "</tr>";
    }
    return $html;
}

function getMarcasCarros()
{
    $sql = "SELECT marca, COUNT(*) cantidad FROM producto WHERE codigo_grupo=131 AND habilitado=1 
        AND codigo_hertz='VEH' AND marca IS NOT null
        GROUP BY marca
        ORDER BY marca";
    return sql_select($sql);
}

function mostrarMarcasCarros()
{
    $result = getMarcasCarros();
    $html = "";
    $badgesPorFila = 12;
    $html .= "<div class='row'><div class='col-12 col-sm-6 col-lg'>";
    $html .= "<div class='info-box mb-3 shadow-sm'>";
    $html .= "<span class='info-box-icon bg-secondary elevation-1'><i class='fas fa-car-side text-white'></i></span>";
    $html .= "<div class='info-box-content'>";
    $nfila = 1;
    if ($result != false) {
        $contadorBadges = 0;
        $totalMarcas = $result->num_rows;

        $html .= "<div class='d-flex justify-content-between align-items-center flex-wrap mb-2'>";
        $html .= "<span class='info-box-text mb-1 mb-sm-0'>Marcas de carros</span>";
        $html .= "<span class='badge badge-light border'>" . $totalMarcas . " marcas</span>";
        $html .= "</div>";

        $html .= "<div class='row no-gutters'>";
        foreach ($result as $row) {
            $cantidad = (int) $row["cantidad"];
            $marca = htmlspecialchars((string) $row["marca"], ENT_QUOTES, 'UTF-8');


            if ($contadorBadges > 0 && ($contadorBadges % $badgesPorFila) == 0) {
                $html .= "</div><div class='row no-gutters mt-1'>";
                $nfila++;
            }

            if ($nfila % 2 == 0) {
                $bgcolor = "badge-secondary";
            } else {
                $bgcolor = "badge-info";
            }

            $html .= "<div class='col-6 col-md-auto pr-2 pb-2'>"
                . "<span class='badge " . $bgcolor . " px-3 py-2'>"
                //. $marca . " (" . $cantidad . ")"
                . "<a href='#' class='nav-link' style='color:white;' onclick=\"abrir_resumen('Vehiculos','r7', '" . $marca . "')\">$marca</a>"
                . "</span>"
                . "</div>";

            $contadorBadges++;
        }
        $html .= "</div></div>";
    } else {
        $html .= "<span class='info-box-text mb-2'>Marcas de carros</span>";
        $html .= "<div class='row no-gutters'>"
            . "<div class='col-12 col-md-auto'>"
            . "<span class='badge badge-secondary px-2 py-2'>No hay registros disponibles.</span>"
            . "</div></div>";
    }

    $html .= "</div></div></div>";
    return $html;
}

function getDetalleCarro($marca)
{
    $marca = strtoupper($marca);
    $sql = "SELECT codigo_alterno, nombre, anio, upper(modelo) modelo, upper(color) cikir, cilindrada, placa, tipo_vehiculo, chasis, upper(combustible) combustible
            FROM producto WHERE codigo_grupo=131 AND habilitado=1 AND codigo_hertz='VEH' 
            AND upper(marca) = '$marca'
           ORDER BY marca";
    return sql_select($sql, [$marca]);
}

function getTblDetalleCarro($marca)
{
    $result = getDetalleCarro($marca);
    $html = "<div class='table-responsive' style='height:500px;overflow-y: auto;'>";
    $html .= "<table id='tbResumen' class='table table-sm table-striped'>";
    $html .= "<thead class='thead-dark'><tr>";
    $html .= "<th>Código</th>";
    $html .= "<th>Descripcion</th>";
    $html .= "<th>Año</th>";
    $html .= "<th>Modelo</th>";
    $html .= "<th>Color</th>";
    $html .= "<th>Cilindrada</th>";
    $html .= "<th>Placa</th>";
    $html .= "<th>Tipo Vehículo</th>";
    $html .= "<th>Chasis</th>";
    $html .= "<th>Combustible</th>";
    $html .= "</tr></thead>";
    $html .= "<tbody>";
    if ($result != false) {
        foreach ($result as $row) {
            $html .= "<tr>";
            $html .= "<td>" . htmlspecialchars($row["codigo_alterno"], ENT_QUOTES, 'UTF-8') . "</td>";
            $html .= "<td>" . htmlspecialchars($row["nombre"], ENT_QUOTES, 'UTF-8') . "</td>";
            $html .= "<td>" . htmlspecialchars($row["anio"], ENT_QUOTES, 'UTF-8') . "</td>";
            $html .= "<td>" . htmlspecialchars($row["modelo"], ENT_QUOTES, 'UTF-8') . "</td>";
            $html .= "<td>" . htmlspecialchars($row["cikir"], ENT_QUOTES, 'UTF-8') . "</td>";
            $html .= "<td>" . htmlspecialchars($row["cilindrada"], ENT_QUOTES, 'UTF-8') . "</td>";
            $html .= "<td>" . htmlspecialchars($row["placa"], ENT_QUOTES, 'UTF-8') . "</td>";
            $html .= "<td>" . htmlspecialchars($row["tipo_vehiculo"], ENT_QUOTES, 'UTF-8') . "</td>";
            $html .= "<td>" . htmlspecialchars($row["chasis"], ENT_QUOTES, 'UTF-8') . "</td>";
            $html .= "<td>" . htmlspecialchars($row["combustible"], ENT_QUOTES, 'UTF-8') . "</td>";
            $html .= "</tr>";
        }
    } else {
        $html .= "<tr><td colspan='10' class='text-center'>No hay registros disponibles.</td></tr>";
    }
    $html .= "</tbody></table>";
    $html .= "</div>";
    return $html;
}

?>