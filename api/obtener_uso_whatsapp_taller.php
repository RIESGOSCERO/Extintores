<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$taller_id = taller_id_sesion();

try {
    $stmt = $conexion->prepare("
        SELECT p.nombre as plan_nombre, p.wa_alertas_vencimiento, p.wa_cotizaciones, p.wa_polizas, p.wa_limite_mensajes_mes,
               t.wa_activo_vencimiento, t.wa_activo_cotizaciones, t.wa_activo_polizas
        FROM talleres t LEFT JOIN planes p ON t.plan_id = p.id
        WHERE t.id = ?
    ");
    $stmt->execute([$taller_id]);
    $datos = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmtUso = $conexion->prepare("
        SELECT COUNT(*) FROM whatsapp_mensajes_log
        WHERE taller_id = ? AND MONTH(fecha_envio) = MONTH(CURDATE()) AND YEAR(fecha_envio) = YEAR(CURDATE())
    ");
    $stmtUso->execute([$taller_id]);
    $usados = (int)$stmtUso->fetchColumn();

    echo json_encode(["error" => false, "datos" => $datos, "mensajes_usados_mes" => $usados]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
