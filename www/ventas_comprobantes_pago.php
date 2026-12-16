<?php
// ==============================================================================
// Programa: ventas_comprobantes_pago.php
// ------------------------------------------------------------------------------
// Administra los comprobantes de pago (banco/fecha/referencia/monto) de una
// venta: permite subir hasta MAX_COMPROBANTES archivos (imagen o PDF), los lee
// con IA cuando hay API key configurada (o los recibe digitados a mano), valida
// que no se repita un comprobante ya registrado, y los guarda en la tabla
// ventas_comprobantes_pago.
//
// Sigue el mismo patron que ventas_fotos_web.php: es un programa aparte que se
// carga por AJAX (.load()) dentro de la pestaña "Comprobantes de Pago" de
// ventas_mant_contrato.php, para no cargar de codigo esa pantalla principal.
// Es independiente del campo "foto" de la pestaña "Fotos de Comprobante de
// Pago" (esa sigue funcionando exactamente igual que antes).
// ==============================================================================

require_once('include/framework.php');
require_once('include/ia_comprobantes.php');


define('MAX_COMPROBANTES_POR_VENTA', 15);  // tope de comprobantes por venta (no se puede subir mas)

// Estado de venta "Vendido entregado" (tabla ventas_estado): una vez que la venta llega a este
// estado, ya no se pueden registrar nuevos comprobantes de pago (el proceso de pago/entrega ya
// se cerro). Ver venta_comprobante_bloqueada_por_estado().
define('ESTADO_VENTA_VENDIDO_ENTREGADO', 20);

// Devuelve un mensaje (no vacio) si la venta ya esta en un estado que no permite registrar mas
// comprobantes de pago, o cadena vacia si se puede seguir subiendo. Se usa tanto en la vista
// (para no mostrar el boton de subir) como en el servidor, al leer/guardar un comprobante (el
// boton oculto es solo ayuda visual, se puede saltar mandando la peticion directo).
function venta_comprobante_pago_bloqueada($cid)
{
    $id_estado = intval(get_dato_sql('ventas', 'id_estado', ' where id=' . intval($cid)));
    if ($id_estado === ESTADO_VENTA_VENDIDO_ENTREGADO) {
        return 'No se pueden registrar comprobantes de pago: la venta ya esta en estado "Vendido entregado".';
    }
    return '';
}

function updateArchivoExpediente($cid, $archivo)
{
    return sql_update("UPDATE ventas SET archivo_expediente = $cid WHERE id=$archivo");
}

// Modificar/borrar un comprobante ya registrado no se permite cuando la venta esta en estado
// "Vendido entregado" (20). Igual que arriba: el boton oculto es solo ayuda visual, el servidor
// tambien lo valida.
function venta_comprobante_pago_modificacion_bloqueada($cid)
{
    $id_estado = intval(get_dato_sql('ventas', 'id_estado', ' where id=' . intval($cid)));
    if ($id_estado === ESTADO_VENTA_VENDIDO_ENTREGADO) {
        return 'No se pueden modificar ni borrar comprobantes de pago: la venta ya esta en estado "Vendido entregado".';
    }
    return '';
}
$vehiculo = "";

if (!isset($_REQUEST['a'])) {
    $accion = 'v';
} else {
    $accion = $_REQUEST['a'];
}
//$cid = 0;
//$id_estado = 0;
//$id_producto = 0;

$pantalla = $_REQUEST['pantalla'] ?? '';


if (isset($_REQUEST['cid'])) {
    $cid = intval($_REQUEST['cid']);
}
if (isset($_REQUEST['id_estado'])) {
    $id_estado = intval($_REQUEST['id_estado']);
} else {
    //$id_estado = 0;
    $id_estado = intval(get_dato_sql('ventas', 'id_estado', ' where id=' . intval($cid))) ?? 0;
}
if (isset($_REQUEST['id_producto'])) {
    $id_producto = intval($_REQUEST['id_producto']);
    $producto = getProducto($id_producto);

    if ($producto) {
        //echo "<p class='text-secondary'> Suba aqui los comprobantes de venta: " . $producto['codigo_alterno'] . ' - ' . $producto['nombre'] . '</p>';
        $vehiculo = $producto['codigo_alterno'];
    }
}

$id_estado_db = intval(get_dato_sql("ventas", "id_estado", " where id=" . $cid));

//file_put_contents("estadodb.txt", 'estado DB: ' . $id_estado_db);
// Arma el HTML del contador + tabla de comprobantes registrados. Se usa tanto en la
// vista completa como en la accion "tabla" (refresco parcial, sin recargar el widget
// de subida ni el modal, para no perder una cola de archivos que se este subiendo).
function html_tabla_comprobantes($cid)
{
    $comprobantes = listar_comprobantes_pago_venta($cid);
    $total = count($comprobantes);

    $monto_total = 0;
    foreach ($comprobantes as $c) {
        $monto_total += (float) $c['monto'];
    }

    // Precio de venta (tabla ventas) vs. lo ya recibido en comprobantes de pago, para que se
    // vea de un vistazo cuanto falta por cobrar de esta venta.
    $precio_venta = (float) get_dato_sql('ventas', 'precio_venta', ' where id=' . $cid);
    $saldo_pendiente = $precio_venta - $monto_total;
    $saldo_clase = ($saldo_pendiente > 0) ? 'text-danger' : 'text-success';
    $puede_modificar = tiene_permiso(168) && venta_comprobante_pago_modificacion_bloqueada($cid) === '';

    $badge_clase = ($total >= MAX_COMPROBANTES_POR_VENTA) ? 'badge-secondary' : 'badge-info';
    $html = '<div class="d-flex justify-content-between align-items-center mb-2">'
        . '<h6 class="mb-0"><i class="fa fa-list-ul text-muted mr-2"></i>Comprobantes Registrados</h6>'
        . '<span class="badge ' . $badge_clase . ' badge-pill" style="font-size:.85rem;">' . $total . ' / ' . MAX_COMPROBANTES_POR_VENTA . '</span>'
        . '</div>';

    $html .= '<div class="row text-center mb-3">'
        . '<div class="col-4"><div class="border rounded py-2 bg-white">'
        . '<div class="text-muted small">Precio de Venta</div>'
        . '<div class="font-weight-bold">L ' . number_format($precio_venta, 2) . '</div>'
        . '</div></div>'
        . '<div class="col-4"><div class="border rounded py-2 bg-white">'
        . '<div class="text-muted small">Total Comprobantes</div>'
        . '<div class="font-weight-bold">L ' . number_format($monto_total, 2) . '</div>'
        . '</div></div>'
        . '<div class="col-4"><div class="border rounded py-2 bg-white">'
        . '<div class="text-muted small">Saldo Pendiente</div>'
        . '<div class="font-weight-bold ' . $saldo_clase . '">L ' . number_format($saldo_pendiente, 2) . '</div>'
        . '</div></div>'
        . '</div>';

    if ($total > 0) {
        $html .= '<div class="table-responsive"><table class="table table-sm table-hover table-bordered align-middle mb-0 bg-white">
                    <thead class="thead-dark"><tr>
                        <th class="text-center">Comprobante</th>
                        <th class="text-center">Recibo</th>
                        <th>Banco</th>
                        <th>Fecha</th>
                        <th>Referencia</th>
                        <th class="text-right">Monto</th>
                        <th>Creado por</th>
                        <th>Fecha Registro</th>
                        <th>Dias</th>
                        <th class="text-center">Acciones</th>
                    </tr></thead><tbody>';
        foreach ($comprobantes as $c) {
            // Columna "Recibo": si ya tiene archivo, un boton para verlo + (solo con permiso de
            // Borrar, 168) otro para reemplazarlo -reemplazar es tan sensible como borrar, asi
            // que se exige el mismo permiso-. Si todavia no tiene, un boton para subirlo (esa
            // primera subida no requiere permiso especial, es parte del registro normal).
            if (!empty($c['archivo_recibo'])) {
                $recibo_html = '<a href="uploa_d_ventas/' . rawurlencode($c['archivo_recibo']) . '" target="_blank" class="btn btn-sm btn-outline-success" title="Ver recibo"><i class="fa fa-eye"></i> Ver</a> ';
                if ($puede_modificar) {
                    $recibo_html .= '<a href="#" onclick="recibo_elegir_archivo(' . (int) $c['id'] . '); return false;" class="btn btn-sm btn-outline-secondary" title="Reemplazar recibo"><i class="fa fa-sync-alt"></i></a>';
                }
            } elseif (venta_comprobante_pago_modificacion_bloqueada($cid) === '') {
                $recibo_html = '<a href="#" onclick="recibo_elegir_archivo(' . (int) $c['id'] . '); return false;" class="btn btn-sm btn-outline-secondary"><i class="fa fa-upload"></i> Subir</a>';
            } else {
                $recibo_html = '<span class="text-muted">-</span>';
            }

            // Columna "Comprobante de Pago": mismo estilo de boton que "Recibo" (siempre tiene
            // archivo, es obligatorio desde que se registra, asi que solo se muestra "Ver").
            $comprobante_html = '<a href="uploa_d_ventas/' . rawurlencode($c['archivo']) . '" target="_blank" class="btn btn-sm btn-outline-success" title="Ver comprobante"><i class="fa fa-eye"></i> Ver</a>';

            $html .= '<tr>'
                . '<td class="text-center">' . $comprobante_html . '</td>'
                . '<td class="text-center">' . $recibo_html . '</td>'
                . '<td>' . htmlspecialchars($c['banco']) . '</td>'
                . '<td>' . formato_fecha_de_mysql($c['fecha_comprobante']) . '</td>'
                . '<td><span class="text-monospace">' . htmlspecialchars($c['referencia']) . '</span></td>'
                . '<td class="text-right font-weight-bold">L ' . number_format((float) $c['monto'], 2) . '</td>'
                . '<td>' . htmlspecialchars($c['usuario_nombre'] ?? '') . '</td>'
                . '<td>' . formato_fecha_de_mysql($c['fecha_registro'] ?? '') . '</td>'
                . '<td class="text-center">' . htmlspecialchars($c['dias'] ?? '') . '</td>'
                // Mismo permiso (168) que se usa para "Borrar" en la pestaña "Fotos de Comprobante de Pago".
                // Editar banco/fecha/referencia/monto despues de guardado: mismo permiso (168) que Borrar.
                . '<td class="text-center text-nowrap">' . ($puede_modificar
                ? '<a href="#" class="btn btn-sm btn-outline-primary mr-1" title="Editar"'
                . ' data-id="' . (int) $c['id'] . '"'
                . ' data-banco="' . htmlspecialchars($c['banco'], ENT_QUOTES) . '"'
                . ' data-fecha="' . htmlspecialchars(formato_fecha_de_mysql($c['fecha_comprobante']), ENT_QUOTES) . '"'
                . ' data-referencia="' . htmlspecialchars($c['referencia'], ENT_QUOTES) . '"'
                . ' data-monto="' . htmlspecialchars(number_format((float) $c['monto'], 2, '.', ''), ENT_QUOTES) . '"'
                . ' onclick="comprobante_editar(this); return false;"><i class="fa fa-edit"></i></a>'
                . '<a href="#" class="btn btn-sm btn-outline-danger" onclick="comprobante_borrar(' . (int) $c['id'] . '); return false;" title="Borrar"><i class="fa fa-trash-alt"></i></a>'
                : '') . '</td>'
                . '</tr>';
        }
        $html .= '</tbody><tfoot><tr class="font-weight-bold bg-light">'
            . '<td colspan="5" class="text-right">Total</td>'
            . '<td class="text-right">L ' . number_format($monto_total, 2) . '</td>'
            . '<td colspan="2"></td>'
            . '</tr></tfoot></table></div>';
    } else {
        $html .= '<div class="text-center text-muted border rounded py-4 bg-white">'
            . '<i class="fa fa-folder-open fa-2x mb-2 d-block"></i>'
            . 'Todavia no hay comprobantes de pago registrados para esta venta.'
            . '</div>';
    }

    return $html;
}


