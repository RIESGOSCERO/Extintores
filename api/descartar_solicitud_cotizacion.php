<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$data = json_decode(file_get_contents('php://input'), true);
$id = intval($data['id'] ?? 0);
if (!$id) { echo json_encode(["error" => true, "mensaje" => "Falta el id."]); exit; }

try {
    $stmt = $conexion->prepare("UPDATE solicitudes_cotizacion SET estatus = 'Descartada' WHERE id = ? AND taller_id = ?");
    $stmt->execute([$id, taller_id_sesion()]);
    echo json_encode(["error" => false, "mensaje" => "Descartada."]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
