<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$taller_id = taller_id_sesion();

try {
    // 1. KPIs Principales (BLINDADO)
    $stmtKpis = $conexion->prepare("
        SELECT 
            (SELECT COUNT(*) FROM empresas WHERE taller_id = ?) as clientes,
            (SELECT COUNT(d.id) 
             FROM inspeccion_detalles d 
             JOIN extintores x ON d.extintor_id = x.id 
             JOIN empresas e ON x.empresa_id = e.id 
             WHERE e.taller_id = ? AND d.estatus_final_extintor != 'Aprobado') as taller,
            (SELECT COALESCE(SUM(cd.precio_unitario), 0)
             FROM cotizaciones_detalles cd
             JOIN cotizaciones c ON cd.cotizacion_id = c.id
             WHERE c.taller_id = ? AND cd.aprobado = 1
               AND MONTH(c.fecha_creacion) = MONTH(CURDATE()) AND YEAR(c.fecha_creacion) = YEAR(CURDATE())
            ) as ventas,
            (SELECT COALESCE(SUM(c.total - COALESCE(c.monto_cobrado, 0)), 0)
             FROM cotizaciones c
             WHERE c.taller_id = ? AND c.estatus IN ('Aprobada', 'Aprobada Parcial') AND c.pagado = 0
            ) as por_cobrar
    ");
    $stmtKpis->execute([$taller_id, $taller_id, $taller_id, $taller_id]);
    $kpis = $stmtKpis->fetch(PDO::FETCH_ASSOC);

    // 1b. Prioridades de hoy: lo que de verdad necesita atención,
    // ordenado por urgencia real, no solo listas planas.
    $stmtPrioridades = $conexion->prepare("
        SELECT
            (SELECT COUNT(*) FROM cotizaciones
             WHERE taller_id = ? AND estatus = 'Enviada'
               AND proxima_accion IS NOT NULL AND proxima_accion < CURDATE()
            ) as seguimientos_vencidos,
            (SELECT COUNT(*) FROM extintores x JOIN empresas e ON x.empresa_id = e.id
             WHERE e.taller_id = ?
               AND ((x.proxima_recarga IS NOT NULL AND x.proxima_recarga < CURDATE())
                 OR (x.proxima_ph IS NOT NULL AND x.proxima_ph < CURDATE()))
            )
            +
            (SELECT COUNT(*) FROM equipos_generales eg JOIN empresas e ON eg.empresa_id = e.id
             WHERE e.taller_id = ? AND eg.proxima_revision IS NOT NULL AND eg.proxima_revision < CURDATE()
            ) as equipos_vencidos,
            (SELECT COUNT(*) FROM extintores x JOIN empresas e ON x.empresa_id = e.id
             WHERE e.taller_id = ? AND x.etapa_taller = 'Listo'
            ) as listos_entregar,
            (SELECT COUNT(*) FROM rutas
             WHERE taller_id = ? AND fecha_programada = CURDATE() AND estatus != 'Terminada'
            ) as rutas_hoy,
            (SELECT COUNT(*) FROM extintores x JOIN empresas e ON x.empresa_id = e.id
             WHERE e.taller_id = ? AND x.etapa_taller = 'Retirado'
            ) as equipos_por_entregar,
            (SELECT COUNT(*) FROM solicitudes_cotizacion
             WHERE taller_id = ? AND estatus = 'Pendiente'
            ) as solicitudes_cotizacion_pendientes
    ");
    $stmtPrioridades->execute([$taller_id, $taller_id, $taller_id, $taller_id, $taller_id, $taller_id, $taller_id]);
    $prioridades = $stmtPrioridades->fetch(PDO::FETCH_ASSOC);

    // 2. Resumen Clientes (BLINDADO) — "en_taller" ahora sale de la etapa
    // real del equipo (dónde está físicamente), no de un conteo de
    // inspecciones rechazadas, para que sea el mismo número que ves en el
    // perfil del cliente y en el inventario consolidado.
    $stmtClientes = $conexion->prepare("
        SELECT e.id as empresa_id, e.nombre_comercial,
               (SELECT COUNT(*) FROM extintores x WHERE x.empresa_id = e.id) as total_extintores,
               (SELECT COUNT(*) FROM extintores x WHERE x.empresa_id = e.id AND x.etapa_taller IN ('Recibido', 'En Proceso')) as en_taller,
               (SELECT COUNT(*) FROM extintores x WHERE x.empresa_id = e.id AND x.etapa_taller = 'Listo') as por_entregar
        FROM empresas e
        WHERE e.taller_id = ?
    ");
    $stmtClientes->execute([$taller_id]);
    $resumen_clientes = $stmtClientes->fetchAll(PDO::FETCH_ASSOC);

    // 3. Requisiciones / Cotizaciones Globales (BLINDADO)
    $stmtCot = $conexion->prepare("
        SELECT e.id as empresa_id, e.nombre_comercial, COUNT(d.id) as total_equipos
        FROM inspeccion_detalles d
        JOIN extintores x ON d.extintor_id = x.id
        JOIN empresas e ON x.empresa_id = e.id
        WHERE e.taller_id = ? AND d.estatus_final_extintor != 'Aprobado'
        GROUP BY e.id, e.nombre_comercial
    ");
    $stmtCot->execute([$taller_id]);
    $cotizaciones = $stmtCot->fetchAll(PDO::FETCH_ASSOC);

    ob_end_clean();
    echo json_encode([
        "error" => false, 
        "kpis" => $kpis, 
        "prioridades" => $prioridades,
        "resumen_clientes" => $resumen_clientes, 
        "cotizaciones" => $cotizaciones
    ]);
} catch (PDOException $e) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Error SQL: " . $e->getMessage()]);
}
?>