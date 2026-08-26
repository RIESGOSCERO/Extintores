<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['super_admin']);

try {
    // MRR (Ingreso Recurrente Mensual): suma de lo que pagan todos los
    // talleres ACTIVOS y AL CORRIENTE cada mes, según su plan real. Es
    // LA métrica de salud de cualquier SaaS — más útil que el total
    // histórico cobrado, porque muestra el ingreso que se repite mes con
    // mes, no lo que ya pasó.
    $stmtMrr = $conexion->query("
        SELECT COALESCE(SUM(p.precio_centavos), 0) as mrr_centavos, COUNT(*) as talleres_pagando
        FROM talleres t
        JOIN planes p ON t.plan_id = p.id
        WHERE t.estatus = 'Activo' AND t.estatus_pago = 'activo'
    ");
    $mrr = $stmtMrr->fetch(PDO::FETCH_ASSOC);

    $stmtTrial = $conexion->query("SELECT COUNT(*) FROM talleres WHERE estatus_pago = 'en_prueba' AND estatus = 'Activo'");
    $enPrueba = $stmtTrial->fetchColumn();

    $stmtVencido = $conexion->query("SELECT COUNT(*) FROM talleres WHERE estatus_pago IN ('pago_fallido', 'cancelado') AND estatus = 'Activo'");
    $pagoVencido = $stmtVencido->fetchColumn();

    $stmt = $conexion->query("
        SELECT p.id, p.monto, p.fecha_pago, p.metodo_pago, t.nombre as nombre_taller 
        FROM pagos_saas p
        JOIN talleres t ON p.taller_id = t.id
        ORDER BY p.id DESC
    ");
    $pagos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        "error" => false,
        "mrr_centavos" => (int)$mrr['mrr_centavos'],
        "talleres_pagando" => (int)$mrr['talleres_pagando'],
        "en_prueba" => (int)$enPrueba,
        "pago_vencido" => (int)$pagoVencido,
        "pagos" => $pagos
    ]);
} catch(Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error al obtener finanzas."]);
}
?>
