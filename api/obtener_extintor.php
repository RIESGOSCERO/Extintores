<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa', 'tecnico']);

$qr = isset($_GET['qr']) ? trim($_GET['qr']) : '';

if (empty($qr)) {
    echo json_encode(["error" => true, "mensaje" => "Folio QR no proporcionado."]);
    exit;
}

try {
    // Blindaje extra: si por algún motivo la sesión del técnico no trae
    // taller_id (ej. sesión corrupta o cookie perdida en el celular), la
    // comparación "taller_id = NULL" en SQL nunca hace match con nada —
    // eso hacía que CUALQUIER folio, aunque existiera, se reportara como
    // "No existe" sin ninguna pista real de qué estaba pasando. Ahora lo
    // detectamos aparte y avisamos exactamente qué corregir.
    if (empty(taller_id_sesion())) {
        echo json_encode(["error" => true, "mensaje" => "Tu sesión no tiene un taller asociado. Cierra sesión y vuelve a entrar."]);
        exit;
    }

    // 1. Buscamos el equipo en la base de datos. TRIM() de ambos lados
    // por si el folio quedó con un espacio de más al capturarlo o al
    // escanearlo (pasa más de lo que parece con algunos lectores de QR).
    $stmt = $conexion->prepare("SELECT * FROM extintores WHERE TRIM(codigo_qr) = TRIM(:qr) AND taller_id = :taller LIMIT 1");
    $stmt->execute([':qr' => $qr, ':taller' => taller_id_sesion()]);
    $extintor = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($extintor) {
        // La columna ya se guarda como 'YYYY-MM', que es justo el formato
        // que espera el <input type="month"> de la app del técnico — no
        // hace falta reformatear nada aquí.
        echo json_encode(["error" => false, "extintor" => $extintor]);
    } else {
        echo json_encode(["error" => true, "mensaje" => "No existe un extintor con este folio: \"$qr\". Revisa que el QR sea el correcto o que no tenga espacios de más."]);
    }
} catch (PDOException $e) {
    echo json_encode(["error" => true, "mensaje" => "Error de BD: " . $e->getMessage()]);
}
?>