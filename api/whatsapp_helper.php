<?php
// ==========================================
// WHATSAPP - FUNCIONES DE AYUDA (API REST vía cURL)
// ==========================================
// Esta API (app.riesgoscero.org) soporta varias "instancias" (números
// de WhatsApp conectados) bajo un mismo token de acceso. Cada taller
// puede tener la suya propia (conectada por QR desde su panel), y tú
// como superadmin tienes tu propia instancia MAESTRA para avisarle a
// los talleres — no se mezclan entre sí.
require_once 'whatsapp_config.php';

function whatsapp_request($endpoint, $params = [], $token = null) {
    $params['access_token'] = $token ?: WHATSAPP_ACCESS_TOKEN;
    $url = WHATSAPP_BASE_URL . '/' . $endpoint . '?' . http_build_query($params);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    $respuesta = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        return ['ok' => false, 'data' => ['error' => $error]];
    }
    return ['ok' => $http_code >= 200 && $http_code < 300, 'data' => json_decode($respuesta, true)];
}

function whatsapp_crear_instancia($token = null) {
    return whatsapp_request('create_instance', [], $token);
}

function whatsapp_obtener_qr($instance_id, $token = null) {
    return whatsapp_request('get_qrcode', ['instance_id' => $instance_id], $token);
}

function whatsapp_establecer_webhook($instance_id, $webhook_url, $token = null) {
    return whatsapp_request('set_webhook', [
        'instance_id' => $instance_id,
        'webhook_url' => $webhook_url,
        'enable' => 'true'
    ], $token);
}

// "Reiniciar instancia" — cierra la sesión de WhatsApp Web para volver
// a escanear un QR, PERO conserva el mismo instance_id (y por lo tanto
// el mismo número si se vuelve a escanear con el mismo teléfono, o
// permite cambiar a otro). Útil cuando la conexión quedó "colgada".
function whatsapp_reiniciar_instancia($instance_id, $token = null) {
    return whatsapp_request('reboot', ['instance_id' => $instance_id], $token);
}

// "Restablecer instancia" — cierra sesión, CAMBIA el instance_id y
// borra todos los datos de la instancia anterior. Es el camino real
// para "cambiar de número": no tiene caso reutilizar el instance_id
// viejo si vas a conectar un WhatsApp distinto.
function whatsapp_restablecer_instancia($instance_id, $token = null) {
    return whatsapp_request('reset_instance', ['instance_id' => $instance_id], $token);
}

// "Reconectar" — intenta recuperar la conexión sin pedir un QR nuevo,
// para cuando se cayó la conexión pero la sesión de WhatsApp sigue
// vigente del lado del proveedor (ej. el celular se quedó sin señal un
// rato). Si la sesión de verdad ya expiró, esto no basta y hay que
// volver a escanear con 'conectar'.
function whatsapp_reconectar_instancia($instance_id, $token = null) {
    return whatsapp_request('reconnect', ['instance_id' => $instance_id], $token);
}

// Envía un mensaje de texto usando una instancia y token específicos.
// $numero debe incluir código de país sin signos, ej: 528112345678.
function whatsapp_enviar_texto($numero, $mensaje, $instance_id = null, $token = null) {
    $instancia = $instance_id ?: WHATSAPP_INSTANCE_ID;
    if (empty($instancia)) {
        return ['ok' => false, 'data' => ['error' => 'No hay ninguna instancia de WhatsApp conectada todavía.']];
    }
    return whatsapp_request('send', [
        'number' => $numero,
        'type' => 'text',
        'message' => $mensaje,
        'instance_id' => $instancia
    ], $token);
}

// ------------------------------------------------------------
// Envío a nombre de UN TALLER (usa la instancia que ese taller
// conectó con su propio QR). Si el taller no tiene WhatsApp
// conectado, no truena — simplemente no manda el mensaje y lo dice.
// ------------------------------------------------------------
function whatsapp_enviar_texto_taller($conexion, $taller_id, $numero, $mensaje) {
    $stmt = $conexion->prepare("SELECT whatsapp_instance_id, whatsapp_token, whatsapp_conectado FROM talleres WHERE id = ?");
    $stmt->execute([$taller_id]);
    $taller = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$taller || empty($taller['whatsapp_instance_id']) || !$taller['whatsapp_conectado']) {
        return ['ok' => false, 'data' => ['error' => 'Este taller todavía no tiene WhatsApp conectado.']];
    }

    return whatsapp_enviar_texto($numero, $mensaje, $taller['whatsapp_instance_id'], $taller['whatsapp_token'] ?: null);
}

// ------------------------------------------------------------
// Envío desde la instancia MAESTRA del superadmin (para avisarle a
// los talleres — cobros, prueba por vencer, etc.)
// ------------------------------------------------------------
function whatsapp_config_maestra($conexion) {
    $stmt = $conexion->query("SELECT clave, valor FROM configuracion_plataforma WHERE clave IN ('whatsapp_maestro_instance_id', 'whatsapp_maestro_token', 'whatsapp_maestro_conectado')");
    $filas = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    return [
        'instance_id' => $filas['whatsapp_maestro_instance_id'] ?? null,
        'token' => $filas['whatsapp_maestro_token'] ?? null,
        'conectado' => !empty($filas['whatsapp_maestro_conectado'])
    ];
}

