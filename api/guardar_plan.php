<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['super_admin']);

$data = json_decode(file_get_contents("php://input"), true);
$id = intval($data['id'] ?? 0);

if ($id === 0 || empty($data['nombre'])) {
    echo json_encode(["error" => true, "mensaje" => "Faltan datos del plan."]);
    exit;
}

try {
    $stmt = $conexion->prepare("
        UPDATE planes SET
            nombre = ?,
            descripcion = ?,
            precio_centavos = ?,
            precio_anual_centavos = ?,
            limite_extintores = ?,
            limite_tecnicos = ?,
            limite_empresas = ?,
            destacado = ?,
            dias_prueba = ?,
            wa_alertas_vencimiento = ?,
            wa_cotizaciones = ?,
            wa_polizas = ?,
            wa_limite_mensajes_mes = ?,
            acceso_cotizaciones_pipeline = ?,
            acceso_polizas = ?,
            acceso_carga_masiva = ?,
            acceso_exportar_excel = ?,
            acceso_indicadores = ?,
            acceso_marca_blanca = ?
        WHERE id = ?
    ");
    $stmt->execute([
        trim($data['nombre']),
        trim($data['descripcion'] ?? ''),
        intval($data['precio_centavos'] ?? 0),
        empty($data['precio_anual_centavos']) ? null : intval($data['precio_anual_centavos']),
        ($data['limite_extintores'] === '' || $data['limite_extintores'] === null) ? null : intval($data['limite_extintores']),
        ($data['limite_tecnicos'] === '' || $data['limite_tecnicos'] === null) ? null : intval($data['limite_tecnicos']),
        ($data['limite_empresas'] === '' || $data['limite_empresas'] === null) ? null : intval($data['limite_empresas']),
        !empty($data['destacado']) ? 1 : 0,
        intval($data['dias_prueba'] ?? 14),
        !empty($data['wa_alertas_vencimiento']) ? 1 : 0,
        !empty($data['wa_cotizaciones']) ? 1 : 0,
        !empty($data['wa_polizas']) ? 1 : 0,
        ($data['wa_limite_mensajes_mes'] === '' || $data['wa_limite_mensajes_mes'] === null) ? null : intval($data['wa_limite_mensajes_mes']),
        !empty($data['acceso_cotizaciones_pipeline']) ? 1 : 0,
        !empty($data['acceso_polizas']) ? 1 : 0,
        !empty($data['acceso_carga_masiva']) ? 1 : 0,
        !empty($data['acceso_exportar_excel']) ? 1 : 0,
        !empty($data['acceso_indicadores']) ? 1 : 0,
        !empty($data['acceso_marca_blanca']) ? 1 : 0,
        $id
    ]);

    registrar_bitacora($conexion, 'editar_plan', "plan_id=$id nombre=" . trim($data['nombre']));
    echo json_encode(["error" => false, "mensaje" => "Plan actualizado."]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error al guardar: " . $e->getMessage()]);
}
?>
