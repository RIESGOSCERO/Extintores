<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['tecnico']);

$data = json_decode(file_get_contents("php://input"), true);
$extintor_id = intval($data['extintor_id'] ?? 0);
if (!$extintor_id) { echo json_encode(["error" => true, "mensaje" => "Falta el equipo."]); exit; }

try {
    verificar_pertenece_taller($conexion, 'extintores', 'taller_id', $extintor_id);

    // Solo se puede "entregar" algo que de verdad está marcado como
    // Retirado -- evita que alguien reciba dos veces el mismo equipo o
    // reciba uno que sigue instalado en el cliente.
    $stmt = $conexion->prepare("UPDATE extintores SET etapa_taller = 'Recibido' WHERE id = ? AND etapa_taller = 'Retirado'");
    $stmt->execute([$extintor_id]);

    if ($stmt->rowCount() === 0) {
        echo json_encode(["error" => true, "mensaje" => "Este equipo ya no está marcado como retirado (puede que ya se haya entregado)."]);
        exit;
    }

    echo json_encode(["error" => false, "mensaje" => "Entregado al taller. Ya aparece en Recibidos para que el admin lo gestione."]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
