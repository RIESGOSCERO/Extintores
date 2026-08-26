<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa', 'tecnico', 'cliente']);

$rol = $_SESSION['usuario_rol'] ?? '';

// Un cliente SOLO puede consultar sus propios módulos — sin importar
// qué empresa_id mande la URL, se ignora y se usa la de su sesión.
// Sin este blindaje, cualquier cliente podría cambiar el número en la
// dirección y ver qué servicios tiene contratados otro cliente.
if ($rol === 'cliente') {
    $empresa_id = intval(empresa_id_sesion());
} else {
    $empresa_id = intval($_GET['empresa_id'] ?? 0);
}

if (!$empresa_id) { echo json_encode(["error" => true, "mensaje" => "Falta el cliente."]); exit; }

try {
    // El cliente solo puede ver los módulos que: (1) su taller tiene
    // activos, Y (2) él mismo tiene contratados — la intersección de
    // ambas es la que de verdad debe mostrarse, nunca solo una.
    $stmt = $conexion->prepare("
        SELECT m.id, m.clave, m.nombre, m.icono, m.descripcion, m.campos_equipo, m.campos_checklist
        FROM empresas_modulos em
        JOIN modulos_sistema m ON em.modulo_id = m.id
        JOIN talleres_modulos tm ON tm.modulo_id = m.id
        JOIN empresas e ON e.id = em.empresa_id AND tm.taller_id = e.taller_id
        WHERE em.empresa_id = ? AND em.activo = 1 AND tm.activo = 1 AND m.activo_global = 1
        ORDER BY m.orden ASC
    ");
    $stmt->execute([$empresa_id]);
    $modulos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($modulos as &$m) {
        $m['campos_equipo'] = json_decode($m['campos_equipo'], true) ?: [];
        $m['campos_checklist'] = json_decode($m['campos_checklist'], true) ?: [];
    }
    unset($m);

    echo json_encode(["error" => false, "modulos" => $modulos]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
