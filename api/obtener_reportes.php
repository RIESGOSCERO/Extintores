<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa', 'cliente']);

$rol = $_SESSION['usuario_rol'] ?? '';

try {
    if ($rol === 'cliente') {
        // El cliente final solo ve el historial de servicio de SU empresa.
        $stmt = $conexion->prepare("
            SELECT e.nombre_comercial, x.codigo_qr, x.tipo_agente, x.capacidad,
                   d.estatus_final_extintor, d.observaciones, i.fecha_inspeccion,
                   '' as foto_anomalia_url
            FROM inspeccion_detalles d
            JOIN inspecciones i ON d.inspeccion_id = i.id
            JOIN extintores x ON d.extintor_id = x.id
            JOIN empresas e ON x.empresa_id = e.id
            WHERE e.id = ?
            ORDER BY i.fecha_inspeccion DESC
        ");
        $stmt->execute([empresa_id_sesion()]);
    } else {
        // Blindado: Relacionamos la empresa mediante el extintor, no la inspección.
        // Traemos el checklist completo para que el admin vea exactamente
        // qué falló en cada equipo, no solo el veredicto final.
        $stmt = $conexion->prepare("
            SELECT e.nombre_comercial, e.id as empresa_id, x.codigo_qr, x.tipo_agente, x.capacidad,
                   d.estatus_final_extintor, d.observaciones, i.fecha_inspeccion,
                   d.chk_obstruido, d.chk_valvula, d.chk_manometro, d.chk_presion, d.chk_marchamo,
                   d.chk_difusor, d.chk_manguera, d.chk_cilindro, d.chk_gancho, d.chk_cubierta,
                   d.chk_senaletica, d.chk_etiquetas,
                   d.cot_recarga_fg, d.cot_senaletica, d.cot_soporte, d.cot_funda, d.cot_refaccion,
                   '' as foto_anomalia_url
            FROM inspeccion_detalles d
            JOIN inspecciones i ON d.inspeccion_id = i.id
            JOIN extintores x ON d.extintor_id = x.id
            JOIN empresas e ON x.empresa_id = e.id
            WHERE e.taller_id = ?
            ORDER BY i.fecha_inspeccion DESC
        ");
        $stmt->execute([taller_id_sesion()]);
    }
    $datos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(["error" => false, "datos" => $datos]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error SQL."]);
}
?>