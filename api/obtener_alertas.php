<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa', 'cliente']);

$rol = $_SESSION['usuario_rol'] ?? '';

// Unimos TRES fuentes de vencimiento en una sola alerta: la recarga
// anual y la Prueba Hidrostática de extintores (que en NOM-154 son
// revisiones distintas), MÁS la próxima revisión de cualquier equipo
// de los módulos nuevos (hidrantes, alarma, bombas, lámparas, ERA) —
// antes esta alerta solo conocía extintores, dejando fuera todo lo
// demás sin ningún aviso de vencimiento.
$condicionRecarga = "ex.proxima_recarga IS NOT NULL AND ex.proxima_recarga <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)";
$condicionPH = "ex.proxima_ph IS NOT NULL AND ex.proxima_ph <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)";
$condicionModulos = "eg.proxima_revision IS NOT NULL AND eg.proxima_revision <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)";

try {
    if ($rol === 'cliente') {
        $query = "
            SELECT ex.codigo_qr, ex.tipo_agente, ex.capacidad, e.id as empresa_id, e.nombre_comercial as cliente,
                   'Recarga Anual' as tipo_alerta, ex.proxima_recarga as fecha_vencimiento,
                   DATEDIFF(ex.proxima_recarga, CURDATE()) as dias_restantes
            FROM extintores ex JOIN empresas e ON ex.empresa_id = e.id
            WHERE e.id = :empresa1 AND $condicionRecarga
            UNION ALL
            SELECT ex.codigo_qr, ex.tipo_agente, ex.capacidad, e.id as empresa_id, e.nombre_comercial as cliente,
                   'Prueba Hidrostática' as tipo_alerta, ex.proxima_ph as fecha_vencimiento,
                   DATEDIFF(ex.proxima_ph, CURDATE()) as dias_restantes
            FROM extintores ex JOIN empresas e ON ex.empresa_id = e.id
            WHERE e.id = :empresa2 AND $condicionPH
            UNION ALL
            SELECT eg.codigo_qr, m.nombre as tipo_agente, eg.ubicacion as capacidad, e.id as empresa_id, e.nombre_comercial as cliente,
                   'Revisión de Sistema' as tipo_alerta, eg.proxima_revision as fecha_vencimiento,
                   DATEDIFF(eg.proxima_revision, CURDATE()) as dias_restantes
            FROM equipos_generales eg
            JOIN empresas e ON eg.empresa_id = e.id
            JOIN modulos_sistema m ON eg.modulo_id = m.id
            WHERE e.id = :empresa3 AND $condicionModulos
            ORDER BY dias_restantes ASC
        ";
        $stmt = $conexion->prepare($query);
        $stmt->execute([':empresa1' => empresa_id_sesion(), ':empresa2' => empresa_id_sesion(), ':empresa3' => empresa_id_sesion()]);
    } else {
        $query = "
            SELECT ex.codigo_qr, ex.tipo_agente, ex.capacidad, e.id as empresa_id, e.nombre_comercial as cliente,
                   'Recarga Anual' as tipo_alerta, ex.proxima_recarga as fecha_vencimiento,
                   DATEDIFF(ex.proxima_recarga, CURDATE()) as dias_restantes
            FROM extintores ex JOIN empresas e ON ex.empresa_id = e.id
            WHERE e.taller_id = :taller1 AND $condicionRecarga
            UNION ALL
            SELECT ex.codigo_qr, ex.tipo_agente, ex.capacidad, e.id as empresa_id, e.nombre_comercial as cliente,
                   'Prueba Hidrostática' as tipo_alerta, ex.proxima_ph as fecha_vencimiento,
                   DATEDIFF(ex.proxima_ph, CURDATE()) as dias_restantes
            FROM extintores ex JOIN empresas e ON ex.empresa_id = e.id
            WHERE e.taller_id = :taller2 AND $condicionPH
            UNION ALL
            SELECT eg.codigo_qr, m.nombre as tipo_agente, eg.ubicacion as capacidad, e.id as empresa_id, e.nombre_comercial as cliente,
                   'Revisión de Sistema' as tipo_alerta, eg.proxima_revision as fecha_vencimiento,
                   DATEDIFF(eg.proxima_revision, CURDATE()) as dias_restantes
            FROM equipos_generales eg
            JOIN empresas e ON eg.empresa_id = e.id
            JOIN modulos_sistema m ON eg.modulo_id = m.id
            WHERE e.taller_id = :taller3 AND $condicionModulos
            ORDER BY dias_restantes ASC
        ";
        $stmt = $conexion->prepare($query);
        $stmt->execute([':taller1' => taller_id_sesion(), ':taller2' => taller_id_sesion(), ':taller3' => taller_id_sesion()]);
    }
    $alertas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(["error" => false, "datos" => $alertas]);

} catch (PDOException $e) {
    echo json_encode(["error" => true, "mensaje" => "Error BD: " . $e->getMessage()]);
}
?>
