<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa', 'tecnico']);

$json = file_get_contents('php://input');
$data = json_decode($json, true);

if (empty($data['ruta_id']) || empty($data['nuevo_estatus'])) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Faltan datos para actualizar."]);
    exit;
}

try {
    // Aislamiento: un técnico solo puede actualizar SUS rutas; un admin solo
    // las de su propio taller.
    $rol = $_SESSION['usuario_rol'] ?? '';
    $stmtCheck = $conexion->prepare("SELECT taller_id, tecnico_id FROM rutas WHERE id = :id LIMIT 1");
    $stmtCheck->execute([':id' => $data['ruta_id']]);
    $ruta = $stmtCheck->fetch();

    $autorizado = false;
    if ($ruta) {
        if ($rol === 'super_admin') {
            $autorizado = true;
        } elseif ($rol === 'tecnico') {
            $autorizado = ((int)$ruta['tecnico_id'] === (int)usuario_id_sesion());
        } else { // admin / admin_empresa
            $autorizado = ((int)$ruta['taller_id'] === (int)taller_id_sesion());
        }
    }
    if (!$autorizado) {
        ob_end_clean();
        http_response_code(403);
        echo json_encode(["error" => true, "mensaje" => "No tienes permiso sobre esta ruta."]);
        exit;
    }

    $stmt = $conexion->prepare("UPDATE rutas SET estatus = ? WHERE id = ?");
    $stmt->execute([$data['nuevo_estatus'], $data['ruta_id']]);

    ob_end_clean();
    echo json_encode(["error" => false, "mensaje" => "Estatus actualizado correctamente."]);
} catch (PDOException $e) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Error SQL: " . $e->getMessage()]);
}
?>