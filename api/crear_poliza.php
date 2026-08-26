<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);
exigir_plan_incluye($conexion, 'acceso_polizas', 'Las pólizas de mantenimiento mensual');

$data = json_decode(file_get_contents('php://input'), true);
$empresa_id = intval($data['empresa_id'] ?? 0);
$concepto = trim($data['concepto'] ?? 'Póliza de Mantenimiento Mensual');
$monto = floatval($data['monto_mensual'] ?? 0);
$dia = intval($data['dia_generacion'] ?? 1);
$fecha_inicio = !empty($data['fecha_inicio']) ? $data['fecha_inicio'] : date('Y-m-d');

if ($empresa_id === 0 || $monto <= 0) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Faltan datos: cliente y monto mensual."]);
    exit;
}
if ($dia < 1 || $dia > 28) {
    // Topamos a 28 para que aplique parejo en todos los meses, incluido febrero.
    $dia = min(max($dia, 1), 28);
}

try {
    verificar_pertenece_taller($conexion, 'empresas', 'taller_id', $empresa_id);
    $taller_id = taller_id_sesion();

    $conexion->beginTransaction();

    $stmt = $conexion->prepare("
        INSERT INTO polizas (taller_id, empresa_id, concepto, monto_mensual, dia_generacion, activa, fecha_inicio)
        VALUES (?, ?, ?, ?, ?, 1, ?)
    ");
    $stmt->execute([$taller_id, $empresa_id, $concepto, $monto, $dia, $fecha_inicio]);
    $poliza_id = $conexion->lastInsertId();

    // Sincronizamos la bandera simple que ya existía en `empresas`, para
    // que el badge "Con Póliza" del listado de clientes siga funcionando.
    $stmtFlag = $conexion->prepare("UPDATE empresas SET tiene_poliza = 1 WHERE id = ?");
    $stmtFlag->execute([$empresa_id]);

    $conexion->commit();
    ob_end_clean();
    echo json_encode(["error" => false, "mensaje" => "Póliza creada.", "poliza_id" => $poliza_id]);

} catch (PDOException $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Error BD: " . $e->getMessage()]);
}
?>
