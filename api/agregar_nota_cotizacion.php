<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);
exigir_plan_incluye($conexion, 'acceso_cotizaciones_pipeline', 'El pipeline de seguimiento de cotizaciones');

$data = json_decode(file_get_contents('php://input'), true);
$cotizacion_id = intval($data['cotizacion_id'] ?? 0);
$nota = trim($data['nota'] ?? '');
$proxima_accion = !empty($data['proxima_accion']) ? $data['proxima_accion'] : null;

if ($cotizacion_id === 0 || $nota === '') {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Falta la nota o la cotización."]);
    exit;
}

try {
    verificar_pertenece_taller($conexion, 'cotizaciones', 'taller_id', $cotizacion_id);

    $conexion->beginTransaction();

    $stmt = $conexion->prepare("INSERT INTO cotizaciones_seguimiento (cotizacion_id, usuario_id, nota) VALUES (?, ?, ?)");
    $stmt->execute([$cotizacion_id, usuario_id_sesion(), $nota]);

    // Si el admin dejó una fecha de "próximo contacto", la guardamos en
    // la cotización para que el pipeline pueda avisar qué se está por
    // vencer (independiente de si ya se agendó el mantenimiento o no).
    if ($proxima_accion !== null) {
        $stmtUpd = $conexion->prepare("UPDATE cotizaciones SET proxima_accion = ? WHERE id = ?");
        $stmtUpd->execute([$proxima_accion, $cotizacion_id]);
    }

    $conexion->commit();
    ob_end_clean();
    echo json_encode(["error" => false, "mensaje" => "Nota agregada.", "id" => $conexion->lastInsertId()]);

} catch (PDOException $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Error BD: " . $e->getMessage()]);
}
?>
