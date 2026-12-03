<?php
//FECHA                 DEVELOPER                 INCIDENTE
// 2026-11-04           Moises Gamez              INC-20261104 Se agrego logica solicitada por Alejandra Barahona validar monto reserva.
// 2026-11-06           Moises Gamez              INC-20261106 Se agrego validacion de monto reserva contra recibo cargado con IA.
// 2026-11-20           Moises Gamez              INC-20261120 Se agrego validacion permiso201, para que Alejandra pueda montos menos de la reserva

require_once('include/framework.php');
require_once('include/helpers.php');
require('include/ventas/ventas_helpers.php');
require __DIR__ . '/../vendor/autoload.php';
use PhpOffice\PhpWord\TemplateProcessor;

$tipos_docu = getTipoDocumentos();
$nacionalidades = getNacionalidades();
$clase_car = "";
$prima_venta_clase = 0;

/**
 * @return bool|array
 */
function generarContratoVenta_old(
    int $id_venta,
    string $nombreUsuario,
    string $apellidoUsuario,
    string $usuarioSistema,
    bool $persona_juridica,
    bool $sologuardar = false
) {
    try {

        $tipo_contrato = 0;

        if ($persona_juridica) {
            $tipo_contrato = 1;
        }

        $resContrato = sql_select("
            SELECT id_contrato, id_venta, estado
            FROM ventas_contratos
            WHERE estado = 'ACTIVO'
            and id_venta = $id_venta
        ");

        $resventa = sql_select("
            SELECT id, id_estado
            FROM ventas
            WHERE id = $id_venta
        ");

        if (!$resContrato || $resContrato->num_rows >= 1) {


            if ($resventa && $resventa->num_rows > 0) {

                $rowVenta = $resventa->fetch_assoc();
                $estado_venta = $rowVenta['id_estado'];

                $resEstado = sql_select("
                    SELECT generar_contrato
                    FROM ventas_estado
                    WHERE id = $estado_venta
                ");

                if ($resEstado && $resEstado->num_rows > 0) {

                    $rowEstado = $resEstado->fetch_assoc();

                    if ($rowEstado['generar_contrato'] != 1) {
                        throw new Exception("El estado actual no permite generar contrato.");
                    }
                }
            }



            throw new Exception("ya existe un contrato activo para esta venta, favor anular el contrato actual para generar uno nuevo");
        }

        sql_update("START TRANSACTION");

        /* ===============================
           1️⃣ CONSULTA COMPLETA DE LA VENTA
        =============================== */
        $datos_venta = sql_select("
            SELECT
                ventas.id,
                ventas.id_tienda,
                ventas.precio_venta,
                ventas.prima_venta,
                ventas.cilindraje,

                ventas.representante_legal_persona_juridica,
                ventas.representante_legal_identidad,
                ventas.representante_legal_profesion,
                ventas.representante_legal_direccion,

                ventas.nacionalidad_venta,
                ventas.tipo_documento_ident_venta,

                entidad.nombre   AS cliente_nombre,
                entidad.identidad      AS identidad_cliente,
                entidad.direccion AS direccion_cliente,
                entidad.codigo_alterno AS codigo_cliente,
                entidad.telefono AS telefono_cliente,
                entidad.ciudad AS ciudad_venta,

                producto.codigo_alterno AS cod_vehiculo,
                producto.cilindrada,
                producto.placa,
                producto.marca,
                producto.modelo,
                producto.tipo_vehiculo AS tipo,
                producto.chasis,
                producto.motor,
                producto.color,
                producto.anio,
                producto.combustible AS combustible
            FROM ventas
            LEFT JOIN entidad  ON ventas.cliente_id = entidad.id
            LEFT JOIN producto ON ventas.id_producto = producto.id
            WHERE ventas.id = $id_venta
            FOR UPDATE
        ");


        if (!$datos_venta || $datos_venta->num_rows === 0) {
            throw new Exception("La venta no existe");
        }

        $venta = $datos_venta->fetch_assoc();


        //validamos datos del cliente
        validar_campos_obligatorios($venta, [
            'cliente_nombre' => 'Nombre del cliente',
            'identidad_cliente' => 'Identidad',
            'direccion_cliente' => 'Dirección',
            'codigo_cliente' => 'Código cliente',
            'telefono_cliente' => 'Teléfono',
            'ciudad_venta' => 'Ciudad'
        ], 'Falta informacion de cliente');

        validar_campos_obligatorios($venta, [
            'cod_vehiculo' => 'Código del vehículo',
            'placa' => 'Placa',
            'marca' => 'Marca',
            'modelo' => 'Modelo',
            'tipo' => 'Tipo de vehículo',
            'chasis' => 'Chasis',
            'motor' => 'Motor',
            'color' => 'Color',
            'anio' => 'Año',
            'combustible' => 'Combustible',
            'cilindrada' => 'Cilindrada'
        ], 'Falta informacion del vehículo');

        /* ===============================
           2️⃣ DATOS DE LA TIENDA
        =============================== */
        $datos_tienda = sql_select("
            SELECT 
                representante_legal, 
                representante_identidad, 
                nombre, 
                departamento,
                abr_ciudad,
                CASE 
                    WHEN abr_ciudad = 'SPS' THEN 'San Pedro Sula'
                    WHEN abr_ciudad = 'TGU' THEN 'Tegucigalpa'
                    ELSE abr_ciudad
                END AS ciudad_nombre
            FROM tienda
            WHERE id = {$venta['id_tienda']}
            LIMIT 1
        ");

        if (!$datos_tienda || $datos_tienda->num_rows === 0) {
            throw new Exception("Tienda no encontrada");
        }

        $tienda = $datos_tienda->fetch_assoc();

        /* ===============================
           3️⃣ ANULAR CONTRATOS ANTERIORES
        =============================== */
        sql_update("
            UPDATE ventas_contratos
            SET estado = 'ANULADO'
            WHERE id_venta = $id_venta
        ");

        sql_update("
            UPDATE ventas_contratos_detalle
            SET estado = 'ANULADO',
                accion = 'ANULADO'
            WHERE id_venta = $id_venta
        ");

        /* ===============================
           4️⃣ CORRELATIVO
        =============================== */
        $datos_corr = sql_select("
            SELECT id, correlativo_actual
            FROM venta_correlativo_contrato
            FOR UPDATE
        ");

        if (!$datos_corr || $datos_corr->num_rows === 0) {
            throw new Exception("No existe correlativo");
        }

        $corr = $datos_corr->fetch_assoc();
        $nuevoCorrelativo = $corr['correlativo_actual'] + 1;

        sql_update("
            UPDATE venta_correlativo_contrato
            SET correlativo_actual = $nuevoCorrelativo
            WHERE id = {$corr['id']}
        ");

        /* ===============================
           5️⃣ NÚMERO DE CONTRATO
        =============================== */
        $anio = date('Y');
        //$anio = date('y'); //26
        $correlativo5 = str_pad($nuevoCorrelativo, 5, '0', STR_PAD_LEFT);
        $letrasUsuario =
            strtoupper(substr($nombreUsuario, 0, 1)) .
            strtoupper(substr($apellidoUsuario, 0, 1));

        $numeroContrato = "{$tienda['abr_ciudad']}-{$anio}-{$correlativo5}-{$letrasUsuario}";

        /* ===============================
           6️⃣ INSERTAR CONTRATO
        =============================== */
        sql_insert("
            INSERT INTO ventas_contratos
            (id_venta,tipo_contrato, correlativo, numero_contrato, estado, creado_por)
            VALUES
            ($id_venta, $tipo_contrato, $nuevoCorrelativo, '$numeroContrato', 'ACTIVO', '$usuarioSistema')
        ");

        $resId = sql_select("SELECT LAST_INSERT_ID() AS id");
        $idContrato = $resId->fetch_assoc()['id'];

        /* ===============================
           7️⃣ JSON CONTRACTUAL
        =============================== */
        date_default_timezone_set('America/Tegucigalpa');

        $meses = [
            1 => 'enero',
            2 => 'febrero',
            3 => 'marzo',
            4 => 'abril',
            5 => 'mayo',
            6 => 'junio',
            7 => 'julio',
            8 => 'agosto',
            9 => 'septiembre',
            10 => 'octubre',
            11 => 'noviembre',
            12 => 'diciembre'
        ];

        $precioVenta = (float) $venta['precio_venta'];
        $primaVenta = (float) $venta['prima_venta'];


        try {
            $contratoJson = json_encode([
                // tu array completo
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

            echo "OK";
        } catch (JsonException $e) {
            echo $e->getMessage();
        }


        try {
            $contratoJson = json_encode([
                'representante' => [
                    'nombre' => $tienda['representante_legal'],
                    'identidad' => $tienda['representante_identidad'],
                    'ciudad' => $tienda['ciudad_nombre'],
                    'departamento' => $tienda['departamento']
                ],
                'cliente' => [
                    'nombre' => $venta['cliente_nombre'],
                    'identidad' => $venta['identidad_cliente'],
                    'codigo' => $venta['codigo_cliente'],
                    'direccion' => $venta['direccion_cliente'],
                    'telefono' => $venta['telefono_cliente'],
                    'nacionalidad' => $venta['nacionalidad_venta'],
                    //'ciudad' => $venta['ciudad_venta'],
                    //'departamento' => $venta['departamento_venta'],
                    'tipo_documento_ident_venta' => $venta['tipo_documento_ident_venta'],
                    'ciudad' => $venta['ciudad_venta']

                ],
                'precios' => [
                    'precio_venta' => $precioVenta,
                    'precio_venta_letras' => numeroALetras($precioVenta),
                    'prima_venta' => $primaVenta,
                    'prima_venta_letras' => numeroALetras($primaVenta)
                ],
                'vehiculo' => [
                    'codigo' => $venta['cod_vehiculo'],
                    'placa' => $venta['placa'],
                    'marca' => $venta['marca'],
                    'modelo' => $venta['modelo'],
                    'tipo' => $venta['tipo'],
                    'chasis' => $venta['chasis'],
                    'motor' => $venta['motor'],
                    //'color' => $venta['color'],
                    'color' => preg_replace('/\s+/', ' ', trim($venta['color'])),

                    'anio' => $venta['anio'],
                    'cilindraje' => $venta['cilindrada'],
                    'combustible' => $venta['combustible']
                ],
                'fecha' => [
                    'dia' => date('j'),
                    'mes' => (int) date('n'),
                    'anio' => date('Y')
                ],
                'datos_juridicos' => [
                    'representante_legal' => $venta['representante_legal_persona_juridica'] ?? '',
                    'representante_legal_identidad' => $venta['representante_legal_identidad'] ?? '',
                    'representante_legal_profesion' => $venta['representante_legal_profesion'] ?? '',
                    'representante_legal_direccion' => $venta['representante_legal_direccion'] ?? ''
                ],
                'meta' => [
                    'id_contrato' => $idContrato,
                    'id_venta' => $id_venta,
                    'numero_contrato' => $numeroContrato,
                    'correlativo' => $nuevoCorrelativo,
                    'usuario' => $usuarioSistema,
                    'creado_en' => date('Y-m-d H:i:s')
                ]
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        } catch (JsonException $e) {
            $error = "ERROR: " . $e->getMessage();
            $temp = 1;
        }

        /*         sql_insert("
                    INSERT INTO ventas_contratos_detalle
                    (id_contrato, tipo_contrato, id_venta, accion, usuario, estado, datos_json)
                    VALUES
                    ($idContrato, $tipo_contrato, $id_venta, 'CREACION', '$usuarioSistema', 'ACTIVO', '$contratoJson')
                "); */

        //$contratoJsonSafe = addslashes($contratoJson);
        //$usuarioSistemaSafe = addslashes($usuarioSistema);

        $contratoJsonSafe = str_replace("'", "''", $contratoJson);
        $usuarioSistemaSafe = str_replace("'", "''", $usuarioSistema);

        sql_insert("
                INSERT INTO ventas_contratos_detalle
                (id_contrato, tipo_contrato, id_venta, accion, usuario, estado, datos_json)
                VALUES
                ($idContrato, $tipo_contrato, $id_venta, 'CREACION', '$usuarioSistemaSafe', 'ACTIVO', '$contratoJsonSafe')
            ");

        sql_update("COMMIT");

        return $sologuardar
            ? true
            : [
                'ok' => true,
                'id_contrato' => $idContrato,
                'numero_contrato' => $numeroContrato
            ];

    } catch (Exception $e) {

        sql_update("ROLLBACK");

        return $sologuardar
            ? false
            : [
                'ok' => false,
                'error' => $e->getMessage()
            ];
    }
}

function anularContratoVenta_old(
    int $id_venta,
    string $usuarioSistema
) {
    try {

        sql_update("START TRANSACTION");

        // Validar contrato
        $resContrato = sql_select("
            SELECT id_contrato, id_venta, estado
            FROM ventas_contratos
            WHERE estado = 'ACTIVO'
            and id_venta = $id_venta
            FOR UPDATE
        ");

        if (!$resContrato || $resContrato->num_rows === 0) {
            throw new Exception("no existe contrato para anular");
        }

        $contrato = $resContrato->fetch_assoc();

        /*         if ($contrato['estado'] !== 'ACTIVO') {
                    throw new Exception("Solo se pueden anular contratos activos");
                } */

        // Anular contrato principal
        sql_update("
            UPDATE ventas_contratos
            SET estado = 'ANULADO', 
                anulado_por = '$usuarioSistema',
                fecha_anulacion = NOW()
            WHERE id_contrato = {$contrato['id_contrato']}
        ");

        // Anular detalle del contrato
        sql_update("
            UPDATE ventas_contratos_detalle
            SET estado = 'ANULADO',
                accion = 'ANULACION',
                anulado_por = '$usuarioSistema',
                fecha_anulacion = NOW()
            WHERE id_contrato = {$contrato['id_contrato']}
              AND estado = 'ACTIVO'
        ");

        sql_update("COMMIT");

        return [
            'ok' => true,
            'message' => 'Contrato anulado correctamente'
        ];

    } catch (Exception $e) {

        sql_update("ROLLBACK");

        return [
            'ok' => false,
            'error' => $e->getMessage()
        ];
    }
}

function convertirDocxAPdf_old(string $docxPath): string
{
    try {

        appLog('--- convertirDocxAPdf INICIO ---');
        appLog('DOCX: ' . $docxPath);

        if (!file_exists($docxPath)) {
            appLog('ERROR: DOCX no existe');
            throw new RuntimeException('Archivo DOCX no encontrado');
        }

        $tmpDir = sys_get_temp_dir();
        appLog('TMP DIR: ' . $tmpDir);

        $soffice = getSofficeCommandProd();//descomentar para produccion

        //$soffice = getSofficeCommandDev();//comentar para produccion

        appLog('SOFFICE: ' . $soffice);

        // Construir comando para convertir DOCX a PDF y agrego nueva logica de entorno al comando para evitar problemas de permisos en /tmp
        $cmd = $soffice . ' --headless --convert-to pdf --outdir ' .
            escapeshellarg($tmpDir) . ' ' .
            escapeshellarg($docxPath) . ' 2>&1';

        appLog('CMD: ' . $cmd);

        exec($cmd, $output, $code);

        appLog('RETURN CODE: ' . $code);
        appLog('OUTPUT: ' . implode(' | ', $output));

        if ($code !== 0) {
            throw new RuntimeException('LibreOffice falló al convertir');
        }

        $files = glob($tmpDir . '/*.pdf');
        $pdfPath = end($files);

        appLog('PDF DETECTADO: ' . $pdfPath);

        if (!$pdfPath || !file_exists($pdfPath)) {
            throw new RuntimeException('No se encontró el PDF generado');
        }


        appLog('PDF ESPERADO: ' . $pdfPath);

        if (!file_exists($pdfPath)) {
            throw new RuntimeException('El PDF no fue generado');
        }

        appLog('PDF GENERADO OK');
        appLog('--- convertirDocxAPdf FIN ---');

        return $pdfPath;

    } catch (Throwable $e) {
        appLog('EXCEPTION convertirDocxAPdf: ' . $e->getMessage());
        throw $e; // mantiene el 500 pero ahora con log claro
    }
}

function descargarVentaPDF_old($id_venta, $juridico, $soloValidar = false)
{
    try {
        appLog('===== descargarVentaPDF INICIO =====');

        if (empty($id_venta)) {
            throw new RuntimeException('ID de venta inválido');
        }

        /* =========================
           1️⃣ CONTRATO ACTIVO
        ========================== */
        $resContrato = sql_select("
            SELECT datos_json
            FROM ventas_contratos_detalle
            WHERE id_venta = $id_venta
              AND estado = 'ACTIVO'
            ORDER BY id DESC
            LIMIT 1
        ");

        if (!$resContrato || $resContrato->num_rows === 0) {
            throw new RuntimeException('Contrato activo no encontrado');
        }

        $data = json_decode(
            $resContrato->fetch_assoc()['datos_json'],
            true
        );

        if (!$data) {
            throw new RuntimeException('JSON del contrato inválido');
        }

        // 🔹 Modo AJAX (solo validar)
        if ($soloValidar === true) {
            return [
                'ok' => true,
                'numero_contrato' => $data['meta']['numero_contrato']
            ];
        }

        /* =========================
           2️⃣ TEMPLATE DOCX
        ========================== */
        //$templatePath = __DIR__ . '/../plantillas/venta_contrato_vehiculo.docx';

        if ($juridico) {
            $templatePath = __DIR__ . '/../plantillas/venta_contrato_vehiculo_PJ_v2.docx';
        } else {
            $templatePath = __DIR__ . '/../plantillas/venta_contrato_vehiculo_PN_v2.docx';
        }


        if (!file_exists($templatePath)) {
            throw new RuntimeException('Template DOCX no encontrado');
        }

        $template = new TemplateProcessor($templatePath);

        /* =========================
           3️⃣ REEMPLAZOS (DESDE JSON)
        ========================== */

        //correlativo
        $template->setValue('CORRELATIVO', $data['meta']['numero_contrato']);


        // Representante
        $template->setValue('REPRESENTANTE_LEGAL', $data['representante']['nombre']);
        $template->setValue('R_IDENTIDAD', $data['representante']['identidad']);

        //$template->setValue('CIUDAD', $data['representante']['ciudad']);

        //$template->setValue('DEPARTAMENTO', $data['representante']['departamento']);



        //datos globales
        $template->setValue('PROFESION_COMPRADOR', $data['datos_juridicos']['representante_legal_profesion']);
        $template->setValue('NACIONALIDAD', $data['cliente']['nacionalidad']);

        //$template->setValue('CIUDAD', $data['cliente']['ciudad']);


        $template->setValue('CIUDAD_C', $data['cliente']['ciudad']);


        //$template->setValue('DEPARTAMENTO', $data['cliente']['departamento']);

        $template->setValue('CIUDAD', $data['representante']['ciudad']);
        $template->setValue('DEPARTAMENTO', $data['representante']['departamento']);



        if ($juridico) {
            if ($data['cliente']['tipo_documento_ident_venta'] == 'dni') {
                $desc = 'con documento nacional de identificacion numero ' . $data['datos_juridicos']['representante_legal_identidad'];
                $template->setValue('DESC_DOCUMENTO', $desc);
            } else if ($data['cliente']['tipo_documento_ident_venta'] == 'pasaporte') {
                $desc = 'con pasaporte numero ' . $data['datos_juridicos']['representante_legal_identidad'];
                $template->setValue('DESC_DOCUMENTO', $desc);
            } else if ($data['cliente']['tipo_documento_ident_venta'] == 'carnet_residente') {
                $desc = 'con carnet de residente numero ' . $data['datos_juridicos']['representante_legal_identidad'];
                $template->setValue('DESC_DOCUMENTO', $desc);
            }

        } else {
            if ($data['cliente']['tipo_documento_ident_venta'] == 'dni') {
                $desc = 'con documento nacional de identificacion numero ' . $data['cliente']['identidad'];
                $template->setValue('DESC_DOCUMENTO', $desc);
            } else if ($data['cliente']['tipo_documento_ident_venta'] == 'pasaporte') {
                $desc = 'con pasaporte numero ' . $data['cliente']['identidad'];
                $template->setValue('DESC_DOCUMENTO', $desc);
            } else if ($data['cliente']['tipo_documento_ident_venta'] == 'carnet_residente') {
                $desc = 'con carnet de residente numero ' . $data['cliente']['identidad'];
                $template->setValue('DESC_DOCUMENTO', $desc);
            }

        }

        //datos juridicos
        $template->setValue('R_LEGAL_J', $data['datos_juridicos']['representante_legal']);
        $template->setValue('R_LEGAL_PROFESION_J', $data['datos_juridicos']['representante_legal_profesion']);
        $template->setValue('R_LEGAL_DENTIDAD_J', $data['datos_juridicos']['representante_legal_identidad']);
        $template->setValue('R_LEGAL_DIR', $data['datos_juridicos']['representante_legal_direccion']);
        //datos cliente juridico
        $template->setValue('NOMBRE_EMPRESA_J', $data['cliente']['nombre']);
        $template->setValue('EMPRESA_RTN_J', $data['cliente']['identidad']);
        $template->setValue('COD_CLIENTE_EMPRESA_J', $data['cliente']['codigo']);
        $template->setValue('EMPRESA_TELEFONO', $data['cliente']['telefono']);


        // Cliente
        $template->setValue('CLIENTE', $data['cliente']['nombre']);
        $template->setValue('IDENTIDAD_CLIENTE', $data['cliente']['identidad']);
        $template->setValue('CODIGO_CLIENTE', $data['cliente']['codigo']);
        $template->setValue('DIRECCION_CLIENTE', $data['cliente']['direccion']);
        $template->setValue('TELEFONO_CLIENTE', $data['cliente']['telefono']);




        // Precios
        $template->setValue(
            'PRECIO_VENTA',
            number_format($data['precios']['precio_venta'], 2, '.', ',')
        );
        $template->setValue(
            'PRECIO_VENTA_LETRAS',
            $data['precios']['precio_venta_letras']
        );

        $template->setValue(
            'PRIMA_VENTA',
            number_format($data['precios']['prima_venta'], 2, '.', ',')
        );
        $template->setValue(
            'PRIMA_VENTA_LETRAS',
            $data['precios']['prima_venta_letras']
        );

        // Vehículo
        $template->setValue('CODIGO_VEHICULO', $data['vehiculo']['codigo']);
        $template->setValue('PLACA', $data['vehiculo']['placa']);
        $template->setValue('MARCA', $data['vehiculo']['marca']);
        $template->setValue('MODELO', $data['vehiculo']['modelo']);
        $template->setValue('TIPO', $data['vehiculo']['tipo']);
        $template->setValue('CHASIS', $data['vehiculo']['chasis']);
        $template->setValue('MOTOR', $data['vehiculo']['motor']);
        $template->setValue('COLOR', $data['vehiculo']['color']);
        $template->setValue('ANIO', $data['vehiculo']['anio']);
        $template->setValue('CILINDRAJE', $data['vehiculo']['cilindraje']);
        $template->setValue('COMBUSTIBLE', $data['vehiculo']['combustible']);

        // Fecha contractual (congelada)
        $template->setValue('DIAS', $data['fecha']['dia']);
        $template->setValue('MES', $data['fecha']['mes']);
        $template->setValue('ANIO_ACTUAL', $data['fecha']['anio']);

        $template->setValue('DIAS_LETRAS', FechanumeroALetras((int) $data['fecha']['dia']));
        $template->setValue('MES_LETRAS', mesEnLetras((int) $data['fecha']['mes']));
        $template->setValue('ANIO_LETRAS', FechanumeroALetras((int) $data['fecha']['anio']));

        appLog('Template procesado desde JSON');

        /* =========================
           4️⃣ GENERAR DOCX
        ========================== */
        $tmpDir = sys_get_temp_dir();

        $tmpDocx = $tmpDir . '/contrato_' . $id_venta . '_' . time() . '.docx';

        $template->saveAs($tmpDocx);

        if (!file_exists($tmpDocx)) {
            throw new RuntimeException('No se pudo generar el DOCX');
        }

        /* =========================
           5️⃣ CONVERTIR A PDF
        ========================== */
        $pdfPath = convertirDocxAPdf($tmpDocx);

        if (!file_exists($pdfPath)) {
            throw new RuntimeException('No se pudo generar el PDF');
        }

        /* =========================
           6️⃣ DESCARGA
        ========================== */
        if (ob_get_length()) {
            ob_end_clean();
        }

        header('Content-Type: application/pdf');
        header(
            'Content-Disposition: attachment; filename="Contrato_' .
            $data['meta']['numero_contrato'] . '.pdf"'
        );
        header('Content-Length: ' . filesize($pdfPath));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');

        readfile($pdfPath);

        unlink($tmpDocx);
        unlink($pdfPath);

        exit;

    } catch (Throwable $e) {

        appLog('ERROR descargarVentaPDF: ' . $e->getMessage());

        return [
            'ok' => false,
            'error' => $e->getMessage()
        ];
    }
}

function descargarVentaPDFReimpresion_old($id_contrato, $reimpresion, $juridico, $soloValidar = false)
{
    try {
        appLog('===== descargarVentaPDF INICIO =====');

        if (empty($id_contrato)) {
            throw new RuntimeException('ID de venta inválido');
        }

        /* =========================
           1️⃣ CONTRATO ACTIVO
        ========================== */
        $resContrato = sql_select("
            SELECT datos_json
            FROM ventas_contratos_detalle
            WHERE id = $id_contrato
            ORDER BY id DESC
            LIMIT 1
        ");

        if (!$resContrato || $resContrato->num_rows === 0) {
            throw new RuntimeException('Contrato activo no encontrado');
        }

        $data = json_decode(
            $resContrato->fetch_assoc()['datos_json'],
            true
        );

        if (!$data) {
            throw new RuntimeException('JSON del contrato inválido');
        }

        // 🔹 Modo AJAX (solo validar)
        if ($soloValidar === true) {
            return [
                'ok' => true,
                'numero_contrato' => $data['meta']['numero_contrato']
            ];
        }

        /* =========================
           2️⃣ TEMPLATE DOCX
        ========================== */
        //$templatePath = __DIR__ . '/../plantillas/venta_contrato_vehiculo.docx';

        if ($reimpresion == 1) {
            if ($juridico) {
                $templatePath = __DIR__ . '/../plantillas/venta_contrato_vehiculo_PJ_NULO_v2.docx';
            } else {
                $templatePath = __DIR__ . '/../plantillas/venta_contrato_vehiculo_PN_NULO_v2.docx';
            }
        } else {
            if ($juridico) {
                $templatePath = __DIR__ . '/../plantillas/venta_contrato_vehiculo_PJ_v2.docx';
            } else {
                $templatePath = __DIR__ . '/../plantillas/venta_contrato_vehiculo_PN_v2.docx';
            }
        }




        if (!file_exists($templatePath)) {
            throw new RuntimeException('Template DOCX no encontrado');
        }

        $template = new TemplateProcessor($templatePath);

        /* =========================
           3️⃣ REEMPLAZOS (DESDE JSON)
        ========================== */

        //correlativo
        $template->setValue('CORRELATIVO', $data['meta']['numero_contrato']);


        // Representante
        $template->setValue('REPRESENTANTE_LEGAL', $data['representante']['nombre']);
        $template->setValue('R_IDENTIDAD', $data['representante']['identidad']);

        //$template->setValue('CIUDAD', $data['representante']['ciudad']);

        //$template->setValue('DEPARTAMENTO', $data['representante']['departamento']);



        //datos globales
        $template->setValue('PROFESION_COMPRADOR', $data['datos_juridicos']['representante_legal_profesion']);
        $template->setValue('NACIONALIDAD', $data['cliente']['nacionalidad']);

        //$template->setValue('CIUDAD', $data['cliente']['ciudad']);


        $template->setValue('CIUDAD_C', $data['cliente']['ciudad']);


        //$template->setValue('DEPARTAMENTO', $data['cliente']['departamento']);

        $template->setValue('CIUDAD', $data['representante']['ciudad']);
        $template->setValue('DEPARTAMENTO', $data['representante']['departamento']);



        if ($juridico) {
            if ($data['cliente']['tipo_documento_ident_venta'] == 'dni') {
                $desc = 'con documento nacional de identificacion numero ' . $data['datos_juridicos']['representante_legal_identidad'];
                $template->setValue('DESC_DOCUMENTO', $desc);
            } else if ($data['cliente']['tipo_documento_ident_venta'] == 'pasaporte') {
                $desc = 'con pasaporte numero ' . $data['datos_juridicos']['representante_legal_identidad'];
                $template->setValue('DESC_DOCUMENTO', $desc);
            } else if ($data['cliente']['tipo_documento_ident_venta'] == 'carnet_residente') {
                $desc = 'con carnet de residente numero ' . $data['datos_juridicos']['representante_legal_identidad'];
                $template->setValue('DESC_DOCUMENTO', $desc);
            }

        } else {
            if ($data['cliente']['tipo_documento_ident_venta'] == 'dni') {
                $desc = 'con documento nacional de identificacion numero ' . $data['cliente']['identidad'];
                $template->setValue('DESC_DOCUMENTO', $desc);
            } else if ($data['cliente']['tipo_documento_ident_venta'] == 'pasaporte') {
                $desc = 'con pasaporte numero ' . $data['cliente']['identidad'];
                $template->setValue('DESC_DOCUMENTO', $desc);
            } else if ($data['cliente']['tipo_documento_ident_venta'] == 'carnet_residente') {
                $desc = 'con carnet de residente numero ' . $data['cliente']['identidad'];
                $template->setValue('DESC_DOCUMENTO', $desc);
            }

        }

        //datos juridicos
        $template->setValue('R_LEGAL_J', $data['datos_juridicos']['representante_legal']);
        $template->setValue('R_LEGAL_PROFESION_J', $data['datos_juridicos']['representante_legal_profesion']);
        $template->setValue('R_LEGAL_DENTIDAD_J', $data['datos_juridicos']['representante_legal_identidad']);
        $template->setValue('R_LEGAL_DIR', $data['datos_juridicos']['representante_legal_direccion']);
        //datos cliente juridico
        $template->setValue('NOMBRE_EMPRESA_J', $data['cliente']['nombre']);
        $template->setValue('EMPRESA_RTN_J', $data['cliente']['identidad']);
        $template->setValue('COD_CLIENTE_EMPRESA_J', $data['cliente']['codigo']);
        $template->setValue('EMPRESA_TELEFONO', $data['cliente']['telefono']);


        // Cliente
        $template->setValue('CLIENTE', $data['cliente']['nombre']);
        $template->setValue('IDENTIDAD_CLIENTE', $data['cliente']['identidad']);
        $template->setValue('CODIGO_CLIENTE', $data['cliente']['codigo']);
        $template->setValue('DIRECCION_CLIENTE', $data['cliente']['direccion']);
        $template->setValue('TELEFONO_CLIENTE', $data['cliente']['telefono']);




        // Precios
        $template->setValue(
            'PRECIO_VENTA',
            number_format($data['precios']['precio_venta'], 2, '.', ',')
        );
        $template->setValue(
            'PRECIO_VENTA_LETRAS',
            $data['precios']['precio_venta_letras']
        );

        $template->setValue(
            'PRIMA_VENTA',
            number_format($data['precios']['prima_venta'], 2, '.', ',')
        );
        $template->setValue(
            'PRIMA_VENTA_LETRAS',
            $data['precios']['prima_venta_letras']
        );

        // Vehículo
        $template->setValue('CODIGO_VEHICULO', $data['vehiculo']['codigo']);
        $template->setValue('PLACA', $data['vehiculo']['placa']);
        $template->setValue('MARCA', $data['vehiculo']['marca']);
        $template->setValue('MODELO', $data['vehiculo']['modelo']);
        $template->setValue('TIPO', $data['vehiculo']['tipo']);
        $template->setValue('CHASIS', $data['vehiculo']['chasis']);
        $template->setValue('MOTOR', $data['vehiculo']['motor']);
        $template->setValue('COLOR', $data['vehiculo']['color']);
        $template->setValue('ANIO', $data['vehiculo']['anio']);
        $template->setValue('CILINDRAJE', $data['vehiculo']['cilindraje']);
        $template->setValue('COMBUSTIBLE', $data['vehiculo']['combustible']);

        // Fecha contractual (congelada)
        $template->setValue('DIAS', $data['fecha']['dia']);
        $template->setValue('MES', $data['fecha']['mes']);
        $template->setValue('ANIO_ACTUAL', $data['fecha']['anio']);

        $template->setValue('DIAS_LETRAS', FechanumeroALetras((int) $data['fecha']['dia']));
        $template->setValue('MES_LETRAS', mesEnLetras((int) $data['fecha']['mes']));
        $template->setValue('ANIO_LETRAS', FechanumeroALetras((int) $data['fecha']['anio']));

        appLog('Template procesado desde JSON');

        /* =========================
           4️⃣ GENERAR DOCX
        ========================== */
        $tmpDir = sys_get_temp_dir();
        $tmpDocx = $tmpDir . '/contrato_' . $id_contrato . '_' . time() . '.docx';

        $template->saveAs($tmpDocx);

        if (!file_exists($tmpDocx)) {
            throw new RuntimeException('No se pudo generar el DOCX');
        }

        /* =========================
           5️⃣ CONVERTIR A PDF
        ========================== */
        $pdfPath = convertirDocxAPdf($tmpDocx);

        if (!file_exists($pdfPath)) {
            throw new RuntimeException('No se pudo generar el PDF');
        }

        /* =========================
           6️⃣ DESCARGA
        ========================== */
        if (ob_get_length()) {
            ob_end_clean();
        }

        header('Content-Type: application/pdf');
        header(
            'Content-Disposition: attachment; filename="Contrato_' .
            $data['meta']['numero_contrato'] . '.pdf"'
        );
        header('Content-Length: ' . filesize($pdfPath));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');

        readfile($pdfPath);

        unlink($tmpDocx);
        unlink($pdfPath);

        exit;

    } catch (Throwable $e) {

        appLog('ERROR descargarVentaPDF: ' . $e->getMessage());

        return [
            'ok' => false,
            'error' => $e->getMessage()
        ];
    }
}

function validar_campos_obligatorios($data, $campos, $titulo = 'Faltan campos obligatorios')
{
    $faltantes = [];

    foreach ($campos as $campo => $nombre) {
        if (!isset($data[$campo]) || trim($data[$campo]) === '') {
            $faltantes[] = "• " . $nombre;
        }
    }

    if (!empty($faltantes)) {
        $mensaje = $titulo . ":\n" . implode("\n", $faltantes);
        throw new Exception($mensaje);
    }
}


if (isset($_REQUEST['r'])) {
    $nuevo = $_REQUEST['r'];
} else {
    $nuevo = "N";
}
if ($nuevo == 'N') {
    pagina_permiso(170);
} else {
    pagina_permiso(167);
}

//Condicion para anular contrato
if (isset($_GET['a']) && $_GET['a'] === 'anularcontrato') {
    $id = isset($_REQUEST['id']) ? intval($_REQUEST['id']) : 0;

    $id_venta = isset($_GET['id']) ? intval($_GET['id']) : 0;
    $numeroVenta = isset($_GET['numeroVenta']) ? intval($_GET['numeroVenta']) : 0;

    if ($id_venta > 0) {
        $id = $id_venta;

    } elseif ($numeroVenta > 0) {

        $res = sql_select("SELECT id FROM ventas WHERE numero = $numeroVenta LIMIT 1");

        if ($res && $row = $res->fetch_assoc()) {
            $id = intval($row['id']);
        } else {
            $id = 0; // no encontró
        }

    } else {
        $id = 0; // no vino nada
    }

    $id_usuario = intval($_SESSION['usuario_id']);

    $resUser = sql_select("
            SELECT
                u.usuario
            FROM usuario u
            WHERE u.id = $id_usuario
            LIMIT 1
        ");

    $user = $resUser->fetch_assoc();

    $usuarioSistema = $user['usuario'];

    $resp = anularContratoVenta($id, $usuarioSistema);

    header('Content-Type: application/json');
    echo json_encode($resp);
    exit;
}

//Condicion para contrato actual
if (isset($_GET['a']) && $_GET['a'] === 'actcontrato') {
    //$id = isset($_REQUEST['id']) ? intval($_REQUEST['id']) : 0;
    $id = 0;
    $id_venta = isset($_GET['id']) ? intval($_GET['id']) : 0;
    $numeroVenta = isset($_GET['numeroVenta']) ? intval($_GET['numeroVenta']) : 0;

    if ($id_venta > 0) {
        $id = $id_venta;

    } elseif ($numeroVenta > 0) {

        $res = sql_select("SELECT id FROM ventas WHERE numero = $numeroVenta LIMIT 1");

        if ($res && $row = $res->fetch_assoc()) {
            $id = intval($row['id']);
        } else {
            $id = 0; // no encontró
        }

    } else {
        $id = 0; // no vino nada
    }




    $persona_juridica = isset($_REQUEST['persona_juridica']) ? (bool) $_REQUEST['persona_juridica'] : false;
    $id_usuario = $_SESSION['usuario_id'];



    $id_usuario = intval($_SESSION['usuario_id']);

    $resUser = sql_select("
            SELECT
                u.usuario,
                u.nombre,
                u.tienda_id,
                t.rentworks_almacen AS tienda_nombre
            FROM usuario u
            LEFT JOIN tienda_agencia t ON u.tienda_id = t.tienda_id
            WHERE u.id = $id_usuario
            LIMIT 1
        ");

    $user = $resUser->fetch_assoc();

    $partes = explode(' ', trim($user['nombre']), 2);

    $nombreUsuario = $partes[0];
    $apellidoUsuario = $partes[1] ?? '';
    //$ubicacion = strtoupper(trim($user['tienda_nombre']));
    $usuarioSistema = $user['usuario'];

    $resp = generarContratoVenta(
        $id,
        $nombreUsuario,
        $apellidoUsuario,
        $usuarioSistema,
        $persona_juridica
    );

    header('Content-Type: application/json');

    // 🔥 limpia absolutamente todo buffer
    while (ob_get_level()) {
        ob_end_clean();
    }

    echo json_encode($resp);
    exit;
}

//ajax para detectar si un estado puede generar contrato o no
if (isset($_GET['a']) && $_GET['a'] === 'check_generar_contrato') {

    $estado = intval($_GET['estado']);

    $resEstado = sql_select("
        SELECT generar_contrato
        FROM ventas_estado
        WHERE id = $estado
    ");

    if ($resEstado && $resEstado->num_rows > 0) {

        $rowEstado = $resEstado->fetch_assoc();

        echo json_encode([
            'ok' => true,
            'generar_contrato' => (int) $rowEstado['generar_contrato']
        ]);
        exit;
    }

    echo json_encode([
        'ok' => false,
        'error' => 'Estado no encontrado'
    ]);
    exit;
}

// VALIDAR (AJAX)
if (isset($_GET['a']) && $_GET['a'] === 'print_check') {
    //$id = intval($_GET['id']);

    $id = 0;

    $id_venta = isset($_GET['id']) ? intval($_GET['id']) : 0;
    $numeroVenta = isset($_GET['numeroVenta']) ? intval($_GET['numeroVenta']) : 0;

    if ($id_venta > 0) {
        $id = $id_venta;

    } elseif ($numeroVenta > 0) {

        $res = sql_select("SELECT id FROM ventas WHERE numero = $numeroVenta LIMIT 1");

        if ($res && $row = $res->fetch_assoc()) {
            $id = intval($row['id']);
        } else {
            $id = 0; // no encontró
        }

    } else {
        $id = 0; // no vino nada
    }


    $id_contrato = intval($_GET['id_contrato']);

    $persona_juridica = isset($_REQUEST['persona_juridica']) ? (bool) $_REQUEST['persona_juridica'] : false;

    //$reimpresion = isset($_REQUEST['reimpresion'])? (bool) $_REQUEST['reimpresion']: false;

    $reimpresion = isset($_REQUEST['reimpresion']) ? (int) $_REQUEST['reimpresion'] : 0;

    if ($reimpresion == 1) {
        echo json_encode(descargarVentaPDFReimpresion($id_contrato, $reimpresion, $persona_juridica, true));
    } else {
        echo json_encode(descargarVentaPDF($id, $persona_juridica, true));
    }


    //echo json_encode(descargarVentaPDF($id,$persona_juridica, true));
    exit;
}

// DESCARGAR CONTRATO DESDE (NAVEGADOR)
if (isset($_GET['a']) && $_GET['a'] === 'print') {
    $id = intval($_GET['id']);
    $id_contrato = intval($_GET['id_contrato']);
    $persona_juridica = isset($_REQUEST['persona_juridica']) ? (bool) $_REQUEST['persona_juridica'] : false;

    //$reimpresion = isset($_REQUEST['reimpresion'])? (bool) $_REQUEST['reimpresion']: false;

    $reimpresion = isset($_REQUEST['reimpresion']) ? (int) $_REQUEST['reimpresion'] : 0;

    if ($reimpresion == 1) {
        descargarVentaPDFReimpresion($id_contrato, $reimpresion, $persona_juridica); // descarga real
    } else {
        descargarVentaPDF($id, $persona_juridica); // descarga real
    }
    exit;
}

//Inicio seteo de accion del formulario
if (isset($_REQUEST['a'])) {
    $accion = $_REQUEST['a'];
} else {
    $accion = "v";
}

//variables para inactivar ciertos objetos solo readonly or disable
$disable_sec1 = ' ';
$disable_sec2 = ' ';

//Para mostrar los datos registrados en la pantalla - ver datos
if ($accion == "v") {
    $cid = 0;
    if (isset($_REQUEST['cid'])) {
        $cid = sanear_int($_REQUEST['cid']);
    }

    $result = sql_select("SELECT ventas.*    
    ,ventas_estado.nombre AS elestado
    ,ventas_estado.generar_contrato AS genera_contrato
    ,ventas_impuestos.nombre AS elimpuesto
    ,ventas_factura.nombre AS lafactura
    ,producto.nombre AS vehiculo
    ,producto.codigo_alterno AS codvehiculo
    ,tienda.nombre AS latienda
    ,entidad.nombre AS cliente_nombre
    ,ventas.persona_juridica
    ,ventas.representante_legal_persona_juridica
    ,ventas.representante_legal_identidad
    ,ventas.representante_legal_profesion
    ,ventas.representante_legal_direccion
    ,ventas.tipo_documento_ident_venta
    ,ventas.nacionalidad_venta
    ,financieras.nombre AS financiera_nombre
    ,financieras_estados.nombre AS financiera_estado_nombre
        FROM ventas
        LEFT OUTER JOIN tienda ON (ventas.id_tienda=tienda.id)        
        LEFT OUTER JOIN producto ON (ventas.id_producto=producto.id)        
        LEFT OUTER JOIN ventas_estado ON (ventas.id_estado=ventas_estado.id)
        LEFT OUTER JOIN ventas_impuestos ON (ventas.id_impuesto=ventas_impuestos.id)
        LEFT OUTER JOIN ventas_factura ON (ventas.id_factura=ventas_factura.id)
        LEFT OUTER JOIN entidad ON (ventas.cliente_id=entidad.id)
        left outer join financieras on (ventas.id_financiera=financieras.id)
        left outer join financieras_estados on (ventas.id_financiera_estado=financieras_estados.id)
    where ventas.id=$cid limit 1");

    if ($result != false) {
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
        }
    }

} // fin leer datos

// Accion de Borrar datos desde el fomulario
if ($accion == "del") {

    $stud_arr[0]["pcode"] = 0;
    $stud_arr[0]["pmsg"] = "Error";
    $stud_arr[0]["pcid"] = 0;

    if (!tiene_permiso(168)) {
        $stud_arr[0]["pmsg"] = "No tiene privilegios para Borrar";
    } else {
        $cid = 0;
        if (isset($_REQUEST['id'])) {
            $cid = intval($_REQUEST["id"]);
        }
        $result = sql_select("SELECT id_estado
        FROM ventas
        where id=$cid limit 1");

        if ($result != false) {
            if ($result->num_rows > 0) {
                $row = $result->fetch_assoc();
                if ($row['id_estado'] <= 20) {
                    sql_delete("DELETE FROM ventas where id=$cid limit 1");
                    $stud_arr[0]["pcode"] = 1;
                    $stud_arr[0]["pmsg"] = "Anulada";
                } else {
                    $stud_arr[0]["pmsg"] = "No puede Borrar porque, la orden ya ha sido completada";
                }
            }
        }

    }

    salida_json($stud_arr);
    exit;
}

//Accion de Eliminar Fotos
if ($accion == "dfoto") {
    $cid = 0;
    $dfoto = 0;
    if (isset($_REQUEST['id'])) {
        $cid = intval($_REQUEST["id"]);
    }
    if (isset($_REQUEST['foto'])) {
        $dfoto = intval($_REQUEST['foto']);
    }
    $id_estado_hist = intval(get_dato_sql("ventas", "id_estado", " where id=$cid"));
    if ($dfoto === 1) {
        //sql_update("UPDATE ventas set foto=null where id=$cid limit 1");
        registrar_historial($cid, $id_estado_hist, 'Eliminacion foto comprobante de pago', 'Comprobante de pago eliminado');
        // Si el comprobante eliminado tenia datos guardados en ventas_comprobantes_pago (banco/fecha/referencia/monto),
        // se dan de baja logica para que dejen de contar en la validacion de duplicados y el usuario pueda volver a subirlo.
        $archivo_borrado = get_dato_sql("ventas", "foto", " where id=$cid");
        if ($archivo_borrado != '') {
            sql_update("UPDATE ventas_comprobantes_pago SET activo=0
                      WHERE id_venta=$cid AND archivo=" . GetSQLValue($archivo_borrado, "text") . " AND activo=1");
        }
    } elseif ($dfoto === 3) {
        registrar_historial($cid, $id_estado_hist, 'Eliminacion archivo expediente', 'Archivo de expediente eliminado');
    } else {
        //sql_update("UPDATE ventas set foto_televentas=null where id=$cid limit 1");
        registrar_historial($cid, $id_estado_hist, 'Eliminacion foto recibo de pago', 'Recibo de pago eliminado');
    }
    $stud_arr[0]["pcode"] = 1;
    $stud_arr[0]["pmsg"] = "Foto eliminada";
    $stud_arr[0]["pcid"] = $cid;
    salida_json($stud_arr);
    exit;
}

// La lectura con IA y el guardado del comprobante de pago (banco/fecha/referencia/monto)
// se manejan en ventas_comprobantes_pago.php (programa aparte, igual que ventas_fotos_web.php).

// Accion de guardar datos
if ($accion == "g") {
    //sleep(3);
    $stud_arr[0]["pcode"] = 0;
    $stud_arr[0]["pmsg"] = "ERROR";

    //Validar
    $verror = "";
    $cid = intval($_REQUEST["id"]);
    //Traer la clase del vehiculo para validar el monto reserva minimo
    try {
        $result = getDataVenta($cid);
        if ($result != false) {
            if ($result->num_rows > 0) {
                $roww = $result->fetch_assoc();
                if (!empty($roww['clase'])) {
                    $datos_clase = getDatosClase($roww['clase']);
                    if ($datos_clase) {
                        $clase_car = $datos_clase['clase'];
                        $prima_venta_clase = $datos_clase['monto_reserva'];
                        $prima_venta_registrada = (float) $roww["prima_venta"] ?? 0.0;
                        //echo "Monto minimo de reserva: " . $prima_venta_clase;
                    }
                }
            }
        }
    } catch (Exception $e) {
        //echo "Error al obtener los datos de la clase del vehículo: " . $e->getMessage();
        $verror .= $e->getMessage();
    }

    //$datos_clase = getDatosClase($row2['clase']);
    $carShopPerfil = "";
    $verror .= validar("Sucursal", $_REQUEST['id_tienda'], "int", true);
    $verror .= validar("Vehiculo", $_REQUEST['id_producto'], "int", true);
    $verror .= validar("Kilomatraje", $_REQUEST['kilometraje'], "int", true);
    $verror .= validar("Cilindraje", $_REQUEST['cilindraje'], "int", true);
    $verror .= validar("Precio Minimo", $_REQUEST['precio_minimo'], "int", true);
    $verror .= validar("Precio Maximo", $_REQUEST['precio_maximo'], "int", true);
    $precio_minimo = intval($_REQUEST['precio_minimo']);
    $precio_maximo = intval($_REQUEST['precio_maximo']);
    $venta_cont_cred = intval($_REQUEST['venta_cont_cred']);


    if ($venta_cont_cred == 2) {
        $verror .= validar("Financiera", $_REQUEST['id_financiera'], "int", true);
        $verror .= validar("Estado Financiera", $_REQUEST['id_financiera_estado'], "int", true);
        $verror .= validar("Asesor Financiera", $_REQUEST['asesor_financiera'], "text", true);
    }

    if ($precio_maximo < $precio_minimo) {
        $verror .= 'Ingrese el precio maximo tiene que ser mayor';
    }
    if ($precio_minimo > $precio_maximo) {
        $verror .= 'Ingrese el precio minimo tiene que ser menor';
    }

    if (es_nulo($cid)) {
        $id_producto = intval($_REQUEST['id_producto']);
        $vehiculo = get_dato_sql("ventas", "count(*)", " where id_producto=" . $id_producto);
        if (!es_nulo($vehiculo)) {
            $verror .= 'Vehiculo ya esta registrado';
        }
    }

    $carShopPerfil = get_dato_sql("usuario", "grupo_id", " WHERE id=" . $_SESSION["usuario_id"]);
    $id_estado = intval($_REQUEST['id_estado']);
    $precio_venta = intval($_REQUEST['precio_venta']);
    $prima_venta = intval($_REQUEST['prima_venta']) ?? 0;
    $prima_raw = $_REQUEST['prima_venta'] ?? 0;
    $descuento_aplicado = isset($_REQUEST['descuento_aplicado']) ? intval($_REQUEST['descuento_aplicado']) : 0;

    $persona_juridica = intval($_REQUEST['persona_juridica']);
    $id_vendedor = intval($_REQUEST['id_vendedor']);
    $id_televentas = intval($_REQUEST['id_televentas']);

    //$id_vendedor=intval(get_dato_sql("ventas","id_vendedor"," where id=".$cid)); 

    //$hola=$genera_contrato;

    $genera_contrato = intval(get_dato_sql("ventas_estado", "generar_contrato", " where id=" . $id_estado));

    //if ($id_estado == 11 || $id_estado == 20) {
    if ($genera_contrato == 1) {

        $client_id_val = isset($_REQUEST['cliente_id'])
            ? (int) $_REQUEST['cliente_id']
            : 0;

        if ($client_id_val <= 0) {
            $verror .= 'Seleccione un cliente. ';
        } else if (empty(trim($_REQUEST['representante_legal_profesion'] ?? ''))) {
            $verror .= 'La profesion u oficio del comprador es obligatoria. ';
        } else if ($id_vendedor <= 0) {
            $verror .= 'Seleccione un vendedor. ';
        }

        /*             if (empty(trim($_REQUEST['ciudad_venta'] ?? ''))) {
                        $verror .= 'Ingrese la ciudad. ';
                    }

                    if (empty(trim($_REQUEST['departamento_venta'] ?? ''))) {
                        $verror .= 'Ingrese el departamento.';
                    } */

        if ($persona_juridica == 1) {

            if (empty(trim($_REQUEST['representante_legal_persona_juridica'] ?? ''))) {

                $verror .= 'El Representante Legal es obligatorio. ';
            } else if (empty(trim($_REQUEST['representante_legal_identidad'] ?? ''))) {

                $verror .= 'La Identidad del Representante Legal es obligatoria. ';
            } else if (empty(trim($_REQUEST['representante_legal_direccion'] ?? ''))) {

                $verror .= 'La direccion del Representante Legal es obligatoria. ';
            }
        }

    }

    $temp = $genera_contrato;

    //if (!es_nulo($cid) && in_array($id_estado, [11, 20], true)) {
    if (!es_nulo($cid) && $genera_contrato == 1) {

        //Tipo de Venta: obligatorio
        if (es_nulo($venta_cont_cred)) {
            $verror .= 'Seleccione el tipo de venta. <br>';
        }
        // Precio: obligatorio
        if (es_nulo($precio_venta)) {
            $verror .= 'Ingrese el precio de venta del vehículo. <br>';
        }

        // Prima: debe ser igual o mayor al parametro de reserva
        if ((trim((string) $prima_raw) === '') || ((float) $prima_raw <= 0)) {
            $verror .= 'Ingrese la prima de venta del vehículo. ';
        }

        if ((float) trim($prima_raw) < (float) $prima_venta_clase) {
            $historial = getDatosHistorial($cid);
            if ($historial) {
                if ((float) trim($prima_raw) < $prima_venta_registrada && !tiene_permiso(201))
                    $verror = "Estas llevando la prima de venta a un valor menor al que ya se habia registrado anteriormente: " . number_format($prima_venta_registrada, 2, '.', ',') . ". <br>";
                else
                    if (trim($prima_raw) < (float) $prima_venta_clase) {
                        //$verror = "La prima venta que estas registrando es menor al de reserva; " . number_format($prima_venta_clase, 2, '.', ',') . '. <br>';
                        if (tiene_permiso(201))
                            $verror = "";
                        else
                            $verror = 'La prima de venta no puede ser menor que la prima mínima de reserva: ' . number_format($prima_venta_clase, 2, '.', ',') . '.';
                    } else
                        $verror = "";
            } else {
                if (tiene_permiso(201))
                    $verror = "";
                else
                    $verror .= 'La prima de venta no puede ser menor que la prima mínima de reserva: ' . number_format($prima_venta_clase, 2, '.', ',') . '. <br>';
            }
        }

        //valida que el precio de venta no sea menor al precio minimo y que no sea mayor al precio maximo      
        if (!es_nulo($precio_venta) && !es_nulo($precio_minimo) && $precio_venta < $precio_minimo) {
            $verror .= 'El precio de venta no puede ser menor al precio mínimo. <br>';
        }

        if (!es_nulo($precio_venta) && !es_nulo($precio_maximo) && $precio_venta > $precio_maximo) {
            $verror .= 'El precio de venta no puede ser mayor al precio máximo. <br>';
        }

        if (es_nulo($venta_cont_cred)) {
            $verror .= 'Seleccione el tipo de venta. <br>';
        }

        if (getContarComprobantes($cid) > 0) {
            if (getTotalComprobantes($cid) < $prima_venta_registrada) {
                $verror .= 'El total de los comprobantes de pago no puede ser menor a la prima de venta. <br>';
                (void)updateComprobantePago($cid);
            }
        }
    }

    /*     if (!es_nulo($cid) && ($id_estado!=20 && $id_estado!=11)){
           if (!es_nulo($precio_venta)||!es_nulo($prima_venta)) { $verror.='Precio de venta y prima solo se ingresan, estado de vendido entregado'; }    
        } */
    $VendedorTele = "";
    $VendedorTele = get_dato_sql("ventas_estado", "foto", " where foto=2 and id=" . $id_estado);

    if ($carShopPerfil == '18') {
        $verror .= validar("Estado", $_REQUEST['id_estado'], "int", true);
        $id_vendedor = intval(get_dato_sql("ventas", "id_vendedor", " where id=" . $cid));
        $id_televentas_ant = intval(get_dato_sql("ventas", "id_televentas", " where id=" . $cid));
        $id_estado_ant = intval(get_dato_sql("ventas", "id_estado", " where id=" . $cid));
        if (!es_nulo($id_vendedor) && $id_vendedor != intval($_REQUEST['id_vendedor']) && $id_estado == 11) {
            $verror .= 'No es posible realizar el cambio de vendedor';
        }
        if ($id_televentas_ant != intval($_REQUEST['id_televentas']) && $id_estado == 11) {
            $verror .= 'No es posible realizar el cambio del vendedor de Televentas';
        }
        if (!es_nulo($id_estado_ant) && ($id_estado_ant == 11 || $id_estado_ant == 17) && ($id_estado !== 11 && $id_estado !== 20)) {
            $verror .= 'No es posible realizar el cambio de estado';
        }
        if (!es_nulo($id_estado_ant) && $id_estado_ant == 17) {
            $VendedorTele = 1;
        }

    }

    $envioCorreo = "";
    $enviar_correo_sin_fotos = "";
    $fotoRegistro = get_dato_sql("ventas_estado", "foto", " where foto>=1 and id=" . $id_estado);
    $envioCorreo = get_dato_sql("ventas_estado", "envio_correo", " where envio_correo=1 and id=" . $id_estado);
    if (!es_nulo($fotoRegistro) && $id_estado == 11) {
        // Antes se validaba que el campo antiguo "foto" (un solo archivo) viniera con valor.
        // Ahora "foto" quedo de solo lectura (los comprobantes nuevos se registran en la tabla
        // ventas_comprobantes_pago, ver ventas_comprobantes_pago.php), asi que se valida que la
        // venta ya tenga al menos un comprobante de pago activo registrado en esa tabla.
        $total_comprobantes = get_dato_sql("ventas_comprobantes_pago", "COUNT(*)", " where id_venta=" . $cid . " and activo=1");
        if (intval($total_comprobantes) <= 0) {
            $verror .= "Debe registrar al menos un comprobante de pago antes de continuar.<br>";
        }
    }

    if (!es_nulo($VendedorTele)) {
        if (es_nulo($id_televentas) || $id_televentas <= 0) {
            $verror .= 'Seleccione un vendedor de televentas';
        }
    }

    if ($verror == "") {
        //Campos
        $sqlcampos = "";


        $nuevoregistro = false;
        $cid = intval($_REQUEST["id"]);
        if (es_nulo($cid)) {
            $nuevoregistro = true;
        }

        $foto_original_comp = $_REQUEST['foto'] ?? '';
        $foto_original_tele = $_REQUEST['foto_televentas'] ?? '';
        $archivo_original_expediente = $_REQUEST['archivo_expediente'] ?? '';

        // FOTO NORMAL
        if ($foto_original_comp !== '') {

            $foto_original_comp = urldecode($foto_original_comp);
            $foto = str_replace(' ', '_', $foto_original_comp);

            $ruta1 = 'uploa_d/' . $foto_original_comp;
            $ruta2 = 'uploa_d/thumbnail/' . $foto_original_comp;
            $nueva1 = 'uploa_d/' . $foto;
            $nueva2 = 'uploa_d/thumbnail/' . $foto;

            if (file_exists($ruta1)) {
                @rename($ruta1, $nueva1);
            }
            if (file_exists($ruta2)) {
                @rename($ruta2, $nueva2);
            }

        }

        // FOTO TELEVENTAS
        if ($foto_original_tele !== '') {

            $foto_original_tele = urldecode($foto_original_tele);
            $foto_televentas = str_replace(' ', '_', $foto_original_tele);

            $ruta3 = 'uploa_d/' . $foto_original_tele;
            $ruta4 = 'uploa_d/thumbnail/' . $foto_original_tele;
            $nueva3 = 'uploa_d/' . $foto_televentas;
            $nueva4 = 'uploa_d/thumbnail/' . $foto_televentas;

            if (file_exists($ruta3)) {
                @rename($ruta3, $nueva3);
            }
            if (file_exists($ruta4)) {
                @rename($ruta4, $nueva4);
            }

        }

        // ARCHIVO EXPEDIENTE   
        if ($archivo_original_expediente !== '') {

            $archivo_original_expediente = urldecode($archivo_original_expediente);
            $archivo_expediente = str_replace(' ', '_', $archivo_original_expediente);

            $ruta5 = 'uploa_d/' . $archivo_original_expediente;
            $ruta6 = 'uploa_d/thumbnail/' . $archivo_original_expediente;
            $nueva5 = 'uploa_d/' . $archivo_expediente;
            $nueva6 = 'uploa_d/thumbnail/' . $archivo_expediente;

            if (file_exists($ruta5)) {
                @rename($ruta5, $nueva5);
            }
            if (file_exists($ruta6)) {
                @rename($ruta6, $nueva6);
            }

        }



        /* if ($foto_original_comp !== '' || $foto_original_tele !== ''){
            $foto_original_comp = urldecode($_REQUEST['foto']);
            $foto_original_tele = urldecode($_REQUEST['foto_televentas']);

            $foto = str_replace(' ', '_', urldecode($_REQUEST["foto"]));
            $foto_televentas = str_replace(' ', '_', urldecode($_REQUEST["foto_televentas"]));

            // Rutas originales
            $ruta1 = 'uploa_d/' . $foto_original_comp;
            $ruta2 = 'uploa_d/thumbnail/' . $foto_original_comp;
            $ruta3 = 'uploa_d/' . $foto_original_tele;
            $ruta4 = 'uploa_d/thumbnail/' . $foto_original_tele;

            // Rutas nuevas
            $nueva1 = 'uploa_d/' . $foto;
            $nueva2 = 'uploa_d/thumbnail/' . $foto;
            $nueva3 = 'uploa_d/' . $foto_televentas;
            $nueva4 = 'uploa_d/thumbnail/' . $foto_televentas;

            // Renombrar
            if (file_exists($ruta1)) {
                rename($ruta1, $nueva1);
            }
            if (file_exists($ruta2)) {
                rename($ruta2, $nueva2);
            }        

            if (file_exists($ruta3)) {
                rename($ruta3, $nueva3);
            }        

            if (file_exists($ruta4)) {
                rename($ruta4, $nueva4);
            }        
        } */

        //$hola=$genera_contrato;

        $genera_contrato = intval(get_dato_sql("ventas_estado", "generar_contrato", " where id=" . $id_estado));

        if (isset($_REQUEST["id_producto"])) {
            $sqlcampos .= "  id_producto =" . GetSQLValue($_REQUEST["id_producto"], "int");
        }
        if (isset($_REQUEST["id_tienda"])) {
            $sqlcampos .= " , id_tienda =" . GetSQLValue($_REQUEST["id_tienda"], "int");
        }
        if (isset($_REQUEST["id_estado"])) {
            $sqlcampos .= " , id_estado =" . GetSQLValue($_REQUEST["id_estado"], "int");
        }


        $estado_nuevo = intval($_REQUEST['id_estado']);


        if (isset($_REQUEST["precio_minimo"])) {
            $sqlcampos .= " , precio_minimo =" . GetSQLValue($_REQUEST["precio_minimo"], "int");
        }
        if (isset($_REQUEST["precio_maximo"])) {
            $sqlcampos .= " , precio_maximo =" . GetSQLValue($_REQUEST["precio_maximo"], "int");
        }
        if (isset($_REQUEST["precio_venta"])) {
            $sqlcampos .= " , precio_venta =" . GetSQLValue($_REQUEST["precio_venta"], "int");
        }
        if (isset($_REQUEST["prima_venta"])) {
            $sqlcampos .= " , prima_venta =" . GetSQLValue($_REQUEST["prima_venta"], "int");
        }
        if (isset($_REQUEST["valor_descuento"])) {
            $sqlcampos .= " , valor_descuento =" . GetSQLValue($_REQUEST["valor_descuento"], "int");
        }
        if (isset($_REQUEST["valor_extras"])) {
            $sqlcampos .= " , valor_extras =" . GetSQLValue($_REQUEST["valor_extras"], "int");
        }

        //if ($persona_juridica == 1 && ($id_estado==11 || $id_estado==20)) {
        if ($persona_juridica == 1 && ($genera_contrato == 1)) {

            if (isset($_REQUEST["persona_juridica"])) {
                $sqlcampos .= " , persona_juridica =" . GetSQLValue($_REQUEST["persona_juridica"], "int");
            }

            $rep_legal = trim($_REQUEST['representante_legal_persona_juridica'] ?? '');
            $rep_id = trim($_REQUEST['representante_legal_identidad'] ?? '');

            $rep_direccion = trim($_REQUEST['representante_legal_direccion'] ?? '');

            $sqlcampos .= " , representante_legal_persona_juridica = "
                . GetSQLValue($rep_legal, "text");

            $sqlcampos .= " , representante_legal_identidad = "
                . GetSQLValue($rep_id, "text");

            $sqlcampos .= " , representante_legal_direccion = "
                . GetSQLValue($rep_direccion, "text");



        } else {

            // Si NO es persona jurídica, limpiamos los campos
            $sqlcampos .= " , persona_juridica =0";
            $sqlcampos .= " , representante_legal_persona_juridica = NULL";
            $sqlcampos .= " , representante_legal_identidad = NULL";
            //$sqlcampos .= " , representante_legal_profesion = NULL";
            $sqlcampos .= " , representante_legal_direccion = NULL";

        }

        if (isset($_REQUEST["kilometraje"])) {
            $sqlcampos .= " , kilometraje =" . GetSQLValue($_REQUEST["kilometraje"], "int");
        }
        if (isset($_REQUEST["cilindraje"])) {
            $sqlcampos .= " , cilindraje =" . GetSQLValue($_REQUEST["cilindraje"], "int");
        }
        if (isset($_REQUEST["trasmision"])) {
            $sqlcampos .= " , trasmision =" . GetSQLValue($_REQUEST["trasmision"], "text");
        }
        if (isset($_REQUEST["id_impuesto"])) {
            $sqlcampos .= " , id_impuesto =" . GetSQLValue($_REQUEST["id_impuesto"], "int");
        }
        if (isset($_REQUEST["id_factura"])) {
            $sqlcampos .= " , id_factura =" . GetSQLValue($_REQUEST["id_factura"], "int");
        }
        if (isset($_REQUEST["id_vendedor"])) {
            $sqlcampos .= " , id_vendedor =" . GetSQLValue($_REQUEST["id_vendedor"], "int");
        }
        if (isset($_REQUEST["id_televentas"])) {
            $sqlcampos .= " , id_televentas =" . GetSQLValue($_REQUEST["id_televentas"], "int");
        }
        if (isset($_REQUEST["observaciones"])) {
            $sqlcampos .= " , observaciones =" . GetSQLValue($_REQUEST["observaciones"], "text");
        }
        if (isset($_REQUEST["tipo_documento_ident_venta"])) {
            $sqlcampos .= " , tipo_documento_ident_venta =" . GetSQLValue($_REQUEST["tipo_documento_ident_venta"], "text");
        }
        if (isset($_REQUEST["nacionalidad_venta"])) {
            $sqlcampos .= " , nacionalidad_venta =" . GetSQLValue($_REQUEST["nacionalidad_venta"], "text");
        }

        //if (isset($_REQUEST["ciudad_venta"])) { $sqlcampos.= " , ciudad_venta =".GetSQLValue($_REQUEST["ciudad_venta"],"text"); } 
        //if (isset($_REQUEST["departamento_venta"])) { $sqlcampos.= " , departamento_venta =".GetSQLValue($_REQUEST["departamento_venta"],"text"); }     
        //if (isset($_REQUEST["foto"])) { $sqlcampos.= " , foto ='$foto'"; } 
        //if (isset($_REQUEST["foto_televentas"])) { $sqlcampos.= " , foto_televentas = '$foto_televentas'"; } 

        if (!empty($_REQUEST["foto"])) {
            $sqlcampos .= " , foto = " . GetSQLValue($_REQUEST["foto"], "text");
        } else {
            $sqlcampos .= " , foto = NULL";
        }

        if (!empty($_REQUEST["foto_televentas"])) {
            $sqlcampos .= " , foto_televentas = " . GetSQLValue($_REQUEST["foto_televentas"], "text");
        } else {
            $sqlcampos .= " , foto_televentas = NULL";
        }

        if (!empty($_REQUEST["archivo_expediente"])) {
            $sqlcampos .= " , archivo_expediente = " . GetSQLValue($_REQUEST["archivo_expediente"], "text");
        } else {
            $sqlcampos .= " , archivo_expediente = NULL";
        }

        if (isset($_REQUEST["reproceso"])) {
            $sqlcampos .= " , reproceso =" . GetSQLValue($_REQUEST["reproceso"], "text");
        }
        if (isset($_REQUEST["oferta"])) {
            $sqlcampos .= " , oferta =" . GetSQLValue($_REQUEST["oferta"], "int");
        }

        if (isset($_REQUEST["venta_cont_cred"])) {
            $sqlcampos .= " , venta_cont_cred =" . GetSQLValue($_REQUEST["venta_cont_cred"], "int");
        }
        if ($venta_cont_cred == 2) {
            if (isset($_REQUEST["id_financiera"])) {
                $sqlcampos .= " , id_financiera =" . GetSQLValue($_REQUEST["id_financiera"], "int");
            }
            if (isset($_REQUEST["id_financiera_estado"])) {
                $sqlcampos .= " , id_financiera_estado =" . GetSQLValue($_REQUEST["id_financiera_estado"], "int");
            }
            if (isset($_REQUEST["asesor_financiera"])) {
                $sqlcampos .= " , asesor_financiera =" . GetSQLValue($_REQUEST["asesor_financiera"], "text");
            }
        } else {
            $sqlcampos .= " , id_financiera = NULL, id_financiera_estado = NULL, asesor_financiera = NULL";
        }

        //$genera_contrato=intval(get_dato_sql("ventas_estado","generar_contrato"," where id=".$id_estado));
        //if($id_estado==11 || $id_estado==20){

        if ($genera_contrato == 1) {
            $rep_profesion = trim($_REQUEST['representante_legal_profesion'] ?? '');
            $sqlcampos .= " , representante_legal_profesion = " . GetSQLValue($rep_profesion, "text");
            if (isset($_REQUEST["cliente_id"])) {
                $sqlcampos .= " , cliente_id =" . GetSQLValue($_REQUEST["cliente_id"], "int");
            }
        } else {
            $sqlcampos .= " , cliente_id =null, representante_legal_profesion = null, ciudad_venta=null,departamento_venta=null";
            if ($id_estado == 5) {
                $sqlcampos .= " , id_vendedor =null, id_televentas = null, id_financiera=null, id_financiera_estado=null, asesor_financiera=null, venta_cont_cred=null, foto=null, foto_televentas=null, observaciones=null";
            }
        }


        if ($nuevoregistro == false) {
            $reproceso = "";
            $nombreReproceso = "";
            if (isset($_REQUEST["reproceso"])) {
                $reproceso = $_REQUEST["reproceso"];
                if (!es_nulo($reproceso)) {
                    switch ($reproceso) {
                        case "1":
                            $nombreReproceso = 'Pintura';
                            $sqlcampos .= " , id_estado_pintura = 30";
                            break;
                        case "2":
                            $nombreReproceso = 'Interior';
                            $sqlcampos .= " , id_estado_interior = 30";
                            break;
                        case "3":
                            $nombreReproceso = 'Mecanica';
                            $sqlcampos .= " , id_estado_mecanica = 30";
                            break;
                    }
                    $sqlcampos .= " , id_estado_anterior_reproceso = " . GetSQLValue($_REQUEST['id_estado'], "int");
                    $sqlcampos .= " , tipo_ventas_reparacion = 1";
                    $sqlcampos .= " , id_estado = 99";
                    $sqlcampos .= " , reproceso = 'R'";
                    registrar_historial($cid, $_REQUEST['id_estado'], 'Vehiculo a Reproceso', $nombreReproceso);
                }
            }
            if (intval($_REQUEST['id_estado']) == 20) {
                // $sqlcampos.=" , fecha_vendido=now()";  
            }
            //si modifica se guarda el registro del cambio
            // Un solo SELECT para leer todos los valores actuales
            $venta_actual = [];
            $result_actual = sql_select("SELECT id_tienda, kilometraje, precio_minimo, precio_maximo,
                                         precio_venta, prima_venta, valor_descuento, valor_extras, cliente_id, id_estado,
                                         id_impuesto, id_factura, id_vendedor, id_televentas,
                                         observaciones, foto, foto_televentas,
                                         venta_cont_cred, id_financiera, id_financiera_estado, asesor_financiera
                                         FROM ventas WHERE id = $cid LIMIT 1");
            if ($result_actual && $result_actual->num_rows > 0) {
                $venta_actual = $result_actual->fetch_assoc();
            }

            $id_tienda = isset($venta_actual['id_tienda']) ? intval($venta_actual['id_tienda']) : 0;
            if ($id_tienda != intval($_REQUEST['id_tienda'])) {
                $id_tienda_name_vieja = get_dato_sql("tienda", "nombre", " where id=" . $id_tienda);
                $id_tienda_name = get_dato_sql("tienda", "nombre", " where id=" . intval($_REQUEST['id_tienda']));
                registrar_historial($cid, $_REQUEST['id_estado'], 'Modificacion de Tienda', "{$id_tienda_name_vieja} → {$id_tienda_name}");
            }

            $kilometraje = isset($venta_actual['kilometraje']) ? intval($venta_actual['kilometraje']) : 0;
            if ($kilometraje != intval($_REQUEST['kilometraje'])) {
                registrar_historial($cid, $_REQUEST['id_estado'], 'Modificacion de Kilometraje', "{$kilometraje} → {$_REQUEST['kilometraje']}");
            }

            $precio_minimo = isset($venta_actual['precio_minimo']) ? intval($venta_actual['precio_minimo']) : 0;
            if ($precio_minimo != intval($_REQUEST['precio_minimo'])) {
                registrar_historial($cid, $_REQUEST['id_estado'], 'Modificacion de Precio Minimo', "{$precio_minimo} → {$_REQUEST['precio_minimo']}");
            }

            $precio_maximo = isset($venta_actual['precio_maximo']) ? intval($venta_actual['precio_maximo']) : 0;
            if ($precio_maximo != intval($_REQUEST['precio_maximo'])) {
                registrar_historial($cid, $_REQUEST['id_estado'], 'Modificacion de Precio Maximo', "{$precio_maximo} → {$_REQUEST['precio_maximo']}");
            }

            $precio_venta = isset($venta_actual['precio_venta']) ? intval($venta_actual['precio_venta']) : 0;
            if (isset($_REQUEST['precio_venta']) && $precio_venta != intval($_REQUEST['precio_venta'])) {
                registrar_historial($cid, $_REQUEST['id_estado'], 'Modificacion de Precio de Venta', "{$precio_venta} → {$_REQUEST['precio_venta']}");
            }

            $prima_venta = isset($venta_actual['prima_venta']) ? intval($venta_actual['prima_venta']) : 0;
            if (isset($_REQUEST['prima_venta']) && $prima_venta != intval($_REQUEST['prima_venta'])) {
                registrar_historial($cid, $_REQUEST['id_estado'], 'Modificacion de Prima de Venta', "{$prima_venta} → {$_REQUEST['prima_venta']}");
            }

            $valor_descuento = isset($venta_actual['valor_descuento']) ? intval($venta_actual['valor_descuento']) : 0;
            if (isset($_REQUEST['valor_descuento']) && $valor_descuento != intval($_REQUEST['valor_descuento'])) {
                registrar_historial($cid, $_REQUEST['id_estado'], 'Modificacion de Descuento Aplicado', "{$valor_descuento} → {$_REQUEST['valor_descuento']}");
            }

            $valor_extras = isset($venta_actual['valor_extras']) ? intval($venta_actual['valor_extras']) : 0;
            if (isset($_REQUEST['valor_extras']) && $valor_extras != intval($_REQUEST['valor_extras'])) {
                registrar_historial($cid, $_REQUEST['id_estado'], 'Modificacion de Extras Aplicados', "{$valor_extras} → {$_REQUEST['valor_extras']}");
            }

            // Normalizar cliente viejo
            $cliente_viejo_raw = $venta_actual['cliente_id'] ?? null;
            $cliente_viejo = ($cliente_viejo_raw == 0 || $cliente_viejo_raw === null)
                ? null
                : intval($cliente_viejo_raw);

            // Normalizar cliente nuevo (lo que viene del form)
            $cliente_nuevo = (
                !isset($_REQUEST['cliente_id']) ||
                $_REQUEST['cliente_id'] === '' ||
                $_REQUEST['cliente_id'] === '0'
            ) ? null : intval($_REQUEST['cliente_id']);

            // SOLO aquí se detecta el cambio
            if ($cliente_viejo !== $cliente_nuevo) {

                $nombre_viejo = $cliente_viejo
                    ? get_dato_sql("entidad", "nombre", " WHERE id = " . $cliente_viejo)
                    : 'Vacío';

                $nombre_nuevo = $cliente_nuevo
                    ? get_dato_sql("entidad", "nombre", " WHERE id = " . $cliente_nuevo)
                    : 'Vacío';

                if ($nombre_viejo != $nombre_nuevo) {
                    registrar_historial($cid, $_REQUEST['id_estado'], 'Modificación de cliente', "Cliente: {$nombre_viejo} → {$nombre_nuevo}");
                }
            }

            $id_estado = intval($venta_actual['id_estado'] ?? 0);

            //$genera_contrato=intval(get_dato_sql("ventas_estado","generar_contrato"," where id=".$id_estado));

            $id_estado_vendido = intval(get_dato_sql("ventas_estado", "envio_correo", " where id=" . $id_estado));
            $id_estado_modifico = false;

            if ($id_estado != intval($_REQUEST['id_estado'])) {
                //si cambia el estado a en negociacion  
                if ($envioCorreo == 1) {
                    $id_estado_modifico = true;
                    $sqlcampos .= " , fecha_vendido=now()";
                }
                if (intval($_REQUEST['id_estado']) == 11) {
                    $sqlcampos .= " , fecha_negociacion=now()";
                }
                if ($id_estado == 11) {
                    $sqlcampos .= " , fecha_negociacion=null";
                }
                if ($id_estado_vendido == 1) {
                    $sqlcampos .= " , fecha_vendido=null, precio_venta=null, prima_venta=null";
                }


                /* RL. 20251121  - Cambio para verificar si cuando cambia al estado 5 (Disponiblidad para venta) 
                                   se han adjuntado fotos a la Venta del vehiculo
                */
                if (intval($_REQUEST['id_estado']) == 5) {
                    $tiene_fotos = get_dato_sql("ventas_fotos", "COUNT(*)", " WHERE id_venta = $cid");
                    if ($tiene_fotos == 0 || es_nulo($tiene_fotos)) {
                        // Marcar para enviar correo
                        $enviar_correo_sin_fotos = true;
                    }
                }

                $fotoRegistro1 = get_dato_sql("ventas_estado", "foto", " where foto=1 and id=" . $id_estado);
                $id_estado_viejo_name = get_dato_sql("ventas_estado", "nombre", " where id=" . $id_estado);
                $id_estado_name = get_dato_sql("ventas_estado", "nombre", " where id=" . $_REQUEST['id_estado']);

                registrar_historial($cid, $id_estado, 'Modificacion de Estado', "{$id_estado_viejo_name} → {$id_estado_name}");

                if ($id_estado_name != 'en negociacion' && $id_estado_name != 'Vendido entregado') {
                    registrar_historial($cid, $_REQUEST['id_estado'], 'Modificación de cliente', 'Cliente eliminado al quitar estado de en negociacion');
                }

            }


            /* RL. 20251121  - Cambio para verificar si el  estado es 5 (Disponiblidad para venta) 
                                 se han adjuntado fotos a la Venta del vehiculo
              */
            if ($id_estado == 5) {
                $tiene_fotos = get_dato_sql("ventas_fotos", "COUNT(*)", " WHERE id_venta = $cid");
                if ($tiene_fotos == 0 || es_nulo($tiene_fotos)) {
                    // Marcar para enviar correo
                    $enviar_correo_sin_fotos = true;
                }
            }

            $id_impuesto = isset($venta_actual['id_impuesto']) ? intval($venta_actual['id_impuesto']) : 0;
            if ($id_impuesto != intval($_REQUEST['id_impuesto'])) {
                $id_impuesto_name_viejo = get_dato_sql("ventas_impuestos", "nombre", " where id=" . $id_impuesto);
                $id_impuesto_name = get_dato_sql("ventas_impuestos", "nombre", " where id=" . intval($_REQUEST['id_impuesto']));
                registrar_historial($cid, $_REQUEST['id_estado'], 'Modificacion de Impuestos', "{$id_impuesto_name_viejo} → {$id_impuesto_name}");
            }

            $id_factura = isset($venta_actual['id_factura']) ? intval($venta_actual['id_factura']) : 0;
            if ($id_factura != intval($_REQUEST['id_factura'])) {
                $id_factura_name_vieja = get_dato_sql("ventas_factura", "nombre", " where id=" . $id_factura);
                $id_factura_name = get_dato_sql("ventas_factura", "nombre", " where id=" . intval($_REQUEST['id_factura']));
                registrar_historial($cid, $_REQUEST['id_estado'], 'Modificacion de Factura', "{$id_factura_name_vieja} → {$id_factura_name}");
            }

            $id_vendedor = isset($venta_actual['id_vendedor']) ? intval($venta_actual['id_vendedor']) : 0;
            if ($id_vendedor != intval($_REQUEST['id_vendedor'])) {
                $id_vendedor_name_viejo = get_dato_sql("usuario", "nombre", " where id=" . $id_vendedor);
                $id_vendedor_name = get_dato_sql("usuario", "nombre", " where id=" . intval($_REQUEST['id_vendedor']));
                registrar_historial($cid, $_REQUEST['id_estado'], 'Modificacion de Vendedor', "{$id_vendedor_name_viejo} → {$id_vendedor_name}");
            }

            $id_televentas = isset($venta_actual['id_televentas']) ? intval($venta_actual['id_televentas']) : 0;
            if ($id_televentas != intval($_REQUEST['id_televentas'])) {
                $id_televentas_name_viejo = get_dato_sql("usuario", "nombre", " where id=" . $id_televentas);
                $id_televentas_name = get_dato_sql("usuario", "nombre", " where id=" . intval($_REQUEST['id_televentas']));
                registrar_historial($cid, $_REQUEST['id_estado'], 'Modificacion de Televentas', "{$id_televentas_name_viejo} → {$id_televentas_name}");
            }

            $observaciones_bd = trim((string) ($venta_actual['observaciones'] ?? ''));
            if ($observaciones_bd != trim($_REQUEST['observaciones'])) {
                registrar_historial($cid, $_REQUEST['id_estado'], 'Modificacion de Observaciones', $_REQUEST['observaciones']);
            }

            $foto_actual_bd = (string) ($venta_actual['foto'] ?? '');
            $foto1 = isset($_REQUEST['foto']) && $_REQUEST['foto'] !== '' ? trim($_REQUEST['foto']) : '';
            if (!empty($foto1) && $foto1 !== $foto_actual_bd) {
                registrar_historial($cid, $_REQUEST['id_estado'], 'Subida foto comprobante de pago', $foto1);
            }

            $foto_tele_actual_bd = (string) ($venta_actual['foto_televentas'] ?? '');
            $foto2 = isset($_REQUEST['foto_televentas']) && $_REQUEST['foto_televentas'] !== '' ? trim($_REQUEST['foto_televentas']) : '';
            if (!empty($foto2) && $foto2 !== $foto_tele_actual_bd) {
                registrar_historial($cid, $_REQUEST['id_estado'], 'Subida foto recibo de pago', $foto2);
            }

            $venta_cont_cred_bd = isset($venta_actual['venta_cont_cred']) ? intval($venta_actual['venta_cont_cred']) : 0;
            if (isset($_REQUEST['venta_cont_cred']) && $venta_cont_cred_bd != intval($_REQUEST['venta_cont_cred'])) {
                $venta_cont_cred_labels = [1 => 'Contado', 2 => 'Crédito'];
                $label_viejo = $venta_cont_cred_labels[$venta_cont_cred_bd] ?? $venta_cont_cred_bd;
                $label_nuevo = $venta_cont_cred_labels[intval($_REQUEST['venta_cont_cred'])] ?? $_REQUEST['venta_cont_cred'];
                registrar_historial($cid, $_REQUEST['id_estado'], 'Modificacion de Tipo Contado/Crédito', "{$label_viejo} → {$label_nuevo}");
            }

            $id_financiera_bd = isset($venta_actual['id_financiera']) ? intval($venta_actual['id_financiera']) : 0;
            if (isset($_REQUEST['id_financiera']) && $id_financiera_bd != intval($_REQUEST['id_financiera'])) {
                $financiera_name = intval($_REQUEST['id_financiera']) > 0
                    ? get_dato_sql('financieras', 'nombre', ' where id=' . intval($_REQUEST['id_financiera']))
                    : 'Ninguna';
                registrar_historial($cid, $_REQUEST['id_estado'], 'Modificacion de Financiera', $financiera_name);
            }

            $id_financiera_estado_bd = isset($venta_actual['id_financiera_estado']) ? intval($venta_actual['id_financiera_estado']) : 0;
            if (isset($_REQUEST['id_financiera_estado']) && $id_financiera_estado_bd != intval($_REQUEST['id_financiera_estado'])) {
                $financiera_estado_name = intval($_REQUEST['id_financiera_estado']) > 0
                    ? get_dato_sql('financieras_estados', 'nombre', ' where id=' . intval($_REQUEST['id_financiera_estado']))
                    : 'Ninguno';
                registrar_historial($cid, $_REQUEST['id_estado'], 'Modificacion de Estado Financiera', $financiera_estado_name);
            }

            $asesor_financiera_bd = trim((string) ($venta_actual['asesor_financiera'] ?? ''));
            if (isset($_REQUEST['asesor_financiera']) && $asesor_financiera_bd !== trim($_REQUEST['asesor_financiera'])) {
                registrar_historial($cid, $_REQUEST['id_estado'], 'Modificacion de Asesor Financiera', "{$asesor_financiera_bd} → {$_REQUEST['asesor_financiera']}");
            }


            $sql = "update ventas set " . $sqlcampos . " where id=" . $cid . " limit 1";
            $result = sql_update($sql);

            // envia notificación a la plataforma de Leadit si el estado cambia a 20
            if ($estado_nuevo == 20) {
                $resPhone = sql_select("
                       SELECT entidad.telefono
                       FROM ventas
                       LEFT JOIN entidad ON ventas.cliente_id = entidad.id
                       WHERE ventas.id = $cid
                       LIMIT 1
                   ");
                $tel = '';
                if ($resPhone && $resPhone->num_rows > 0) {
                    $tel = $resPhone->fetch_assoc()['telefono'] ?? '';
                }
                $ch = curl_init('https://inglosa-dashboard-backend.onrender.com/api/ingest/carshop/sale');
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POST => true,
                    //CURLOPT_SSL_VERIFYHOST => false,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_POSTFIELDS => json_encode(['phone' => $tel]),
                    CURLOPT_HTTPHEADER => [
                        'Content-Type: application/json',
                        'Authorization: Bearer ' . app_webhook_carshop_token
                    ],
                    CURLOPT_TIMEOUT => 10,
                ]);

                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $curlError = curl_errno($ch) ? curl_error($ch) : '';

                // guarda resultado en log para diagnóstico
                $logLine = '[' . date('Y-m-d H:i:s') . '] venta=' . $cid
                    . ' tel=' . $tel
                    . ' http=' . $httpCode
                    . ' error=' . $curlError
                    . ' resp=' . $response . PHP_EOL;
                file_put_contents(app_logs_folder . date('Y-m-d') . '_webhook_inglosa.log', $logLine, FILE_APPEND | LOCK_EX);

            }

        } else {
            //Crear nuevo                       
            $sqlcampos .= " ,id_usuario=" . $_SESSION['usuario_id'];
            $sqlcampos .= " ,tipo_ventas_reparacion=2";
            $sqlcampos .= " ,numero=" . GetSQLValue(get_dato_sql('ventas', "IFNULL((max(numero)+1),1)", " "), "int");
            $sql = "insert into ventas set fecha=NOW(), hora=now()," . $sqlcampos . " ";

            $result = sql_insert($sql);
            $cid = $result; //last insert id 

            registrar_historial($cid, $_REQUEST['id_estado'], 'Nuevo registro de vehiculo', 'Nuevo');

            // RL. 20251121 - Para nuevo registro en estado 5, verificar fotos
            $id_estado = intval($_REQUEST['id_estado']);
            if ($id_estado == 5) {
                // Para nuevo registro, verificamos si hay fotos (debería ser 0)
                $tiene_fotos = get_dato_sql("ventas_fotos", "COUNT(*)", " WHERE id_venta = $cid");
                if ($tiene_fotos == 0 || es_nulo($tiene_fotos)) {
                    $enviar_correo_sin_fotos = true;
                }
            }

        }


        if ($result != false) {
            $stud_arr[0]["pcode"] = 1;
            $stud_arr[0]["pmsg"] = "Guardado";
            $stud_arr[0]["pcid"] = $cid;


            /*         if($estado_viejo!=$estado_nuevo && $estado_nuevo==11)
                    {
                        $id_venta = isset($_REQUEST['id']) ? intval($_REQUEST['id']) : 0;
                        $id_usuario=$_SESSION['usuario_id'];

                        $id_usuario = intval($_SESSION['usuario_id']);

                        $resUser = sql_select("
                            SELECT
                                u.usuario,
                                u.nombre,
                                u.tienda_id,
                                t.rentworks_almacen AS tienda_nombre
                            FROM usuario u
                            LEFT JOIN tienda_agencia t ON u.tienda_id = t.tienda_id
                            WHERE u.id = $id_usuario
                            LIMIT 1
                        ");

                        $user = $resUser->fetch_assoc();

                        $partes = explode(' ', trim($user['nombre']), 2);

                        $nombreUsuario   = $partes[0];
                        $apellidoUsuario = $partes[1] ?? '';
                        //ubicacion = strtoupper(trim($user['tienda_nombre']));
                        $usuarioSistema = $user['usuario'];

                                $resultado = generarContratoVenta(
                                        $id_venta,
                                        $nombreUsuario,
                                        $apellidoUsuario,
                                        $usuarioSistema
                                    );

                                if (is_array($resultado) && $resultado['ok']) {

                                    $descripcion = "Guardado - contrato generado: " . $resultado['numero_contrato'];
                                    $observaciones = "numero de contrato: " . $resultado['numero_contrato'];

                                    sql_insert("
                                        INSERT INTO ventas_historial_estado 
                                        (id_maestro, id_usuario, id_estado, nombre, fecha, observaciones)
                                        VALUES (
                                            ".GetSQLValue($cid, "int").",
                                            ".GetSQLValue($_SESSION['usuario_id'], "int").",
                                            ".GetSQLValue($_REQUEST['id_estado'], "int").",
                                            ".GetSQLValue($descripcion, "text").",
                                            NOW(),
                                            ".GetSQLValue($observaciones, "text")."
                                        )
                                    ");


                                    $stud_arr[0]["pmsg"] =
                                        "Guardado - contrato generado: " . $resultado['numero_contrato'];

                                }




                    } */

            //correo
            if ($envioCorreo == 1 and $id_estado_modifico == true) {
                //require_once ('correo_ventas.php');
            }


        }

        /* RL. 20251121  - Como no hay fotos adjuntas tanto en el ingreso como la actualizacion 
                           procedo a enviar correo para notificar que no se estan adjuntando fotos para la venta 
                           del vehiculo
        */
        if ($enviar_correo_sin_fotos == true) {
            require_once('correo_ventas_verificacion.php');
        }


    } else {
        $stud_arr[0]["pcode"] = 0;
        $stud_arr[0]["pmsg"] = $verror;
        $stud_arr[0]["pcid"] = 0;
    }



    salida_json($stud_arr);
    exit;

} // fin guardar datos


?>

<div class="card-header d-print-none">
    <ul class="nav nav-tabs card-header-tabs" id="insp_tabs" role="tablist">
        <li class="nav-item">
            <a class="nav-link active" id="insp_tabdetalle" data-toggle="tab" href="#"
                onclick="ventas_cambiartab('nav_detalle');" role="tab">Detalle</a>
        </li>
        <li class="nav-item">
            <a class="nav-link " id="insp_tabhistorial" data-toggle="tab" href="#"
                onclick="ventas_cambiartab('nav_historial');" role="tab">Historial</a>
        </li>
        <li class="nav-item">
            <a class="nav-link " id="insp_tabFotos" data-toggle="tab" href="#"
                onclick="ventas_cambiartab('nav_Fotos_venta');" role="tab">Fotos Pagina Web</a>
        </li>

        <li class="nav-item">
            <a class="nav-link " id="insp_tabComprobantesPago" data-toggle="tab" href="#"
                onclick="ventas_cambiartab('nav_comprobantes_pago');" role="tab">Comprobantes de Pago</a>
        </li>

        <li class="nav-item">
            <a class="nav-link" id="insp_tabContratos" data-toggle="tab" href="#"
                onclick="ventas_cambiartab('nav_contratos');" role="tab">
                Historial de contratos
            </a>
        </li>

    </ul>
</div>

<div class="col-sm-12 mb-3 mx-auto">

    <div class="tab-content" id="nav-tabContent">
        <!-- DETALLE  -->
        <div class="tab-pane fade show active" id="nav_detalle" role="tabpanel">
            <div class="row">
                <div class="col">
                    <div class="form-group">
                        <form id="forma_ventas" name="forma_ventas">
                            <fieldset id="fs_forma">
                                <?php

                                if (isset($row["genera_contrato"])) {
                                    $genera_contrato = $row["genera_contrato"];
                                } else {
                                    $genera_contrato = "";
                                }

                                if (isset($row["elimpuesto"])) {
                                    $elimpuesto = $row["elimpuesto"];
                                } else {
                                    $elimpuesto = "";
                                }
                                if (isset($row["elestado"])) {
                                    $elestado = $row["elestado"];
                                } else {
                                    $elestado = "";
                                }
                                if (isset($row["codvehiculo"])) {
                                    $producto_etiqueta = $row["codvehiculo"] . ' ' . $row["vehiculo"];
                                } else {
                                    $producto_etiqueta = "";
                                }
                                if (isset($row["lafactura"])) {
                                    $lafactura = $row["lafactura"];
                                } else {
                                    $lafactura = "";
                                }
                                if (isset($row["latienda"])) {
                                    $latienda = $row["latienda"];
                                } else {
                                    $latienda = "";
                                }

                                if (isset($row["id"])) {
                                    $id = $row["id"];
                                } else {
                                    $id = "";
                                }
                                if (isset($row["id_usuario"])) {
                                    $id_usuario = $row["id_usuario"];
                                } else {
                                    $id_usuario = "";
                                }
                                if (isset($row["id_tienda"])) {
                                    $id_tienda = $row["id_tienda"];
                                } else {
                                    $id_tienda = "";
                                }
                                if (isset($row["id_producto"])) {
                                    $id_producto = $row["id_producto"];
                                } else {
                                    $id_producto = "";
                                }
                                if (isset($row["id_impuesto"])) {
                                    $id_impuesto = $row["id_impuesto"];
                                } else {
                                    $id_impuesto = "";
                                }
                                if (isset($row["id_factura"])) {
                                    $id_factura = $row["id_factura"];
                                } else {
                                    $id_factura = "";
                                }
                                if (isset($row["id_estado"])) {
                                    $id_estado = $row["id_estado"];
                                } else {
                                    $id_estado = "";
                                }
                                if (isset($row["fecha"])) {
                                    $fecha = $row["fecha"];
                                } else {
                                    $fecha = "";
                                }
                                if (isset($row["hora"])) {
                                    $hora = $row["hora"];
                                } else {
                                    $hora = "";
                                }
                                if (isset($row["numero"])) {
                                    $numero = $row["numero"];
                                } else {
                                    $numero = "";
                                }
                                if (isset($row["kilometraje"])) {
                                    $kilometraje = $row["kilometraje"];
                                } else {
                                    $kilometraje = "";
                                }
                                if (isset($row["precio_minimo"])) {
                                    $precio_minimo = $row["precio_minimo"];
                                } else {
                                    $precio_minimo = "";
                                }
                                if (isset($row["precio_maximo"])) {
                                    $precio_maximo = $row["precio_maximo"];
                                } else {
                                    $precio_maximo = "";
                                }

                                if (isset($row["precio_venta"])) {
                                    $precio_venta = $row["precio_venta"];
                                } else {
                                    $precio_venta = "";
                                }
                                if (isset($row["prima_venta"])) {
                                    $prima_venta = $row["prima_venta"];
                                } else {
                                    $prima_venta = "";
                                }

                                if (isset($row["persona_juridica"])) {
                                    $persona_juridica = $row["persona_juridica"];
                                } else {
                                    $persona_juridica = "";
                                }
                                if (isset($row["representante_legal_persona_juridica"])) {
                                    $representante_legal_persona_juridica = $row["representante_legal_persona_juridica"];
                                } else {
                                    $representante_legal_persona_juridica = "";
                                }
                                if (isset($row["representante_legal_identidad"])) {
                                    $representante_legal_identidad = $row["representante_legal_identidad"];
                                } else {
                                    $representante_legal_identidad = "";
                                }

                                if (isset($row["representante_legal_profesion"])) {
                                    $representante_legal_profesion = $row["representante_legal_profesion"];
                                } else {
                                    $representante_legal_profesion = "";
                                }
                                if (isset($row["representante_legal_direccion"])) {
                                    $representante_legal_direccion = $row["representante_legal_direccion"];
                                } else {
                                    $representante_legal_direccion = "";
                                }

                                if (isset($row["tipo_documento_ident_venta"])) {
                                    $tipo_documento_ident_venta = $row["tipo_documento_ident_venta"];
                                } else {
                                    $tipo_documento_ident_venta = "";
                                }

                                if (isset($row["nacionalidad_venta"])) {
                                    $nacionalidad_venta = $row["nacionalidad_venta"];
                                } else {
                                    $nacionalidad_venta = "";
                                }
                                //if (isset($row["ciudad_venta"])) {$ciudad_venta= $row["ciudad_venta"]; } else {$ciudad_venta= "";}
                                //if (isset($row["departamento_venta"])) {$departamento_venta= $row["departamento_venta"]; } else {$departamento_venta= "";}
                                

                                if (isset($row["cilindraje"])) {
                                    $cilindraje = $row["cilindraje"];
                                } else {
                                    $cilindraje = "";
                                }
                                if (isset($row["trasmision"])) {
                                    $trasmision = $row["trasmision"];
                                } else {
                                    $trasmision = "";
                                }
                                if (isset($row["id_vendedor"])) {
                                    $id_vendedor = $row["id_vendedor"];
                                } else {
                                    $id_vendedor = "";
                                }
                                if (isset($row["id_televentas"])) {
                                    $id_televentas = $row["id_televentas"];
                                } else {
                                    $id_televentas = "";
                                }
                                if (isset($row["observaciones"])) {
                                    $observaciones = $row["observaciones"];
                                } else {
                                    $observaciones = "";
                                }
                                if (isset($row["foto_televentas"])) {
                                    $foto_televentas = $row["foto_televentas"];
                                } else {
                                    $foto_televentas = "";
                                }
                                if (isset($row["foto"])) {
                                    $foto = $row["foto"];
                                } else {
                                    $foto = "";
                                }
                                if (isset($row["fecha_negociacion"])) {
                                    $fecha_negociacion = $row["fecha_negociacion"];
                                } else {
                                    $fecha_negociacion = "";
                                }
                                if (isset($row["id_inspeccion"])) {
                                    $id_inspeccion = $row["id_inspeccion"];
                                } else {
                                    $id_inspeccion = "";
                                }
                                if (isset($row["reproceso"])) {
                                    $reproceso = $row["reproceso"];
                                } else {
                                    $reproceso = "";
                                }
                                $oferta = (isset($row["oferta"]) && $row["oferta"] == 1) ? true : false;

                                if (isset($row["cliente_id"])) {
                                    $cliente_id = $row["cliente_id"];
                                } else {
                                    $cliente_id = "";
                                }
                                if (isset($row["cliente_nombre"])) {
                                    $cliente_nombre = $row["cliente_nombre"];
                                } else {
                                    $cliente_nombre = "";
                                }

                                if (isset($row["tipo_documento_ident_venta"])) {
                                    $tipo_documento_ident_venta = $row["tipo_documento_ident_venta"];
                                } else {
                                    $tipo_documento_ident_venta = "";
                                }

                                if (isset($row["nacionalidad_venta"])) {
                                    $nacionalidad_venta = $row["nacionalidad_venta"];
                                } else {
                                    $nacionalidad_venta = "";
                                }
                                //if (isset($row["ciudad_venta"])) {$ciudad_venta= $row["ciudad_venta"]; } else {$ciudad_venta= "";}
                                //if (isset($row["departamento_venta"])) {$departamento_venta= $row["departamento_venta"]; } else {$departamento_venta= "";}
                                
                                if (isset($row['venta_cont_cred'])) {
                                    $venta_cont_cred = $row['venta_cont_cred'];
                                } else {
                                    $venta_cont_cred = 0;
                                }
                                if (isset($row['id_financiera'])) {
                                    $id_financiera = $row['id_financiera'];
                                } else {
                                    $id_financiera = 0;
                                }
                                if (isset($row['id_estado_financiera'])) {
                                    $id_estado_financiera = $row['id_estado_financiera'];
                                } else {
                                    $id_estado_financiera = 0;
                                }
                                if (isset($row['asesor_financiera'])) {
                                    $asesor_financiera = $row['asesor_financiera'];
                                } else {
                                    $asesor_financiera = "";
                                }
                                if (isset($row['valor_descuento'])) {
                                    $valor_descuento = $row['valor_descuento'];
                                } else {
                                    $valor_descuento = 0;
                                }
                                if (isset($row['valor_extras'])) {
                                    $valor_extras = $row['valor_extras'];
                                } else {
                                    $valor_extras = 0;
                                }

                                $carShopPerfil = "";
                                $carShopPerfil = get_dato_sql("usuario", "grupo_id", " WHERE id=" . $_SESSION["usuario_id"]);
                                $diff = 0;
                                if ($id_estado >= 1 and $id_estado < 20) {
                                    if (!es_nulo($fecha_negociacion)) {
                                        $neg = date_create($fecha_negociacion);
                                        $hoy = date_create("now");
                                        $diff = date_diff($hoy, $neg);
                                    }
                                    if (!tiene_permiso(169)) {
                                        $disable_sec1 = ' readonly="readonly" ';
                                    }
                                } else {
                                    if ($id_estado == 20) {
                                        if (tiene_permiso(167)) {
                                            $disable_sec1 = ' ';
                                            $disable_sec2 = ' ';
                                        } else {
                                            $disable_sec1 = ' disabled="disabled" ';
                                            $disable_sec2 = ' disabled="disabled" ';
                                        }
                                    }
                                }

                                echo campo("pantalla", ("Pantalla"), 'hidden', 'Ventas', ' ', '');
                                echo campo("id", ("Codigo"), 'hidden', $id, ' ', '');

                                ?>


                                <div class="row">
                                    <div class="col-md">
                                        <?php echo campo("hora", ("Fecha / Hora"), 'label', formato_fechahora_de_mysql($hora), ' ', ' '); ?>
                                    </div>
                                    <div class="col-md">
                                        <?php echo campo("numero", "Numero", 'label', $numero, ' ', ' '); ?>
                                    </div>
                                    <?php if (!es_nulo($diff)) { ?>
                                        <div class="col-md">
                                            <?php echo campo("dias", "Dias en Negociacion", 'label', $diff->days, ' ', ' '); ?>
                                        </div>
                                        <div class="col-md">
                                            <?php echo campo("fecha_neg", "Fecha en Negociacion", 'label', formato_fechahora_de_mysql($fecha_negociacion), ' ', ' '); ?>
                                        </div>
                                    <?php } ?>
                                    <?php echo campo("id_inspeccion", "Numero", 'hidden', $id_inspeccion, ' ', ' '); ?>
                                </div>

                                <div class="row">
                                    <div class="col-md-4">
                                        <?php if (tiene_permiso(167) && $id_estado < 20 || es_nulo($id_estado)) {
                                            echo campo("id_tienda", "Sucursal", 'select2', valores_combobox_db("tienda", $id_tienda, "nombre", " ", '', '...'), ' ', ' required ' . $disable_sec1, '');
                                        } else {
                                            echo campo("id_tienda", "sucursal", 'hidden', $id_tienda, '', '', '');
                                            echo campo("id_tienda_label", "Sucursal", 'label', $latienda, '', '', '');
                                        }
                                        ?>
                                    </div>
                                    <div class="col-md-8">
                                        <?php if (tiene_permiso(167) && ($id_estado < 20 || es_nulo($id_estado))) {
                                            echo campo("id_producto", "Vehiculo", 'select2ajax', $id_producto, '  class=" "', ' onchange="comb_actualizar_veh();"  ', 'get.php?a=3&t=1', $producto_etiqueta);
                                        } else {
                                            echo campo("id_producto", "Vehiculo", 'hidden', $id_producto, '', '', '');
                                            echo campo("id_producto_label", "Vehiculo", 'label', $producto_etiqueta, '', '', '');
                                        }
                                        ?>
                                    </div>
                                </div>


                                <div class="row">
                                    <div class="col-md">
                                        <?php echo campo("kilometraje", "Kilometraje", 'number', $kilometraje, ' ', $disable_sec1); ?>
                                    </div>
                                    <div class="col-md">
                                        <?php echo campo("cilindraje", "Cilindraje", 'number', $cilindraje, ' ', $disable_sec1); ?>
                                    </div>
                                    <div class="col-md">
                                        <?php if (tiene_permiso(167) && ($id_estado < 20 || es_nulo($id_estado))) {
                                            echo campo("trasmision", "Trasmision", 'select', valores_combobox_texto(app_tipo_trasmision, $trasmision), ' ', $disable_sec1);
                                        } else {
                                            echo campo("trasmision", "Trasmision", 'label', $trasmision, '', '', '');
                                        }
                                        ?>
                                    </div>
                                    <div class="col-md">
                                        <?php echo campo("precio_minimo", "Precio Minimo", 'number', $precio_minimo, ' ', $disable_sec1); ?>
                                    </div>
                                    <div class="col-md">
                                        <?php echo campo("precio_maximo", "Precio Maximo", 'number', $precio_maximo, ' ', $disable_sec1); ?>
                                    </div>
                                </div>


                                <div class="row">
                                    <div class="col-md-3">
                                        <?php echo campo("genera_contrato", "", 'hidden', $genera_contrato, '', '', ''); ?>
                                        <?php echo campo("id_estado", "Estado", 'select2', valores_combobox_db("ventas_estado", $id_estado, "nombre", " where ventas_reparacion=2 ", '', '...'), ' ', ' required ' . $disable_sec2) ?>
                                        <?php /*echo campo("id_estado_name","Estado",'label',$elestado,'','','');*/ ?>
                                    </div>

                                    <div class="col-md">
                                        <?php echo campo("valor_descuento", "Valor Descuento", 'number', $valor_descuento, ' ', $disable_sec1); ?>
                                    </div>

                                    <div class="col-md">
                                        <?php echo campo("valor_extras", "Valor Extras", 'number', $valor_extras, ' ', $disable_sec1); ?>
                                    </div>

                                    <div class="col-md">
                                        <?php echo campo("precio_venta", "Precio de Venta", 'number', $precio_venta, ' ', $disable_sec2); ?>
                                    </div>
                                    <div class="col-md">
                                        <?php echo campo("prima_venta", "Precio de Reserva", 'number', $prima_venta, ' ', $disable_sec2); ?>
                                    </div>

                                    <!--Informacion del Cliente HTML -->
                                    <div id="clientediv" style="display:none;" class="col-md-12">
                                        <?php
                                        $nombre_cliente = '';
                                        echo campo("nombre_cliente", "", 'hidden', $nombre_cliente, '', '', '');

                                        //echo campo("cliente_id","Cliente",'select2ajax',$cliente_id,'class=" "','" '.$disable_sec1,'get.php?a=2&t=1',$cliente_nombre);                                        
                                        
                                        //echo valores_combobox_array($opciones, 'T02', 'Seleccione una opción');
                                        if ($nacionalidad_venta == '') {
                                            $nacionalidad_venta = 'hondureño';
                                        }

                                        ?>

                                        <div class="row">
                                            <div class="col-md-6">
                                                <?php echo campo("cliente_id", "Cliente", 'select2ajax', $cliente_id, 'class=" "', '" ' . $disable_sec1, 'get.php?a=2&t=1', $cliente_nombre); ?>
                                            </div>
                                            <div class="col-md-4">
                                                <?php echo campo("tipo_documento_ident_venta", "Documento de identificacion", 'select2', valores_combobox_array($tipos_docu, $tipo_documento_ident_venta, '')); ?>
                                            </div>

                                            <div class="col-md-2">
                                                <?php echo campo("nacionalidad_venta", "Nacionalidad", 'select2', valores_combobox_array($nacionalidades, $nacionalidad_venta, '')); ?>
                                            </div>
                                        </div>

                                        <div class="row">
                                            <div class="col-md-12">
                                                <?php echo campo("representante_legal_profesion", "Profesión u oficio de comprador", 'text', $representante_legal_profesion, ' ', $disable_sec2); ?>
                                            </div>
                                        </div>



                                        <div class="row">
                                            <div class="col-md-12">
                                                <?php echo campo("persona_juridica", "persona juridica", 'checkboxCustom', $persona_juridica, ' ', $disable_sec2); ?>
                                            </div>
                                        </div>



                                        <div class="row">
                                            <div class="col-md-6">
                                                <?php echo campo(
                                                    "representante_legal_persona_juridica",
                                                    "Nombre representante Legal",
                                                    'text',
                                                    $representante_legal_persona_juridica,
                                                    ' ',
                                                    $disable_sec2
                                                ); ?>
                                            </div>

                                            <div class="col-md-6">
                                                <?php echo campo(
                                                    "representante_legal_identidad",
                                                    "Numero de identificacion de documento",
                                                    'text',
                                                    $representante_legal_identidad,
                                                    ' ',
                                                    $disable_sec2
                                                ); ?>
                                            </div>
                                        </div>

                                        <div class="row">
                                            <div class="col-md-12">
                                                <?php echo campo(
                                                    "representante_legal_direccion",
                                                    "Direccion de Representante Legal",
                                                    'text',
                                                    $representante_legal_direccion,
                                                    ' ',
                                                    $disable_sec2
                                                ); ?>
                                            </div>

                                        </div>

                                        <script>
                                            $(document).ready(function () {
                                                toggleClientePorEstado();
                                            });
                                        </script>

                                    </div>
                                </div>



                                <div class="row">
                                    <div class="col-md">
                                        <?php if (tiene_permiso(167)) {
                                            echo campo("id_impuesto", "Impuesto", 'select2', valores_combobox_db("ventas_impuestos", $id_impuesto, "nombre", "  ", '', '...'), ' ', ' required ' . $disable_sec1);
                                        } else {
                                            echo campo("id_impuesto", "impuesto", 'hidden', $id_impuesto, '', '', '');
                                            echo campo("id_impuesto_label", "Impuesto", 'label', $elimpuesto, '', '', '');
                                        }
                                        ?>
                                    </div>
                                    <div class="col-md">
                                        <?php if (tiene_permiso(167)) {
                                            echo campo("id_factura", "Factura", 'select2', valores_combobox_db("ventas_factura", $id_factura, "nombre", " ", '', '...'), ' ', ' required ' . $disable_sec1);
                                        } else {
                                            echo campo("id_factura", "Factura", 'hidden', $id_factura, '', '', '');
                                            echo campo("id_factura_label", "Factura", 'label', $lafactura, '', '', '');
                                        }
                                        ?>
                                    </div>

                                    <div class="col-md">
                                        <?php echo campo("id_vendedor", "Vendedor", 'select2', valores_combobox_db('usuario', $id_vendedor, 'nombre', ' where activo=1 and grupo_id=18 ', '', '...'), ' ', ' required ' . $disable_sec2); ?>
                                    </div>

                                    <div class="col-md">
                                        <?php echo campo("id_televentas", "Tele Ventas", 'select2', valores_combobox_db('usuario', $id_televentas, 'nombre', ' where activo=1 and grupo_id=18 ', '', '...'), ' ', ' required ' . $disable_sec2); ?>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md">
                                        <?php echo campo("venta_cont_cred", "Tipo Venta", 'select', valores_combobox_texto(app_tipo_vvehiculo, $venta_cont_cred, 'Seleccionar'), ' ', $disable_sec2); ?>
                                    </div>

                                    <div class="col-md">
                                        <?php echo campo("id_financiera", "Financiera", 'select2', valores_combobox_db('financieras', $id_financiera, 'nombre', ' ', '', '...'), ' ', ' required ' . $disable_sec2); ?>
                                    </div>

                                    <div class="col-md">
                                        <?php echo campo("id_financiera_estado", "Estatus Financiera", 'select2', valores_combobox_db('financieras_estados', $id_financiera, 'nombre', ' ', '', '...'), ' ', ' required ' . $disable_sec2); ?>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md">
                                        <?php echo campo("asesor_financiera", "Asesor Financiera", 'text', $asesor_financiera, ' ', $disable_sec2); ?>
                                    </div>

                                    <div class="col-md">
                                        <?php echo campo("oferta", "Oferta Web", 'checkboxCustom', $oferta, ' ', $disable_sec2); ?>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md">
                                        <?php echo campo("observaciones", "Observaciones", 'textarea', $observaciones, ' ', $disable_sec2); ?>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md">
                                        <?php if (tiene_permiso(177)) {
                                            echo campo("reproceso", "Seleccione el Reproceso", 'select', valores_combobox_texto(app_reproceso_ventas, $reproceso, '...'), ' ', $disable_sec1);
                                        }
                                        ?>
                                    </div>
                                </div>



                                <div class="botones_accion d-print-none bg-light px-3 py-2 mt-4 border-top">

                                    <!-- 🔹 FILA 1 -->
                                    <div class="row">

                                        <div class="col-sm">
                                            <a href="javascript:void(0);" id="btnguardar"
                                                class="btn btn-primary w-100 mb-2 xfrm">
                                                <i class="fa fa-check"></i> Guardar
                                            </a>
                                        </div>

                                        <?php if (tiene_permiso(168)) { ?>
                                            <div class="col-sm">
                                                <a id="ventas_anularbtn" href="#" onclick="ventas_anular(); return false;"
                                                    class="btn btn-danger w-100 mb-2 xfrm">
                                                    <i class="fa fa-trash-alt"></i> Borrar
                                                </a>
                                            </div>
                                        <?php } ?>

                                        <?php if (!es_nulo($id_inspeccion)) { ?>
                                            <div class="col-sm">
                                                <a href="#" onclick="abrir_hoja(); return false;"
                                                    class="btn btn-outline-secondary w-100 mb-2 xfrm">
                                                    <i class="fa fa-file-medical-alt"></i> Abrir Inspección
                                                </a>
                                            </div>
                                        <?php } ?>

                                        <div class="col-sm">
                                            <a href="javascript:void(0);" id="btnContrato" target="_blank"
                                                class="btn w-100 mb-2"
                                                style="background-color:#e5533d;color:#fff;border:1px solid #e5533d;">
                                                <i class="fas fa-file-pdf"></i> Descargar contrato
                                            </a>
                                        </div>

                                    </div>

                                    <!-- 🔹 FILA 2 -->
                                    <div class="row">

                                        <?php if ($id_estado != 20) { ?>
                                            <div class="col-sm">
                                                <a href="javascript:void(0);" id="btnActualizarContrato"
                                                    class="btn w-100 mb-2"
                                                    style="background-color:#f0ad4e;color:#fff;border:1px solid #f0ad4e;">
                                                    <i class="fas fa-file-pdf"></i> Generar contrato
                                                </a>
                                            </div>
                                        <?php } ?>

                                        <?php if (tiene_permiso(189)) { ?>
                                            <div class="col-sm">
                                                <a href="javascript:void(0);" id="btnanularContrato" target="_blank"
                                                    class="btn btn-danger w-100 mb-2" <i class="fas fa-file-pdf"></i> Anular
                                                    contrato
                                                </a>
                                            </div>
                                        <?php } ?>

                                        <div class="col-sm">
                                            <a href="#" onclick="$('#ModalWindow2').modal('hide'); return false;"
                                                class="btn btn-light w-100 mb-2 xfrm">
                                                <?php echo 'Cerrar'; ?>
                                            </a>
                                        </div>

                                    </div>

                                </div>

                                <input type="hidden" id="foto_comprobante_in" name="foto"
                                    value="<?php echo htmlspecialchars($foto ?? ''); ?>">
                                <input type="hidden" id="foto_televentas_comprobante_in" name="foto_televentas"
                                    value="<?php echo htmlspecialchars($foto_televentas ?? ''); ?>">
                                <input type="hidden" id="archivo_expediente_in" name="archivo_expediente"
                                    value="<?php echo htmlspecialchars($archivo_expediente ?? ''); ?>">

                            </fieldset>
                        </form>

                        <?php ?>

                    </div>

                </div>

            </div>


        </div>

        <!-- HISTORIAL -->
        <div class="tab-pane fade " id="nav_historial" role="tabpanel"></div>


        <!-- fotos ventas -->
        <div class="tab-pane fade " id="nav_Fotos_venta" role="tabpanel">
        </div>

        <!-- CONTRATO HISTORIAL -->
        <div class="tab-pane fade " id="nav_contratos" role="tabpanel"></div>


        <!-- La pestaña "Fotos de Comprobante de Pago" se elimino: el comprobante ("foto") y el recibo
     de televentas ("foto_televentas") se movieron a la pestaña "Comprobantes de Pago"
     (ventas_comprobantes_pago.php). -->

    </div>


    <!-- Comprobantes de Pago (banco/fecha/referencia/monto leidos con IA): se carga por AJAX
     desde ventas_comprobantes_pago.php (programa aparte, igual que nav_Fotos_venta /
     ventas_fotos_web.php) para no cargar de codigo esta pantalla principal. -->
    <div class="tab-pane fade " id="nav_comprobantes_pago" role="tabpanel"></div>


    <!-- errores -->
    <div class="tab-pane fade mt-5 mb-5" id="nav_deshabilitado" role="tabpanel">
        <div class="alert alert-warning" role="alert">Debe Guardar el documento para poder continuar con esta sección
        </div>
    </div>


    <script>
        $(function () {

            // Habilita/deshabilita campos de financiera según tipo de venta (1=contado, 2=crédito)
            function toggleFinanciera() {
                var esCredito = $('#venta_cont_cred').val() == '2';
                $('#id_financiera, #id_financiera_estado').prop('disabled', !esCredito).trigger('change');
                $('#asesor_financiera').prop('disabled', !esCredito);
                $('#id_financiera').closest('.col-md').toggle(esCredito);
                $('#id_financiera_estado').closest('.col-md').toggle(esCredito);
                $('#asesor_financiera').closest('.col-md').toggle(esCredito);
            }

            $('#venta_cont_cred').on('change', toggleFinanciera);
            toggleFinanciera(); // estado inicial al cargar

            // Inicializar base de precio antes de ajustes: final + descuento - extras
            var _precioVentaInit = parseFloat($('#precio_minimo').val()) || 0;
            var _descuentoInit = parseFloat($('#valor_descuento').val()) || 0;
            var _extrasInit = parseFloat($('#valor_extras').val()) || 0;
            $('#precio_minimo').data('precio-original', _precioVentaInit + _descuentoInit - _extrasInit);

            // Calcula precio de venta: resta descuento y suma extras
            function calcularPrecioConDescuento() {
                var precioOriginal = parseFloat($('#precio_minimo').data('precio-original')) || 0;
                var descuento = parseFloat($('#valor_descuento').val()) || 0;
                var extras = parseFloat($('#valor_extras').val()) || 0;
                var precioFinal = precioOriginal - descuento + extras;
                $('#precio_minimo').val(precioFinal);
            }

            $('#valor_descuento, #valor_extras').on('input change', calcularPrecioConDescuento);

            $('#btnguardar').on('click', function (e) {
                //debugger;
                e.preventDefault();

                popupconfirmar(
                    'Confirmación',
                    '¿Seguro desea guardar?',
                    async function () {

                        const resultado = await procesarAsync(
                            'ventas_mant_contrato.php?a=g',
                            'forma_ventas',
                            ''
                        );

                        if (!resultado.ok) {
                            mytoast('error', resultado.msg, 3000);
                        } else {
                            mytoast('success', resultado.msg, 3000);
                            //$('#ModalWindow2').modal('hide');
                        }
                    }
                );
            });

            $('#btnContrato').on('click', function (e) {
                e.preventDefault();

                const id = $('#id').val();
                const numeroVenta = $('#numero').val();

                if (!id) {
                    mytoast('error', 'No hay ID', 3000);
                    return;
                }

                //const persona_juridica=$('#persona_juridica').val();
                const persona_juridica = $('#persona_juridica').is(':checked') ? 1 : 0;

                popupconfirmar(
                    'Confirmación',
                    '¿Deseas descargar el contrato?',
                    function () {

                        $.ajax({
                            url: 'ventas_mant_contrato.php',
                            type: 'GET',
                            dataType: 'json',
                            data: {
                                a: 'print_check',
                                id: id,
                                numeroVenta: numeroVenta,
                                persona_juridica: persona_juridica,
                                id_contrato: 0,
                                reimpresion: 0
                            },
                            success: function (resp) {
                                if (resp.ok) {

                                    mytoast(
                                        'success',
                                        'Contrato listo: ' + resp.numero_contrato,
                                        3000
                                    );

                                    // 🔥 quitar aviso de salida
                                    window.onbeforeunload = null;
                                    $(window).off('beforeunload');

                                    // 👉 ahora sí descargar
                                    window.location.href =
                                        'ventas_mant_contrato.php?a=print&id=' +
                                        encodeURIComponent(id) +
                                        '&persona_juridica=' + encodeURIComponent(persona_juridica)
                                    '&id_contrato=' + encodeURIComponent(0) +
                                        '&reimpresion=' + encodeURIComponent(0);


                                } else {
                                    mytoast(
                                        'error',
                                        resp.error || 'Error al generar contrato',
                                        3000
                                    );
                                }
                            },
                            error: function () {
                                mytoast(
                                    'error',
                                    'Error de comunicación con el servidor',
                                    3000
                                );
                            }
                        });

                    }
                );

            });

            $('#btnActualizarContrato').on('click', function (e) {
                e.preventDefault();

                const id = $('#id').val();
                const numeroVenta = $('#numero').val();

                const estado = $('#id_estado').val();

                if (estado == 20) {
                    mytoast('error', 'No puede generar contrato en estado Vendido o entregado');
                    return;
                }


                //const persona_juridica=$('#persona_juridica').val();
                const persona_juridica = $('#persona_juridica').is(':checked') ? 1 : 0;

                if (!id) {
                    alert('No hay ID');
                    return;
                }

                popupconfirmar(
                    'Confirmación',
                    '¿Seguro desea generar el contrato? Los datos se sustituirán si previamente ya existía un contrato.',
                    function () {

                        $.ajax({
                            url: 'ventas_mant_contrato.php',
                            type: 'GET',
                            dataType: 'json',
                            data: {
                                a: 'actcontrato',
                                id: id,
                                numeroVenta: numeroVenta,
                                persona_juridica: persona_juridica
                            },
                            success: function (resp) {
                                if (resp.ok) {
                                    mytoast(
                                        'success',
                                        'Contrato generado: ' + resp.numero_contrato,
                                        3000
                                    );
                                } else {
                                    mytoast(
                                        'error',
                                        resp.error || 'Error inesperado',
                                        3000
                                    );
                                }
                            },
                            error: function () {
                                mytoast(
                                    'error',
                                    'Error de comunicación con el servidor',
                                    3000
                                );
                            }
                        });

                    }
                );

            });

            $('#btnanularContrato').on('click', function (e) {
                e.preventDefault();

                const id = $('#id').val();
                const numeroVenta = $('#numero').val();

                if (!id) {
                    mytoast('error', 'No hay ID', 3000);
                    return;
                }

                popupconfirmar(
                    'Confirmación',
                    '¿Seguro desea anular el contrato activo? Esta acción no se puede deshacer.',
                    function () {

                        $.ajax({
                            url: 'ventas_mant_contrato.php',
                            type: 'GET',
                            dataType: 'json',
                            data: {
                                a: 'anularcontrato', // 👈 acción nueva en tu backend
                                id: id,
                                numeroVenta: numeroVenta
                            },
                            success: function (resp) {
                                if (resp.ok) {
                                    mytoast(
                                        'success',
                                        'Contrato anulado correctamente',
                                        3000
                                    );

                                    // opcional: refrescar o cambiar estado en pantalla
                                    // location.reload();

                                } else {
                                    mytoast(
                                        'error',
                                        resp.error || 'Error al anular contrato',
                                        3000
                                    );
                                }
                            },
                            error: function () {
                                mytoast(
                                    'error',
                                    'Error de comunicación con el servidor',
                                    3000
                                );
                            }
                        });

                    }
                );
            });

        });


        function descargar_contrato(id_venta, id_contrato, persona_juridica, reimpresion) {

            if (!id_venta) {
                mytoast('error', 'No hay ID', 3000);
                return;
            }

            popupconfirmar(
                'Confirmación',
                '¿Deseas descargar el contrato?',
                function () {

                    $.ajax({
                        url: 'ventas_mant_contrato.php',
                        type: 'GET',
                        dataType: 'json',
                        data: {
                            a: 'print_check',
                            id: id_venta,
                            persona_juridica: persona_juridica,
                            id_contrato: id_contrato,
                            reimpresion: reimpresion ? 1 : 0
                        },
                        success: function (resp) {

                            if (resp.ok) {

                                mytoast(
                                    'success',
                                    'Contrato listo: ' + resp.numero_contrato,
                                    3000
                                );

                                window.onbeforeunload = null;
                                $(window).off('beforeunload');



                                window.location.href =
                                    //'ventas_mant_.php?a=print' +
                                    'ventas_mant_contrato.php?a=print' +


                                    '&id=' + encodeURIComponent(id_venta) +
                                    '&persona_juridica=' + encodeURIComponent(persona_juridica) +
                                    '&id_contrato=' + encodeURIComponent(id_contrato) +
                                    '&reimpresion=' + encodeURIComponent(reimpresion ? 1 : 0);

                            } else {

                                mytoast(
                                    'error',
                                    resp.error || 'Error al generar contrato',
                                    3000
                                );

                            }
                        },
                        error: function () {

                            mytoast(
                                'error',
                                'Error de comunicación con el servidor',
                                3000
                            );

                        }
                    });

                }
            );
        }


    </script>


    <script>

        /*         function toggleClientePorEstado() {
                
                //let valor = $('#id_estado option:selected').text().toLowerCase();
                let generaContrato = $('#genera_contrato').val();
                // o si prefieres por value:
                // let valor = $('#id_estado').val();
        
                //if (valor === 'en negociacion' || valor === 'vendido entregado') {
                if (generaContrato == '1') {
                    $('#clientediv').slideDown();
                } else {
                    $('#clientediv').slideUp();
                }
            } */

        function toggleClientePorEstado() {

            let estado = $('#id_estado').val();

            // ⚠️ Si no hay valor, ocultar y salir
            if (!estado) {
                $('#clientediv').slideUp();
                return;
            }

            $.ajax({
                url: 'ventas_mant_contrato.php',
                type: 'GET',
                dataType: 'json',
                data: {
                    a: 'check_generar_contrato',
                    estado: estado
                },
                success: function (resp) {

                    if (resp.ok) {

                        if (resp.generar_contrato == 1) {
                            $('#clientediv').slideDown();
                        } else {
                            $('#clientediv').slideUp();
                        }

                    } else {
                        mytoast('error', resp.error, 3000);
                    }
                },
                error: function () {
                    mytoast('error', 'Error de comunicación', 3000);
                }
            });
        }


        function abrir_hoja() {
            hinspeccion = $('#id_inspeccion').val();
            $('#ModalWindow2').modal('hide');
            get_page('pagina', 'inspeccion_mant.php?a=v&cid=' + hinspeccion, 'Hoja de Inspección', false);
        }

        function insp_guardar_foto(arch, campo) {

            $('#' + campo).val(arch);
            $('#files_' + campo).text('Guardado');
            $('#lk' + campo).html(arch);
            // thumb_agregar() agrega la miniatura dentro de #insp_fotos_thumbs, que vive en la
            // pestaña "Fotos de Comprobante de Pago": solo aplica al campo "foto" (comprobante),
            // que sigue ahi. "foto_televentas" ahora se sube desde la pestaña "Comprobantes de
            // Pago" y ya tiene su propia miniatura (ver ventas_comprobantes_pago.php).
            if (campo === 'foto') { thumb_agregar(arch); }
            // Actualizar hidden inputs dentro del formulario para que se guarden al hacer submit
            if (campo === 'foto') { $('#foto_comprobante_in').val(arch); }
            if (campo === 'foto_televentas') { $('#foto_televentas_comprobante_in').val(arch); }
            if (campo === 'archivo_expediente') { $('#archivo_expediente_in').val(arch); }
        }


        function mostrar_foto(imagen, folder = "uploa_d/") {

            Swal.fire({
                imageUrl: folder + imagen,

            });
        }


        function thumb_agregar(archivo) {
            if (archivo != '' && archivo != undefined) {

                var fext = archivo.substr(archivo.length - 3);

                if (fext == 'jpg' || fext == 'peg' || fext == 'png' || fext == 'gif') {
                    $("#insp_fotos_thumbs").append('<a href="#" onclick="mostrar_foto(\'' + archivo + '\'); return false;" ><img class="img  img-thumbnail mb-3 mr-3" src="uploa_d/thumbnail/' + archivo + '" ></a>');
                } else {
                    $("#insp_fotos_thumbs").append('<a href="uploa_d/' + archivo + '" target="_blank" class="img-thumbnail mb-3 mr-3" >' + archivo + '</a>');
                }
            }
        }

        function comb_actualizar_veh() {

            var datos = $('#id_producto').select2('data')[0];

            $('#forma_ventas input[id=placa] ').val(datos.placa);


        }

        function ventas_anular() {
            Swal.fire({
                title: 'Borrar',
                text: 'Desea Borrar este vehiculo?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Borrar',
                cancelButtonText: 'Cancelar'
            }).then((result) => {
                if (result.value) {
                    ventas_procesar('ventas_mant_contrato.php?a=del', 'forma_ventas', 'del');
                }
            })

        }

        function ventas_dfoto(foto) {
            Swal.fire({
                title: 'Borrar',
                text: 'Desea Borrar este foto?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Borrar',
                cancelButtonText: 'Cancelar'
            }).then((result) => {
                if (result.value) {
                    var cid = $('#id').val();
                    cargando(true);
                    $.ajax({
                        url: 'ventas_mant_contrato.php?a=dfoto&foto=' + foto,
                        type: 'POST',
                        dataType: 'json',
                        data: { id: cid },
                        success: function (json) {
                            cargando(false);
                            if (json && json[0] && json[0].pcode == 1) {
                                mytoast('success', json[0].pmsg, 3000);
                                $('#thumb_foto_' + foto).remove();
                                if (foto === 1) {
                                    $('#foto_comprobante_in').val('');
                                } else if (foto === 3) {
                                    $('#archivo_expediente_in').val('');
                                } else {
                                    $('#foto_televentas_comprobante_in').val('');
                                }
                            } else {
                                mytoast('error', json && json[0] ? json[0].pmsg : 'Error', 3000);
                            }
                        },
                        error: function () {
                            cargando(false);
                            mytoast('error', 'Error de comunicación', 3000);
                        }
                    });
                }
            })

        }

        function ventas_procesar(url, forma, adicional) {

            $("#" + forma + " .xfrm").addClass("disabled");

            cargando(true);


            var datos = $("#" + forma).serialize();

            $.post(url, datos, function (json) {

                if (json.length > 0) {
                    if (json[0].pcode == 0) {
                        cargando(false);
                        mytoast('error', json[0].pmsg, 3000);
                    }
                    if (json[0].pcode == 1) {
                        cargando(false);
                        mytoast('success', json[0].pmsg, 3000);

                        $("#" + forma + ' #id').val(json[0].pcid);

                        if (adicional == "del") {
                            $('#ModalWindow2').modal('hide');
                            $("#btn-filtro").click();
                        }
                        /*
                        if (adicional=="dfoto1") {     
                           $('#thumb_foto_1').remove();                                                                 
                        }
                        if (adicional=="dfoto2") {     
                           $('#thumb_foto_2').remove();                                                                 
                        }*/

                    }
                } else { cargando(false); mymodal('error', "Error", "Se produjo un error. Favor vuelva a intentar"); }

            })
                .done(function () {

                })
                .fail(function (xhr, status, error) {
                    cargando(false); mymodal('error', "Error", "Se produjo un error. Favor vuelva a intentar");
                })
                .always(function () {

                    $("#" + forma + " .xfrm").removeClass("disabled");
                });
        }


        function ventas_cambiartab(eltab) {

            var codigo = $('#id').val();
            var continuar = true;

            // Si hay un modal de Bootstrap abierto DENTRO de alguna pestaña (ej. el de confirmar los
            // datos de un comprobante de pago, en la pestaña "Comprobantes de Pago"), hay que cerrarlo
            // ANTES de esconder los tab-pane. $('.tab-pane').hide() esconde el modal de un solo golpe
            // (es descendiente del tab-pane), pero Bootstrap nunca se entera de que se cerro: su
            // backdrop se agrega aparte, como hermano de <body> (no dentro del tab-pane), y la clase
            // "modal-open" que le pone a <body> (bloquea el scroll de toda la pagina mientras el modal
            // esta abierto) nunca se quita. Resultado: al cambiar de pestaña con el modal abierto, la
            // pagina quedaba con el scroll bloqueado para siempre (no se podian ver los botones de
            // Guardar de la pestaña "Detalle"). Cerrandolo aqui, Bootstrap hace su limpieza normal.
            //
            // IMPORTANTE: el selector es ".tab-pane .modal.show" (solo modales DENTRO de una pestaña),
            // NUNCA ".modal.show" a secas -toda esta pantalla (con todos sus tabs) se carga adentro del
            // modal contenedor #ModalWindow2 (ver modalwindow2() en js/app5.js), que TAMBIEN tiene la
            // clase "modal show" mientras esta abierto. Con ".modal.show" a secas se estaba cerrando ESE
            // modal completo (osea, toda la pantalla con todas las pestañas) cada vez que se cambiaba de
            // tab, en vez de cerrar solo el modal interno del comprobante.
            $('.tab-pane .modal.show').modal('hide');

            $('.tab-pane').hide();


            if (eltab != 'nav_detalle') {
                if (codigo == "0" || codigo == "") {
                    continuar = false;
                    $('#nav_deshabilitado').show();
                    $('#nav_deshabilitado').tab('show');
                }
            }


            if (eltab == 'nav_historial') {
                procesar_ventas_historial('nav_historial');
            }

            if (eltab == 'nav_contratos') {
                procesar_ventas_contrato_historial('nav_contratos');
            }

            if (eltab == 'nav_Fotos_venta') {
                var cid = $('#id').val();
                if (cid > 0) {
                    $('#nav_Fotos_venta').load('ventas_fotos_web.php?cid=' + cid);
                }
            }

            if (eltab == 'nav_comprobantes_pago') {
                var cid = $('#id').val();
                var id_estado = $('#id_estado').val();
                var id_producto = $('#id_producto').val();
                var pantalla = $('#pantalla').val();
                if (cid > 0) {
                    $('#nav_comprobantes_pago').load('ventas_comprobantes_pago.php?cid=' + cid + '&id_estado=' + id_estado + '&id_producto=' + id_producto + '&pantalla=' + pantalla);
                }
            }

            if (continuar == true) {
                $('#' + eltab).show();
                $('#' + eltab).tab('show');
            }

            //   nav_detalle
            // nav_fotos
            // nav_doctos 

        }



        function procesar_ventas_historial(campo) {

            var cid = $("#id").val();
            var pid = $('#id_producto').val();
            var url = 'ventas_historial.php?cid=' + cid + '&pid=' + pid;

            $(window).scrollTop(0);
            $("#" + campo).html('<div class="text-center mt-5 mb-5"><i class="fa fa-spinner fa-pulse fa-3x fa-fw"></i><br><span class="">' + 'Cargando' + '</span></div>');

            $("#" + campo).load(url, function (response, status, xhr) {

                if (status == "error") {

                    //$("#"+campo).html("Error"; // xhr.status + " " + xhr.statusText
                    $("#" + campo).html('<p>&nbsp;</p>');
                    mytoast('error', 'Error al cargar la pagina...', 6000);
                }

            });

        }

        function procesar_ventas_contrato_historial(campo) {

            var cid = $("#id").val();
            var pid = $('#id_producto').val();
            var url = 'ventas_contrato_historial.php?cid=' + cid + '&pid=' + pid;

            $(window).scrollTop(0);
            $("#" + campo).html('<div class="text-center mt-5 mb-5"><i class="fa fa-spinner fa-pulse fa-3x fa-fw"></i><br><span class="">' + 'Cargando' + '</span></div>');

            $("#" + campo).load(url, function (response, status, xhr) {

                if (status == "error") {

                    //$("#"+campo).html("Error"; // xhr.status + " " + xhr.statusText
                    $("#" + campo).html('<p>&nbsp;</p>');
                    mytoast('error', 'Error al cargar la pagina...', 6000);
                }

            });

        }


    </script>