<?php
// ==========================================
// WEBHOOK DE WHATSAPP
// ==========================================
// Aquí es donde de verdad nos enteramos de que un taller (o tu
// instancia maestra) terminó de escanear el QR y quedó conectado — tu
// proveedor NO tiene un endpoint para "preguntar" el estatus, todo
// llega por aquí en tiempo real.
//
// La URL de este webhook siempre incluye quién es el dueño de esa
// instancia (?taller_id=5 o ?owner=maestro), para saber qué fila
// actualizar sin tener que adivinar por instance_id solo.
require_once 'conexion.php';
require_once 'whatsapp_config.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_GET['secreto']) || !hash_equals(WHATSAPP_WEBHOOK_SECRETO, $_GET['secreto'])) {
    http_response_code(403);
    echo json_encode(["error" => true]);
    exit;
}

$payload = json_decode(file_get_contents('php://input'), true) ?: [];

try {
    // Guardamos el evento crudo por si luego hay que revisar el historial.
    $conexion->exec("CREATE TABLE IF NOT EXISTS whatsapp_eventos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        evento VARCHAR(50) DEFAULT NULL,
        payload TEXT,
        fecha DATETIME DEFAULT CURRENT_TIMESTAMP
    )");
    $stmt = $conexion->prepare("INSERT INTO whatsapp_eventos (evento, payload) VALUES (?, ?)");
    $stmt->execute([$payload['event'] ?? ($payload['type'] ?? 'desconocido'), json_encode($payload)]);
} catch (Exception $e) { /* no bloqueamos el webhook por un error de log */ }

// Distintos eventos usan distintos nombres de campo para decir "ya
// quedó conectado" o "se desconectó" — cubrimos los más comunes de
// este tipo de API.
$evento = strtolower((string)($payload['event'] ?? $payload['type'] ?? ''));
$estadoTexto = strtolower((string)($payload['status'] ?? $payload['state'] ?? ''));

$esConexion = in_array($evento, ['connected', 'ready', 'open', 'qr_confirmed'], true)
    || in_array($estadoTexto, ['connected', 'open'], true)
    || ($payload['connected'] ?? null) === true;

$esDesconexion = in_array($evento, ['disconnected', 'logout', 'close'], true)
    || in_array($estadoTexto, ['disconnected', 'close'], true)
    || ($payload['connected'] ?? null) === false;

$numero = $payload['number'] ?? $payload['phone'] ?? $payload['wid'] ?? null;

// Captura del código QR, por si tu proveedor lo manda por webhook en
// vez de (o además de) la respuesta directa de get_qrcode. Cubrimos
// los nombres de campo más comunes en este tipo de API.
$qrRecibido = $payload['qrcode'] ?? $payload['qr'] ?? $payload['qr_code'] ?? $payload['base64'] ?? null;
$esEventoQr = $qrRecibido !== null || in_array($evento, ['qr', 'qrcode', 'qr_code'], true);

if ($esEventoQr && $qrRecibido) {
    if (isset($_GET['owner']) && $_GET['owner'] === 'maestro') {
        $stmt = $conexion->prepare("INSERT INTO configuracion_plataforma (clave, valor) VALUES ('whatsapp_maestro_qr', ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)");
        $stmt->execute([$qrRecibido]);
        $stmt2 = $conexion->prepare("INSERT INTO configuracion_plataforma (clave, valor) VALUES ('whatsapp_maestro_qr_fecha', ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)");
        $stmt2->execute([date('Y-m-d H:i:s')]);
    } elseif (isset($_GET['taller_id'])) {
        $taller_id = intval($_GET['taller_id']);
        $stmt = $conexion->prepare("UPDATE talleres SET whatsapp_qr_temporal = ?, whatsapp_qr_fecha = NOW() WHERE id = ?");
        $stmt->execute([$qrRecibido, $taller_id]);
    }
}

if ($esConexion || $esDesconexion) {
    $nuevoEstatus = $esConexion ? 1 : 0;

    // Ya no hace falta el QR una vez conectado (o si se desconectó, el
    // siguiente intento pedirá uno nuevo) — lo limpiamos para no
    // mostrar un QR viejo y ya inválido la próxima vez.
    if (isset($_GET['owner']) && $_GET['owner'] === 'maestro') {
        $stmt = $conexion->prepare("INSERT INTO configuracion_plataforma (clave, valor) VALUES ('whatsapp_maestro_conectado', ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)");
        $stmt->execute([(string)$nuevoEstatus]);
        $stmtLimpiar = $conexion->prepare("DELETE FROM configuracion_plataforma WHERE clave IN ('whatsapp_maestro_qr', 'whatsapp_maestro_qr_fecha')");
        $stmtLimpiar->execute();
    } elseif (isset($_GET['taller_id'])) {
        $taller_id = intval($_GET['taller_id']);
        $stmt = $conexion->prepare("UPDATE talleres SET whatsapp_conectado = ?, whatsapp_numero = COALESCE(?, whatsapp_numero), whatsapp_qr_temporal = NULL, whatsapp_qr_fecha = NULL WHERE id = ?");
        $stmt->execute([$nuevoEstatus, $numero, $taller_id]);
    }
}

http_response_code(200);
echo json_encode(["error" => false]);
?>
