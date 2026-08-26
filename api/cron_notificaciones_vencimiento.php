<?php
// ==========================================
// CRON DIARIO: AVISOS DE VENCIMIENTO POR WHATSAPP
// ==========================================
// Configúralo en hPanel > Avanzado > Cron Jobs, para que corra 1 vez al
// día (ej. todos los días a las 9:00 AM):
//   php /home/TU_USUARIO/public_html/api/cron_notificaciones_vencimiento.php TOKEN_SEGURIDAD
//
// O si tu Hostinger solo permite cron por URL (wget/curl):
//   https://tudominio.com/api/cron_notificaciones_vencimiento.php?token=TOKEN_SEGURIDAD

require_once 'conexion.php';
require_once 'whatsapp_helper.php';

$TOKEN_SEGURIDAD = 'RiesgosCeroCron2026'; // <-- cámbialo, mismo espíritu que el token de cron_suspensiones.php

$token_recibido = $_GET['token'] ?? ($argv[1] ?? '');
if ($token_recibido !== $TOKEN_SEGURIDAD) {
    die("Acceso denegado.");
}

// Ventanas de aviso: a 30, 15 y 7 días antes del vencimiento.
$ventanas = [30 => '30dias', 15 => '15dias', 7 => '7dias'];

// Revisamos los dos tipos de vencimiento por separado: recarga anual y
// Prueba Hidrostática (PH). Cada uno manda su propio aviso porque son
// trámites distintos para el cliente.
$tipos_vencimiento = [
    ['columna' => 'proxima_recarga', 'sufijo_etiqueta' => '', 'nombre' => 'Recarga Anual'],
    ['columna' => 'proxima_ph', 'sufijo_etiqueta' => '_ph', 'nombre' => 'Prueba Hidrostática'],
];

$total_enviados = 0;
$total_omitidos = 0;

try {
    foreach ($tipos_vencimiento as $tipo) {
        $columna = $tipo['columna'];
        foreach ($ventanas as $dias => $etiqueta_base) {
            $etiqueta = $etiqueta_base . $tipo['sufijo_etiqueta'];

            $stmt = $conexion->prepare("
                SELECT x.id as extintor_id, x.codigo_qr, x.tipo_agente, x.capacidad, x.$columna as fecha_vence,
                       e.nombre_comercial, e.telefono_whatsapp, e.taller_id
                FROM extintores x
                JOIN empresas e ON x.empresa_id = e.id
                WHERE e.telefono_whatsapp IS NOT NULL
                  AND e.telefono_whatsapp != ''
                  AND x.$columna = DATE_ADD(CURDATE(), INTERVAL :dias DAY)
            ");
            $stmt->execute([':dias' => $dias]);
            $extintores = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($extintores as $ext) {
                // Evitamos mandar el mismo aviso dos veces
                $stmtCheck = $conexion->prepare("SELECT id FROM notificaciones_enviadas WHERE extintor_id = ? AND tipo_aviso = ?");
                $stmtCheck->execute([$ext['extintor_id'], $etiqueta]);
                if ($stmtCheck->rowCount() > 0) { $total_omitidos++; continue; }

                $mensaje = "🔔 *Aviso de {$tipo['nombre']}*\n\n"
                    . "Hola {$ext['nombre_comercial']}, tu extintor *{$ext['codigo_qr']}* "
                    . "({$ext['tipo_agente']} {$ext['capacidad']}) tiene {$tipo['nombre']} que vence el "
                    . date('d/m/Y', strtotime($ext['fecha_vence']))
                    . " (en $dias días).\n\n"
                    . "Contáctanos para agendar su mantenimiento y evitar una multa por incumplimiento NOM-154.";

                $numero = whatsapp_normalizar_numero($ext['telefono_whatsapp']);
                // Se manda desde el número de WhatsApp propio de ESE
                // taller, y solo si su plan incluye este tipo de aviso y
                // no se ha pasado del límite mensual de mensajes.
                $resultado = whatsapp_enviar_notificacion_taller($conexion, $ext['taller_id'], 'vencimiento', $numero, $mensaje);

                // Registramos el envío se haya logrado o no, para no reintentar
                // en bucle contra un número roto — si falla, revisa manualmente.
                $stmtLog = $conexion->prepare("INSERT INTO notificaciones_enviadas (extintor_id, tipo_aviso, fecha_envio) VALUES (?, ?, CURDATE())");
                $stmtLog->execute([$ext['extintor_id'], $etiqueta]);

                if ($resultado['ok']) $total_enviados++;
            }
        }
    }

    // Misma lógica, pero para cualquier equipo de los módulos nuevos
    // (hidrantes, alarma, bombas, lámparas, ERA) — antes esta parte del
    // cron no existía y esos equipos nunca generaban ningún aviso.
    foreach ($ventanas as $dias => $etiqueta_base) {
        $etiqueta = $etiqueta_base . '_modulo';

        $stmt = $conexion->prepare("
            SELECT eg.id as equipo_id, eg.codigo_qr, eg.ubicacion, eg.proxima_revision as fecha_vence,
                   m.nombre as modulo_nombre, e.nombre_comercial, e.telefono_whatsapp, e.taller_id
            FROM equipos_generales eg
            JOIN empresas e ON eg.empresa_id = e.id
            JOIN modulos_sistema m ON eg.modulo_id = m.id
            WHERE e.telefono_whatsapp IS NOT NULL
              AND e.telefono_whatsapp != ''
              AND eg.proxima_revision = DATE_ADD(CURDATE(), INTERVAL :dias DAY)
        ");
        $stmt->execute([':dias' => $dias]);
        $equipos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($equipos as $eq) {
            $stmtCheck = $conexion->prepare("SELECT id FROM notificaciones_enviadas WHERE equipo_generico_id = ? AND tipo_aviso = ?");
            $stmtCheck->execute([$eq['equipo_id'], $etiqueta]);
            if ($stmtCheck->rowCount() > 0) { $total_omitidos++; continue; }

            $mensaje = "🔔 *Aviso de Revisión*\n\n"
                . "Hola {$eq['nombre_comercial']}, tu equipo *{$eq['codigo_qr']}* "
                . "({$eq['modulo_nombre']} — {$eq['ubicacion']}) tiene su próxima revisión el "
                . date('d/m/Y', strtotime($eq['fecha_vence']))
                . " (en $dias días).\n\n"
                . "Contáctanos para agendar su mantenimiento y evitar una multa por incumplimiento normativo.";

            $numero = whatsapp_normalizar_numero($eq['telefono_whatsapp']);
            $resultado = whatsapp_enviar_notificacion_taller($conexion, $eq['taller_id'], 'vencimiento', $numero, $mensaje);

            $stmtLog = $conexion->prepare("INSERT INTO notificaciones_enviadas (equipo_generico_id, tipo_aviso, fecha_envio) VALUES (?, ?, CURDATE())");
            $stmtLog->execute([$eq['equipo_id'], $etiqueta]);

            if ($resultado['ok']) $total_enviados++;
        }
    }

    echo "Cron de notificaciones completado. Enviados: $total_enviados. Omitidos (ya avisados): $total_omitidos.";

} catch (Exception $e) {
    echo "Error en el cron de notificaciones: " . $e->getMessage();
}
?>
