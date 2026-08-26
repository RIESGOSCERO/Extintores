<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);
require_once 'whatsapp_helper.php';

$taller_id = taller_id_sesion();
$accion = $_GET['accion'] ?? ($_POST['accion'] ?? '');

// Construye la URL pública de nuestro webhook, con el taller ya
// identificado en la propia URL — así, cuando llegue el aviso de
// "conectado", sabemos exactamente qué fila actualizar sin adivinar.
function whatsapp_url_webhook_taller($taller_id) {
    $protocolo = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $base = $protocolo . '://' . $_SERVER['HTTP_HOST'] . dirname(dirname($_SERVER['REQUEST_URI'])) . '/api/whatsapp_webhook.php';
    return $base . '?secreto=' . WHATSAPP_WEBHOOK_SECRETO . '&taller_id=' . $taller_id;
}

try {
    switch ($accion) {

        case 'estado':
            $stmt = $conexion->prepare("SELECT whatsapp_instance_id, whatsapp_numero, whatsapp_conectado FROM talleres WHERE id = ?");
            $stmt->execute([$taller_id]);
            $t = $stmt->fetch(PDO::FETCH_ASSOC);
            echo json_encode(["error" => false, "conectado" => (bool)$t['whatsapp_conectado'], "numero" => $t['whatsapp_numero'], "tiene_instancia" => !empty($t['whatsapp_instance_id'])]);
            break;

        case 'conectar':
            // Si el taller ya tiene una instancia asignada (por él mismo o
            // por el superadmin), la reutilizamos; si no, se crea una nueva.
            $stmt = $conexion->prepare("SELECT whatsapp_instance_id, whatsapp_token FROM talleres WHERE id = ?");
            $stmt->execute([$taller_id]);
            $t = $stmt->fetch(PDO::FETCH_ASSOC);
            $instance_id = $t['whatsapp_instance_id'] ?? null;
            $token = $t['whatsapp_token'] ?? null;

            if (empty($instance_id)) {
                $resCrear = whatsapp_crear_instancia($token);
                $instance_id = $resCrear['data']['instance_id'] ?? $resCrear['data']['id'] ?? null;
                if (!$resCrear['ok'] || !$instance_id) {
                    echo json_encode(["error" => true, "mensaje" => "No se pudo crear la instancia: " . json_encode($resCrear['data'])]);
                    exit;
                }
                $stmtGuardar = $conexion->prepare("UPDATE talleres SET whatsapp_instance_id = ?, whatsapp_conectado = 0, whatsapp_qr_temporal = NULL WHERE id = ?");
                $stmtGuardar->execute([$instance_id, $taller_id]);
            } else {
                // Limpiamos cualquier QR viejo antes de pedir uno nuevo.
                $stmtLimpiar = $conexion->prepare("UPDATE talleres SET whatsapp_qr_temporal = NULL WHERE id = ?");
                $stmtLimpiar->execute([$taller_id]);
            }

            // Registramos (o refrescamos) el webhook cada vez que se intenta
            // conectar, para no depender de que haya quedado bien configurado
            // desde la primera vez. Es justo el canal por donde puede llegar
            // el QR si tu proveedor no lo manda en la respuesta directa.
            whatsapp_establecer_webhook($instance_id, whatsapp_url_webhook_taller($taller_id), $token);

            $resQr = whatsapp_obtener_qr($instance_id, $token);
            // Distintos proveedores usan distintos nombres de campo para el
            // QR — probamos los más comunes antes de rendirnos.
            $datosQr = $resQr['data'] ?? [];
            $qr = $datosQr['qrcode'] ?? $datosQr['qr'] ?? $datosQr['qr_code'] ?? $datosQr['base64'] ?? $datosQr['image'] ?? null;
            // Algunos proveedores anidan la respuesta un nivel más (ej. {"data":{"qrcode":"..."}})
            if (!$qr && isset($datosQr['data']) && is_array($datosQr['data'])) {
                $qr = $datosQr['data']['qrcode'] ?? $datosQr['data']['qr'] ?? null;
            }

            if ($qr) {
                echo json_encode(["error" => false, "qr" => $qr]);
                exit;
            }

            // No vino en la respuesta directa: puede que tu proveedor lo
            // mande por Webhook por separado (así lo dice su documentación).
            // Le avisamos al frontend que siga preguntando en vez de
            // marcarlo como error de una vez.
            echo json_encode([
                "error" => false,
                "qr" => null,
                "esperando_webhook" => true,
                "cruda" => $datosQr
            ]);
            break;

        case 'obtener_qr':
            // El frontend llama esto cada pocos segundos después de
            // 'conectar' si el QR no vino de inmediato, por si ya llegó
            // por Webhook mientras tanto.
            $stmt = $conexion->prepare("SELECT whatsapp_qr_temporal, whatsapp_qr_fecha, whatsapp_conectado FROM talleres WHERE id = ?");
            $stmt->execute([$taller_id]);
            $t = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!empty($t['whatsapp_conectado'])) {
                echo json_encode(["error" => false, "qr" => null, "ya_conectado" => true]);
                exit;
            }
            // El QR de WhatsApp caduca rápido (suele ser cosa de segundos a
            // un minuto) — si el que tenemos guardado ya es viejo, mejor
            // decir que no hay uno vigente en vez de mostrar uno inválido.
            $vigente = !empty($t['whatsapp_qr_fecha']) && (strtotime($t['whatsapp_qr_fecha']) > (time() - 90));
            echo json_encode(["error" => false, "qr" => $vigente ? $t['whatsapp_qr_temporal'] : null]);
            break;

        case 'verificar':
            // Tu proveedor no tiene un endpoint para "preguntar" el estatus
            // — el webhook ya actualizó whatsapp_conectado en cuanto WhatsApp
            // avisó que se conectó. Aquí solo leemos lo que ya se guardó.
            $stmt = $conexion->prepare("SELECT whatsapp_instance_id, whatsapp_conectado, whatsapp_numero FROM talleres WHERE id = ?");
            $stmt->execute([$taller_id]);
            $t = $stmt->fetch(PDO::FETCH_ASSOC);
            if (empty($t['whatsapp_instance_id'])) {
                echo json_encode(["error" => true, "mensaje" => "Todavía no has iniciado la conexión."]);
                exit;
            }
            echo json_encode(["error" => false, "conectado" => (bool)$t['whatsapp_conectado'], "numero" => $t['whatsapp_numero']]);
            break;

        case 'desconectar':
            $stmt = $conexion->prepare("UPDATE talleres SET whatsapp_conectado = 0 WHERE id = ?");
            $stmt->execute([$taller_id]);
            echo json_encode(["error" => false, "mensaje" => "Marcado como desconectado. Vuelve a escanear el QR cuando quieras reconectar."]);
            break;

        case 'reiniciar':
            // Cierra la sesión de WhatsApp Web para volver a escanear —
            // mismo instance_id, mismo número si escaneas con el mismo
            // teléfono. Sirve cuando la conexión se quedó "colgada".
            $stmt = $conexion->prepare("SELECT whatsapp_instance_id, whatsapp_token FROM talleres WHERE id = ?");
            $stmt->execute([$taller_id]);
            $t = $stmt->fetch(PDO::FETCH_ASSOC);
            if (empty($t['whatsapp_instance_id'])) {
                echo json_encode(["error" => true, "mensaje" => "Todavía no tienes ninguna instancia conectada."]);
                exit;
            }
            $res = whatsapp_reiniciar_instancia($t['whatsapp_instance_id'], $t['whatsapp_token']);
            if (!$res['ok']) {
                echo json_encode(["error" => true, "mensaje" => "No se pudo reiniciar: " . json_encode($res['data'])]);
                exit;
            }
            $stmtLimpiar = $conexion->prepare("UPDATE talleres SET whatsapp_conectado = 0, whatsapp_qr_temporal = NULL WHERE id = ?");
            $stmtLimpiar->execute([$taller_id]);
            echo json_encode(["error" => false, "mensaje" => "Instancia reiniciada. Da clic en 'Conectar' para escanear el nuevo QR."]);
            break;

        case 'cambiar_numero':
            // Cierra sesión, CAMBIA el instance_id y borra los datos de la
            // instancia anterior — este es el camino real para conectar un
            // WhatsApp distinto (no tiene caso reciclar el instance_id
            // viejo si va a ser otro número).
            $stmt = $conexion->prepare("SELECT whatsapp_instance_id, whatsapp_token FROM talleres WHERE id = ?");
            $stmt->execute([$taller_id]);
            $t = $stmt->fetch(PDO::FETCH_ASSOC);
            if (empty($t['whatsapp_instance_id'])) {
                echo json_encode(["error" => true, "mensaje" => "Todavía no tienes ninguna instancia que cambiar."]);
                exit;
            }
            $res = whatsapp_restablecer_instancia($t['whatsapp_instance_id'], $t['whatsapp_token']);
            if (!$res['ok']) {
                echo json_encode(["error" => true, "mensaje" => "No se pudo restablecer la instancia: " . json_encode($res['data'])]);
                exit;
            }
            // Si el proveedor regresa el instance_id nuevo lo guardamos de
            // una vez; si no, lo dejamos vacío para que el próximo
            // "Conectar" cree uno desde cero — cualquiera de los dos casos
            // queda bien resuelto.
            $nuevoInstanceId = $res['data']['instance_id'] ?? $res['data']['id'] ?? null;
            $stmtActualizar = $conexion->prepare("UPDATE talleres SET whatsapp_instance_id = ?, whatsapp_conectado = 0, whatsapp_numero = NULL, whatsapp_qr_temporal = NULL WHERE id = ?");
            $stmtActualizar->execute([$nuevoInstanceId, $taller_id]);
            echo json_encode(["error" => false, "mensaje" => "Listo para conectar un número nuevo. Da clic en 'Conectar' y escanea con el WhatsApp que quieras usar ahora."]);
            break;

        case 'reconectar':
            // Intenta recuperar la conexión sin pedir un QR nuevo — para
            // cuando se cayó la conexión pero la sesión sigue vigente del
            // lado del proveedor. Si la sesión de verdad ya expiró, esto
            // no basta y hay que usar "Conectar" para escanear de nuevo.
            $stmt = $conexion->prepare("SELECT whatsapp_instance_id, whatsapp_token FROM talleres WHERE id = ?");
            $stmt->execute([$taller_id]);
            $t = $stmt->fetch(PDO::FETCH_ASSOC);
            if (empty($t['whatsapp_instance_id'])) {
                echo json_encode(["error" => true, "mensaje" => "Todavía no tienes ninguna instancia que reconectar."]);
                exit;
            }
            $res = whatsapp_reconectar_instancia($t['whatsapp_instance_id'], $t['whatsapp_token']);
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
