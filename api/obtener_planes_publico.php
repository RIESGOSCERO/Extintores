<?php
// Versión PÚBLICA de obtener_planes.php — sin sesión, porque la usa la
// página de autoregistro (registro.html) antes de que exista ningún login.
// Solo expone lo necesario para elegir un plan, nada interno.
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';

try {
    $stmt = $conexion->query("SELECT id, nombre, descripcion, precio_centavos, precio_anual_centavos, destacado, orden, limite_extintores, limite_tecnicos, limite_empresas FROM planes WHERE activo = 1 ORDER BY orden ASC, precio_centavos ASC");
    $planes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(["error" => false, "planes" => $planes]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error al obtener los planes."]);
}
?>
