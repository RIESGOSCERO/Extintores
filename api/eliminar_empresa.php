<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$json = file_get_contents('php://input');
$data = json_decode($json, true);

if (empty($data['id'])) {
    echo json_encode(["error" => true, "mensaje" => "Falta el ID de la empresa."]); exit;
}

try {
    verificar_pertenece_taller($conexion, 'empresas', 'taller_id', $data['id']);
    // Cambiamos el estatus a Inactivo
    $stmt = $conexion->prepare("UPDATE empresas SET estatus = 'Inactivo' WHERE id = :id");
    $stmt->execute([':id' => $data['id']]);
    
    registrar_bitacora($conexion, 'eliminar_empresa', "empresa_id={$data['id']}");
    echo json_encode(["error" => false, "mensaje" => "Empresa dada de baja exitosamente."]);
} catch (PDOException $e) {
    echo json_encode(["error" => true, "mensaje" => "Error BD: " . $e->getMessage()]);
}
?>