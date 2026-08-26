<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['super_admin']);

try {
    $modulos = $conexion->query("SELECT id, clave, nombre, icono, descripcion, activo_global, orden FROM modulos_sistema ORDER BY orden ASC")->fetchAll(PDO::FETCH_ASSOC);
    $planesModulos = $conexion->query("SELECT plan_id, modulo_id FROM planes_modulos")->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(["error" => false, "modulos" => $modulos, "planes_modulos" => $planesModulos]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
