<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$data = json_decode(file_get_contents('php://input'), true);
$cobro_id = intval($data['cobro_id'] ?? 0);
$metodo = trim($data['metodo_pago'] ?? '');
$fecha = !empty($data['fecha_pago']) ? $data['fecha_pago'] : date('Y-m-d');

if ($cobro_id === 0) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Falta el cobro a marcar."]);
    exit;
}

try {
    verificar_pertenece_taller($conexion, 'polizas_cobros', 'taller_id', $cobro_id);

    $stmt = $conexion->prepare("UPDATE polizas_cobros SET pagado = 1, fecha_pago = ?, metodo_pago = ? WHERE id = ?");
    $stmt->execute([$fecha, $metodo, $cobro_id]);

    ob_end_clean();
    echo json_encode(["error" => false, "mensaje" => "Pago registrado."]);

} catch (PDOException $e) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Error BD: " . $e->getMessage()]);
}
?>
