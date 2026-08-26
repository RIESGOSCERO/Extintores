<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa', 'cliente']);

$rol = $_SESSION['usuario_rol'] ?? '';
$modulo_id = intval($_GET['modulo_id'] ?? 0);
$empresa_id_filtro = intval($_GET['empresa_id'] ?? 0);

if (!$modulo_id) { echo json_encode(["error" => true, "mensaje" => "Falta el módulo."]); exit; }

try {
    if ($rol === 'cliente') {
        $stmt = $conexion->prepare("
            SELECT eg.*, e.nombre_comercial
            FROM equipos_generales eg
            JOIN empresas e ON eg.empresa_id = e.id
            WHERE eg.empresa_id = ? AND eg.modulo_id = ?
            ORDER BY eg.codigo_qr ASC
        ");
        $stmt->execute([empresa_id_sesion(), $modulo_id]);
    } else {
        $taller_id = taller_id_sesion();
        if ($empresa_id_filtro) {
            verificar_pertenece_taller($conexion, 'empresas', 'taller_id', $empresa_id_filtro);
            $stmt = $conexion->prepare("
                SELECT eg.*, e.nombre_comercial
                FROM equipos_generales eg
                JOIN empresas e ON eg.empresa_id = e.id
                WHERE eg.empresa_id = ? AND eg.modulo_id = ?
                ORDER BY eg.codigo_qr ASC
            ");
            $stmt->execute([$empresa_id_filtro, $modulo_id]);
        } else {
            $stmt = $conexion->prepare("
                SELECT eg.*, e.nombre_comercial
                FROM equipos_generales eg
                JOIN empresas e ON eg.empresa_id = e.id
                WHERE eg.taller_id = ? AND eg.modulo_id = ?
                ORDER BY e.nombre_comercial ASC, eg.codigo_qr ASC
            ");
            $stmt->execute([$taller_id, $modulo_id]);
        }
    }
    $equipos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($equipos as &$eq) { $eq['datos'] = json_decode($eq['datos'], true) ?: []; }
    unset($eq);

    echo json_encode(["error" => false, "datos" => $equipos]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
