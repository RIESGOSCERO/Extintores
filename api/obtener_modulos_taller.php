<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa', 'tecnico']);

$taller_id = taller_id_sesion();

try {
    $stmt = $conexion->prepare("
        SELECT m.id, m.clave, m.nombre, m.icono, m.descripcion, m.campos_equipo, m.campos_checklist
        FROM talleres_modulos tm
        JOIN modulos_sistema m ON tm.modulo_id = m.id
        WHERE tm.taller_id = ? AND tm.activo = 1 AND m.activo_global = 1
        ORDER BY m.orden ASC
    ");
    $stmt->execute([$taller_id]);
    $modulos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Los campos ya vienen como texto JSON en la BD — los mandamos
    // decodificados para que el frontend no tenga que hacer doble parseo.
    foreach ($modulos as &$m) {
        $m['campos_equipo'] = json_decode($m['campos_equipo'], true) ?: [];
        $m['campos_checklist'] = json_decode($m['campos_checklist'], true) ?: [];
    }
    unset($m);

    echo json_encode(["error" => false, "modulos" => $modulos]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
