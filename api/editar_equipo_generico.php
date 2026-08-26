<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$data = json_decode(file_get_contents('php://input'), true);
$id = intval($data['id'] ?? 0);
$ubicacion = trim($data['ubicacion'] ?? 'General');
$zona = trim($data['zona'] ?? '') ?: null;
$estatus = trim($data['estatus'] ?? 'Operativo');
$datos = $data['datos'] ?? [];

if (!$id) { echo json_encode(["error" => true, "mensaje" => "Falta el equipo a editar."]); exit; }

try {
    // El código QR NUNCA se toca aquí a propósito — ya está impreso y
    // pegado en el equipo físico; lo único que cambia es la
    // información capturada sobre él.
    $stmt = $conexion->prepare("SELECT taller_id FROM equipos_generales WHERE id = ?");
    $stmt->execute([$id]);
    $equipo = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$equipo || (int)$equipo['taller_id'] !== (int)taller_id_sesion()) {
        http_response_code(403);
        echo json_encode(["error" => true, "mensaje" => "Ese equipo no pertenece a tu taller."]);
        exit;
    }

    $stmtUpdate = $conexion->prepare("UPDATE equipos_generales SET ubicacion = ?, zona = ?, estatus = ?, datos = ? WHERE id = ?");
    $stmtUpdate->execute([$ubicacion, $zona, $estatus, json_encode($datos, JSON_UNESCAPED_UNICODE), $id]);

    echo json_encode(["error" => false, "mensaje" => "Equipo actualizado. El código QR se mantuvo igual."]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
