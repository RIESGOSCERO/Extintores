<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa', 'cliente']);

$rol = $_SESSION['usuario_rol'] ?? '';

try {
    if ($rol === 'cliente') {
        // Un cliente final solo ve el inventario de SU PROPIA empresa,
        // nunca el de otras empresas del mismo taller.
        $stmt = $conexion->prepare("
            SELECT x.id, x.codigo_qr, x.tipo_agente, x.capacidad, x.ubicacion_especifica, x.estatus, x.zona,
                   x.ano_fabricacion, x.ultima_recarga, x.ultimo_mantenimiento, x.proxima_recarga,
                   x.fecha_ph, x.proxima_ph,
                   e.nombre_comercial as cliente,
                   'Operativo' as etapa_taller
            FROM extintores x
            JOIN empresas e ON x.empresa_id = e.id
            WHERE x.empresa_id = ?
            ORDER BY x.id DESC
        ");
        $stmt->execute([empresa_id_sesion()]);
    } else {
        // Blindado: Usamos e.taller_id en lugar de x.taller_id por si hay registros viejos
        $stmt = $conexion->prepare("
            SELECT x.id, x.codigo_qr, x.tipo_agente, x.capacidad, x.ubicacion_especifica, x.estatus, x.zona,
                   x.ano_fabricacion, x.ultima_recarga, x.ultimo_mantenimiento, x.proxima_recarga,
                   x.fecha_ph, x.proxima_ph,
                   e.nombre_comercial as cliente,
                   'Operativo' as etapa_taller
            FROM extintores x
            JOIN empresas e ON x.empresa_id = e.id
            WHERE e.taller_id = ?
            ORDER BY x.id DESC
        ");
        $stmt->execute([taller_id_sesion()]);
    }
    $datos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(["error" => false, "datos" => $datos]);
} catch (PDOException $e) {
    echo json_encode(["error" => true, "mensaje" => "Error SQL: " . $e->getMessage()]);
}
?>