<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';

$json = file_get_contents('php://input');
$data = json_decode($json, true);

if (empty($data['email']) || empty($data['password'])) {
    echo json_encode(["error" => true, "mensaje" => "Ingresa tu correo y contraseña."]); exit;
}

$email = trim(strtolower($data['email']));

// ============================================
// ANTI FUERZA-BRUTA: máximo 5 intentos fallidos, luego bloqueo de 15 min
// ============================================
const MAX_INTENTOS = 5;
const BLOQUEO_MINUTOS = 15;
const VENTANA_MINUTOS = 15; // si el último intento fue hace más de esto, reiniciamos el contador

try {
    $stmtIntentos = $conexion->prepare("SELECT * FROM intentos_login WHERE identificador = :id LIMIT 1");
    $stmtIntentos->execute([':id' => $email]);
    $registro = $stmtIntentos->fetch(PDO::FETCH_ASSOC);

    if ($registro && $registro['bloqueado_hasta'] && strtotime($registro['bloqueado_hasta']) > time()) {
        $minutos_restantes = ceil((strtotime($registro['bloqueado_hasta']) - time()) / 60);
        echo json_encode(["error" => true, "mensaje" => "Demasiados intentos fallidos. Intenta de nuevo en $minutos_restantes minuto(s)."]);
        exit;
    }
} catch (PDOException $e) {
    // Si la tabla de intentos aún no existe (no corriste la migración), no
    // bloqueamos el login por eso — seguimos sin protección hasta que la crees.
    $registro = null;
}

try {
    // Nota: Tu tabla debe tener la columna 'estatus' y 'taller_id'
    $stmt = $conexion->prepare("SELECT id, nombre, rol, taller_id, estatus, empresa_id, password FROM usuarios WHERE email = :email LIMIT 1");
    $stmt->execute([
        ':email' => $email
    ]);

    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

    $login_ok = false;

    if ($usuario) {
        // Caso normal: la contraseña ya está encriptada (password_hash)
        if (password_verify($data['password'], $usuario['password'])) {
            $login_ok = true;
        }
        // Compatibilidad con cuentas antiguas creadas antes de encriptar contraseñas:
        // si coincide en texto plano, la migramos a hash automáticamente en este mismo login.
        elseif (hash_equals($usuario['password'], $data['password'])) {
            $login_ok = true;
            $nuevo_hash = password_hash($data['password'], PASSWORD_DEFAULT);
            $upd = $conexion->prepare("UPDATE usuarios SET password = :p WHERE id = :id");
            $upd->execute([':p' => $nuevo_hash, ':id' => $usuario['id']]);
        }
    }

    if ($login_ok) {
        if ($usuario['estatus'] !== 'Activo') {
            echo json_encode(["error" => true, "mensaje" => "Cuenta inactiva o suspendida. Contacta a soporte."]);
            exit;
        }

        // Login correcto: limpiamos cualquier registro de intentos fallidos
        try {
            $conexion->prepare("DELETE FROM intentos_login WHERE identificador = :id")->execute([':id' => $email]);
        } catch (PDOException $e) { /* tabla no existe todavía, sin problema */ }

        // Regeneramos el ID de sesión para prevenir "session fixation"
        session_regenerate_id(true);

        // Guardamos la sesión del lado del servidor: esto es lo que ahora
        // usan todos los demás endpoints (auth_check.php) para saber quién
        // eres y qué permisos tienes. El frontend YA NO debe confiar solo
        // en lo que guarda en localStorage.
        $_SESSION['usuario_id']  = $usuario['id'];
        $_SESSION['usuario_rol'] = $usuario['rol'];
        $_SESSION['taller_id']   = $usuario['taller_id'];
        $_SESSION['empresa_id']  = $usuario['empresa_id'];

        echo json_encode([
            "error" => false,
            "mensaje" => "Acceso concedido.",
            "usuario" => [
                "id" => $usuario['id'],
                "nombre" => $usuario['nombre'],
                "rol" => $usuario['rol'],
                "taller_id" => $usuario['taller_id'],
                "empresa_id" => $usuario['empresa_id'] // Importante para el portal del cliente final
            ]
        ]);
    } else {
        // Login fallido: registramos/incrementamos el intento
        try {
            if (!$registro) {
                $conexion->prepare("INSERT INTO intentos_login (identificador, intentos, primer_intento) VALUES (:id, 1, NOW())")
                    ->execute([':id' => $email]);
            } else {
                $reiniciar = strtotime($registro['primer_intento']) < (time() - VENTANA_MINUTOS * 60);
                $nuevos_intentos = $reiniciar ? 1 : $registro['intentos'] + 1;
                $bloqueado_hasta = ($nuevos_intentos >= MAX_INTENTOS)
                    ? date('Y-m-d H:i:s', time() + BLOQUEO_MINUTOS * 60)
                    : null;

                $conexion->prepare("
                    UPDATE intentos_login
                    SET intentos = :intentos,
                        primer_intento = " . ($reiniciar ? "NOW()" : "primer_intento") . ",
                        bloqueado_hasta = :bloqueo
                    WHERE identificador = :id
                ")->execute([
                    ':intentos' => $nuevos_intentos,
                    ':bloqueo' => $bloqueado_hasta,
                    ':id' => $email
                ]);
            }
        } catch (PDOException $e) { /* tabla no existe todavía, sin problema */ }

        echo json_encode(["error" => true, "mensaje" => "Credenciales incorrectas."]);
    }

} catch (PDOException $e) {
    echo json_encode(["error" => true, "mensaje" => "Error de Base de Datos."]);
}
?>