// ---- Refresco parcial: solo el contador + tabla (no toca el widget de subida ni el modal). ----
if ($accion == 'tabla') {
    if ($cid <= 0) {
        exit;
    }
    echo html_tabla_comprobantes($cid);
    exit;
}


// ---- Cupos disponibles para subir mas comprobantes (MAX_COMPROBANTES_POR_VENTA - los ya
// registrados). Se consulta despues de cada guardado para actualizar el limite del boton
// "Subir Comprobante" (widget de jQuery File Upload) sin tener que recargar toda la pestaña. ----
if ($accion == 'cupos') {
    header('Content-Type: application/json; charset=utf-8');
    if ($cid <= 0) {
        echo json_encode(['cupos_disponibles' => 0]);
        exit;
    }
    $disponibles = max(0, MAX_COMPROBANTES_POR_VENTA - count(listar_comprobantes_pago_venta($cid)));
    echo json_encode(['cupos_disponibles' => $disponibles]);
    exit;
}


// ---- Lee el comprobante con IA y avisa si ya fue registrado antes. No guarda nada todavia. ----
if ($accion == 'extraer_comprobante') {
    header('Content-Type: application/json; charset=utf-8');

    $archivo = isset($_REQUEST['archivo']) ? sanear_string($_REQUEST['archivo']) : '';

    $salida = [
        'pcode' => 0,
        'ia_disponible' => ia_comprobantes_disponible(),
        'banco' => '',
        'fecha' => '',   // en el formato de fecha de la sesion (dd/mm/yyyy), listo para el formulario
        'referencia' => '',
        'monto' => '',
        'ia_raw' => '',
        'ia_error' => '',
        'duplicado' => false,
        'pmsg' => '',
    ];

    $motivo_bloqueo = venta_comprobante_pago_bloqueada($cid);
    if ($motivo_bloqueo != '') {
        $salida['pmsg'] = $motivo_bloqueo;
        echo json_encode($salida);
        exit;
    }

    if ($archivo == '') {
        $salida['pmsg'] = 'No se recibio el nombre del archivo';
        echo json_encode($salida);
        exit;
    }

    // Si todavia no hay API key configurada, se avisa al frontend para que muestre
    // directamente el formulario en blanco y el usuario llene los datos a mano.
    if (!ia_comprobantes_disponible()) {
        $salida['pcode'] = 1;
        $salida['pmsg'] = 'Lectura automatica no disponible todavia. Complete los datos manualmente.';
        echo json_encode($salida);
        exit;
    }

    $ruta_archivo = __DIR__ . '/uploa_d_ventas/' . basename($archivo);

    if (!file_exists($ruta_archivo)) {
        $salida['pmsg'] = 'El archivo no se encontro en el servidor';
        echo json_encode($salida);
        exit;
    }

    $ia = extraer_datos_comprobante_ia($ruta_archivo);
    //file_put_contents("IA.txt", 'Datos de test: ' . $ia['banco'] . ', ' . $ia['referencia'] . ', ' . $ia['monto'] . ', ' . $ia['success']);

    // Aunque la IA falle o lea datos incompletos, se responde pcode=1 (no es un error del
    // sistema) para que el usuario pueda completar/corregir los campos manualmente.
    $salida['pcode'] = 1;
    $salida['banco'] = $ia['banco'] ?? '';
    $salida['fecha'] = $ia['fecha'] ? ia_fecha_iso_a_formato_sesion($ia['fecha']) : '';
    $salida['referencia'] = $ia['referencia'] ?? '';
    $salida['monto'] = $ia['monto'] ?? '';
    $salida['ia_raw'] = $ia['raw'] ?? '';
    $salida['ia_error'] = $ia['error'] ?? '';

    // Solo se puede validar el duplicado cuando la IA logro leer los 4 datos completos.
    if ($ia['success'] && $ia['banco'] && $ia['fecha'] && $ia['referencia'] && $ia['monto']) {
        $dup = buscar_comprobante_pago_duplicado($ia['banco'], $ia['fecha'], $ia['referencia'], $ia['monto']);
        if ($dup) {
            //Mostrar codigo de carro ya registrado a solicitud de Victor Peña
            $carro = $dup['id_producto'];
            $message = '';
            if ($carro) {
                $message = ' vehiculo ' . $carro . ', ';
            }
            $salida['duplicado'] = true;
            $salida['pmsg'] = 'Este comprobante ya fue registrado antes en la Venta #' . $dup['id_venta'] . $message
                . ' el ' . $dup['fecha_registro'] . '. Verifique antes de guardarlo de nuevo.';
        }
    }

    echo json_encode($salida);
    exit;
}


