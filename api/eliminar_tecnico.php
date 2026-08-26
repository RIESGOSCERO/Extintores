<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$json = file_get_contents('php://input');
$data = json_decode($json, true);

if (empty($data['id'])) {
    echo json_encode(["error" => true, "mensaje" => "Falta el ID del técnico."]); exit;
}

try {
    verificar_pertenece_taller($conexion, 'usuarios', 'taller_id', $data['id']);
    // Cambiamos el estatus a Inactivo en lugar de borrarlo
    $stmt = $conexion->prepare("UPDATE usuarios SET estatus = 'Inactivo' WHERE id = :id");
    $stmt->execute([':id' => $data['id']]);
    
    registrar_bitacora($conexion, 'eliminar_tecnico', "usuario_id={$data['id']}");
    echo json_encode(["error" => false, "mensaje" => "Técnico dado de baja exitosamente."]);
} catch (PDOException $e) {
    echo json_encode(["error" => true, "mensaje" => "Error BD: " . $e->getMessage()]);
}
?>