<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$data = json_decode(file_get_contents('php://input'), true);
$poliza_id = intval($data['poliza_id'] ?? 0);
$activa = !empty($data['activa']) ? 1 : 0;

if ($poliza_id === 0) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Falta la póliza."]);
    exit;
}

try {
    verificar_pertenece_taller($conexion, 'polizas', 'taller_id', $poliza_id);

    $stmt = $conexion->prepare("SELECT empresa_id FROM polizas WHERE id = ? LIMIT 1");
    $stmt->execute([$poliza_id]);
    $poliza = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$poliza) { ob_end_clean(); echo json_encode(["error" => true, "mensaje" => "No encontrada."]); exit; }

    $stmtUpd = $conexion->prepare("UPDATE polizas SET activa = ? WHERE id = ?");
    $stmtUpd->execute([$activa, $poliza_id]);

    // Si ya no le queda ninguna póliza activa a esa empresa, apagamos el
    // badge "Con Póliza"; si esta se reactivó, lo prendemos de nuevo.
    $stmtCheck = $conexion->prepare("SELECT COUNT(*) FROM polizas WHERE empresa_id = ? AND activa = 1");
    $stmtCheck->execute([$poliza['empresa_id']]);
    $quedanActivas = $stmtCheck->fetchColumn() > 0;

    $stmtFlag = $conexion->prepare("UPDATE empresas SET tiene_poliza = ? WHERE id = ?");
    $stmtFlag->execute([$quedanActivas ? 1 : 0, $poliza['empresa_id']]);

    ob_end_clean();
    echo json_encode(["error" => false, "mensaje" => $activa ? "Póliza reactivada." : "Póliza pausada."]);

} catch (PDOException $e) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Error BD: " . $e->getMessage()]);
}
?>
