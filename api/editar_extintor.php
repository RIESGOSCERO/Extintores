<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$json = file_get_contents('php://input');
$data = json_decode($json, true);

if (empty($data['id'])) {
    echo json_encode(["error" => true, "mensaje" => "Falta el ID del equipo."]); exit;
}

try {
    verificar_pertenece_taller($conexion, 'extintores', 'taller_id', $data['id']);
    $query = "UPDATE extintores SET 
                tipo_agente = :tipo_agente,
                capacidad = :capacidad,
                ubicacion_especifica = :ubicacion,
                zona = :zona,
                ano_fabricacion = :ano,
                ultimo_mantenimiento = :ult_mant,
                proxima_recarga = :prox_rec,
                fecha_ph = :fecha_ph,
                proxima_ph = :proxima_ph
              WHERE id = :id";
              
    $stmt = $conexion->prepare($query);
    $stmt->execute([
        ':tipo_agente' => $data['tipo_agente'],
        ':capacidad'   => $data['capacidad'],
        ':ubicacion'   => $data['ubicacion_especifica'],
        ':zona'        => empty($data['zona']) ? null : $data['zona'],
        ':ano'         => empty($data['ano_fabricacion']) ? null : $data['ano_fabricacion'],
        ':ult_mant'    => empty($data['ultimo_mantenimiento']) ? null : $data['ultimo_mantenimiento'],
        ':prox_rec'    => empty($data['proxima_recarga']) ? null : $data['proxima_recarga'],
        ':fecha_ph'    => empty($data['fecha_ph']) ? null : $data['fecha_ph'],
        ':proxima_ph'  => empty($data['proxima_ph']) ? null : $data['proxima_ph'],
        ':id'          => $data['id']
    ]);

    echo json_encode(["error" => false, "mensaje" => "✅ Equipo actualizado correctamente."]);
} catch (PDOException $e) {
    echo json_encode(["error" => true, "mensaje" => "Error BD: " . $e->getMessage()]);
}
?>