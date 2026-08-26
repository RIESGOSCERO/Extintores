<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$data = json_decode(file_get_contents('php://input'), true);
$telefono = trim($data['telefono_notificaciones'] ?? '');

// Vacío es válido (el admin puede desactivar los avisos por WhatsApp).
// Si mandan algo, validamos que sean solo dígitos razonables.
if ($telefono !== '' && !preg_match('/^[0-9+\s-]{7,20}$/', $telefono)) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "El teléfono no parece válido."]);
    exit;
}

try {
    $stmt = $conexion->prepare("UPDATE talleres SET telefono_notificaciones = ? WHERE id = ?");
    $stmt->execute([$telefono !== '' ? $telefono : null, taller_id_sesion()]);

    ob_end_clean();
    echo json_encode(["error" => false, "mensaje" => "Teléfono de notificaciones actualizado."]);
} catch (PDOException $e) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Error BD: " . $e->getMessage()]);
}
?>
