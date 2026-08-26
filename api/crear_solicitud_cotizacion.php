<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['tecnico']);

$data = json_decode(file_get_contents('php://input'), true);
$empresa_id = intval($data['empresa_id'] ?? 0);
$modulo_id = isset($data['modulo_id']) && $data['modulo_id'] !== '' ? intval($data['modulo_id']) : null;
$equipo_id = isset($data['equipo_id']) && $data['equipo_id'] !== '' ? intval($data['equipo_id']) : null;
$codigo_qr = trim($data['codigo_qr'] ?? '');
$descripcion = trim($data['descripcion'] ?? '');

if (!$empresa_id || $descripcion === '') {
    echo json_encode(["error" => true, "mensaje" => "Faltan datos de la solicitud."]);
    exit;
}

try {
    $taller_id = taller_id_sesion();
    $periodo = date('Y-m');

    $stmt = $conexion->prepare("
        INSERT INTO solicitudes_cotizacion (taller_id, empresa_id, modulo_id, equipo_id, codigo_qr, tecnico_id, descripcion, periodo)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$taller_id, $empresa_id, $modulo_id, $equipo_id, $codigo_qr ?: null, usuario_id_sesion(), $descripcion, $periodo]);

    echo json_encode(["error" => false, "mensaje" => "Solicitud enviada al taller."]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
