<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['super_admin', 'admin', 'admin_empresa']);

// Los admins de taller también pueden consultar esto (para ver su plan
// actual y sus límites), pero solo el super_admin puede editarlos.
try {
    $stmt = $conexion->query("
        SELECT id, nombre, descripcion, precio_centavos, precio_anual_centavos,
               limite_extintores, limite_tecnicos, limite_empresas,
               activo, destacado, orden, dias_prueba, conekta_plan_id,
               wa_alertas_vencimiento, wa_cotizaciones, wa_polizas, wa_limite_mensajes_mes,
               acceso_cotizaciones_pipeline, acceso_polizas, acceso_carga_masiva,
               acceso_exportar_excel, acceso_indicadores, acceso_marca_blanca
        FROM planes WHERE activo = 1 ORDER BY orden ASC, precio_centavos ASC
    ");
    $planes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(["error" => false, "planes" => $planes]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error al obtener los planes."]);
}
?>