// ---- Guarda en ventas_comprobantes_pago los datos ya confirmados/corregidos por el usuario. ----
if ($accion == 'guardar_comprobante') {
    $stud_arr[0]["pcode"] = 0;
    $stud_arr[0]["pmsg"] = "ERROR";

    //$cid = intval($_REQUEST['id_venta'] ?? 0);
    $pantalla = $_REQUEST['pantalla'] ?? '';
    $cid = intval($_REQUEST['cid'] ?? 0);
    $id_producto = intval($_REQUEST['id_producto'] ?? 0);
    $archivo = sanear_string($_REQUEST['archivo'] ?? '');
    $banco = trim($_REQUEST['banco'] ?? '');
    $fecha_form = trim($_REQUEST['fecha'] ?? '');       // formato de la sesion (dd/mm/yyyy)
    $referencia = trim($_REQUEST['referencia'] ?? '');
    $monto = trim($_REQUEST['monto'] ?? '');
    //$origen = ($_REQUEST['origen'] ?? '') === 'ia' ? 'ia' : 'manual';
    $origen = $pantalla ?? '';
    $ia_raw = $_REQUEST['ia_raw'] ?? '';
    file_put_contents("pantalla.txt", 'Pantalla guardar comprobante: ' . $pantalla);

    //file_put_contents("idproducto.txt", 'Idprod: ' . $id_producto);

    // El boton de subir esta oculto en pantalla cuando la venta ya no admite comprobantes, pero
    // eso es solo ayuda visual -se puede saltar mandando la peticion directo-, asi que se vuelve
    // a validar aqui.
    $motivo_bloqueo = venta_comprobante_pago_bloqueada($cid);
    if ($motivo_bloqueo != '') {
        $stud_arr[0]["pmsg"] = $motivo_bloqueo;
        salida_json($stud_arr);
        exit;
    }

    $verror = "";
    $verror .= validar("Venta", (string) $cid, "int", true);
    $verror .= validar("Archivo", $archivo, "text", true);
    $verror .= validar("Banco", $banco, "text", true);
    $verror .= validar("Fecha del comprobante", $fecha_form, "date", true);
    $verror .= validar("Referencia", $referencia, "text", true);
    $verror .= validar("Monto", $monto, "double", true);

    if ($verror != "") {
        $stud_arr[0]["pmsg"] = $verror;
        salida_json($stud_arr);
        exit;
    }

    // Tope de comprobantes por venta.
    if (count(listar_comprobantes_pago_venta($cid)) >= MAX_COMPROBANTES_POR_VENTA) {
        $stud_arr[0]["pmsg"] = "Ya se registraron " . MAX_COMPROBANTES_POR_VENTA . " comprobantes para esta venta (el maximo permitido).";
        salida_json($stud_arr);
        exit;
    }

    $fecha_mysql = formato_fecha_a_mysql($fecha_form);

    // Verificacion anti-manipulacion: el "readonly" del modal solo es una ayuda visual, se puede
    // saltar con las herramientas de desarrollador del navegador. Antes de guardar se vuelve a
    // leer el archivo real con la IA y se compara contra lo que se esta enviando; si algun dato
    // que la IA SI puede leer no coincide, se rechaza el guardado.
    $ruta_verificacion = __DIR__ . '/uploa_d_ventas/' . basename($archivo);
    $verificacion = verificar_comprobante_no_modificado($ruta_verificacion, $banco, $fecha_mysql, $referencia, $monto);
    if (!$verificacion['ok']) {
        $stud_arr[0]["pmsg"] = $verificacion['motivo'] . ' No se pueden modificar los datos que la IA extrajo del comprobante.';
        salida_json($stud_arr);
        exit;
    }

    // Validacion de duplicado en el servidor (no depender solo de lo que ya se aviso en pantalla,
    // por si el usuario cambio algun dato despues de la lectura de la IA).
    $dup = buscar_comprobante_pago_duplicado($banco, $fecha_mysql, $referencia, $monto);
    if ($dup) {
        $stud_arr[0]["pmsg"] = "Este comprobante ya fue registrado antes (Venta #" . $dup['id_venta']
            . " el " . $dup['fecha_registro'] . "). No se puede subir el mismo comprobante 2 veces.";
        $stud_arr[0]["pduplicado"] = true;
        salida_json($stud_arr);
        exit;
    }

    $id_usuario = intval($_SESSION['usuario_id']);
    $nuevo_id = guardar_comprobante_pago($cid, $archivo, $banco, $fecha_mysql, $referencia, $monto, $origen, $ia_raw, $id_usuario, $id_producto);

    if ($nuevo_id) {
        // Registro en el historial de la venta (misma tabla/estructura que registrar_historial_ventas()
        // en ventas_mant_contrato.php; se hace inline aqui para no depender de ese archivo).
        $id_estado_hist = intval(get_dato_sql("ventas", "id_estado", " where id=$cid"));
        sql_insert("INSERT INTO ventas_historial_estado (id_maestro, id_usuario, id_estado, nombre, fecha, observaciones)
                    VALUES (
                        $cid,
                        $id_usuario,
                        $id_estado_hist,
                        " . GetSQLValue('Registro de datos de comprobante de pago', 'text') . ",
                        NOW(),
                        " . GetSQLValue("Banco: $banco | Fecha: $fecha_form | Referencia: $referencia | Monto: $monto", 'text') . "
                    )");

        $stud_arr[0]["pcode"] = 1;
        $stud_arr[0]["pmsg"] = "Comprobante registrado correctamente";
    } else {
        $stud_arr[0]["pmsg"] = "No se pudo guardar el comprobante";
    }

    salida_json($stud_arr);
    exit;
}


// ---- Da de baja logica un comprobante ya registrado (libera un cupo de los 5). ----
if ($accion == 'borrar_comprobante') {
    $stud_arr[0]["pcode"] = 0;
    $stud_arr[0]["pmsg"] = "ERROR";

    // Mismo permiso (168) que se usa para "Borrar" en la pestaña "Fotos de Comprobante de Pago".
    if (!tiene_permiso(168)) {
        $stud_arr[0]["pmsg"] = "No tiene privilegios para Borrar";
        salida_json($stud_arr);
        exit;
    }
    $bloqueo = venta_comprobante_pago_modificacion_bloqueada($cid);
    if ($bloqueo !== '') {
        $stud_arr[0]["pmsg"] = $bloqueo;
        salida_json($stud_arr);
        exit;
    }

    $id_comprobante = intval($_REQUEST['id_comprobante'] ?? 0);

    if ($id_comprobante > 0 && $cid > 0) {
        $ok = sql_update("UPDATE ventas_comprobantes_pago SET activo=0 WHERE id=$id_comprobante AND id_venta=$cid LIMIT 1");
        if ($ok) {
            $stud_arr[0]["pcode"] = 1;
            $stud_arr[0]["pmsg"] = "Comprobante eliminado";
        }
    }

    salida_json($stud_arr);
    exit;
}


// ---- Modifica banco/fecha/referencia/monto de un comprobante ya registrado. ----
// Exige el mismo permiso (168) que Borrar. No re-verifica contra la IA (el fin es justamente
// corregir datos), pero si impide que quede igual a otro comprobante activo.
if ($accion == 'editar_comprobante') {
    $stud_arr[0]["pcode"] = 0;
    $stud_arr[0]["pmsg"] = "ERROR";

    if (!tiene_permiso(168)) {
        $stud_arr[0]["pmsg"] = "No tiene privilegios para Modificar";
        salida_json($stud_arr);
        exit;
    }
    $bloqueo = venta_comprobante_pago_modificacion_bloqueada($cid);
    if ($bloqueo !== '') {
        $stud_arr[0]["pmsg"] = $bloqueo;
        salida_json($stud_arr);
        exit;
    }

    $id_comprobante = intval($_REQUEST['id_comprobante'] ?? 0);
    $banco = trim($_REQUEST['banco'] ?? '');
    $fecha_form = trim($_REQUEST['fecha'] ?? '');
    $referencia = trim($_REQUEST['referencia'] ?? '');
    $monto = trim($_REQUEST['monto'] ?? '');

    $verror = "";
    // (string): ctype_digit() con un int entre -128 y 255 lo toma como codigo ASCII y falla (ver
    // validar() en framework.php); asi no depende de que el servidor tenga esa version.
    // $id_comprobante no se valida con validar(): es el id autogenerado de un registro que ya
    // existe (intval lo deja entero) y mas abajo se comprueba que exista en la tabla.
    $verror .= validar("Venta", (string) $cid, "int", true);
    $verror .= validar("Banco", $banco, "text", true);
    $verror .= validar("Fecha del comprobante", $fecha_form, "date", true);
    $verror .= validar("Referencia", $referencia, "text", true);
    $verror .= validar("Monto", $monto, "double", true);

    if ($verror != "") {
        $stud_arr[0]["pmsg"] = $verror;
        salida_json($stud_arr);
        exit;
    }

    $motivo_bloqueo = venta_comprobante_pago_bloqueada($cid);
    if ($motivo_bloqueo != '') {
        $stud_arr[0]["pmsg"] = $motivo_bloqueo;
        salida_json($stud_arr);
        exit;
    }

    $fecha_mysql = formato_fecha_a_mysql($fecha_form);

    $dup = buscar_comprobante_pago_duplicado($banco, $fecha_mysql, $referencia, $monto);
    if ($dup && intval($dup['id']) !== $id_comprobante) {
        $stud_arr[0]["pmsg"] = "Ya existe otro comprobante con esos mismos datos (Venta #" . $dup['id_venta']
            . " el " . $dup['fecha_registro'] . ").";
        salida_json($stud_arr);
        exit;
    }

    $ant = sql_select("SELECT banco, fecha_comprobante, referencia, monto FROM ventas_comprobantes_pago WHERE id=$id_comprobante AND id_venta=$cid AND activo=1 LIMIT 1");
    if ($ant === false || $ant->num_rows == 0) {
        $stud_arr[0]["pmsg"] = "No se encontro el comprobante";
        salida_json($stud_arr);
        exit;
    }
    $a = $ant->fetch_assoc();

    $ok = sql_update("UPDATE ventas_comprobantes_pago SET
                        banco=" . GetSQLValue($banco, 'text') . ",
                        fecha_comprobante=" . GetSQLValue($fecha_mysql, 'date') . ",
                        referencia=" . GetSQLValue($referencia, 'text') . ",
                        monto=" . GetSQLValue(round(floatval($monto), 2), 'double') . "
                      WHERE id=$id_comprobante AND id_venta=$cid LIMIT 1");

    if ($ok) {
        $id_usuario = intval($_SESSION['usuario_id']);
        $id_estado_hist = intval(get_dato_sql("ventas", "id_estado", " where id=$cid"));
        // Solo se registran los campos que realmente cambiaron (valor anterior -> valor nuevo).
        $cambios = [];
        if (strtolower(trim($a['banco'])) !== strtolower($banco)) {
            $cambios[] = "Banco: " . $a['banco'] . " -> " . $banco;
        }
        if ($a['fecha_comprobante'] !== $fecha_mysql) {
            $cambios[] = "Fecha: " . formato_fecha_de_mysql($a['fecha_comprobante']) . " -> " . $fecha_form;
        }
        if (trim($a['referencia']) !== $referencia) {
            $cambios[] = "Referencia: " . $a['referencia'] . " -> " . $referencia;
        }
        if (round((float) $a['monto'], 2) !== round((float) $monto, 2)) {
            $cambios[] = "Monto: " . number_format((float) $a['monto'], 2, '.', '') . " -> " . number_format((float) $monto, 2, '.', '');
        }
        $obs = implode(" | ", $cambios);
        if ($obs !== '') {
            sql_insert("INSERT INTO ventas_historial_estado (id_maestro, id_usuario, id_estado, nombre, fecha, observaciones)
                        VALUES ($cid, $id_usuario, $id_estado_hist,
                            " . GetSQLValue('Modificacion de datos de comprobante de pago', 'text') . ",
                            NOW(),
                            " . GetSQLValue($obs, 'text') . ")");
        }

        $stud_arr[0]["pcode"] = 1;
        $stud_arr[0]["pmsg"] = "Comprobante modificado";
    } else {
        $stud_arr[0]["pmsg"] = "No se pudo modificar el comprobante";
    }

    salida_json($stud_arr);
    exit;
}


// ---- Guarda (o reemplaza) el archivo de "recibo" de un comprobante ya registrado. ----
// A diferencia del comprobante, el recibo no hace falta tenerlo desde el inicio: se puede
// subir en el momento o mas adelante, desde la fila correspondiente en la tabla.
if ($accion == 'guardar_recibo') {
    $stud_arr[0]["pcode"] = 0;
    $stud_arr[0]["pmsg"] = "ERROR";

    $bloqueo = venta_comprobante_pago_modificacion_bloqueada($cid);
    if ($bloqueo !== '') {
        $stud_arr[0]["pmsg"] = 'No se pueden subir ni reemplazar recibos: la venta ya esta en estado "Vendido entregado".';
        salida_json($stud_arr);
        exit;
    }

    $id_comprobante = intval($_REQUEST['id_comprobante'] ?? 0);
    $archivo = sanear_string($_REQUEST['archivo'] ?? '');

    $verror = "";
    // (string): ver nota en editar_comprobante (ctype_digit con int pequeño).
    $verror .= validar("Venta", (string) $cid, "int", true);
    $verror .= validar("Archivo", $archivo, "text", true);

    if ($verror != "") {
        $stud_arr[0]["pmsg"] = $verror;
        salida_json($stud_arr);
        exit;
    }

    // El id del comprobante es autogenerado, no se valida como dato de entrada; solo debe apuntar
    // a un comprobante existente de esta venta (sin esto, id 0 dejaria "guardar" un recibo en nada).
    if ($id_comprobante <= 0 || get_dato_sql('ventas_comprobantes_pago', 'id', ' where id=' . $id_comprobante . ' and id_venta=' . $cid . ' and activo=1') == '') {
        $stud_arr[0]["pmsg"] = "No se encontro el comprobante";
        salida_json($stud_arr);
        exit;
    }

    // El recibo solo puede ser PDF. El "accept" del input y el acceptFileTypes del widget son
    // solo ayuda visual -se pueden saltar renombrando la extension o mandando la peticion
    // directo-, asi que se vuelve a validar aqui: la extension debe ser .pdf Y el archivo debe
    // empezar realmente con la firma "%PDF" (no basta con que se llame ".pdf").
    $ruta_recibo = __DIR__ . '/uploa_d_ventas/' . basename($archivo);
    $es_pdf = (strtolower(pathinfo($archivo, PATHINFO_EXTENSION)) === 'pdf')
        && file_exists($ruta_recibo)
        && (substr(file_get_contents($ruta_recibo, false, null, 0, 4), 0, 4) === '%PDF');

    if (!$es_pdf) {
        $stud_arr[0]["pmsg"] = "El recibo debe ser un archivo PDF.";
        salida_json($stud_arr);
        exit;
    }

    // El recibo debe corresponder al mismo pago que el comprobante ya registrado: se lee el
    // recibo con IA y se compara fecha/monto contra lo guardado en ventas_comprobantes_pago. La
    // referencia se le pasa a la IA como contexto para que revise si el recibo la menciona en
    // algun lado (campo "Documento", descripcion, etc.); si el recibo no menciona ninguna
    // referencia (lo mas comun) no bloquea nada. Si el comprobante no tiene fecha/monto
    // guardados, o la IA no esta disponible/no logra leer el recibo, esos datos simplemente no
    // se pueden verificar y se dejan pasar (ver verificar_recibo_coincide_comprobante).
    $comp_actual = sql_select("SELECT fecha_comprobante, referencia, monto FROM ventas_comprobantes_pago WHERE id=$id_comprobante AND id_venta=$cid LIMIT 1");
    if ($comp_actual !== false && $comp_actual->num_rows > 0) {
        $comp_row = $comp_actual->fetch_assoc();
        $verif_recibo = verificar_recibo_coincide_comprobante($ruta_recibo, $comp_row['fecha_comprobante'], $comp_row['monto'], $comp_row['referencia']);
        if (!$verif_recibo['ok']) {
            $stud_arr[0]["pmsg"] = $verif_recibo['motivo'] . ' Verifique que sea el recibo correcto para este comprobante.';
            salida_json($stud_arr);
            exit;
        }
    }

    // Si ya tenia un recibo cargado, esto es un reemplazo -tan sensible como Borrar-, asi que
    // exige el mismo permiso (168). La primera subida (sin recibo previo) no lo requiere.
    $recibo_actual = get_dato_sql('ventas_comprobantes_pago', 'archivo_recibo', ' where id=' . $id_comprobante . ' and id_venta=' . $cid);
    if ($recibo_actual != '' && !tiene_permiso(168)) {
        $stud_arr[0]["pmsg"] = "No tiene privilegios para reemplazar el recibo";
        salida_json($stud_arr);
        exit;
    }

    if (guardar_archivo_recibo($id_comprobante, $cid, $archivo)) {
        $stud_arr[0]["pcode"] = 1;
        $stud_arr[0]["pmsg"] = "Recibo guardado";
    } else {
        $stud_arr[0]["pmsg"] = "No se pudo guardar el recibo";
    }

    salida_json($stud_arr);
    exit;
}


// ---- Vista (fragmento HTML que se inserta dentro de la pestaña "Comprobantes de Pago") ----

if ($cid <= 0) {
    echo '<div class="alert alert-warning">Debe guardar la venta antes de administrar los comprobantes de pago.</div>';
    exit;
}

$total_comprobantes = count(listar_comprobantes_pago_venta($cid));
$cupos_disponibles = max(0, MAX_COMPROBANTES_POR_VENTA - $total_comprobantes);
$motivo_bloqueo_comprobante = venta_comprobante_pago_bloqueada($cid);

//$id_estado = get_dato_sql('ventas', 'id_estado', ' where id=' . $cid);

// Recibo de pago (televentas): campo propio de "ventas" (no de ventas_comprobantes_pago), movido
// aqui desde la pestaña "Fotos de Comprobante de Pago" para que quede a la par de "Subir
// Comprobante". Reutiliza el mismo campo_upload() y las funciones JS globales de la pagina
// principal (insp_guardar_foto, ventas_dfoto, mostrar_foto) -no se duplica logica-.
$foto_televentas = get_dato_sql('ventas', 'foto_televentas', ' where id=' . $cid);

/// Se habilita en estado vendido entregado
$archivo_expediente = get_dato_sql('ventas', 'archivo_expediente', ' where id=' . $cid);
//file_put_contents('entregado.txt', "$id_estado : $cid -> archivo_expediente = " . $archivo_expediente);

$tipo_ventas_reparacion = get_dato_sql('ventas', 'tipo_ventas_reparacion', ' where id=' . $cid);

// Comprobante original ("foto"): tambien se movio aqui, pero solo como referencia de solo
// lectura -sin widget de subida-. Las subidas nuevas van por "Subir Comprobante" (arriba),
// que guarda cada archivo en ventas_comprobantes_pago con sus propios datos.
$foto = get_dato_sql('ventas', 'foto', ' where id=' . $cid);
?>


<div class="row mb-3">
    <div class="col-md" id="archivocomprobante">
        <label class="font-weight-bold d-block">Comprobante de Pago</label>
        <?php if ($motivo_bloqueo_comprobante != '') { ?>
            <div class="alert alert-secondary">
                <?php echo htmlspecialchars($motivo_bloqueo_comprobante); ?>
            </div>
        <?php } elseif ($cupos_disponibles > 0 && $id_estado == 11) { ?>
            <div id="colbtn_comprobante">
                <span class="btn btn-secondary fileinput-button">
                    <i class="fa fa-cloud-upload-alt"></i>
                    <span>Subir Comprobante</span>
                    <input id="fileupload_comprobante" type="file" name="files[]" multiple>
                </span>
            </div>
            <div id="progress_comprobante" class="progress mt-2">
                <div class="progress-bar progress-bar-success"></div>
            </div>
            <div id="files_comprobante"></div>
        <?php } else { ?>
            <div class="alert alert-secondary">Ya se registraron los
                <?php echo MAX_COMPROBANTES_POR_VENTA; ?> comprobantes permitidos para esta venta.
            </div>
        <?php } ?>
    </div>

    <div class="col-md">
        <label class="font-weight-bold d-block">Recibo de Pago (Televentas)</label>
        <?php if ($foto_televentas == '' && $tipo_ventas_reparacion == 2 && $motivo_bloqueo_comprobante == '') { ?>
            <?php // Etiqueta vacia ("") a proposito: el encabezado de arriba ya cumple ese rol,
                // asi queda a la misma altura que "Subir Comprobante" en la columna vecina.
                // campo_upload() pone boton+barra de progreso lado a lado (col-sm-4 + col-sm-4);
                // en esta columna angosta (comparte fila con otros 2-3 bloques) se ve amontonado,
                // asi que se fuerza a apilar con el mismo criterio que "Subir Comprobante". ?>
            <style>
                #upload_recibo_apilado .row>[class*="col-"] {
                    flex: 0 0 100%;
                    max-width: 100%;
                }

                #upload_recibo_apilado .progress {
                    margin-top: .5rem;
                }
            </style>
            <div id="upload_recibo_apilado">
                <?php echo campo_upload("foto_televentas", "", 'upload', '', '  ', '', 4, 8, 'NO', false); ?>
            </div>
        <?php } elseif ($foto_televentas != '') {
            $fext = strtolower(substr($foto_televentas, -3));
            // Solo se muestra como <img> si la miniatura realmente existe en el servidor -si no, ese
            // <img src> siempre da 404 (se vio en el navegador: la peticion queda pendiente/tapando
            // la pantalla)-. Sin miniatura, se cae al mismo link de texto que usan los no-imagen.
            $tiene_thumb = in_array($fext, ['jpg', 'peg', 'png', 'gif']) && file_exists(__DIR__ . '/uploa_d/thumbnail/' . $foto_televentas);
            echo '<div id="thumb_foto_2">';
            if ($tiene_thumb) {
                echo '<a href="#" onclick="mostrar_foto(\'' . $foto_televentas . '\'); return false;"><img class="img img-thumbnail mb-2 mr-3" src="uploa_d/thumbnail/' . $foto_televentas . '"></a> ';
            } else {
                echo '<a href="uploa_d/' . $foto_televentas . '" target="_blank" class="img-thumbnail mb-2 mr-3">' . $foto_televentas . '</a> ';
            }
            // Mismo permiso (168) que "Borrar" en el resto de esta pantalla.
            if (tiene_permiso(168)) {
                echo '<a href="#" onclick="ventas_dfoto(2); return false;"><i class="fa fa-eraser"></i> Borrar</a>';
            }
            echo '</div>';
        } ?>
    </div>

    <?php if ($foto <> '') { ?>
        <div class="col-md">
            <label class="font-weight-bold d-block">Comprobante Original</label>
            <?php
            $fext = strtolower(substr($foto, -3));
            // Misma proteccion que en "Recibo de Pago (Televentas)": solo <img> si la miniatura existe
            // de verdad, si no, cae al link de texto (evita la peticion 404 que se veia en el navegador).
            $tiene_thumb = in_array($fext, ['jpg', 'peg', 'png', 'gif']) && file_exists(__DIR__ . '/uploa_d/thumbnail/' . $foto);
            echo '<div id="thumb_foto_1">';
            if ($tiene_thumb) {
                echo '<a href="#" onclick="mostrar_foto(\'' . $foto . '\'); return false;"><img class="img img-thumbnail mb-2 mr-3" src="uploa_d/thumbnail/' . $foto . '"></a> ';
            } else {
                echo '<a href="uploa_d/' . $foto . '" target="_blank" class="img-thumbnail mb-2 mr-3">' . $foto . '</a> ';
            }
            // Mismo permiso (168) que "Borrar" en el resto de esta pantalla.
            if (tiene_permiso(168)) {
                echo '<a href="#" onclick="ventas_dfoto(1); return false;"><i class="fa fa-eraser"></i> Borrar</a>';
            }
            echo '</div>';
            ?>
        </div>
    <?php } ?>

    <?php if ((string) trim($archivo_expediente) !== '') { ?>
        <div class="col-md">
            <label class="font-weight-bold d-block">Expediente</label>
            <?php
            $fext = strtolower(substr($archivo_expediente, -3));
            // Misma proteccion que en "Recibo de Pago (Televentas)": solo <img> si la miniatura existe
            // de verdad, si no, cae al link de texto (evita la peticion 404 que se veia en el navegador).
            $tiene_thumb = in_array($fext, ['pdf']) && file_exists(__DIR__ . '/uploa_d/thumbnail/' . $archivo_expediente);
            echo '<div id="thumb_foto_3">';
            if ($tiene_thumb) {
                echo '<a href="#" onclick="mostrar_foto(\'' . $archivo_expediente . '\'); return false;"><img class="img img-thumbnail mb-2 mr-3" src="uploa_d/thumbnail/' . $archivo_expediente . '"></a> ';
            } else {
                echo '<a href="uploa_d/' . $archivo_expediente . '" target="_blank" class="img-thumbnail mb-2 mr-3">' . $archivo_expediente . '</a> ';
            }
            // Mismo permiso (168) que "Borrar" en el resto de esta pantalla.
            if (tiene_permiso(168)) {
                echo '<a href="#" onclick="ventas_dfoto(3); return false;"><i class="fa fa-eraser"></i> Borrar</a>';
            }
            echo '</div>';
            ?>
        </div>
    <?php } elseif (((string) trim($archivo_expediente) === '') && $id_estado == 20) { ?>
        <div class="col-md">
            <label class="font-weight-bold d-block">Archivo Expediente</label>
            <style>
                #upload_recibo_apilado .row>[class*="col-"] {
                    flex: 0 0 100%;
                    max-width: 100%;
                }

                #upload_recibo_apilado .progress {
                    margin-top: .5rem;
                }
            </style>
            <div id="upload_recibo_apilado">
                <?php echo campo_upload("archivo_expediente", "", 'upload', '', '  ', '', 4, 8, 'NO', false); ?>
            </div>
        </div>
    <?php } ?>

