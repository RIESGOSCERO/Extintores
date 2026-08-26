<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['tecnico']);

$data = json_decode(file_get_contents('php://input'), true);
$equipo_id = intval($data['equipo_id'] ?? 0);
$resultados = $data['resultados'] ?? [];
$estatus_final = trim($data['estatus_final'] ?? 'Aprobado');
$observaciones = trim($data['observaciones'] ?? '');
$firma = $data['firma'] ?? '';

if (!$equipo_id || empty($resultados)) {
    echo json_encode(["error" => true, "mensaje" => "Faltan datos de la inspección."]);
    exit;
}

try {
    $taller_id = taller_id_sesion();

    $stmtEquipo = $conexion->prepare("SELECT empresa_id, modulo_id, estatus FROM equipos_generales WHERE id = ? AND taller_id = ?");
    $stmtEquipo->execute([$equipo_id, $taller_id]);
    $equipo = $stmtEquipo->fetch(PDO::FETCH_ASSOC);
    if (!$equipo) { echo json_encode(["error" => true, "mensaje" => "Ese equipo no pertenece a tu taller."]); exit; }

    $conexion->beginTransaction();

    $fecha_hoy = date('Y-m-d');
    // Reutilizamos un "reporte padre" del día para esta empresa+módulo,
    // igual patrón que ya usan las inspecciones de extintores.
    $stmtBusca = $conexion->prepare("
        SELECT id FROM inspecciones_generales
        WHERE empresa_id = ? AND modulo_id = ? AND fecha_inspeccion = ? LIMIT 1
    ");
    $stmtBusca->execute([$equipo['empresa_id'], $equipo['modulo_id'], $fecha_hoy]);
    $padre = $stmtBusca->fetch(PDO::FETCH_ASSOC);

    if ($padre) {
        $inspeccion_id = $padre['id'];
    } else {
        $stmtCrear = $conexion->prepare("
            INSERT INTO inspecciones_generales (taller_id, empresa_id, modulo_id, tecnico_id, fecha_inspeccion, estatus)
            VALUES (?, ?, ?, ?, ?, 'Completada')
        ");
        $stmtCrear->execute([$taller_id, $equipo['empresa_id'], $equipo['modulo_id'], usuario_id_sesion(), $fecha_hoy]);
        $inspeccion_id = $conexion->lastInsertId();
    }

    $stmtDetalle = $conexion->prepare("
        INSERT INTO inspeccion_generales_detalles (inspeccion_id, equipo_id, resultados, estatus_final, observaciones, firma_tecnico)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmtDetalle->execute([
        $inspeccion_id, $equipo_id, json_encode($resultados, JSON_UNESCAPED_UNICODE),
        $estatus_final, $observaciones, $firma
    ]);

    $nuevoEstatusEquipo = ($estatus_final === 'Aprobado') ? 'Operativo' : 'Mantenimiento';
    // Cada inspección recalcula la próxima fecha de revisión (+1 año,
    // mismo ciclo que ya usan los extintores) — esto es justo lo que
    // conecta a los módulos nuevos con el sistema de alertas de
    // vencimiento, que antes solo conocía extintores.
    $stmtActualizar = $conexion->prepare("UPDATE equipos_generales SET estatus = ?, proxima_revision = DATE_ADD(CURDATE(), INTERVAL 1 YEAR) WHERE id = ?");
    $stmtActualizar->execute([$nuevoEstatusEquipo, $equipo_id]);

    $conexion->commit();
    echo json_encode(["error" => false, "mensaje" => "Inspección registrada con éxito."]);
} catch (Exception $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
