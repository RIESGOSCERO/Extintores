<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['super_admin', 'admin', 'admin_empresa']);

// Solo el super_admin puede consultar el taller que él elija; el resto
// siempre queda limitado a su propio taller de sesión.
$taller_id = (($_SESSION['usuario_rol'] ?? '') === 'super_admin' && isset($_GET['taller_id']))
    ? intval($_GET['taller_id'])
    : taller_id_sesion();

try {
    // Buscamos solo las empresas de ESTE taller
    $stmt = $conexion->prepare("SELECT id, nombre_comercial, razon_social, rfc, direccion, estatus FROM empresas WHERE taller_id = :taller AND estatus = 'Activo' ORDER BY nombre_comercial ASC");
    $stmt->execute([':taller' => $taller_id]);
    $empresas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(["error" => false, "empresas" => $empresas]);

} catch (PDOException $e) {
    echo json_encode(["error" => true, "mensaje" => "Error SQL: " . $e->getMessage()]);
}
?>