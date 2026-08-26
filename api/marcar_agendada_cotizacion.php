<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);
exigir_plan_incluye($conexion, 'acceso_cotizaciones_pipeline', 'El pipeline de seguimiento de cotizaciones');

$data = json_decode(file_get_contents('php://input'), true);
$cotizacion_id = intval($data['cotizacion_id'] ?? 0);
$fecha = !empty($data['fecha_agendada']) ? $data['fecha_agendada'] : date('Y-m-d');

if ($cotizacion_id === 0) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Falta la cotización."]);
    exit;
}

try {
    verificar_pertenece_taller($conexion, 'cotizaciones', 'taller_id', $cotizacion_id);

    $stmt = $conexion->prepare("SELECT estatus FROM cotizaciones WHERE id = ? LIMIT 1");
    $stmt->execute([$cotizacion_id]);
    $cot = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$cot || !in_array($cot['estatus'], ['Aprobada', 'Aprobada Parcial'], true)) {
        ob_end_clean();
        echo json_encode(["error" => true, "mensaje" => "Solo se puede agendar una cotización aprobada."]);
        exit;
    }

    $stmtUpdate = $conexion->prepare("UPDATE cotizaciones SET agendada = 1, fecha_agendada = ? WHERE id = ?");
    $stmtUpdate->execute([$fecha, $cotizacion_id]);

    // Nota automática en la bitácora, para que quede registro del movimiento.
    $stmtNota = $conexion->prepare("INSERT INTO cotizaciones_seguimiento (cotizacion_id, usuario_id, nota) VALUES (?, ?, ?)");
    $stmtNota->execute([$cotizacion_id, usuario_id_sesion(), "Se agendó el mantenimiento para el $fecha."]);

    ob_end_clean();
    echo json_encode(["error" => false, "mensaje" => "Cotización marcada como agendada."]);

} catch (PDOException $e) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Error BD: " . $e->getMessage()]);
}
?>
