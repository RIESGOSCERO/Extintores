<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$data = json_decode(file_get_contents("php://input"), true);
$empresa_id = intval($data['empresa_id'] ?? 0);
$modulo_id = intval($data['modulo_id'] ?? 0);
$activo = !empty($data['activo']);

if (!$empresa_id || !$modulo_id) { echo json_encode(["error" => true, "mensaje" => "Faltan datos."]); exit; }

try {
    verificar_pertenece_taller($conexion, 'empresas', 'taller_id', $empresa_id);
    $taller_id = taller_id_sesion();

    // Blindaje: no se puede prender para un cliente un módulo que el
    // taller mismo no tiene activo.
    $stmtCheck = $conexion->prepare("SELECT activo FROM talleres_modulos WHERE taller_id = ? AND modulo_id = ?");
    $stmtCheck->execute([$taller_id, $modulo_id]);
    if ($activo && $stmtCheck->fetchColumn() != 1) {
        echo json_encode(["error" => true, "mensaje" => "Tu taller no tiene este módulo activo."]);
        exit;
    }

    $stmt = $conexion->prepare("
        INSERT INTO empresas_modulos (empresa_id, modulo_id, activo)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE activo = VALUES(activo)
    ");
    $stmt->execute([$empresa_id, $modulo_id, $activo ? 1 : 0]);

    echo json_encode(["error" => false, "mensaje" => "Actualizado."]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
