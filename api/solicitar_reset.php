<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';

$data = json_decode(file_get_contents('php://input'), true);
$email = trim(strtolower($data['email'] ?? ''));

// Respuesta genérica SIEMPRE (exista o no el correo) — así nadie puede usar
// este formulario para averiguar qué correos están registrados.
$respuesta_generica = ["error" => false, "mensaje" => "Si ese correo existe, te enviamos un enlace para recuperar tu acceso."];

if (empty($email)) {
    echo json_encode($respuesta_generica);
    exit;
}

try {
    $stmt = $conexion->prepare("SELECT id, nombre FROM usuarios WHERE email = ? AND estatus = 'Activo' LIMIT 1");
    $stmt->execute([$email]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($usuario) {
        $token = bin2hex(random_bytes(32));
        $expira = date('Y-m-d H:i:s', time() + 3600); // 1 hora de validez

        $stmtIns = $conexion->prepare("INSERT INTO reset_password_tokens (usuario_id, token, expira) VALUES (?, ?, ?)");
        $stmtIns->execute([$usuario['id'], $token, $expira]);

        $protocolo = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $dominio = $_SERVER['HTTP_HOST'];
        $link = "$protocolo://$dominio/restablecer.html?token=$token";

        $asunto = "Recupera tu acceso";
        $mensaje = "Hola {$usuario['nombre']},\n\nRecibimos una solicitud para restablecer tu contraseña.\n"
            . "Este enlace es válido por 1 hora:\n\n$link\n\n"
            . "Si tú no pediste esto, ignora este correo — tu cuenta sigue segura.";
        $headers = "From: no-reply@$dominio\r\nContent-Type: text/plain; charset=UTF-8";

        @mail($email, $asunto, $mensaje, $headers);
        // Nota: mail() depende de que Hostinger tenga bien configurado el
        // envío de correo saliente para tu dominio. Si no llegan los
        // correos, revisa hPanel > Emails, o usa un servicio SMTP externo.
    }

    echo json_encode($respuesta_generica);

} catch (PDOException $e) {
    // Si la tabla aún no existe (falta correr la migración), avisamos claro.
    echo json_encode(["error" => true, "mensaje" => "Función no disponible todavía. Corre la migración de base de datos."]);
}
?>
