<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'whatsapp_helper.php';

$data = json_decode(file_get_contents("php://input"), true);

// Honeypot anti-spam: un campo invisible que un humano nunca llena, pero
// un bot que auto-rellena formularios sí. Si viene lleno, fingimos éxito
// y no hacemos nada (no le damos pistas al bot de que lo detectamos).
if (!empty($data['sitio_web'])) {
    echo json_encode(["error" => false, "mensaje" => "Registro recibido."]);
    exit;
}

$dias_prueba = 14;

if (!isset($data['nombre_taller']) || !isset($data['admin_email']) || !isset($data['plan_id']) || empty($data['telefono'])) {
    echo json_encode(["error" => true, "mensaje" => "Faltan datos del formulario."]);
    exit;
}

try {
    // Límite básico anti-abuso: no más de 5 registros por hora desde la misma IP
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'desconocida';
    $conexion->exec("CREATE TABLE IF NOT EXISTS registros_publicos_log (id INT AUTO_INCREMENT PRIMARY KEY, ip VARCHAR(45), fecha DATETIME DEFAULT CURRENT_TIMESTAMP)");
    $stmtIp = $conexion->prepare("SELECT COUNT(*) FROM registros_publicos_log WHERE ip = ? AND fecha > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
    $stmtIp->execute([$ip]);
    if ($stmtIp->fetchColumn() >= 5) {
        echo json_encode(["error" => true, "mensaje" => "Demasiados intentos. Intenta más tarde o contáctanos directamente."]);
        exit;
    }
    $conexion->prepare("INSERT INTO registros_publicos_log (ip) VALUES (?)")->execute([$ip]);

    $stmtPlan = $conexion->prepare("SELECT * FROM planes WHERE id = ? AND activo = 1");
    $stmtPlan->execute([$data['plan_id']]);
    $plan = $stmtPlan->fetch(PDO::FETCH_ASSOC);
    if (!$plan) {
        echo json_encode(["error" => true, "mensaje" => "El plan seleccionado no es válido."]); exit;
    }

    $telefono = whatsapp_normalizar_numero($data['telefono']);

    // Todavía no hay pasarela de pago conectada — el registro se crea
    // directo en periodo de prueba, sin pedir tarjeta ni tocar Conekta.
    $fecha_fin_prueba = date('Y-m-d', strtotime("+{$dias_prueba} days"));

    $conexion->beginTransaction();

    $stmtTaller = $conexion->prepare("
        INSERT INTO talleres
            (nombre, fecha_registro, estatus, plan_contratado, plan_id, telefono_notificaciones, fecha_fin_prueba, estatus_pago, fecha_proximo_pago)
        VALUES (?, CURDATE(), 'Activo', ?, ?, ?, ?, 'en_prueba', ?)
    ");
    $stmtTaller->execute([
        trim($data['nombre_taller']), $plan['nombre'], $plan['id'], $telefono, $fecha_fin_prueba, $fecha_fin_prueba
    ]);
    $taller_id = $conexion->lastInsertId();

    $stmtUser = $conexion->prepare("INSERT INTO usuarios (taller_id, nombre, email, password, rol) VALUES (?, ?, ?, ?, 'admin')");
    $stmtUser->execute([
        $taller_id, trim($data['admin_nombre']), trim($data['admin_email']),
        password_hash($data['admin_pass'], PASSWORD_DEFAULT)
    ]);

    $conexion->commit();

    // Mensaje de bienvenida desde tu instancia maestra — "mejor
    // esfuerzo": si tu WhatsApp maestro no está conectado todavía, o
    // falla el envío, el registro ya quedó guardado de todos modos, no
    // se pierde la cuenta por esto.
    $mensajeBienvenida = "👋 ¡Hola " . trim($data['admin_nombre']) . "!\n\n"
        . "Bienvenido a *Riesgos Cero* 🔥. Tu taller *" . trim($data['nombre_taller']) . "* ya está listo, "
        . "con $dias_prueba días de prueba gratis del plan *{$plan['nombre']}*.\n\n"
        . "Entra aquí para empezar: https://riesgoscero.org/extintores/\n\n"
        . "Cualquier duda, respóndenos por este mismo WhatsApp.";
    whatsapp_enviar_texto_maestro($conexion, $telefono, $mensajeBienvenida);

    try {
        $conexion->prepare("INSERT INTO talleres_seguimiento_log (taller_id, tipo) VALUES (?, 'bienvenida')")->execute([$taller_id]);
    } catch (Exception $e) { /* si la tabla de seguimiento aún no existe, no bloqueamos el registro por esto */ }

    echo json_encode(["error" => false, "mensaje" => "¡Cuenta creada! Tienes $dias_prueba días de prueba gratis. Ya puedes iniciar sesión."]);

} catch (Exception $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    echo json_encode(["error" => true, "mensaje" => "No se pudo completar el registro. Verifica que el correo no esté ya registrado."]);
}
?>
