<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$data = json_decode(file_get_contents('php://input'), true);
$cotizacion_id = intval($data['cotizacion_id'] ?? 0);
$monto = isset($data['monto_cobrado']) ? floatval($data['monto_cobrado']) : null;
$metodo = trim($data['metodo_pago'] ?? '');
$fecha = !empty($data['fecha_pago']) ? $data['fecha_pago'] : date('Y-m-d');

if ($cotizacion_id === 0 || $monto === null || $monto <= 0) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Faltan datos del pago (monto y cotización)."]);
    exit;
}

try {
    // Blindaje: solo se puede registrar pago de una cotización del propio taller.
    verificar_pertenece_taller($conexion, 'cotizaciones', 'taller_id', $cotizacion_id);

    $stmt = $conexion->prepare("
        SELECT total, COALESCE(monto_cobrado, 0) as ya_cobrado, estatus
        FROM cotizaciones WHERE id = ? LIMIT 1
    ");
    $stmt->execute([$cotizacion_id]);
    $cot = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$cot) {
        ob_end_clean();
        echo json_encode(["error" => true, "mensaje" => "Cotización no encontrada."]);
        exit;
    }
    if (!in_array($cot['estatus'], ['Aprobada', 'Aprobada Parcial'], true)) {
        ob_end_clean();
        echo json_encode(["error" => true, "mensaje" => "Solo se puede registrar pago de cotizaciones aprobadas."]);
        exit;
    }

    $nuevoAcumulado = round($cot['ya_cobrado'] + $monto, 2);
    // Se marca como pagada por completo cuando lo cobrado ya alcanza el
    // total de la cotización (con un pequeño margen de centavos).
    $pagadoCompleto = $nuevoAcumulado >= (round($cot['total'], 2) - 0.5) ? 1 : 0;

    $stmtUpdate = $conexion->prepare("
        UPDATE cotizaciones
        SET monto_cobrado = ?, fecha_pago = ?, metodo_pago = ?, pagado = ?
        WHERE id = ?
    ");
    $stmtUpdate->execute([$nuevoAcumulado, $fecha, $metodo, $pagadoCompleto, $cotizacion_id]);

    ob_end_clean();
    echo json_encode([
        "error" => false,
        "mensaje" => $pagadoCompleto ? "Cotización marcada como pagada por completo." : "Abono registrado.",
        "monto_cobrado" => $nuevoAcumulado,
        "pagado" => $pagadoCompleto
    ]);

} catch (PDOException $e) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Error BD: " . $e->getMessage()]);
}
?>
