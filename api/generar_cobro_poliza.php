<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
require_once 'whatsapp_helper.php';
verificar_sesion(['admin', 'admin_empresa']);

$data = json_decode(file_get_contents('php://input'), true);
$poliza_id = intval($data['poliza_id'] ?? 0);
// Por default generamos el cobro del mes/año actuales; se puede forzar
// otro mes desde el frontend si el admin necesita regenerar uno atrasado.
$mes = intval($data['mes'] ?? date('n'));
$anio = intval($data['anio'] ?? date('Y'));

if ($poliza_id === 0) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Falta la póliza."]);
    exit;
}

try {
    verificar_pertenece_taller($conexion, 'polizas', 'taller_id', $poliza_id);

    $stmt = $conexion->prepare("
        SELECT p.*, e.nombre_comercial, e.telefono_whatsapp
        FROM polizas p
        JOIN empresas e ON p.empresa_id = e.id
        WHERE p.id = ? LIMIT 1
    ");
    $stmt->execute([$poliza_id]);
    $poliza = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$poliza || (int)$poliza['activa'] !== 1) {
        ob_end_clean();
        echo json_encode(["error" => true, "mensaje" => "Esa póliza no existe o está inactiva."]);
        exit;
    }

    $stmtInsert = $conexion->prepare("
        INSERT INTO polizas_cobros (poliza_id, taller_id, empresa_id, mes, anio, monto)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmtInsert->execute([$poliza_id, $poliza['taller_id'], $poliza['empresa_id'], $mes, $anio, $poliza['monto_mensual']]);

    // Aviso por WhatsApp al cliente (mejor esfuerzo — si no tiene número
    // guardado o falla el envío, el cobro ya quedó generado igual).
    if (!empty($poliza['telefono_whatsapp'])) {
        $nombresMes = [1=>'enero',2=>'febrero',3=>'marzo',4=>'abril',5=>'mayo',6=>'junio',
                       7=>'julio',8=>'agosto',9=>'septiembre',10=>'octubre',11=>'noviembre',12=>'diciembre'];
        $mensaje = "🧾 *{$poliza['concepto']}*\n\n"
            . "Hola {$poliza['nombre_comercial']}, este es tu cobro de {$nombresMes[$mes]} de {$anio}: "
            . "*$" . number_format($poliza['monto_mensual'], 2) . " MXN*.\n\n"
            . "Contáctanos para confirmar tu pago.";
        $numero = whatsapp_normalizar_numero($poliza['telefono_whatsapp']);
        whatsapp_enviar_notificacion_taller($conexion, $poliza['taller_id'], 'polizas', $numero, $mensaje);
    }

    ob_end_clean();
    echo json_encode(["error" => false, "mensaje" => "Cobro del mes generado."]);

} catch (PDOException $e) {
    ob_end_clean();
    // El índice único (poliza_id, mes, anio) evita duplicados — si ya se
    // había generado este mes, cae aquí en vez de crear un cobro repetido.
    if ($e->getCode() === '23000') {
        echo json_encode(["error" => true, "mensaje" => "El cobro de ese mes ya se había generado antes."]);
    } else {
        echo json_encode(["error" => true, "mensaje" => "Error BD: " . $e->getMessage()]);
    }
}
?>
