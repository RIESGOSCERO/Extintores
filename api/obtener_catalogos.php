<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

// Identificador del SaaS
$taller_id = taller_id_sesion();

try {
    // 1. Técnicos, con cuántas inspecciones llevan este mes (para ver
    // carga de trabajo real, no solo el nombre).
    $stmtTec = $conexion->prepare("
        SELECT u.id, u.nombre, u.email,
               (SELECT COUNT(d.id) FROM inspeccion_detalles d
                JOIN inspecciones i ON d.inspeccion_id = i.id
                WHERE i.tecnico_id = u.id
                  AND MONTH(i.fecha_inspeccion) = MONTH(CURDATE()) AND YEAR(i.fecha_inspeccion) = YEAR(CURDATE())
               ) as inspecciones_mes,
               (SELECT COUNT(*) FROM rutas r WHERE r.tecnico_id = u.id AND r.fecha_programada = CURDATE() AND r.estatus != 'Terminada') as rutas_hoy
        FROM usuarios u
        WHERE u.rol = 'tecnico' AND u.taller_id = :taller AND u.estatus = 'Activo'
        ORDER BY u.nombre ASC
    ");
    $stmtTec->execute([':taller' => $taller_id]);
    $tecnicos = $stmtTec->fetchAll(PDO::FETCH_ASSOC);

    // 2. Clientes (Empresas), con cuántos equipos tiene y cuántos ya
    // están vencidos — así la lista misma ya dice quién necesita
    // atención sin tener que entrar a cada uno.
    $stmtEmp = $conexion->prepare("
        SELECT e.id, e.nombre_comercial, e.direccion, e.telefono_whatsapp, e.tiene_poliza,
               (SELECT COUNT(*) FROM extintores x WHERE x.empresa_id = e.id) as total_extintores,
               (SELECT COUNT(*) FROM extintores x WHERE x.empresa_id = e.id
                  AND ((x.proxima_recarga IS NOT NULL AND x.proxima_recarga < CURDATE())
                    OR (x.proxima_ph IS NOT NULL AND x.proxima_ph < CURDATE()))
               ) as equipos_vencidos
        FROM empresas e
        WHERE e.taller_id = :taller AND e.estatus = 'Activo'
        ORDER BY e.nombre_comercial ASC
    ");
    $stmtEmp->execute([':taller' => $taller_id]);
    $empresas = $stmtEmp->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(["error" => false, "tecnicos" => $tecnicos, "empresas" => $empresas]);

} catch (PDOException $e) {
    echo json_encode(["error" => true, "mensaje" => "Error SQL: " . $e->getMessage()]);
}
?>