<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['tecnico', 'admin', 'admin_empresa']);

$qr = trim($_GET['qr'] ?? '');
if ($qr === '') { echo json_encode(["error" => true, "mensaje" => "Falta el folio."]); exit; }

try {
    $stmt = $conexion->prepare("
        SELECT eg.*, m.clave as modulo_clave, m.nombre as modulo_nombre,
               m.campos_equipo, m.campos_checklist, e.nombre_comercial
        FROM equipos_generales eg
        JOIN modulos_sistema m ON eg.modulo_id = m.id
        JOIN empresas e ON eg.empresa_id = e.id
        WHERE TRIM(eg.codigo_qr) = TRIM(?) AND eg.taller_id = ?
        LIMIT 1
    ");
    $stmt->execute([$qr, taller_id_sesion()]);
    $equipo = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$equipo) {
        echo json_encode(["error" => true, "mensaje" => "No existe un equipo con este folio: \"$qr\"."]);
        exit;
    }

    $equipo['datos'] = json_decode($equipo['datos'], true) ?: [];
    $equipo['campos_equipo'] = json_decode($equipo['campos_equipo'], true) ?: [];
    $equipo['campos_checklist'] = json_decode($equipo['campos_checklist'], true) ?: [];

    // Última inspección (si hay) para mostrar el historial reciente
    $stmtUltima = $conexion->prepare("
        SELECT d.resultados, d.observaciones, d.estatus_final, i.fecha_inspeccion
        FROM inspeccion_generales_detalles d
        JOIN inspecciones_generales i ON d.inspeccion_id = i.id
        WHERE d.equipo_id = ?
        ORDER BY d.id DESC LIMIT 1
    ");
    $stmtUltima->execute([$equipo['id']]);
    $ultima = $stmtUltima->fetch(PDO::FETCH_ASSOC);
    $equipo['ultima_inspeccion'] = $ultima ?: null;

    echo json_encode(["error" => false, "equipo" => $equipo]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => "Error: " . $e->getMessage()]);
}
?>
