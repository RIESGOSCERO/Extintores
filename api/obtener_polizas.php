<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa', 'cliente']);

$rol = $_SESSION['usuario_rol'] ?? '';

try {
    if ($rol === 'cliente') {
        $stmt = $conexion->prepare("
            SELECT p.id, p.concepto, p.monto_mensual, p.dia_generacion, p.activa, p.fecha_inicio,
                   e.nombre_comercial
            FROM polizas p
            JOIN empresas e ON p.empresa_id = e.id
            WHERE p.empresa_id = ?
            ORDER BY p.activa DESC, p.fecha_inicio DESC
        ");
        $stmt->execute([empresa_id_sesion()]);
    } else {
        $stmt = $conexion->prepare("
            SELECT p.id, p.concepto, p.monto_mensual, p.dia_generacion, p.activa, p.fecha_inicio,
                   e.nombre_comercial, e.id as empresa_id
            FROM polizas p
            JOIN empresas e ON p.empresa_id = e.id
            WHERE p.taller_id = ?
            ORDER BY p.activa DESC, e.nombre_comercial ASC
        ");
        $stmt->execute([taller_id_sesion()]);
    }
    $polizas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($polizas)) {
        $ids = array_column($polizas, 'id');
        $marcadores = implode(',', array_fill(0, count($ids), '?'));

        $stmtCobros = $conexion->prepare("
            SELECT id, poliza_id, mes, anio, monto, pagado, fecha_pago, metodo_pago, fecha_generado
            FROM polizas_cobros
            WHERE poliza_id IN ($marcadores)
            ORDER BY anio DESC, mes DESC
        ");
        $stmtCobros->execute($ids);
        $cobros = $stmtCobros->fetchAll(PDO::FETCH_ASSOC);

        $cobrosPorPoliza = [];
        foreach ($cobros as $c) {
            $cobrosPorPoliza[$c['poliza_id']][] = $c;
        }
        foreach ($polizas as &$p) {
            $p['cobros'] = $cobrosPorPoliza[$p['id']] ?? [];
            // ¿Ya se generó el cobro de ESTE mes calendario?
            $p['ya_generado_este_mes'] = false;
            foreach ($p['cobros'] as $c) {
                if ((int)$c['mes'] === (int)date('n') && (int)$c['anio'] === (int)date('Y')) {
                    $p['ya_generado_este_mes'] = true;
                    break;
                }
            }
        }
        unset($p);
    }

    ob_end_clean();
    echo json_encode(["error" => false, "datos" => $polizas]);

} catch (PDOException $e) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Error BD: " . $e->getMessage()]);
}
?>
