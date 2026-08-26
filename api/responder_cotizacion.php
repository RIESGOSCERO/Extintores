<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
require_once 'whatsapp_helper.php';
verificar_sesion(['cliente', 'admin', 'admin_empresa']);

$rol = $_SESSION['usuario_rol'] ?? '';
$data = json_decode(file_get_contents('php://input'), true);
$cotizacion_id = intval($data['cotizacion_id'] ?? 0);
$respuestas = $data['respuestas'] ?? []; // [{detalle_id, aprobado: true/false}, ...]

if ($cotizacion_id === 0 || empty($respuestas)) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Faltan datos de la respuesta."]);
    exit;
}

try {
    // Blindaje: el cliente solo puede responder cotizaciones de SU
    // empresa; el admin solo las de SU taller (por ejemplo, cuando el
    // cliente le avisa por teléfono o WhatsApp en vez de entrar al
    // portal).
    if ($rol === 'cliente') {
        $stmtCheck = $conexion->prepare("
            SELECT c.id, c.folio, c.taller_id, t.telefono_notificaciones, t.nombre as nombre_taller,
                   e.nombre_comercial
            FROM cotizaciones c
            JOIN empresas e ON c.empresa_id = e.id
            JOIN talleres t ON c.taller_id = t.id
            WHERE c.id = ? AND c.empresa_id = ?
            LIMIT 1
        ");
        $stmtCheck->execute([$cotizacion_id, empresa_id_sesion()]);
    } else {
        $stmtCheck = $conexion->prepare("
            SELECT c.id, c.folio, c.taller_id, t.telefono_notificaciones, t.nombre as nombre_taller,
                   e.nombre_comercial
            FROM cotizaciones c
            JOIN empresas e ON c.empresa_id = e.id
            JOIN talleres t ON c.taller_id = t.id
            WHERE c.id = ? AND c.taller_id = ?
            LIMIT 1
        ");
        $stmtCheck->execute([$cotizacion_id, taller_id_sesion()]);
    }
    $cotizacion = $stmtCheck->fetch(PDO::FETCH_ASSOC);

    if (!$cotizacion) {
        ob_end_clean();
        http_response_code(403);
        echo json_encode(["error" => true, "mensaje" => "Esa cotización no te pertenece."]);
        exit;
    }

    $conexion->beginTransaction();

    $stmtUpdateDetalle = $conexion->prepare("UPDATE cotizaciones_detalles SET aprobado = ? WHERE id = ? AND cotizacion_id = ?");
    $totalAprobados = 0;
    $totalRechazados = 0;

    foreach ($respuestas as $r) {
        $detalle_id = intval($r['detalle_id'] ?? 0);
        $aprobado = !empty($r['aprobado']) ? 1 : 0;
        if ($detalle_id === 0) continue;

        $stmtUpdateDetalle->execute([$aprobado, $detalle_id, $cotizacion_id]);
        if ($aprobado) $totalAprobados++; else $totalRechazados++;
    }

    // Recalculamos el estatus general de la cotización según cómo haya
    // quedado cada partida.
    if ($totalAprobados > 0 && $totalRechazados === 0) {
        $nuevoEstatus = 'Aprobada';
    } elseif ($totalAprobados === 0 && $totalRechazados > 0) {
        $nuevoEstatus = 'Rechazada';
    } else {
        $nuevoEstatus = 'Aprobada Parcial';
    }

    $stmtUpdateCot = $conexion->prepare("UPDATE cotizaciones SET estatus = ? WHERE id = ?");
    $stmtUpdateCot->execute([$nuevoEstatus, $cotizacion_id]);

    // Si fue el admin quien la registró (el cliente avisó por teléfono,
    // WhatsApp, o en persona, sin usar su portal), lo dejamos anotado en
    // la bitácora de seguimiento para que quede constancia de cómo se
    // enteraron — no queda como si el cliente lo hubiera hecho él mismo.
    if ($rol !== 'cliente') {
        try {
            $stmtNota = $conexion->prepare("INSERT INTO cotizaciones_seguimiento (cotizacion_id, usuario_id, nota, fecha_creacion) VALUES (?, ?, ?, NOW())");
            $stmtNota->execute([
                $cotizacion_id,
                usuario_id_sesion(),
                "Respuesta registrada manualmente por el taller (el cliente avisó fuera del portal): $nuevoEstatus."
            ]);
        } catch (PDOException $e) { /* la tabla de seguimiento podría no existir aún, no truena por esto */ }
    }

    $conexion->commit();

    // Avisamos al taller por WhatsApp solo si fue el CLIENTE quien
    // respondió desde su portal — si fue el propio admin quien lo
    // capturó, no tiene caso avisarle a sí mismo.
    if ($rol === 'cliente' && !empty($cotizacion['telefono_notificaciones'])) {
        $mensaje = "💰 *Respuesta de cotización*\n\n"
            . "*{$cotizacion['nombre_comercial']}* respondió la cotización *{$cotizacion['folio']}*: "
            . "*{$nuevoEstatus}* ({$totalAprobados} partida(s) aprobada(s), {$totalRechazados} rechazada(s)).\n\n"
            . "Entra a tu panel para agendar el mantenimiento de lo aprobado.";
        $numero = whatsapp_normalizar_numero($cotizacion['telefono_notificaciones']);
        whatsapp_enviar_notificacion_taller($conexion, $cotizacion['taller_id'], 'cotizaciones', $numero, $mensaje);
    }

    ob_end_clean();
    echo json_encode(["error" => false, "estatus" => $nuevoEstatus, "mensaje" => "Respuesta registrada."]);

} catch (Exception $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Error interno: " . $e->getMessage()]);
}
?>
