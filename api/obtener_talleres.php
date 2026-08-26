<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['super_admin']);

try {
    $stmt = $conexion->query("
        SELECT 
            t.id, 
            t.nombre, 
            t.estatus, 
            t.plan_id,
            p.nombre as plan_nombre,
            p.precio_centavos as plan_precio_centavos,
            p.limite_extintores as plan_limite_extintores,
            p.limite_tecnicos as plan_limite_tecnicos,
            p.limite_empresas as plan_limite_empresas,
            t.fecha_proximo_pago,
            t.fecha_fin_prueba,
            t.estatus_pago,
            t.fecha_registro,
            t.telefono_notificaciones,
            t.whatsapp_instance_id,
            t.whatsapp_token,
            t.whatsapp_numero,
            t.whatsapp_conectado,
            (SELECT COUNT(*) FROM usuarios WHERE taller_id = t.id AND rol = 'tecnico') as total_tecnicos,
            (SELECT COUNT(*) FROM empresas WHERE taller_id = t.id) as total_clientes,
            (SELECT COUNT(*) FROM extintores x JOIN empresas e ON x.empresa_id = e.id WHERE e.taller_id = t.id) as total_extintores,
            u.nombre as admin_nombre, 
            u.email as admin_email
        FROM talleres t
        LEFT JOIN planes p ON t.plan_id = p.id
        LEFT JOIN usuarios u ON t.id = u.taller_id AND u.rol = 'admin'
        ORDER BY t.id DESC
    ");
    
    $talleres = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Días restantes de prueba, calculados aquí para no repetir lógica de
    // fechas en el frontend.
    foreach ($talleres as &$t) {
        $t['dias_restantes_prueba'] = null;
        if ($t['estatus_pago'] === 'en_prueba' && !empty($t['fecha_fin_prueba'])) {
            $t['dias_restantes_prueba'] = (int) floor((strtotime($t['fecha_fin_prueba']) - time()) / 86400);
        }
    }
    unset($t);

    echo json_encode(["error" => false, "datos" => $talleres]);

} catch(Exception $e) { 
    echo json_encode(["error" => true, "mensaje" => "Error de conexión a la BD."]); 
}
?>
