<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$taller_id = taller_id_sesion();

try {
    // El Kanban ahora refleja la etapa REAL de cada equipo (dónde está
    // físicamente), no si su última inspección salió bien o mal. Un
    // equipo solo aparece aquí si un técnico de verdad lo retiró y lo
    // entregó al taller — nunca por defecto.
    //
    // 'Retirado': el técnico lo marcó como "salió a recarga" en campo,
    // pero todavía no lo entrega físicamente al taller — no se muestra
    // en este Kanban (el admin no tiene nada que gestionar todavía);
    // aparece en la app del técnico como pendiente de entregar.
    $stmt = $conexion->prepare("
        SELECT x.id, x.codigo_qr, x.tipo_agente, x.capacidad, e.nombre_comercial, x.etapa_taller
        FROM extintores x
        JOIN empresas e ON x.empresa_id = e.id
        WHERE e.taller_id = ?
          AND x.etapa_taller IN ('Recibido', 'En Proceso', 'Listo')
        ORDER BY x.id ASC
    ");
    $stmt->execute([$taller_id]);
    $datos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(["error" => false, "datos" => $datos]);
} catch (Exception $e) {
    echo json_encode(["error" => true, "mensaje" => $e->getMessage()]);
}
?>
