<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['cliente', 'admin', 'admin_empresa']);

$taller_id = taller_id_sesion();

try {
    $stmt = $conexion->prepare("
        SELECT t.nombre, t.logo_url, t.telefono_notificaciones, p.nombre as plan_nombre,
               p.acceso_cotizaciones_pipeline, p.acceso_polizas, p.acceso_carga_masiva,
               p.acceso_exportar_excel, p.acceso_indicadores, p.acceso_marca_blanca
        FROM talleres t
        LEFT JOIN planes p ON t.plan_id = p.id
        WHERE t.id = ?
    ");
    $stmt->execute([$taller_id]);
    $taller = $stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode(["error" => false, "datos" => $taller]);
} catch (Exception $e) {
    echo json_encode(["error" => true]);
}
?>