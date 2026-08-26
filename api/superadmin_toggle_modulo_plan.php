<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['super_admin']);

$data = json_decode(file_get_contents("php://input"), true);
$plan_id = intval($data['plan_id'] ?? 0);
$modulo_id = intval($data['modulo_id'] ?? 0);
$activo = !empty($data['activo']);

if (!$plan_id || !$modulo_id) {
    echo json_encode(["error" => true, "mensaje" => "Faltan datos."]);
    exit;
}

try {
    if ($activo) {
        $stmt = $conexion->prepare("INSERT IGNORE INTO planes_modulos (plan_id, modulo_id) VALUES (?, ?)");
        $stmt->execute([$plan_id, $modulo_id]);
    } else {
        $stmt = $conexion->prepare("DELETE FROM planes_modulos WHERE plan_id = ? AND modulo_id = ?");
        $stmt->execute([$plan_id, $modulo_id]);
    }
    registrar_bitacora($conexion, 'editar_modulo_plan', "plan_id=$plan_id modulo_id=$modulo_id activo=" . ($activo ? 1 : 0));
    echo json_encode(["error" => false, "mensaje" => "Actualizado."]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
