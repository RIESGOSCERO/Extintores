<?php
// ==========================================
// RIESGOS CERO - VERIFICACIÓN DE SESIÓN Y ROLES
// ==========================================
// Este archivo se incluye DESPUÉS de conexion.php (que ya llamó a session_start()).
// Uso:
//   require_once 'auth_check.php';
//   verificar_sesion();                          // solo exige estar logueado
//   verificar_sesion(['admin', 'admin_empresa', 'super_admin']);   // exige uno de estos roles

function verificar_sesion($roles_permitidos = null) {
    if (empty($_SESSION['usuario_id'])) {
        http_response_code(401);
        echo json_encode([
            "error" => true,
            "mensaje" => "Sesión no iniciada o expirada. Inicia sesión de nuevo."
        ]);
        exit;
    }

    if ($roles_permitidos !== null) {
        $rol_actual = $_SESSION['usuario_rol'] ?? '';
        // super_admin siempre tiene acceso, sin importar la restricción del endpoint
        if ($rol_actual !== 'super_admin' && !in_array($rol_actual, (array)$roles_permitidos, true)) {
            http_response_code(403);
            echo json_encode([
                "error" => true,
                "mensaje" => "No tienes permiso para realizar esta acción."
            ]);
            exit;
        }
    }
}

// Devuelve el taller_id de la sesión activa (útil para filtrar consultas
// y evitar que un admin de un taller vea/edite datos de otro taller).
function taller_id_sesion() {
    return $_SESSION['taller_id'] ?? null;
}

// Devuelve el empresa_id de la sesión activa (para el rol 'cliente').
function empresa_id_sesion() {
    return $_SESSION['empresa_id'] ?? null;
}

// Devuelve el usuario_id de la sesión activa (para el rol 'tecnico', así
// nunca confiamos en un usuario_id/tecnico_id que mande el navegador).
function usuario_id_sesion() {
    return $_SESSION['usuario_id'] ?? null;
}

// AISLAMIENTO MULTI-TENANT: confirma que una fila (identificada por $id en
// $tabla) pertenece al taller de la sesión activa, comparando la columna
// $columna_taller. Si no pertenece (o no existe), corta la ejecución con 403.
// Se usa en cada edición/borrado por ID para que un admin del Taller A
// nunca pueda tocar datos del Taller B.
function verificar_pertenece_taller(PDO $conexion, string $tabla, string $columna_taller, $id) {
    $rol = $_SESSION['usuario_rol'] ?? '';
    if ($rol === 'super_admin') return true; // el super_admin sí puede operar entre talleres

    $taller_sesion = taller_id_sesion();
    $stmt = $conexion->prepare("SELECT $columna_taller FROM $tabla WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $fila = $stmt->fetch();

    if (!$fila || (int)$fila[$columna_taller] !== (int)$taller_sesion) {
        http_response_code(403);
        echo json_encode(["error" => true, "mensaje" => "No tienes permiso sobre este registro."]);
        exit;
    }
    return true;
}
// Devuelve el límite del plan contratado por el taller de la sesión para
// un recurso dado ('limite_extintores', 'limite_tecnicos', 'limite_empresas').
// Devuelve null si no hay límite (plan ilimitado) o si el taller no tiene
// plan asignado (sin restricción, para no romper talleres antiguos).
function limite_plan(PDO $conexion, string $campo_limite) {
    $taller_id = taller_id_sesion();
    if (!$taller_id) return null;

    $stmt = $conexion->prepare("
        SELECT p.$campo_limite
        FROM talleres t
        JOIN planes p ON t.plan_id = p.id
        WHERE t.id = :taller
    ");
    $stmt->execute([':taller' => $taller_id]);
    $fila = $stmt->fetch();

    return $fila ? $fila[$campo_limite] : null; // NULL de la BD también significa "sin límite"
}

// Igual que limite_plan(), pero para banderas de "sí/no" (¿este plan
// incluye tal función?) en vez de números — pólizas, pipeline de
// cotizaciones, indicadores, marca blanca, carga masiva, etc. Cualquier
// endpoint que dependa de una función exclusiva de un plan superior
// debe llamar esto ANTES de ejecutar la acción.
function plan_incluye(PDO $conexion, string $campo_feature): bool {
    $taller_id = taller_id_sesion();
    if (!$taller_id) return false;

    $stmt = $conexion->prepare("
        SELECT p.$campo_feature
        FROM talleres t
        JOIN planes p ON t.plan_id = p.id
        WHERE t.id = :taller
    ");
    $stmt->execute([':taller' => $taller_id]);
    $fila = $stmt->fetch();

    return $fila ? (bool)$fila[$campo_feature] : false;
}

// Atajo para endpoints: si el plan no incluye la función, corta la
// ejecución de inmediato con un mensaje claro (en vez de repetir el
// mismo if/else en cada archivo).
function exigir_plan_incluye(PDO $conexion, string $campo_feature, string $nombre_funcion) {
    if (!plan_incluye($conexion, $campo_feature)) {
        http_response_code(402); // Payment Required — semánticamente correcto aquí
        echo json_encode([
            "error" => true,
            "mensaje" => "$nombre_funcion no está incluido en tu plan actual. Mejora tu plan para desbloquearlo.",
            "requiere_mejorar_plan" => true
        ]);
        exit;
    }
}
// Registra una acción sensible en la bitácora de auditoría. No truena si
// la tabla aún no existe (falta correr la migración) — solo se omite.
function registrar_bitacora(PDO $conexion, string $accion, string $detalle = '') {
    try {
        $stmt = $conexion->prepare("INSERT INTO bitacora (usuario_id, taller_id, accion, detalle, ip) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([
            $_SESSION['usuario_id'] ?? null,
            $_SESSION['taller_id'] ?? null,
            $accion,
            $detalle,
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    } catch (PDOException $e) { /* tabla no existe todavía, sin problema */ }
}
?>
