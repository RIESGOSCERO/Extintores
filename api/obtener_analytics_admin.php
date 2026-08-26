<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);
exigir_plan_incluye($conexion, 'acceso_indicadores', 'Los indicadores y analíticas');

$taller_id = taller_id_sesion();

try {
    // 1. Ingresos: aprobado este mes vs cobrado este mes vs pendiente por cobrar.
    $stmtIngresos = $conexion->prepare("
        SELECT
            (SELECT COALESCE(SUM(cd.precio_unitario), 0)
             FROM cotizaciones_detalles cd
             JOIN cotizaciones c ON cd.cotizacion_id = c.id
             WHERE c.taller_id = ? AND cd.aprobado = 1
               AND MONTH(c.fecha_creacion) = MONTH(CURDATE()) AND YEAR(c.fecha_creacion) = YEAR(CURDATE())
            ) as aprobado_mes,
            (SELECT COALESCE(SUM(c.monto_cobrado), 0)
             FROM cotizaciones c
             WHERE c.taller_id = ?
               AND c.fecha_pago IS NOT NULL
               AND MONTH(c.fecha_pago) = MONTH(CURDATE()) AND YEAR(c.fecha_pago) = YEAR(CURDATE())
            ) as cobrado_mes,
            (SELECT COALESCE(SUM(c.total - COALESCE(c.monto_cobrado, 0)), 0)
             FROM cotizaciones c
             WHERE c.taller_id = ? AND c.estatus IN ('Aprobada', 'Aprobada Parcial') AND c.pagado = 0
            ) as por_cobrar
    ");
    $stmtIngresos->execute([$taller_id, $taller_id, $taller_id]);
    $ingresos = $stmtIngresos->fetch(PDO::FETCH_ASSOC);

    // 2. Cumplimiento: qué % de todo el parque de extintores está
    // actualmente Operativo (la foto de cumplimiento NOM-154 de hoy).
    $stmtCumplimiento = $conexion->prepare("
        SELECT
            COUNT(*) as total_extintores,
            SUM(CASE WHEN x.estatus = 'Operativo' THEN 1 ELSE 0 END) as operativos
        FROM extintores x
        JOIN empresas e ON x.empresa_id = e.id
        WHERE e.taller_id = ?
    ");
    $stmtCumplimiento->execute([$taller_id]);
    $cump = $stmtCumplimiento->fetch(PDO::FETCH_ASSOC);
    $porcentaje_cumplimiento = ($cump['total_extintores'] > 0)
        ? round(($cump['operativos'] / $cump['total_extintores']) * 100, 1)
        : null;

    // 3. Ranking de técnicos: cuántas inspecciones hizo cada uno este mes.
    $stmtRanking = $conexion->prepare("
        SELECT u.nombre, COUNT(d.id) as total_inspecciones,
               SUM(CASE WHEN d.estatus_final_extintor = 'Aprobado' THEN 1 ELSE 0 END) as aprobados
        FROM inspeccion_detalles d
        JOIN inspecciones i ON d.inspeccion_id = i.id
        JOIN usuarios u ON i.tecnico_id = u.id
        WHERE i.taller_id = ?
          AND MONTH(i.fecha_inspeccion) = MONTH(CURDATE()) AND YEAR(i.fecha_inspeccion) = YEAR(CURDATE())
        GROUP BY u.id, u.nombre
        ORDER BY total_inspecciones DESC
    ");
    $stmtRanking->execute([$taller_id]);
    $ranking = $stmtRanking->fetchAll(PDO::FETCH_ASSOC);

    ob_end_clean();
    echo json_encode([
        "error" => false,
        "ingresos" => $ingresos,
        "cumplimiento" => [
            "total_extintores" => (int)$cump['total_extintores'],
            "operativos" => (int)$cump['operativos'],
            "porcentaje" => $porcentaje_cumplimiento
        ],
        "ranking_tecnicos" => $ranking
    ]);

} catch (PDOException $e) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Error BD: " . $e->getMessage()]);
}
?>
