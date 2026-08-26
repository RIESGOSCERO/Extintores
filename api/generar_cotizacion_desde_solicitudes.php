<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$data = json_decode(file_get_contents("php://input"), true);
$empresa_id = intval($data['empresa_id'] ?? 0);
$items = $data['items'] ?? []; // [{solicitud_id, concepto, precio, equipo_id, modulo_id}]

if (!$empresa_id || empty($items)) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Faltan datos."]);
    exit;
}

try {
    verificar_pertenece_taller($conexion, 'empresas', 'taller_id', $empresa_id);
    $taller_id = taller_id_sesion();

    $subtotal = 0;
    foreach ($items as $it) { $subtotal += floatval($it['precio'] ?? 0); }
    $iva = round($subtotal * 0.16, 2);
    $total = $subtotal + $iva;

    $conexion->beginTransaction();

    $folio = "COT-" . date('Ymd') . "-" . rand(1000, 9999);
    $stmt = $conexion->prepare("INSERT INTO cotizaciones (taller_id, empresa_id, folio, subtotal, iva, total, estatus) VALUES (?, ?, ?, ?, ?, ?, 'Enviada')");
    $stmt->execute([$taller_id, $empresa_id, $folio, $subtotal, $iva, $total]);
    $cotizacion_id = $conexion->lastInsertId();

    $stmtDetalle = $conexion->prepare("INSERT INTO cotizaciones_detalles (cotizacion_id, extintor_id, equipo_generico_id, concepto, precio_unitario) VALUES (?, ?, ?, ?, ?)");
    $stmtCerrar = $conexion->prepare("UPDATE solicitudes_cotizacion SET estatus = 'Cotizada', cotizacion_id = ? WHERE id = ? AND taller_id = ?");

    foreach ($items as $it) {
        $modulo_id = !empty($it['modulo_id']) ? intval($it['modulo_id']) : null;
        $equipo_id = !empty($it['equipo_id']) ? intval($it['equipo_id']) : null;
        // Si es de un módulo genérico, va a equipo_generico_id; si es de
        // extintores (modulo_id vacío), va a extintor_id.
        $extintor_id = (!$modulo_id && $equipo_id) ? $equipo_id : null;
        $equipo_generico_id = ($modulo_id && $equipo_id) ? $equipo_id : null;

        $stmtDetalle->execute([$cotizacion_id, $extintor_id, $equipo_generico_id, trim($it['concepto']), floatval($it['precio'])]);

        if (!empty($it['solicitud_id'])) {
            $stmtCerrar->execute([$cotizacion_id, intval($it['solicitud_id']), $taller_id]);
        }
    }

    $conexion->commit();
    ob_end_clean();
    echo json_encode(["error" => false, "cotizacion_id" => $cotizacion_id, "folio" => $folio]);

} catch (Exception $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
