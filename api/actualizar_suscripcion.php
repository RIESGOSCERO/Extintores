<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['super_admin']);

$data = json_decode(file_get_contents("php://input"), true);

if (!isset($data['taller_id']) || !isset($data['plan_id'])) {
    echo json_encode(["error" => true, "mensaje" => "Faltan datos (taller y plan)."]);
    exit;
}

try {
    // Antes, este endpoint solo guardaba un texto libre en
    // `plan_contratado` — el sistema en realidad usa `plan_id` para
    // aplicar los límites (extintores, técnicos, empresas), así que un
    // cambio de plan desde aquí nunca afectaba nada de verdad. Ahora se
    // actualiza `plan_id` (la fuente real) y `plan_contratado` se
    // recalcula del nombre del plan, para que ambos queden sincronizados.
    $stmtPlan = $conexion->prepare("SELECT nombre FROM planes WHERE id = ? AND activo = 1");
    $stmtPlan->execute([$data['plan_id']]);
    $plan = $stmtPlan->fetch(PDO::FETCH_ASSOC);

    if (!$plan) {
        echo json_encode(["error" => true, "mensaje" => "Ese plan no existe o está inactivo."]);
        exit;
    }

    $stmt = $conexion->prepare("UPDATE talleres SET plan_id = ?, plan_contratado = ?, fecha_proximo_pago = ?, telefono_notificaciones = ? WHERE id = ?");
    $stmt->execute([
        $data['plan_id'],
        $plan['nombre'],
        empty($data['fecha_proximo_pago']) ? null : $data['fecha_proximo_pago'],
        trim($data['telefono_notificaciones'] ?? '') ?: null,
        $data['taller_id']
    ]);

    registrar_bitacora($conexion, 'cambiar_plan_taller', "taller_id={$data['taller_id']} nuevo_plan_id={$data['plan_id']} ({$plan['nombre']})");

    echo json_encode(["error" => false, "mensaje" => "Plan actualizado a " . $plan['nombre'] . "."]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error al actualizar: " . $e->getMessage()]);
}
?>
