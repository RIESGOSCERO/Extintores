<?php
// ==========================================
// CRON DIARIO: GENERAR COBROS DE PÓLIZAS MENSUALES
// ==========================================
// Corre todos los días (igual que cron_notificaciones_vencimiento.php);
// cada póliza solo se cobra el día del mes que el admin configuró
// (`dia_generacion`), y el índice único (poliza_id, mes, anio) evita que
// se duplique si el cron corre más de una vez el mismo día.
//
// Configúralo en hPanel > Avanzado > Cron Jobs, 1 vez al día:
//   php /home/TU_USUARIO/public_html/api/cron_generar_cobros_polizas.php TOKEN_SEGURIDAD
// O por URL:
//   https://tudominio.com/api/cron_generar_cobros_polizas.php?token=TOKEN_SEGURIDAD

require_once 'conexion.php';
require_once 'whatsapp_helper.php';

$TOKEN_SEGURIDAD = 'RiesgosCeroCron2026'; // mismo token que los otros crons

$token_recibido = $_GET['token'] ?? ($argv[1] ?? '');
if ($token_recibido !== $TOKEN_SEGURIDAD) {
    die("Acceso denegado.");
}

$hoy = (int)date('j');
$mes = (int)date('n');
$anio = (int)date('Y');
$nombresMes = [1=>'enero',2=>'febrero',3=>'marzo',4=>'abril',5=>'mayo',6=>'junio',
               7=>'julio',8=>'agosto',9=>'septiembre',10=>'octubre',11=>'noviembre',12=>'diciembre'];

$total_generados = 0;
$total_omitidos = 0;

try {
    $stmt = $conexion->prepare("
        SELECT p.id, p.taller_id, p.empresa_id, p.concepto, p.monto_mensual,
               e.nombre_comercial, e.telefono_whatsapp
        FROM polizas p
        JOIN empresas e ON p.empresa_id = e.id
        WHERE p.activa = 1 AND p.dia_generacion = ?
    ");
    $stmt->execute([$hoy]);
    $polizas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmtInsert = $conexion->prepare("
        INSERT INTO polizas_cobros (poliza_id, taller_id, empresa_id, mes, anio, monto)
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    foreach ($polizas as $p) {
        try {
            $stmtInsert->execute([$p['id'], $p['taller_id'], $p['empresa_id'], $mes, $anio, $p['monto_mensual']]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') { $total_omitidos++; continue; } // ya se había generado este mes
            throw $e;
        }

        if (!empty($p['telefono_whatsapp'])) {
            $mensaje = "🧾 *{$p['concepto']}*\n\n"
                . "Hola {$p['nombre_comercial']}, este es tu cobro de {$nombresMes[$mes]} de {$anio}: "
                . "*$" . number_format($p['monto_mensual'], 2) . " MXN*.\n\n"
                . "Contáctanos para confirmar tu pago.";
            $numero = whatsapp_normalizar_numero($p['telefono_whatsapp']);
            whatsapp_enviar_notificacion_taller($conexion, $p['taller_id'], 'polizas', $numero, $mensaje);
        }
        $total_generados++;
    }

    echo "Cron de pólizas completado. Generados: $total_generados. Omitidos (ya generados este mes): $total_omitidos.";

} catch (Exception $e) {
    echo "Error en el cron de pólizas: " . $e->getMessage();
}
?>
