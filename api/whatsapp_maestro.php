<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['super_admin']);
require_once 'whatsapp_helper.php';

$accion = $_GET['accion'] ?? ($_POST['accion'] ?? '');

function guardar_config_plataforma($conexion, $clave, $valor) {
    $stmt = $conexion->prepare("INSERT INTO configuracion_plataforma (clave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)");
    $stmt->execute([$clave, $valor]);
}

function whatsapp_url_webhook_maestro() {
    $protocolo = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $base = $protocolo . '://' . $_SERVER['HTTP_HOST'] . dirname(dirname($_SERVER['REQUEST_URI'])) . '/api/whatsapp_webhook.php';
    return $base . '?secreto=' . WHATSAPP_WEBHOOK_SECRETO . '&owner=maestro';
}

try {
    switch ($accion) {

        case 'estado':
            $config = whatsapp_config_maestra($conexion);
            echo json_encode([
                "error" => false,
                "conectado" => $config['conectado'],
                "tiene_instancia" => !empty($config['instance_id'])
            ]);
            break;

        case 'conectar':
            $config = whatsapp_config_maestra($conexion);
            $instance_id = $config['instance_id'];
            $token = $config['token'];

            if (empty($instance_id)) {
                $resCrear = whatsapp_crear_instancia($token);
                $instance_id = $resCrear['data']['instance_id'] ?? $resCrear['data']['id'] ?? null;
                if (!$resCrear['ok'] || !$instance_id) {
                    echo json_encode(["error" => true, "mensaje" => "No se pudo crear la instancia: " . json_encode($resCrear['data'])]);
                    exit;
                }
                guardar_config_plataforma($conexion, 'whatsapp_maestro_instance_id', $instance_id);
                guardar_config_plataforma($conexion, 'whatsapp_maestro_conectado', '0');
            }
            guardar_config_plataforma($conexion, 'whatsapp_maestro_qr', '');

            whatsapp_establecer_webhook($instance_id, whatsapp_url_webhook_maestro(), $token);

            $resQr = whatsapp_obtener_qr($instance_id, $token);
            $datosQr = $resQr['data'] ?? [];
            $qr = $datosQr['qrcode'] ?? $datosQr['qr'] ?? $datosQr['qr_code'] ?? $datosQr['base64'] ?? $datosQr['image'] ?? null;
            if (!$qr && isset($datosQr['data']) && is_array($datosQr['data'])) {
                $qr = $datosQr['data']['qrcode'] ?? $datosQr['data']['qr'] ?? null;
            }

            if ($qr) {
                echo json_encode(["error" => false, "qr" => $qr]);
                exit;
            }

            echo json_encode([
                "error" => false,
                "qr" => null,
                "esperando_webhook" => true,
                "cruda" => $datosQr
            ]);
            break;

        case 'obtener_qr':
            $stmt = $conexion->query("SELECT clave, valor FROM configuracion_plataforma WHERE clave IN ('whatsapp_maestro_qr', 'whatsapp_maestro_qr_fecha', 'whatsapp_maestro_conectado')");
            $filas = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

            if (!empty($filas['whatsapp_maestro_conectado'])) {
                echo json_encode(["error" => false, "qr" => null, "ya_conectado" => true]);
                exit;
            }
            $fecha = $filas['whatsapp_maestro_qr_fecha'] ?? null;
            $vigente = $fecha && (strtotime($fecha) > (time() - 90));
            echo json_encode(["error" => false, "qr" => $vigente ? ($filas['whatsapp_maestro_qr'] ?? null) : null]);
            break;

        case 'verificar':
            // Igual que con los talleres: leemos lo que el webhook ya
            // actualizó, no hay endpoint de "preguntar estatus".
            $config = whatsapp_config_maestra($conexion);
            if (empty($config['instance_id'])) {
                echo json_encode(["error" => true, "mensaje" => "Todavía no has iniciado la conexión."]);
                exit;
            }
            echo json_encode(["error" => false, "conectado" => $config['conectado']]);
            break;

        case 'desconectar':
            guardar_config_plataforma($conexion, 'whatsapp_maestro_conectado', '0');
            echo json_encode(["error" => false, "mensaje" => "Marcado como desconectado."]);
            break;

        case 'reiniciar':
            $config = whatsapp_config_maestra($conexion);
            if (empty($config['instance_id'])) {
                echo json_encode(["error" => true, "mensaje" => "Todavía no tienes ninguna instancia conectada."]);
                exit;
            }
            $res = whatsapp_reiniciar_instancia($config['instance_id'], $config['token']);
            if (!$res['ok']) {
                echo json_encode(["error" => true, "mensaje" => "No se pudo reiniciar: " . json_encode($res['data'])]);
                exit;
            }
            guardar_config_plataforma($conexion, 'whatsapp_maestro_conectado', '0');
            guardar_config_plataforma($conexion, 'whatsapp_maestro_qr', '');
            echo json_encode(["error" => false, "mensaje" => "Instancia reiniciada. Da clic en 'Conectar' para escanear el nuevo QR."]);
            break;

        case 'cambiar_numero':
            $config = whatsapp_config_maestra($conexion);
            if (empty($config['instance_id'])) {
                echo json_encode(["error" => true, "mensaje" => "Todavía no tienes ninguna instancia que cambiar."]);
                exit;
            }
            $res = whatsapp_restablecer_instancia($config['instance_id'], $config['token']);
            if (!$res['ok']) {
                echo json_encode(["error" => true, "mensaje" => "No se pudo restablecer la instancia: " . json_encode($res['data'])]);
                exit;
            }
            $nuevoInstanceId = $res['data']['instance_id'] ?? $res['data']['id'] ?? '';
            guardar_config_plataforma($conexion, 'whatsapp_maestro_instance_id', $nuevoInstanceId);
            guardar_config_plataforma($conexion, 'whatsapp_maestro_conectado', '0');
            guardar_config_plataforma($conexion, 'whatsapp_maestro_qr', '');
            echo json_encode(["error" => false, "mensaje" => "Listo para conectar un número nuevo. Da clic en 'Conectar' y escanea con el WhatsApp que quieras usar ahora."]);
            break;

        case 'reconectar':
            $config = whatsapp_config_maestra($conexion);
            if (empty($config['instance_id'])) {
                echo json_encode(["error" => true, "mensaje" => "Todavía no tienes ninguna instancia que reconectar."]);
                exit;
            }
            $res = whatsapp_reconectar_instancia($config['instance_id'], $config['token']);
            if (!$res['ok']) {
                echo json_encode(["error" => true, "mensaje" => "No se pudo reconectar: " . json_encode($res['data'])]);
                exit;
            }
            echo json_encode(["error" => false, "mensaje" => "Se envió la orden de reconexión. Verifica en unos segundos si ya quedó conectado."]);
            break;

        default:
            echo json_encode(["error" => true, "mensaje" => "Acción no reconocida."]);
    }
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
