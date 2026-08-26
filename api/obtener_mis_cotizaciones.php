<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa', 'cliente']);

$rol = $_SESSION['usuario_rol'] ?? '';

try {
    if ($rol === 'cliente') {
        // El cliente final solo ve las cotizaciones de SU empresa. No le
        // exponemos la bitácora interna de seguimiento (esa es solo para
        // el taller); sí le mostramos si ya se agendó y si ya se pagó,
        // que es información que a él le sirve.
        $stmt = $conexion->prepare("
            SELECT c.id, c.folio, c.subtotal, c.iva, c.total, c.estatus, c.fecha_creacion,
                   c.agendada, c.fecha_agendada, c.pagado,
                   e.nombre_comercial
            FROM cotizaciones c
            JOIN empresas e ON c.empresa_id = e.id
            WHERE c.empresa_id = ?
            ORDER BY c.fecha_creacion DESC
        ");
        $stmt->execute([empresa_id_sesion()]);
    } else {
        // El admin ve todas las cotizaciones de su taller, con días desde
        // el envío (para saber a cuáles hay que darles seguimiento).
        $stmt = $conexion->prepare("
            SELECT c.id, c.folio, c.subtotal, c.iva, c.total, c.estatus, c.fecha_creacion,
                   c.pagado, c.monto_cobrado, c.fecha_pago, c.metodo_pago,
                   c.agendada, c.fecha_agendada, c.proxima_accion,
                   DATEDIFF(CURDATE(), c.fecha_creacion) as dias_desde_envio,
                   e.nombre_comercial, e.id as empresa_id
            FROM cotizaciones c
            JOIN empresas e ON c.empresa_id = e.id
            WHERE c.taller_id = ?
            ORDER BY c.fecha_creacion DESC
        ");
        $stmt->execute([taller_id_sesion()]);
    }
    $cotizaciones = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($cotizaciones)) {
        $ids = array_column($cotizaciones, 'id');
        $marcadores = implode(',', array_fill(0, count($ids), '?'));

        $stmtDet = $conexion->prepare("
            SELECT cd.id, cd.cotizacion_id, cd.extintor_id, cd.equipo_generico_id, cd.concepto, cd.precio_unitario, cd.aprobado,
                   COALESCE(x.codigo_qr, eg.codigo_qr) as codigo_qr
            FROM cotizaciones_detalles cd
            LEFT JOIN extintores x ON cd.extintor_id = x.id
            LEFT JOIN equipos_generales eg ON cd.equipo_generico_id = eg.id
            WHERE cd.cotizacion_id IN ($marcadores)
            ORDER BY cd.id ASC
        ");
        $stmtDet->execute($ids);
        $detalles = $stmtDet->fetchAll(PDO::FETCH_ASSOC);

        $detallesPorCotizacion = [];
        foreach ($detalles as $d) {
            $detallesPorCotizacion[$d['cotizacion_id']][] = $d;
        }
        foreach ($cotizaciones as &$c) {
            $c['detalles'] = $detallesPorCotizacion[$c['id']] ?? [];
        }
        unset($c);

        // La bitácora de seguimiento solo es para el panel del admin —
        // es una herramienta interna del taller, el cliente no la ve.
        if ($rol !== 'cliente') {
            $stmtNotas = $conexion->prepare("
                SELECT s.id, s.cotizacion_id, s.nota, s.fecha_creacion, u.nombre as autor
                FROM cotizaciones_seguimiento s
                LEFT JOIN usuarios u ON s.usuario_id = u.id
                WHERE s.cotizacion_id IN ($marcadores)
                ORDER BY s.fecha_creacion ASC
            ");
            $stmtNotas->execute($ids);
            $notas = $stmtNotas->fetchAll(PDO::FETCH_ASSOC);

            $notasPorCotizacion = [];
            foreach ($notas as $n) {
                $notasPorCotizacion[$n['cotizacion_id']][] = $n;
            }
            foreach ($cotizaciones as &$c) {
                $c['seguimiento'] = $notasPorCotizacion[$c['id']] ?? [];
            }
            unset($c);
        }
    }

    ob_end_clean();
    echo json_encode(["error" => false, "datos" => $cotizaciones]);

} catch (PDOException $e) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Error BD: " . $e->getMessage()]);
}
?>
