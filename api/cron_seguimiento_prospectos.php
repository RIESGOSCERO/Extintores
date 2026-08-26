<?php
// Este archivo está diseñado para ser ejecutado por el servidor
// (cron diario), no por un humano desde el navegador.
require_once 'conexion.php';
require_once 'whatsapp_helper.php';

$token_seguridad = isset($_GET['token']) ? $_GET['token'] : '';
if ($token_seguridad !== 'RiesgosCeroAdmin2026') {
    die("Acceso denegado. Robot en reposo.");
}

// Cada hito manda un mensaje distinto, pensado para ir empujando hacia
// la contratación conforme se acerca el fin de la prueba. `tipo` tiene
// que ser único por taller (ver UNIQUE KEY en talleres_seguimiento_log)
// para que nunca se mande el mismo mensaje dos veces.
$hitos = [
    3  => ['tipo' => 'seguimiento_dia3',  'mensaje' => "Hola {NOMBRE} 👋\n\n¿Cómo te ha ido con *Riesgos Cero*? Ya llevas 3 días de prueba — si tienes alguna duda para dar de alta tus clientes o extintores, contáctanos por este WhatsApp, con gusto te ayudamos."],
    7  => ['tipo' => 'seguimiento_dia7',  'mensaje' => "Hola {NOMBRE} 👋\n\nVas a la mitad de tu prueba gratis de *Riesgos Cero*. Si ya le viste el potencial al sistema, este es buen momento para contratar tu plan y no perder tu configuración cuando termine la prueba."],
    12 => ['tipo' => 'seguimiento_dia12', 'mensaje' => "Hola {NOMBRE} ⏰\n\nTu prueba gratis de *Riesgos Cero* termina en 2 días. Contrata tu plan para seguir usando el sistema sin interrupciones — responde este WhatsApp y te ayudamos a activarlo."],
    14 => ['tipo' => 'seguimiento_dia14', 'mensaje' => "Hola {NOMBRE}\n\nHoy termina tu periodo de prueba de *Riesgos Cero*. Si quieres seguir usando el sistema, contáctanos por aquí para activar tu plan — no queremos que pierdas tu información."],
];

$total_enviados = 0;
$total_omitidos = 0;

try {
    foreach ($hitos as $dias => $hito) {
        $stmt = $conexion->prepare("
            SELECT id, nombre, telefono_notificaciones
            FROM talleres
            WHERE estatus_pago = 'en_prueba'
              AND telefono_notificaciones IS NOT NULL AND telefono_notificaciones != ''
              AND fecha_registro = DATE_SUB(CURDATE(), INTERVAL :dias DAY)
        ");
        $stmt->execute([':dias' => $dias]);
        $talleres = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($talleres as $t) {
            // El UNIQUE KEY (taller_id, tipo) es quien de verdad evita el
            // duplicado; este SELECT es solo para no intentar el INSERT
            // (y el envío) de más si el cron llegara a correr dos veces.
            $stmtCheck = $conexion->prepare("SELECT id FROM talleres_seguimiento_log WHERE taller_id = ? AND tipo = ?");
            $stmtCheck->execute([$t['id'], $hito['tipo']]);
            if ($stmtCheck->rowCount() > 0) { $total_omitidos++; continue; }

            $mensaje = str_replace('{NOMBRE}', $t['nombre'], $hito['mensaje']);
            $numero = whatsapp_normalizar_numero($t['telefono_notificaciones']);
            $resultado = whatsapp_enviar_texto_maestro($conexion, $numero, $mensaje);

            try {
                $conexion->prepare("INSERT INTO talleres_seguimiento_log (taller_id, tipo) VALUES (?, ?)")->execute([$t['id'], $hito['tipo']]);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') { $total_omitidos++; continue; } // ya se había mandado (carrera entre ejecuciones)
                throw $e;
            }

            if ($resultado['ok']) $total_enviados++;
        }
    }

    echo "Seguimiento a prospectos completado. Enviados: $total_enviados. Omitidos (ya mandados): $total_omitidos.";

} catch (Exception $e) {
    echo "Error en el cron de seguimiento: " . $e->getMessage();
}
?>
