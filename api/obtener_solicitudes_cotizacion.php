<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$taller_id = taller_id_sesion();

try {
    $stmt = $conexion->prepare("
        SELECT s.id, s.empresa_id, e.nombre_comercial, s.modulo_id,
               COALESCE(m.nombre, 'Extintores') as modulo_nombre,
               s.equipo_id, s.codigo_qr, s.descripcion, s.periodo, s.estatus,
               s.fecha_creacion, u.nombre as tecnico_nombre
        FROM solicitudes_cotizacion s
        JOIN empresas e ON s.empresa_id = e.id
        JOIN usuarios u ON s.tecnico_id = u.id
        LEFT JOIN modulos_sistema m ON s.modulo_id = m.id
        WHERE s.taller_id = ?
        ORDER BY s.periodo DESC, e.nombre_comercial ASC, s.fecha_creacion DESC
    ");
    $stmt->execute([$taller_id]);
    $solicitudes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(["error" => false, "datos" => $solicitudes]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
