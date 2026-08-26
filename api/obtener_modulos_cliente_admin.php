<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$empresa_id = intval($_GET['empresa_id'] ?? 0);
if (!$empresa_id) { echo json_encode(["error" => true, "mensaje" => "Falta el cliente."]); exit; }

try {
    verificar_pertenece_taller($conexion, 'empresas', 'taller_id', $empresa_id);
    $taller_id = taller_id_sesion();

    $stmt = $conexion->prepare("
        SELECT m.id, m.clave, m.nombre, m.icono,
               COALESCE(em.activo, 0) as activo_cliente
        FROM talleres_modulos tm
        JOIN modulos_sistema m ON tm.modulo_id = m.id
        LEFT JOIN empresas_modulos em ON em.modulo_id = m.id AND em.empresa_id = ?
        WHERE tm.taller_id = ? AND tm.activo = 1 AND m.activo_global = 1
        ORDER BY m.orden ASC
    ");
    $stmt->execute([$empresa_id, $taller_id]);
    $modulos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(["error" => false, "modulos" => $modulos]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
