<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$empresa_id = isset($_GET['empresa_id']) ? intval($_GET['empresa_id']) : 0;
if ($empresa_id === 0) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Cliente no especificado."]);
    exit;
}
verificar_pertenece_taller($conexion, 'empresas', 'taller_id', $empresa_id);
$taller_id = taller_id_sesion();

try {
    // 1. Datos de la empresa
    $stmtEmp = $conexion->prepare("SELECT * FROM empresas WHERE id = ?");
    $stmtEmp->execute([$empresa_id]);
    $empresa = $stmtEmp->fetch(PDO::FETCH_ASSOC);

    if (!$empresa) {
        ob_end_clean();
        echo json_encode(["error" => true, "mensaje" => "Cliente no encontrado."]);
        exit;
    }

    // 2. Resumen de inventario por etapa real (dónde está físicamente cada equipo)
    $stmtInv = $conexion->prepare("
        SELECT
            COUNT(*) as total,
            SUM(CASE WHEN etapa_taller IS NULL OR etapa_taller IN ('Cliente', 'En Planta') THEN 1 ELSE 0 END) as en_cliente,
            SUM(CASE WHEN etapa_taller IN ('Recibido', 'En Proceso') THEN 1 ELSE 0 END) as en_taller,
            SUM(CASE WHEN etapa_taller = 'Listo' THEN 1 ELSE 0 END) as por_entregar,
            SUM(CASE WHEN estatus = 'Operativo' THEN 1 ELSE 0 END) as operativos,
            SUM(CASE WHEN estatus != 'Operativo' THEN 1 ELSE 0 END) as en_mantenimiento
        FROM extintores WHERE empresa_id = ?
    ");
    $stmtInv->execute([$empresa_id]);
    $inventario = $stmtInv->fetch(PDO::FETCH_ASSOC);

    // 3. Alertas de vencimiento próximas (recarga + PH), igual que obtener_alertas.php
    $stmtAlertas = $conexion->prepare("
        SELECT ex.codigo_qr, ex.tipo_agente, ex.capacidad, 'Recarga Anual' as tipo_alerta,
               ex.proxima_recarga as fecha_vencimiento, DATEDIFF(ex.proxima_recarga, CURDATE()) as dias_restantes
        FROM extintores ex WHERE ex.empresa_id = ?
          AND ex.proxima_recarga IS NOT NULL AND ex.proxima_recarga <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
        UNION ALL
        SELECT ex.codigo_qr, ex.tipo_agente, ex.capacidad, 'Prueba Hidrostática' as tipo_alerta,
               ex.proxima_ph as fecha_vencimiento, DATEDIFF(ex.proxima_ph, CURDATE()) as dias_restantes
        FROM extintores ex WHERE ex.empresa_id = ?
          AND ex.proxima_ph IS NOT NULL AND ex.proxima_ph <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
        ORDER BY dias_restantes ASC
    ");
    $stmtAlertas->execute([$empresa_id, $empresa_id]);
    $alertas = $stmtAlertas->fetchAll(PDO::FETCH_ASSOC);

    // 4. Cotizaciones de este cliente (folio, total, estatus, cobro)
    $stmtCot = $conexion->prepare("
        SELECT id, folio, total, estatus, pagado, monto_cobrado, agendada, fecha_creacion
        FROM cotizaciones WHERE empresa_id = ? ORDER BY fecha_creacion DESC LIMIT 10
    ");
    $stmtCot->execute([$empresa_id]);
    $cotizaciones = $stmtCot->fetchAll(PDO::FETCH_ASSOC);

    // 5. Póliza (si tiene)
    $poliza = null;
    try {
        $stmtPol = $conexion->prepare("SELECT * FROM polizas WHERE empresa_id = ? ORDER BY id DESC LIMIT 1");
        $stmtPol->execute([$empresa_id]);
        $poliza = $stmtPol->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) { /* módulo de pólizas aún no migrado, no truena */ }

    // 6. Últimas inspecciones (historial reciente)
    $stmtHist = $conexion->prepare("
        SELECT x.codigo_qr, x.tipo_agente, x.capacidad, d.estatus_final_extintor, d.observaciones, i.fecha_inspeccion
        FROM inspeccion_detalles d
        JOIN inspecciones i ON d.inspeccion_id = i.id
        JOIN extintores x ON d.extintor_id = x.id
        WHERE x.empresa_id = ?
        ORDER BY i.fecha_inspeccion DESC LIMIT 10
    ");
    $stmtHist->execute([$empresa_id]);
    $historial = $stmtHist->fetchAll(PDO::FETCH_ASSOC);

    ob_end_clean();
    echo json_encode([
        "error" => false,
        "empresa" => $empresa,
        "inventario" => $inventario,
        "alertas" => $alertas,
        "cotizaciones" => $cotizaciones,
        "poliza" => $poliza,
        "historial" => $historial
    ]);

} catch (PDOException $e) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Error BD: " . $e->getMessage()]);
}
?>
