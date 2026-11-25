<?php
//FECHA                  DEVELOPER                 INCIDENTE
//2026-11-25             Moises Gamez              INC-20261125 Mejorar visualizacion de la tabla de permisos

require_once 'include/framework.php';
pagina_permiso(14);

$accion = $_REQUEST['a'] ?? 'v';
if (!isset($_REQUEST['cid'])) {
    exit;
}
$cid = intval($_REQUEST['cid']);

$columnas_permisos = 3;
$filas_permisos = [];

// Leer los permisos disponibles y los asignados al perfil.
if ($accion === 'v') {
    $resultado_permisos = sql_select(
        "SELECT id, nombre, nivel_padre_id, icono, nivel_categoria_id
         FROM usuario_nivel
         WHERE activo = 1
         ORDER BY nivel_padre_id, nivel_categoria_id, orden, nombre"
    );

    $permisos_asignados = [];
    $resultado_asignados = sql_select(
        "SELECT nivel_id FROM usuario_nivelxgrupo WHERE grupo_id=$cid"
    );
    if ($resultado_asignados !== false) {
        while ($permiso = $resultado_asignados->fetch_assoc()) {
            $permisos_asignados[] = $permiso['nivel_id'];
        }
    }

    if ($resultado_permisos !== false) {
        $fila = [];
        while ($permiso = $resultado_permisos->fetch_assoc()) {
            $id = (int) $permiso['id'];
            $nombre = htmlspecialchars($permiso['nombre'], ENT_QUOTES, 'UTF-8');
            $icono = trim($permiso['icono']);
            $marcado = in_array($permiso['id'], $permisos_asignados) ? ' checked' : '';

            $html_icono = '';
            if ($icono !== '') {
                $icono = htmlspecialchars($icono, ENT_QUOTES, 'UTF-8');
                $html_icono = '<i class="fa fa-' . $icono . '" aria-hidden="true"></i> ';
                $nombre = '<strong>' . $nombre . '</strong>';
            }

            $fila[] = '<td class="permiso-item">'
                . '<label class="permiso-label">'
                . '<input class="permiso_chk" type="checkbox" value="' . $id . '" name="per_id_chk[]"' . $marcado . '>'
                . '<span>' . $html_icono . $nombre . '</span>'
                . '</label>'
                . '</td>';

            if (count($fila) === $columnas_permisos) {
                $filas_permisos[] = '<tr>' . implode('', $fila) . '</tr>';
                $fila = [];
            }
        }

        if ($fila) {
            $celdas_vacias = $columnas_permisos - count($fila);
            $filas_permisos[] = '<tr>' . implode('', $fila)
                . str_repeat('<td class="permiso-item permiso-vacio"></td>', $celdas_vacias)
                . '</tr>';
        }
    }
}

// Guardar la selección del perfil.
if ($accion === 'g') {
    $respuesta[0] = ['pcode' => 0, 'pmsg' => 'ERROR'];

    if (!isset($_REQUEST['per_id_chk'])) {
        $respuesta[0]['pmsg'] = 'Debe asignar algun permiso';
    } else {
        sql_delete("delete from usuario_nivelxgrupo where grupo_id=$cid");

        $valores = [];
        foreach ($_REQUEST['per_id_chk'] as $detalle_id) {
            $valores[] = "($cid,$detalle_id)";
        }

        $sql = 'INSERT into usuario_nivelxgrupo (grupo_id,nivel_id) values ' . implode(',', $valores);
        if (sql_insert($sql) !== false) {
            $respuesta[0] = ['pcode' => 1, 'pmsg' => 'Guardado'];
        }
    }

    salida_json($respuesta);
    exit;
}

$perfil = get_dato_sql('usuario_grupo', 'nombre', " WHERE id=$cid");
?>

<style>
    #tablaperm {
        table-layout: fixed;
        width: 100%;
    }

    #tablaperm .permiso-item {
        width: 33.333%;
        padding: .35rem .6rem;
        vertical-align: middle;
    }

    #tablaperm .permiso-label {
        display: flex;
        align-items: flex-start;
        gap: .5rem;
        margin: 0;
        cursor: pointer;
        line-height: 1.25;
    }

    #tablaperm .permiso_chk {
        flex: 0 0 auto;
        margin-top: .1rem;
    }

    @media (max-width: 767.98px) {
        #tablaperm .permiso-item {
            padding: .35rem;
            font-size: .9rem;
        }
    }
</style>

<p>Seleccione los permisos que desea asignar al perfil:
    <strong><?php echo htmlspecialchars($perfil, ENT_QUOTES, 'UTF-8'); ?></strong>
</p>

<form id="formaperm" name="formaperm">
    <fieldset id="fs_forma">
        <input type="hidden" name="cid" value="<?php echo $cid; ?>">

        <div class="table-responsive" style="height:500px;overflow-y: auto;">
            <table id="tablaperm" class="table table-striped table-hover table-sm mb-0">
                <thead class="thead-dark">
                    <tr>
                        <th colspan="3">
                            <label class="mb-0">
                                <input type="checkbox" onchange="permisos_marcar_todos(this, 'tablaperm');">
                                <span class="ml-2">Marcar todos los permisos</span>
                            </label>
                        </th>
                    </tr>
                </thead>
                <tbody id="tablabody">
                    <?php echo implode("\n", $filas_permisos); ?>
                </tbody>
            </table>
        </div>
    </fieldset>
</form>

<div class="botones_accion d-print-none bg-light px-3 py-2 mt-3 border-top">
    <div id="cargando" class="oculto" align="center"><img src="img/load.gif" alt="Cargando"></div>
    <a href="#" onclick="procesar('mnt_permisos.php?a=g','formaperm'); return false;"
        class="btn btn-sm btn-primary mr-2 mb-2 xfrm">
        <i class="fa fa-check" aria-hidden="true"></i> Guardar
    </a>
    <a href="#" onclick="$('#ModalWindow').modal('hide'); return false;"
        class="btn btn-sm btn-secondary mb-2 xfrm">Cerrar</a>
</div>

<script>
    function permisos_marcar_todos(objeto, tabla) {
        $('#' + tabla + " input.permiso_chk").prop('checked', $(objeto).prop('checked'));
    }
</script>