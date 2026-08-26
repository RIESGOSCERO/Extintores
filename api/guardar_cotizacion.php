<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$data = json_decode(file_get_contents("php://input"), true);

if (!$data || !isset($data['empresa_id']) || empty($data['detalles'])) {
    ob_end_clean(); echo json_encode(["error" => true, "mensaje" => "Datos incompletos."]); exit;
}

$taller_id = taller_id_sesion();
$empresa_id = intval($data['empresa_id']);
verificar_pertenece_taller($conexion, 'empresas', 'taller_id', $empresa_id);
$atencion_a = isset($data['atencion_a']) ? trim($data['atencion_a']) : ''; // <-- NUEVO
$subtotal = floatval($data['subtotal']);
$iva = floatval($data['iva']);
$total = floatval($data['total']);
$detalles = $data['detalles'];

try {
    $conexion->beginTransaction();

    $folio = "COT-" . date('Ymd') . "-" . rand(1000, 9999);

    // NUEVO: Agregamos atencion_a al INSERT
    $stmt = $conexion->prepare("INSERT INTO cotizaciones (taller_id, empresa_id, folio, atencion_a, subtotal, iva, total, estatus) VALUES (?, ?, ?, ?, ?, ?, ?, 'Enviada')");
    $stmt->execute([$taller_id, $empresa_id, $folio, $atencion_a, $subtotal, $iva, $total]);
    $cotizacion_id = $conexion->lastInsertId();

    $stmtDetalle = $conexion->prepare("INSERT INTO cotizaciones_detalles (cotizacion_id, extintor_id, equipo_generico_id, concepto, precio_unitario) VALUES (?, ?, ?, ?, ?)");
    $stmtCatalogo = $conexion->prepare("INSERT INTO catalogo_precios (taller_id, concepto, precio) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE precio = ?");

    foreach ($detalles as $det) {
        $ext_id = !empty($det['extintor_id']) ? intval($det['extintor_id']) : null;
        $equipo_generico_id = !empty($det['equipo_generico_id']) ? intval($det['equipo_generico_id']) : null;
        $concepto = $det['concepto'];
        $precio = floatval($det['precio']);

        $stmtDetalle->execute([$cotizacion_id, $ext_id, $equipo_generico_id, $concepto, $precio]);
        $stmtCatalogo->execute([$taller_id, $concepto, $precio, $precio]);
    }

    // Si esta cotización viene de solicitudes de campo (el técnico marcó
    // "esto necesita cotizarse" durante una inspección), las cerramos
    // ligándolas a la cotización real que se acaba de crear.
    if (!empty($data['solicitud_ids']) && is_array($data['solicitud_ids'])) {
        $stmtCerrar = $conexion->prepare("UPDATE solicitudes_cotizacion SET estatus = 'Cotizada', cotizacion_id = ? WHERE id = ? AND taller_id = ?");
        foreach ($data['solicitud_ids'] as $solId) {
            $stmtCerrar->execute([$cotizacion_id, intval($solId), $taller_id]);
        }
    }

    $conexion->commit();
    ob_end_clean();
    echo json_encode(["error" => false, "cotizacion_id" => $cotizacion_id, "folio" => $folio]);

} catch (Exception $e) {
    $conexion->rollBack();
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Error interno SQL."]);
}
?>