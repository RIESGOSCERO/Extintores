<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['tecnico']);

$taller_id = taller_id_sesion();

try {
    // Cualquier equipo que algún técnico haya marcado como "salió a
    // recarga" y todavía no se haya entregado físicamente al taller.
    // No se filtra por técnico específico: en un taller chico, cualquier
    // técnico puede ser quien lo entregue, no necesariamente el mismo
    // que lo retiró.
    $stmt = $conexion->prepare("
        SELECT x.id, x.codigo_qr, x.tipo_agente, x.capacidad, e.nombre_comercial
        FROM extintores x
        JOIN empresas e ON x.empresa_id = e.id
        WHERE e.taller_id = ? AND x.etapa_taller = 'Retirado'
        ORDER BY x.id ASC
    ");
    $stmt->execute([$taller_id]);
    $datos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(["error" => false, "datos" => $datos]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => $e->getMessage()]);
}
?>
