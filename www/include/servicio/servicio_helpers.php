<?php
require_once('include/framework.php');
require_once('include/correo.php');
require_once('include/helpers.php');


function getNoPuedeGenerarOCC($cid, $sqldetalle): bool
{
    // 1. Seguridad: Forzamos que $cid sea un entero para prevenir Inyección SQL
    $cid = (int) $cid;
    $estado = false;
    // 2. Rendimiento: Usamos SELECT 1 y LIMIT 1 en lugar de SELECT * 
    // para no traer columnas innecesarias y aligerar la consulta a la BD.
    $sql = "SELECT 1 FROM servicio_detalle WHERE ($sqldetalle) and id_servicio = {$cid} AND estado not in(10, 11) AND producto_tipo = 2 limit 1";

    $res = sql_select($sql);

    // 3. Retorno directo: Si $res contiene registros, devuelve true; si está vacío, false.
    if ($res && $res->num_rows > 0) {
        $estado = true;
    }
    return $estado;
}

function getDetalleServicio($cid)
{
    $cid = (int) $cid;
    $correotabladetalle = "";

    $res = sql_select("SELECT cantidad,producto_codigoalterno,producto_nombre 
    FROM servicio_detalle where id_servicio=$cid AND producto_tipo = 2 ");

    if ($res && $res->num_rows > 0) {
        foreach ($res as $index => $r) {
            // Alternar colores de filas para mejor lectura (efecto cebra)
            $bgColor = ($index % 2 == 0) ? "#f9f9f9" : "#ffffff";
            $correotabladetalle .= '
            <tr style="background-color: ' . $bgColor . ';">
                <td align="center">' . $r["cantidad"] . '</td>
                <td>' . $r["producto_codigoalterno"] . '</td>
                <td>' . $r["producto_nombre"] . '</td>                      
            </tr>
            ';
        }
    }
    return $correotabladetalle;
}

function enviarCorreoCompraRealizada($cid, $grupo_id)
{
    $cid = (int) $cid;
    $correotabladetalle = getDetalleServicio($cid);

    $res = sql_select("SELECT servicio.* 
        ,entidad.nombre AS cliente_nombre
        ,producto.nombre AS producto_nombre
        ,producto.codigo_alterno AS producto_alterno
        ,servicio_estado.nombre AS elestado
        ,servicio_tipo_mant.nombre AS eltipo
        ,servicio_tipo_revision.nombre AS eltiporevision
        ,tec1.nombre AS eltecnico1
        ,tec2.nombre AS eltecnico2
        ,tec3.nombre AS eltecnico3
        FROM servicio
        LEFT OUTER JOIN entidad ON (servicio.cliente_id=entidad.id)
        LEFT OUTER JOIN producto ON (servicio.id_producto =producto.id)
        LEFT OUTER JOIN servicio_estado ON (servicio.id_estado=servicio_estado.id)
        LEFT OUTER JOIN servicio_tipo_mant ON (servicio.id_tipo_mant=servicio_tipo_mant.id)
        LEFT OUTER JOIN servicio_tipo_revision ON (servicio.id_tipo_revision=servicio_tipo_revision.id)
        LEFT OUTER JOIN usuario tec1 ON (servicio.id_tecnico1=tec1.id)
        LEFT OUTER JOIN usuario tec2 ON (servicio.id_tecnico2=tec2.id)
        LEFT OUTER JOIN usuario tec3 ON (servicio.id_tecnico3=tec3.id)
        where servicio.id=$cid limit 1");

    if ($res && $row = $res->fetch_assoc()) {

        $subject = "Solicitud de Repuestos | compra realizada";

        $cuerpo_html = '<h4>.::Notificacion de compra Repuestos::.</h4>
                        <br>  
                        Se notifica que la compra ha sido realizada, se adjunta descripcion de la OCC.<br>
                        <br>
                        <b>Orden de servicio:</b>  No. ' . $row["numero"] . '<br>
                        <b>Fecha:</b> ' . formato_fecha_de_mysql($row["fecha"]) . '<br>
                        <b>Fecha de Ingreso Programada:</b> ' . formato_fecha_de_mysql($row["fecha_hora_ingreso"]) . '<br>
                        <b>Fecha de Salida Programada:</b> ' . formato_fecha_de_mysql($row["fecha_hora_promesa"]) . '<br>
                        <b>Mecanico:</b> ' . $row["eltecnico1"] . ' / ' . $row["eltecnico2"] . ' / ' . $row["eltecnico3"] . '<br>
                        <b>Vehiculo:</b> ' . $row["producto_alterno"] . " " . $row["producto_nombre"] . '<br>
                        <b>Descripcion:</b> ' . $row["eltipo"] . ' , KM ' . formato_numero($row["kilometraje"], 0) . " , " . $row["eltiporevision"] . " , " . $row["observaciones"] . '<br>
                        <br>
                        <br>
                        <table style="width: 100%; border-collapse: collapse; margin-top: 15px; font-size: 14px;">
                            <tr style="background-color: #007bff; color: #ffffff;">
                                <th style="padding: 10px; text-align: left; border: 1px solid #ddd;">Cantidad</th>
                                <th style="padding: 10px; text-align: left; border: 1px solid #ddd;">Codigo</th>
                                <th style="padding: 10px; text-align: left; border: 1px solid #ddd;">Descripcion del repuesto</th>                            
                            </tr>
                            ' . $correotabladetalle . '
                        </table>
                        <br>
                        <br>
                        ';
        $cuerpo_sinhtml = strip_tags($cuerpo_html);
        $correos_enviar = getListaCorreosGrupo($grupo_id);
        if (!empty($correos_enviar) || (string) $correos_enviar !== '')
            enviar_correo($correos_enviar, $subject, $cuerpo_html, $cuerpo_sinhtml);
    }
}
?>