function whatsapp_enviar_texto_maestro($conexion, $numero, $mensaje) {
    $config = whatsapp_config_maestra($conexion);
    if (empty($config['instance_id']) || !$config['conectado']) {
        return ['ok' => false, 'data' => ['error' => 'La instancia maestra del superadmin todavía no está conectada.']];
    }
    return whatsapp_enviar_texto($numero, $mensaje, $config['instance_id'], $config['token'] ?: null);
}

// Limpia un número a formato aceptado por la API (solo dígitos, con
// código de país). Si no trae código de país, asume México (52).
function whatsapp_normalizar_numero($numero) {
    $limpio = preg_replace('/[^0-9]/', '', (string)$numero);
    if (strlen($limpio) === 10) { // solo trae los 10 dígitos locales
        $limpio = '52' . $limpio;
    }
    return $limpio;
}

// ------------------------------------------------------------
// PERMISOS POR PLAN: cada tipo de aviso (vencimiento/cotizaciones/
// polizas) puede o no venir incluido en el plan del taller, y tener un
// tope mensual de mensajes compartido entre los tres tipos. Además, el
// propio taller puede apagar (nunca prender de más de lo que su plan
// permite) cada tipo desde su Configuración.
// ------------------------------------------------------------
function whatsapp_taller_puede_enviar($conexion, $taller_id, $tipo) {
    $columnasPlan = ['vencimiento' => 'wa_alertas_vencimiento', 'cotizaciones' => 'wa_cotizaciones', 'polizas' => 'wa_polizas'];
    $columnasTaller = ['vencimiento' => 'wa_activo_vencimiento', 'cotizaciones' => 'wa_activo_cotizaciones', 'polizas' => 'wa_activo_polizas'];

    if (!isset($columnasPlan[$tipo])) {
        return ['ok' => false, 'motivo' => 'Tipo de aviso no reconocido.'];
    }

    $stmt = $conexion->prepare("
        SELECT p.{$columnasPlan[$tipo]} as permitido_plan, p.wa_limite_mensajes_mes,
               t.{$columnasTaller[$tipo]} as activo_taller
        FROM talleres t
        LEFT JOIN planes p ON t.plan_id = p.id
        WHERE t.id = ?
    ");
    $stmt->execute([$taller_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        return ['ok' => false, 'motivo' => 'Taller no encontrado.'];
    }
    if (empty($row['permitido_plan'])) {
        return ['ok' => false, 'motivo' => 'Tu plan actual no incluye este tipo de aviso por WhatsApp.'];
    }
    if (isset($row['activo_taller']) && (int)$row['activo_taller'] === 0) {
        return ['ok' => false, 'motivo' => 'Desactivaste este tipo de aviso en tu Configuración.'];
    }
    if ($row['wa_limite_mensajes_mes'] !== null) {
        $stmtCount = $conexion->prepare("
            SELECT COUNT(*) FROM whatsapp_mensajes_log
            WHERE taller_id = ? AND MONTH(fecha_envio) = MONTH(CURDATE()) AND YEAR(fecha_envio) = YEAR(CURDATE())
        ");
        $stmtCount->execute([$taller_id]);
        if ((int)$stmtCount->fetchColumn() >= (int)$row['wa_limite_mensajes_mes']) {
            return ['ok' => false, 'motivo' => 'Alcanzaste el límite mensual de mensajes de WhatsApp de tu plan.'];
        }
    }
    return ['ok' => true];
}

function whatsapp_registrar_envio($conexion, $taller_id, $tipo) {
    try {
        $stmt = $conexion->prepare("INSERT INTO whatsapp_mensajes_log (taller_id, tipo, fecha_envio) VALUES (?, ?, NOW())");
        $stmt->execute([$taller_id, $tipo]);
    } catch (Exception $e) { /* nunca truena el envío por un error de bitácora */ }
}

// ------------------------------------------------------------
// Envoltura recomendada para mandar avisos automáticos a un cliente a
// nombre de un taller: valida el permiso del plan ANTES de gastar el
// envío, y si se logra, lo registra para el conteo del límite mensual.
// $tipo: 'vencimiento' | 'cotizaciones' | 'polizas'
// ------------------------------------------------------------
function whatsapp_enviar_notificacion_taller($conexion, $taller_id, $tipo, $numero, $mensaje) {
    $permiso = whatsapp_taller_puede_enviar($conexion, $taller_id, $tipo);
    if (!$permiso['ok']) {
        return ['ok' => false, 'data' => ['error' => $permiso['motivo']], 'omitido_por_plan' => true];
    }
    $resultado = whatsapp_enviar_texto_taller($conexion, $taller_id, $numero, $mensaje);
    if ($resultado['ok']) {
        whatsapp_registrar_envio($conexion, $taller_id, $tipo);
    }
    return $resultado;
}
?>
