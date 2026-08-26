<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['super_admin']);

$data = json_decode(file_get_contents("php://input"), true);
$taller_id = intval($data['taller_id'] ?? 0);
$modulo_id = intval($data['modulo_id'] ?? 0);
$activo = !empty($data['activo']);

if (!$taller_id || !$modulo_id) {
    echo json_encode(["error" => true, "mensaje" => "Faltan datos."]);
    exit;
}

try {
    $stmt = $conexion->prepare("
        INSERT INTO talleres_modulos (taller_id, modulo_id, activo)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE activo = VALUES(activo)
    ");
    $stmt->execute([$taller_id, $modulo_id, $activo ? 1 : 0]);

    registrar_bitacora($conexion, 'editar_modulo_taller', "taller_id=$taller_id modulo_id=$modulo_id activo=" . ($activo ? 1 : 0));
    echo json_encode(["error" => false, "mensaje" => "Actualizado."]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
