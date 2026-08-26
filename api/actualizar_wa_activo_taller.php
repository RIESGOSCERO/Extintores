<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$taller_id = taller_id_sesion();
$data = json_decode(file_get_contents("php://input"), true);
$tipo = $data['tipo'] ?? '';
$activo = !empty($data['activo']) ? 1 : 0;

$columnas = ['vencimiento' => 'wa_activo_vencimiento', 'cotizaciones' => 'wa_activo_cotizaciones', 'polizas' => 'wa_activo_polizas'];

if (!isset($columnas[$tipo])) {
    echo json_encode(["error" => true, "mensaje" => "Tipo de aviso no reconocido."]);
    exit;
}

try {
    // No dejamos prender un tipo que el plan no incluye — el toggle solo
    // sirve para apagar lo que SÍ te toca, nunca para saltarte tu plan.
    if ($activo === 1) {
        $columnaPlan = ['vencimiento' => 'wa_alertas_vencimiento', 'cotizaciones' => 'wa_cotizaciones', 'polizas' => 'wa_polizas'][$tipo];
        $stmtCheck = $conexion->prepare("SELECT p.$columnaPlan FROM talleres t JOIN planes p ON t.plan_id = p.id WHERE t.id = ?");
        $stmtCheck->execute([$taller_id]);
        if (!$stmtCheck->fetchColumn()) {
            echo json_encode(["error" => true, "mensaje" => "Tu plan actual no incluye este tipo de aviso. Mejora tu plan para activarlo."]);
            exit;
        }
    }

    $stmt = $conexion->prepare("UPDATE talleres SET {$columnas[$tipo]} = ? WHERE id = ?");
    $stmt->execute([$activo, $taller_id]);
    echo json_encode(["error" => false, "mensaje" => "Actualizado."]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
