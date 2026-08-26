<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';

$data = json_decode(file_get_contents('php://input'), true);
$token = $data['token'] ?? '';
$nueva_password = $data['password'] ?? '';

if (empty($token) || strlen($nueva_password) < 6) {
    echo json_encode(["error" => true, "mensaje" => "Enlace inválido o contraseña muy corta (mínimo 6 caracteres)."]);
    exit;
}

try {
    $stmt = $conexion->prepare("SELECT * FROM reset_password_tokens WHERE token = ? AND usado = 0 LIMIT 1");
    $stmt->execute([$token]);
    $registro = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$registro || strtotime($registro['expira']) < time()) {
        echo json_encode(["error" => true, "mensaje" => "Este enlace ya expiró o no es válido. Solicita uno nuevo."]);
        exit;
    }

    $conexion->beginTransaction();

    $stmtUpd = $conexion->prepare("UPDATE usuarios SET password = ? WHERE id = ?");
    $stmtUpd->execute([password_hash($nueva_password, PASSWORD_DEFAULT), $registro['usuario_id']]);

    $stmtUsado = $conexion->prepare("UPDATE reset_password_tokens SET usado = 1 WHERE id = ?");
    $stmtUsado->execute([$registro['id']]);

    // Por seguridad, invalidamos cualquier otro token pendiente de este usuario
    $conexion->prepare("UPDATE reset_password_tokens SET usado = 1 WHERE usuario_id = ? AND id != ?")
        ->execute([$registro['usuario_id'], $registro['id']]);

    $conexion->commit();
    echo json_encode(["error" => false, "mensaje" => "Contraseña actualizada. Ya puedes iniciar sesión."]);

} catch (PDOException $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    echo json_encode(["error" => true, "mensaje" => "Error al restablecer la contraseña."]);
}
?>