</div>

<!-- Contador + tabla: se refrescan solos (accion "tabla") despues de guardar/borrar, sin
     recargar el widget de subida ni el modal, para no perder una cola de archivos en curso. -->
<div id="tabla_comprobantes_pago">
    <?php echo html_tabla_comprobantes($cid); ?>
</div>

<!-- Input de archivo compartido para subir/reemplazar el "recibo" de cualquier fila de la
     tabla (se deja FUERA de #tabla_comprobantes_pago para que sobreviva a sus refrescos
     parciales). recibo_elegir_archivo() indica para que comprobante es antes de abrirlo. -->
<input type="file" id="fileupload_recibo" accept="application/pdf,.pdf" style="display:none">
<input type="hidden" id="recibo_id_comprobante_actual" value="0">
<?php echo campo("id_estado_db", "EstadoAnteriorDB", 'hidden', $id_estado_db, ' ', ''); ?>


<!-- ============================================================================
     Plantilla (NO es un modal de Bootstrap): formulario para confirmar los datos
     del comprobante de pago (banco/fecha/referencia/monto). Su HTML se clona
     dentro de un dialogo de SweetAlert2 (ver comprobante_mostrar_dialogo() en el
     <script> de abajo) en vez de usar un <div class="modal"> de Bootstrap.
     Motivo: esta pantalla completa ("Editar Venta") ya es en si misma un modal
     de Bootstrap (#ModalWindow2); abrir OTRO modal de Bootstrap anidado encima
     resulto ser un problema real y persistente (Bootstrap 4 no soporta modales
     apilados de forma confiable: se probaron y fallaron parches sucesivos para
     el scroll bloqueado, el z-index, y el foco de teclado que quedaba "atrapado"
     detras de la pantalla -ver bitacora de cambios-). SweetAlert2 usa su propio
     mecanismo de overlay, independiente del de Bootstrap, y ya se probo que
     convive sin problemas con #ModalWindow2 en el resto de este mismo archivo
     (cargando_ia(), comprobante_borrar()), asi que se elimina la fuente del
     problema en vez de seguir parchandolo.
     Los campos vienen precargados por la IA (cuando esta disponible) y el
     usuario los revisa, corrige si hace falta, y guarda. Si el servidor detecta
     que ya existe un comprobante igual, se muestra la alerta de duplicado y no
     deja continuar. Cuando se suben varios archivos de una vez, se procesan uno
     por uno (cola) para no mezclar datos de distintos archivos.
     ============================================================================ -->
<template id="tpl_comprobante_ia">
    <form id="forma_comprobante_ia" onsubmit="return false;" class="text-left">

        <p class="text-muted small" id="comprobante_archivo_label"></p>
        <p class="text-muted small"><i class="fa fa-lock"></i> Los campos que la IA logro leer del comprobante quedan
            bloqueados (no editables), para que no se puedan alterar los datos reales del documento. Solo quedan
            editables los campos que no se pudieron leer.</p>

        <div class="alert alert-danger d-none" id="comprobante_aviso_duplicado" role="alert"></div>

        <input type="hidden" id="comprobante_archivo" name="archivo">
        <input type="hidden" id="comprobante_id_venta" name="id_venta">
        <input type="hidden" id="comprobante_ia_raw" name="ia_raw">
        <input type="hidden" id="comprobante_origen" name="origen" value="manual">

        <div class="form-group">
            <label for="comprobante_banco_select">Banco / Financiera / Cooperativa</label>
            <select class="form-control" id="comprobante_banco_select" onchange="comprobante_banco_cambio()">
                <option value="">Seleccione...</option>
                <?php foreach (ia_comprobantes_lista_bancos_hn() as $b) { ?>
                    <option value="<?php echo htmlspecialchars($b, ENT_QUOTES); ?>">
                        <?php echo htmlspecialchars($b); ?>
                    </option>
                <?php } ?>
                <option value="__otro__">Otro (especificar)...</option>
            </select>
            <!-- Solo aparece cuando el banco no esta en el catalogo de arriba. El valor que
           realmente se guarda siempre es el de #comprobante_banco (hidden), nunca este
           select/input directamente: asi el banco queda siempre escrito exactamente igual
           (mismo texto letra por letra) cada vez que se elige de la lista, y la validacion
           de duplicados no falla por diferencias de formato (ej. "BANPAIS" vs "Banco del Pais"). -->
            <input type="text" class="form-control mt-2 d-none" id="comprobante_banco_otro"
                placeholder="Escriba el nombre del banco/financiera/cooperativa" maxlength="150"
                oninput="comprobante_banco_cambio()">
            <input type="hidden" id="comprobante_banco" name="banco">
        </div>

        <div class="form-group">
            <label for="comprobante_fecha">Fecha del Comprobante</label>
            <input type="text" class="form-control" id="comprobante_fecha" name="fecha" required
                placeholder="<?php echo ($_SESSION['formato_fecha'] ?? 'dd/mm/yyyy'); ?>">
        </div>

        <div class="form-group">
            <label for="comprobante_referencia">No. de Referencia / Transacción</label>
            <input type="text" class="form-control" id="comprobante_referencia" name="referencia" required
                maxlength="100">
        </div>

        <div class="form-group mb-0">
            <label for="comprobante_monto">Monto</label>
            <input type="number" step="0.01" min="0" class="form-control" id="comprobante_monto" name="monto" required>
        </div>

    </form>
</template>


<script>

    // Este fragmento se recarga por AJAX (.load()) cada vez que se entra a la pestaña "Comprobantes
    // de Pago" (ver ventas_cambiartab() en ventas_mant_contrato.php). Si una carga anterior habia
    // dejado el modal #ModalComprobanteIA abierto y se cambio de pestaña sin pasar por ese arreglo
    // (por ejemplo, en una version de la pagina que el usuario todavia tiene cargada en el
    // navegador), Bootstrap deja un "modal-backdrop" pegado como hermano de <body> -no se borra al
    // reemplazar este HTML, porque no vive dentro de este contenedor- y la clase "modal-open" en
    // <body> (bloquea el scroll de toda la pagina). Se limpia por las dudas antes de seguir, para
    // que la pantalla se recupere sola sin necesidad de recargar la pagina completa.
    if ($('.modal.show').length === 0) {
        $('.modal-backdrop').remove();
        $('body').removeClass('modal-open').css({ overflow: '', paddingRight: '' });
    }

    // Como comprobante_pedir_datos/comprobante_guardar/recibo_guardar hacen que el servidor llame a
    // la IA (a veces 2 veces: una para leer, otra para verificar que no se hayan alterado los datos),
    // pueden tardar varios segundos. Se usa este spinner en vez del generico cargando() para avisar
    // que puede demorar, y las llamadas llevan un "timeout" (ver mas abajo) para que, si la conexion
    // se cuelga, se libere solo en vez de quedar la pantalla tapada indefinidamente.
    function cargando_ia(mostrar, mensaje) {
        if (mostrar) {
            Swal.fire({
                title: 'Leyendo con IA...',
                html: mensaje || 'Esto puede tardar unos segundos, por favor espere.',
                allowOutsideClick: false,
                onBeforeOpen: () => { Swal.showLoading(); }
            });
        } else {
            Swal.close();
        }
    }

    // Refresca el contador + tabla de comprobantes ya registrados (accion "tabla"), sin recargar
    // toda la pestaña -para no perder la cola de archivos (comprobante_cola) cuando se suben varios
    // comprobantes de una sola vez-, y de paso actualiza el limite del boton "Subir Comprobante"
    // (ver comprobante_actualizar_cupos()) para que refleje los cupos que quedan.
    function comprobantes_pago_refrescar() {
        var cid = $('#id').val();
        if (!cid || cid <= 0) { return; }
        $.get('ventas_comprobantes_pago.php?a=tabla&cid=' + cid, function (html) {
            $('#tabla_comprobantes_pago').html(html);
        });
        comprobante_actualizar_cupos();
    }

    // Actualiza el limite de archivos del boton "Subir Comprobante" (widget de jQuery File Upload)
    // sin recargar toda la pestaña. El widget se inicializa una sola vez, al abrir la pestaña, con
    // el limite de ese momento (maxNumberOfFiles); si no se actualiza despues de cada guardado,
    // seguiria dejando seleccionar mas archivos de los que en realidad caben (el servidor los
    // terminaria rechazando igual -ver MAX_COMPROBANTES_POR_VENTA-, pero es confuso para el
    // usuario). Si los cupos se agotan, se reemplaza el boton por el mismo aviso que se muestra
    // cuando la pestaña se abre sin cupos disponibles.
    function comprobante_actualizar_cupos() {
        var cid = $('#id').val();
        if (!cid || cid <= 0) { return; }
        $.get('ventas_comprobantes_pago.php?a=cupos&cid=' + cid, function (json) {
            if (!json) { return; }
            var cupos = parseInt(json.cupos_disponibles, 10) || 0;
            var $widget = $('#fileupload_comprobante');

            if (cupos <= 0) {
                $('#archivocomprobante').html(
                    '<label class="font-weight-bold d-block">Comprobante de Pago</label>'
                    + '<div class="alert alert-secondary">Ya se registraron los <?php echo MAX_COMPROBANTES_POR_VENTA; ?> comprobantes permitidos para esta venta.</div>'
                );
            } else if ($widget.length > 0) {
                $widget.fileupload('option', 'maxNumberOfFiles', cupos);
            }
        }, 'json');
    }

    // ----------------------------------------------------------------------------
    // Cola de archivos pendientes de registrar: si el usuario selecciona/sube
    // varios comprobantes a la vez, se abre el dialogo de a uno (al cerrar uno,
    // sea guardando o cancelando, se abre el siguiente) para no mezclar datos.
    //
    // Se usa una bandera propia (comprobante_procesando), no el estado de un
    // modal, para decidir si ya hay uno en curso: queda en true desde que arranca
    // comprobante_pedir_datos() hasta que el dialogo de SweetAlert2 realmente se
    // cierra (su promesa se resuelve, ver comprobante_mostrar_dialogo()). Asi, si
    // terminan de subirse varios archivos casi al mismo tiempo, el segundo (y
    // siguientes) se quedan en la cola en vez de disparar otra lectura con IA en
    // paralelo, que pisaria los datos del primero.
    // ----------------------------------------------------------------------------
    var comprobante_cola = [];
    var comprobante_procesando = false;

    function comprobante_encolar(archivo) {
        comprobante_cola.push(archivo);
        comprobante_procesar_cola();
    }

    function comprobante_procesar_cola() {
        if (comprobante_procesando) { return; }
        if (comprobante_cola.length === 0) { return; }
        comprobante_procesando = true;
        comprobante_pedir_datos(comprobante_cola.shift());
    }

    // Sincroniza el select/input de banco hacia el hidden #comprobante_banco, que es el unico
    // valor que realmente se envia al servidor. Si el select tiene "Otro", usa el texto escrito;
    // si no, usa exactamente el texto de la opcion elegida (catalogo fijo -> mismo texto siempre).
    function comprobante_banco_cambio() {
        var sel = $('#comprobante_banco_select').val();
        if (sel === '__otro__') {
            $('#comprobante_banco_otro').removeClass('d-none');
            $('#comprobante_banco').val($('#comprobante_banco_otro').val().trim());
        } else {
            $('#comprobante_banco_otro').addClass('d-none').val('');
            $('#comprobante_banco').val(sel);
        }
    }

    // Ubica un banco leido por la IA (o cargado de un comprobante ya guardado) dentro del select del
    // catalogo. Si coincide (sin importar mayus/minus) con una opcion, la selecciona; si no coincide
    // con ninguna, deja el select en "Otro" y precarga el texto leido para que el usuario lo revise.
    function comprobante_set_banco(valor) {
        valor = (valor || '').trim();
        var $select = $('#comprobante_banco_select');
        var coincide = null;

        $select.find('option').each(function () {
            var v = $(this).val();
            if (v !== '' && v !== '__otro__' && valor !== '' && v.toLowerCase() === valor.toLowerCase()) {
                coincide = v;
            }
        });

        if (valor === '') {
            $select.val('');
            $('#comprobante_banco_otro').addClass('d-none').val('');
            $('#comprobante_banco').val('');
        } else if (coincide !== null) {
            $select.val(coincide);
            $('#comprobante_banco_otro').addClass('d-none').val('');
            $('#comprobante_banco').val(coincide);
        } else {
            $select.val('__otro__');
            $('#comprobante_banco_otro').removeClass('d-none').val(valor);
            $('#comprobante_banco').val(valor);
        }
    }

    // Deja todos los campos editables (se llama al abrir el modal para un archivo nuevo,
    // antes de saber que pudo leer la IA de ese archivo en particular).
    function comprobante_desbloquear_todo() {
        $('#comprobante_banco_select').prop('disabled', false);
        $('#comprobante_banco_otro').prop('readonly', false);
        $('#comprobante_fecha, #comprobante_referencia, #comprobante_monto').prop('readonly', false);
    }

    // Bloquea (solo lectura) cada campo que la IA SI pudo leer del comprobante, para que el
    // usuario no pueda alterar lo que realmente dice el documento (evita, por ejemplo, cambiar
    // el monto o la referencia despues de que la IA ya los leyo). Los campos que la IA no pudo
    // leer (null) quedan editables, para que el usuario los complete a mano.
    function comprobante_bloquear_extraidos(json) {
        var bancoLeido = !!(json.banco && String(json.banco).trim() !== '');
        var fechaLeida = !!(json.fecha && String(json.fecha).trim() !== '');
        var referenciaLeida = !!(json.referencia && String(json.referencia).trim() !== '');
        var montoLeido = (json.monto !== '' && json.monto !== null && json.monto !== undefined);

        $('#comprobante_banco_select').prop('disabled', bancoLeido);
        $('#comprobante_banco_otro').prop('readonly', bancoLeido);
        $('#comprobante_fecha').prop('readonly', fechaLeida);
        $('#comprobante_referencia').prop('readonly', referenciaLeida);
        $('#comprobante_monto').prop('readonly', montoLeido);
    }

    async function mostrarAlertaEstado() {
        const respuesta = await fetch('ventas_api.php?cmd=buscar&tbl=ventas&fld=id_estado&cid=' + $('#id').val());
        const data = await respuesta.json();

        const version_db = data && data.pdata ? parseInt(data.pdata.version) : 0;
        const version_anterior = Number($("#version").val());

        console.log('version anterior:', version_anterior, 'version db:', version_db);

        if (version_anterior !== version_db) {

            return true;
        }
        return false;
    }

    // Le pide al servidor que lea el comprobante con IA (banco/fecha/referencia/monto) y abre el
    // dialogo de confirmacion con esos datos ya precargados (o vacios si la IA no esta disponible/no
    // pudo leerlo, para que el usuario los escriba a mano).
    async function comprobante_pedir_datos(archivo) {

        var cid = $('#id').val();
        var id_producto = $('#id_producto').val();
        const est = await mostrarAlertaEstado();
        if (est) {
            Swal.fire({
                icon: 'warning',
                title: 'Cambio de estado detectado',
                html: 'La venta ha cambiado de estado. Actualice la página y vuelva a intentar.',
            });
            return;
        }
        //debugger;
        cargando_ia(true, 'Leyendo el comprobante de pago...');
        $.ajax({
            url: 'ventas_comprobantes_pago.php?a=extraer_comprobante' + '&id_producto=' + id_producto + '&cid=' + cid,
            type: 'POST',
            dataType: 'json',
            data: { archivo: archivo },
            timeout: 60000, // 60s: dos intentos de red (uno interno del servidor a la IA) pueden tardar
            success: function (json) {
                cargando_ia(false);

                if (!json || json.pcode != 1) {
                    mytoast('error', (json && json.pmsg) ? json.pmsg : 'No se pudo leer el comprobante', 4000);
                    comprobante_terminar_actual();
                    return;
                }

                if (!json.ia_disponible) {
                    mytoast('warning', 'Lectura automatica no configurada. Complete los datos del comprobante manualmente.', 5000);
                } else if (json.ia_error) {
                    mytoast('warning', 'La IA no pudo leer todo el comprobante. Revise/complete los datos manualmente.', 5000);
                }

                comprobante_mostrar_dialogo(archivo, cid, json);
            },
            error: function (jqXHR, textStatus) {
                cargando_ia(false);
                mytoast('error', textStatus === 'timeout'
                    ? 'La IA tardo demasiado en responder. Complete los datos manualmente.'
                    : 'Error de comunicación al leer el comprobante', 4000);
                // Aun con error de comunicacion se abre el dialogo en blanco para que el usuario
                // pueda llenar los datos manualmente y no se pierda el comprobante ya subido.
                comprobante_mostrar_dialogo(archivo, cid, {});
            }
        });
    }

    // Termina el turno del archivo actual en la cola (sin haber llegado a mostrar el dialogo) y
    // pasa al siguiente, si hay alguno.
    function comprobante_terminar_actual() {
        comprobante_procesando = false;
        comprobante_procesar_cola();
    }

    // Arma el dialogo de SweetAlert2 con el formulario (clonado de la <template> de mas arriba),
    // precarga los datos que trajo la IA (o los deja vacios si no hubo/fallo la lectura) y bloquea
    // los campos que la IA si pudo leer. Al guardar (boton de confirmar) corre comprobante_guardar();
    // si devuelve una promesa que se resuelve en "false", SweetAlert2 deja el dialogo abierto
    // mostrando el mensaje de error (Swal.showValidationMessage) en vez de cerrarlo.
    function comprobante_mostrar_dialogo(archivo, cid, json) {
        var htmlForm = document.getElementById('tpl_comprobante_ia').innerHTML;

        Swal.fire({
            title: 'Datos del Comprobante de Pago',
            html: htmlForm,
            width: 600,
            allowOutsideClick: false,
            allowEscapeKey: false,
            focusConfirm: false,
            showCancelButton: true,
            confirmButtonText: 'Guardar Comprobante',
            cancelButtonText: 'Cancelar',
            showLoaderOnConfirm: true,
            // OJO: la version de SweetAlert2 que tiene este proyecto (9.10.8, ver
            // plugins/sweetalert2/sweetalert2.min.js) es anterior al cambio de nombres de
            // callbacks ("onOpen" -> "didOpen" llego en una version posterior). Con "didOpen"
            // el callback se ignoraba en silencio (SweetAlert2 no tira error por una opcion que
            // no reconoce) y el formulario se quedaba siempre en blanco, sin precargar lo que
            // habia leido la IA -aunque la lectura en si funcionaba bien-.
            onOpen: function () {
                $('#comprobante_archivo').val(archivo);
                $('#comprobante_id_venta').val(cid);
                $('#comprobante_archivo_label').text('Archivo: ' + archivo);
                comprobante_desbloquear_todo();
                comprobante_set_banco(json.banco || '');
                $('#comprobante_fecha').val(json.fecha || '');
                $('#comprobante_referencia').val(json.referencia || '');
                $('#comprobante_monto').val(json.monto || '');
                $('#comprobante_ia_raw').val(json.ia_raw || '');
                $('#comprobante_origen').val(json.ia_disponible && !json.ia_error ? 'ia' : 'manual');
                comprobante_bloquear_extraidos(json);

                if (json.duplicado) {
                    $('#comprobante_aviso_duplicado').removeClass('d-none').text(json.pmsg);
                }
            },
            preConfirm: function () {
                return comprobante_guardar();
            }
        }).then(function (result) {
            comprobante_terminar_actual();
            // OJO: esta version de SweetAlert2 (9.10.8) es anterior a "result.isConfirmed"; en
            // esta version el resultado trae "value" (lo que devolvio/resolvio preConfirm, en
            // este caso "true" cuando el guardado tuvo exito) y "dismiss" (motivo de cierre sin
            // confirmar, ej. "cancel"). Con "isConfirmed" (undefined en esta version) el refresco
            // de la tabla nunca se hubiera disparado despues de guardar.
            if (result.value) {
                comprobantes_pago_refrescar();
            }
        });
    }

    // Guarda en ventas_comprobantes_pago los datos confirmados/corregidos por el usuario. Se usa
    // como preConfirm del dialogo de SweetAlert2 (ver comprobante_mostrar_dialogo()): devolver
    // "false" (sea directo o resolviendo la promesa en false) deja el dialogo abierto mostrando el
    // mensaje puesto con Swal.showValidationMessage(); devolver cualquier otra cosa lo cierra.
    // El servidor vuelve a validar el duplicado (y el tope de comprobantes) antes de guardar.
    function comprobante_guardar() {

        comprobante_banco_cambio(); // asegura que el hidden #comprobante_banco quede actualizado

        if ($('#comprobante_banco').val().trim() === '') {
            Swal.showValidationMessage('Seleccione el banco/financiera/cooperativa (o "Otro" y escriba el nombre)');
            return false;
        }

        if (!$('#forma_comprobante_ia')[0].reportValidity()) { return false; }

        // El servidor vuelve a leer el archivo con la IA para verificar que no se haya alterado
        // nada (ver verificar_comprobante_no_modificado en include/ia_comprobantes.php), asi que
        // esta llamada puede tardar unos segundos -showLoaderOnConfirm ya deja ver un spinner en
        // el boton de Guardar mientras tanto, no hace falta el overlay de cargando_ia() aca-.
        return new Promise(function (resolve) {
            var id_producto = $('#id_producto').val();
            var cid = $('#id').val();
            var pantalla = $('#pantalla').val();
            //debugger;
            $.ajax({
                url: 'ventas_comprobantes_pago.php?a=guardar_comprobante' + '&id_producto=' + id_producto + '&cid=' + cid + '&pantalla=' + pantalla,
                type: 'POST',
                dataType: 'json',
                data: $('#forma_comprobante_ia').serialize(),
                timeout: 60000,
                success: function (json_arr) {
                    var json = json_arr && json_arr[0] ? json_arr[0] : null;

                    if (json && json.pcode == 1) {
                        mytoast('success', json.pmsg, 3000);
                        SweetAlert.fire({
                            icon: 'warning',
                            title: 'Para ver el comprobante, recuerda, debes guardar el registro en estado: (en negociacion).',
                        });
                        resolve(true);
                    } else {
                        if (json && json.pduplicado) {
                            $('#comprobante_aviso_duplicado').removeClass('d-none').text(json.pmsg);
                        }
                        Swal.showValidationMessage(json ? json.pmsg : 'Error al guardar el comprobante');
                        resolve(false);
                    }
                },
                error: function (jqXHR, textStatus) {
                    Swal.showValidationMessage(textStatus === 'timeout'
                        ? 'La verificacion con IA tardo demasiado. Intente guardar de nuevo.'
                        : 'Error de comunicación al guardar el comprobante');
                    resolve(false);
                }
            });
        });
    }

    // Edita banco/fecha/referencia/monto de un comprobante ya guardado (permiso 168, igual que Borrar;
    // el servidor lo vuelve a validar). Reutiliza el formulario de la <template>, todo desbloqueado.
    function comprobante_editar(el) {
        var d = $(el).data();
        var cid = $('#id').val();

        Swal.fire({
            title: 'Modificar Comprobante de Pago',
            html: document.getElementById('tpl_comprobante_ia').innerHTML,
            width: 600,
            allowOutsideClick: false,
            allowEscapeKey: false,
            focusConfirm: false,
            showCancelButton: true,
            confirmButtonText: 'Guardar Cambios',
            cancelButtonText: 'Cancelar',
            showLoaderOnConfirm: true,
            onOpen: function () {
                $('#forma_comprobante_ia > p').hide(); // textos de archivo/bloqueo IA no aplican aqui
                // Esta pantalla vive dentro de #ModalWindow2 (modal de Bootstrap), cuyo "enforceFocus"
                // devuelve el foco al modal cada vez que se enfoca algo fuera de el (como este Swal,
                // que cuelga de <body>): los inputs de texto/numero no dejaban escribir.
                $(document).off('focusin.bs.modal');
                comprobante_desbloquear_todo();
                $('#forma_comprobante_ia input:not([type=hidden]):not(.d-none)').prop('readonly', false).prop('disabled', false);
                $('#comprobante_banco_select').prop('disabled', false);
                setTimeout(function () { $('#comprobante_referencia').trigger('focus'); }, 50);
                comprobante_set_banco(String(d.banco || ''));
                $('#comprobante_fecha').val(d.fecha || '');
                $('#comprobante_referencia').val(d.referencia || '');
                $('#comprobante_monto').val(d.monto || '');
            },
            preConfirm: function () {
                comprobante_banco_cambio();
                if ($('#comprobante_banco').val().trim() === '') {
                    Swal.showValidationMessage('Seleccione el banco/financiera/cooperativa');
                    return false;
                }
                if (!$('#forma_comprobante_ia')[0].reportValidity()) { return false; }

                return new Promise(function (resolve) {
                    $.ajax({
                        url: 'ventas_comprobantes_pago.php',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            a: 'editar_comprobante', cid: cid, id_comprobante: d.id,
                            banco: $('#comprobante_banco').val(),
                            fecha: $('#comprobante_fecha').val(),
                            referencia: $('#comprobante_referencia').val(),
                            monto: $('#comprobante_monto').val()
                        },
                        timeout: 30000,
                        success: function (json_arr) {
                            var json = json_arr && json_arr[0] ? json_arr[0] : null;
                            if (json && json.pcode == 1) {
                                mytoast('success', json.pmsg, 3000);
                                resolve(true);
                            } else {
                                Swal.showValidationMessage(json ? json.pmsg : 'Error al modificar el comprobante');
                                resolve(false);
                            }
                        },
                        error: function () {
                            Swal.showValidationMessage('Error de comunicación al modificar el comprobante');
                            resolve(false);
                        }
                    });
                });
            }
        }).then(function (result) {
            if (result.value) { comprobantes_pago_refrescar(); }
        });
    }

    // Borra (baja logica) un comprobante ya registrado, liberando un cupo de los 5.
    function comprobante_borrar(idComprobante) {
        Swal.fire({
            title: 'Borrar Comprobante',
            text: 'Desea borrar este comprobante de pago?',
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Si',
            cancelButtonText: 'No'
        }).then((result) => {
            if (result.value) {
                var cid = $('#id').val();
                cargando(true);
                $.post('ventas_comprobantes_pago.php', { a: 'borrar_comprobante', cid: cid, id_comprobante: idComprobante }, function (json) {
                    cargando(false);
                    if (json && json[0] && json[0].pcode == 1) {
                        mytoast('success', json[0].pmsg, 3000);
                        comprobantes_pago_refrescar();
                    } else {
                        mytoast('error', (json && json[0]) ? json[0].pmsg : 'Error', 3000);
                    }
                }, 'json').fail(function () {
                    cargando(false);
                    mytoast('error', 'Error de comunicación al borrar el comprobante', 3000);
                });
            }
        });
    }

    // ----------------------------------------------------------------------------
    // Recibo por fila: se puede subir (o reemplazar) en cualquier momento, no hace
    // falta tenerlo al registrar el comprobante. Usa el mismo input de archivo
    // compartido (#fileupload_recibo) para todas las filas de la tabla.
    // ----------------------------------------------------------------------------

    // Se llama desde el link "Subir Recibo" / icono de reemplazar de una fila especifica.
    function recibo_elegir_archivo(idComprobante) {
        $('#recibo_id_comprobante_actual').val(idComprobante);
        $('#fileupload_recibo').val('').click();
    }

    // Guarda en ventas_comprobantes_pago el nombre del archivo ya subido como recibo.
    // El servidor lee el recibo con IA para cruzarlo contra el comprobante (ver
    // verificar_recibo_coincide_comprobante), asi que puede tardar unos segundos.
    function recibo_guardar(idComprobante, archivo) {
        var cid = $('#id').val();

        cargando_ia(true, 'Verificando el recibo de pago...');
        $.ajax({
            url: 'ventas_comprobantes_pago.php',
            type: 'POST',
            dataType: 'json',
            data: { a: 'guardar_recibo', cid: cid, id_comprobante: idComprobante, archivo: archivo },
            timeout: 60000
        }).done(function (json) {
            cargando_ia(false);
            if (json && json[0] && json[0].pcode == 1) {
                mytoast('success', json[0].pmsg, 3000);
                comprobantes_pago_refrescar();
            } else {
                mytoast('error', (json && json[0]) ? json[0].pmsg : 'Error al guardar el recibo', 4000);
            }
        }).fail(function (jqXHR, textStatus) {
            cargando_ia(false);
            mytoast('error', textStatus === 'timeout'
                ? 'La verificacion con IA tardo demasiado. Intente subir el recibo de nuevo.'
                : 'Error de comunicación al guardar el recibo', 4000);
        });
    }

    // Widget de subida del recibo (hasta 1 archivo). Mismo backend generico de siempre
    // (plugins/fileupload/, carpeta uploa_d_ventas), pero solo acepta PDF.
    $(function () {
        if ($('#fileupload_recibo').length > 0) {
            $('#fileupload_recibo').fileupload({
                url: 'plugins/fileupload/',
                dataType: 'json',
                formData: { folder: 'uploa_d_ventas' },
                singleFileUploads: true,
                acceptFileTypes: /(\.|\/)(pdf)$/i,
                maxFileSize: 20971520,
                maxNumberOfFiles: 1,
                disableVideoPreview: true,
                disableAudioPreview: true,
                disableImagePreview: true,
                previewThumbnail: false,
                add: function (e, data) {
                    if (typeof Promise === 'undefined' || typeof window.comprimirSiEsImagen !== 'function') {
                        data.submit();
                        return;
                    }
                    Promise.all($.map(data.files, function (f) { return window.comprimirSiEsImagen(f); }))
                        .then(function (filesComprimidos) {
                            data.files = filesComprimidos;
                            data.submit();
                        })
                        .catch(function () {
                            data.submit();
                        });
                },
                done: function (e, data) {
                    $.each(data.result.files, function (index, file) {
                        if (file.error) {
                            mytoast('error', file.error, 4000);
                            return;
                        }
                        recibo_guardar($('#recibo_id_comprobante_actual').val(), file.name);
                    });
                }
            });
        }

        if ($('#fileupload_comprobante').length === 0) { return; }

        $('#fileupload_comprobante').fileupload({
            url: 'plugins/fileupload/',
            dataType: 'json',
            formData: { folder: 'uploa_d_ventas' },
            singleFileUploads: true,
            sequentialUploads: true,
            acceptFileTypes: /(\.|\/)(gif|jpe?g|png|pdf)$/i,
            maxFileSize: 20971520,
            maxNumberOfFiles: <?php echo (int) $cupos_disponibles; ?>,
            disableVideoPreview: true,
            disableAudioPreview: true,
            disableImagePreview: true,
            previewThumbnail: false,
            add: function (e, data) {
                if (typeof Promise === 'undefined' || typeof window.comprimirSiEsImagen !== 'function') {
                    data.submit();
                    return;
                }
                Promise.all($.map(data.files, function (f) { return window.comprimirSiEsImagen(f); }))
                    .then(function (filesComprimidos) {
                        data.files = filesComprimidos;
                        data.submit();
                    })
                    .catch(function () {
                        data.submit();
                    });
            },
            done: function (e, data) {
                $.each(data.result.files, function (index, file) {
                    if (file.error) {
                        mytoast('error', file.error, 4000);
                        return;
                    }
                    comprobante_encolar(file.name);
                });
            },
            progressall: function (e, data) {
                $('#colbtn_comprobante').hide();
                var progress = parseInt(data.loaded / data.total * 100, 10);
                $('#progress_comprobante .progress-bar').css('width', progress + '%');
            }
        });
    });

</script>