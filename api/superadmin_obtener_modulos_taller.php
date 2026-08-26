<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['super_admin']);

$taller_id = intval($_GET['taller_id'] ?? 0);
if (!$taller_id) {
    echo json_encode(["error" => true, "mensaje" => "Falta el taller."]);
    exit;
}

try {
    $stmt = $conexion->prepare("
        SELECT m.id, m.clave, m.nombre, m.icono,
               COALESCE(tm.activo, 0) as activo_taller,
               (SELECT COUNT(*) FROM planes_modulos pm JOIN talleres t ON t.plan_id = pm.plan_id WHERE t.id = ? AND pm.modulo_id = m.id) as incluido_en_plan
        FROM modulos_sistema m
        LEFT JOIN talleres_modulos tm ON tm.modulo_id = m.id AND tm.taller_id = ?
        WHERE m.activo_global = 1
        ORDER BY m.orden ASC
    ");
    $stmt->execute([$taller_id, $taller_id]);
    $modulos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(["error" => false, "modulos" => $modulos]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
