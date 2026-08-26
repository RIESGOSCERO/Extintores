<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['super_admin']);

$data = json_decode(file_get_contents("php://input"), true);
$taller_id = intval($data['taller_id'] ?? 0);

if ($taller_id === 0) {
    echo json_encode(["error" => true, "mensaje" => "Falta el taller."]);
    exit;
}

try {
    // El superadmin puede asignar de una vez el instance_id y token que
    // ese taller va a usar (por ejemplo, si ya los aprovisionó él mismo
    // desde el proveedor de WhatsApp), sin que el taller tenga que pasar
    // por el flujo de "crear instancia" — solo escanea el QR con
    // whatsapp_taller.php?accion=conectar una vez que ya tiene su
    // instance_id asignado aquí.
    $stmt = $conexion->prepare("UPDATE talleres SET whatsapp_instance_id = ?, whatsapp_token = ?, whatsapp_conectado = 0 WHERE id = ?");
    $stmt->execute([
        trim($data['whatsapp_instance_id'] ?? '') ?: null,
        trim($data['whatsapp_token'] ?? '') ?: null,
        $taller_id
    ]);

    registrar_bitacora($conexion, 'asignar_whatsapp_taller', "taller_id=$taller_id");
    echo json_encode(["error" => false, "mensaje" => "Instancia de WhatsApp asignada. El taller ya puede escanear su QR desde su Configuración."]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
