<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['tecnico']);

$json = file_get_contents('php://input');
$data = json_decode($json, true);

// Validación estricta para B2B
if (empty($data['extintor_id'])) {
    echo json_encode(["error" => true, "mensaje" => "Faltan datos de sesión o del equipo."]);
    exit;
}

// El técnico y el taller SIEMPRE salen de la sesión del servidor, nunca del
// navegador — así un técnico no puede registrar inspecciones a nombre de otro.
$data['usuario_id'] = usuario_id_sesion();

// Valor por defecto homogéneo para cada punto del checklist físico:
// 'Bien' | 'Mal' | 'N/A' — igual que la hoja de campo en papel.
function chk($data, $campo) {
    $v = $data[$campo] ?? 'Bien';
    return in_array($v, ['Bien', 'Mal', 'N/A'], true) ? $v : 'Bien';
}

try {
    verificar_pertenece_taller($conexion, 'extintores', 'taller_id', $data['extintor_id']);

    $conexion->beginTransaction();

    $taller_id = taller_id_sesion();
    $fecha_hoy = date('Y-m-d');

    // 1. Obtener la empresa del extintor para el aislamiento SaaS
    $stmtEmp = $conexion->prepare("SELECT empresa_id FROM extintores WHERE id = :id LIMIT 1");
    $stmtEmp->execute([':id' => $data['extintor_id']]);
    $empresa = $stmtEmp->fetch(PDO::FETCH_ASSOC);
    $empresa_id = $empresa ? $empresa['empresa_id'] : 0;

    // 2. Buscar si ya hay un "Reporte Padre" de esta empresa hoy
    $stmtBusqueda = $conexion->prepare("SELECT id FROM inspecciones WHERE empresa_id = :emp_id AND fecha_inspeccion = :fecha LIMIT 1");
    $stmtBusqueda->execute([':emp_id' => $empresa_id, ':fecha' => $fecha_hoy]);
    $inspeccionPadre = $stmtBusqueda->fetch(PDO::FETCH_ASSOC);

    if ($inspeccionPadre) {
        $inspeccion_id = $inspeccionPadre['id'];
    } else {
        // Crear nuevo reporte padre
        $stmtInsert = $conexion->prepare("INSERT INTO inspecciones (taller_id, empresa_id, tecnico_id, fecha_inspeccion, estatus) VALUES (:taller, :emp, :tec, :fecha, 'En Progreso')");
        $stmtInsert->execute([
            ':taller' => $taller_id,
            ':emp' => $empresa_id,
            ':tec' => $data['usuario_id'],
            ':fecha' => $fecha_hoy
        ]);
        $inspeccion_id = $conexion->lastInsertId();
    }

    // 3. Checklist completo — los mismos 13 puntos físicos que se revisan
    // en campo (Obstruido, Válvula, Manómetro, Presión, Márchamo, Difusor,
    // Manguera, Cilindro, Gancho, Cubierta, Señalamiento, Etiquetas, Garantía).
    $checklist = [
        'chk_obstruido'  => chk($data, 'chk_obstruido'),
        'chk_valvula'    => chk($data, 'chk_valvula'),
        'chk_manometro'  => chk($data, 'chk_manometro'),
        'chk_presion'    => chk($data, 'chk_presion'),
        'chk_marchamo'   => chk($data, 'chk_marchamo'),
        'chk_difusor'    => chk($data, 'chk_difusor'),
        'chk_manguera'   => chk($data, 'chk_manguera'),
        'chk_cilindro'   => chk($data, 'chk_cilindro'),
        'chk_gancho'     => chk($data, 'chk_gancho'),
        'chk_cubierta'   => chk($data, 'chk_cubierta'),
        'chk_senaletica' => chk($data, 'chk_senaletica'),
        'chk_etiquetas'  => chk($data, 'chk_etiquetas'),
    ];

    // 4. Auto-sugerencia de cotización: si el técnico no marcó a mano una
    // requisición, la inferimos de los puntos que salieron "Mal" — así el
    // admin recibe la cotización ya armada por partida, en vez de una sola
    // línea genérica de "Mantenimiento". El técnico puede seguir marcando
    // o desmarcando manualmente desde la app; esto solo rellena lo obvio.
    $fallo = fn($campo) => $checklist[$campo] === 'Mal';

    $cot_recarga_fg = isset($data['cot_recarga_fg'])
        ? (int)!!$data['cot_recarga_fg']
        : (int)($fallo('chk_presion') || $fallo('chk_manometro') || ($data['estatus_final'] ?? '') !== 'Aprobado');

    $cot_refaccion = isset($data['cot_refaccion'])
        ? (int)!!$data['cot_refaccion']
        : (int)($fallo('chk_valvula') || $fallo('chk_manguera') || $fallo('chk_difusor') || $fallo('chk_cilindro') || $fallo('chk_gancho'));

    $cot_senaletica = isset($data['cot_senaletica'])
        ? (int)!!$data['cot_senaletica']
        : (int)($fallo('chk_senaletica') || $fallo('chk_etiquetas') || $fallo('chk_marchamo'));

    $cot_funda = isset($data['cot_funda'])
        ? (int)!!$data['cot_funda']
        : (int)$fallo('chk_cubierta');

    $cot_soporte = isset($data['cot_soporte']) ? (int)!!$data['cot_soporte'] : 0;

    // 5. Fechas de Prueba Hidrostática (si el técnico las capturó; si no,
    // se conservan las que ya tenía el equipo).
    $fecha_ph   = !empty($data['fecha_ph']) ? $data['fecha_ph'] : null;
    $proxima_ph = !empty($data['proxima_ph']) ? $data['proxima_ph'] : null;

    // 6. Guardar el detalle del extintor (checklist completo)
    $stmtDetalle = $conexion->prepare("
        INSERT INTO inspeccion_detalles
        (inspeccion_id, extintor_id, estatus_final_extintor, ano_fabricacion, ultima_recarga,
         chk_garantia, chk_manometro, chk_manguera, chk_cilindro, chk_senaletica,
         chk_valvula, chk_presion, chk_difusor, chk_gancho, chk_cubierta, chk_etiquetas, chk_obstruido, chk_marchamo,
         salio_a_recarga, fecha_ph, proxima_ph,
         cot_recarga_fg, cot_senaletica, cot_soporte, cot_funda, cot_refaccion,
         altura_correcta, libre_acceso, observaciones, firma_tecnico)
        VALUES
        (:insp, :ext, :estatus, :fab, :rec,
         :gar, :man, :manq, :cil, :sen,
         :val, :pre, :dif, :ganc, :cub, :eti, :obst, :march,
         :salio, :fph, :pph,
         :cot1, :cot2, :cot3, :cot4, :cot5,
         :alt, :libre, :obs, :firma)
    ");

    $stmtDetalle->execute([
        ':insp' => $inspeccion_id,
        ':ext' => $data['extintor_id'],
        ':estatus' => $data['estatus_final'],
        ':fab' => $data['ano_fabricacion'],
        ':rec' => $data['ultima_recarga'],
        ':gar' => $data['chk_garantia'] ?? '',
        ':man' => $checklist['chk_manometro'],
        ':manq' => $checklist['chk_manguera'],
        ':cil' => $checklist['chk_cilindro'],
        ':sen' => $checklist['chk_senaletica'],
        ':val' => $checklist['chk_valvula'],
        ':pre' => $checklist['chk_presion'],
        ':dif' => $checklist['chk_difusor'],
        ':ganc' => $checklist['chk_gancho'],
        ':cub' => $checklist['chk_cubierta'],
        ':eti' => $checklist['chk_etiquetas'],
        ':obst' => $checklist['chk_obstruido'],
        ':march' => $checklist['chk_marchamo'],
        ':salio' => !empty($data['salio_a_recarga']) ? 1 : 0,
        ':fph' => $fecha_ph,
        ':pph' => $proxima_ph,
        ':cot1' => $cot_recarga_fg,
        ':cot2' => $cot_senaletica,
        ':cot3' => $cot_soporte,
        ':cot4' => $cot_funda,
        ':cot5' => $cot_refaccion,
        ':alt' => $data['altura_correcta'] ?? 1,
        ':libre' => $data['libre_acceso'] ?? 1,
        ':obs' => $data['observaciones'] ?? '',
        ':firma' => $data['firma'] ?? ''
    ]);

    // 7. Actualizar el estado persistente del extintor en el inventario.
    // La próxima recarga se recalcula automáticamente a partir de la
    // fecha de esta inspección (ciclo anual NOM-154). Si el técnico
    // capturó datos de Prueba Hidrostática, también se guardan aquí para
    // que las alertas y el portal del cliente los vean sin tener que
    // consultar el detalle de cada inspección.
    //
    // "Salió a recarga" ahora sí mueve al equipo por el Kanban de
    // verdad: se marca como "Retirado" (con el técnico, en camino al
    // taller) — antes esta casilla solo se guardaba como dato histórico
    // y nunca movía nada, por eso el Kanban mostraba información que no
    // reflejaba la realidad.
    $nuevaEtapaTaller = !empty($data['salio_a_recarga']) ? 'Retirado' : null;

    $stmtUpdateExt = $conexion->prepare("
        UPDATE extintores
        SET estatus = :est,
            ano_fabricacion = :fab,
            ultima_recarga = :rec,
            ultimo_mantenimiento = :ult_mant,
            proxima_recarga = DATE_ADD(:fecha_hoy2, INTERVAL 1 YEAR),
            fecha_ph = COALESCE(:fph2, fecha_ph),
            proxima_ph = COALESCE(:pph2, proxima_ph),
            etapa_taller = COALESCE(:etapa, etapa_taller)
        WHERE id = :id
    ");
    $stmtUpdateExt->execute([
        ':est' => ($data['estatus_final'] === 'Aprobado') ? 'Operativo' : 'Mantenimiento',
        ':fab' => $data['ano_fabricacion'],
        ':rec' => $data['ultima_recarga'],
        ':ult_mant' => $fecha_hoy,
        ':fecha_hoy2' => $fecha_hoy,
        ':fph2' => $fecha_ph,
        ':pph2' => $proxima_ph,
        ':etapa' => $nuevaEtapaTaller,
        ':id' => $data['extintor_id']
    ]);

    $conexion->commit();
    echo json_encode(["error" => false, "mensaje" => "Inspección registrada con éxito."]);

} catch (PDOException $e) {
    $conexion->rollBack();
    echo json_encode(["error" => true, "mensaje" => "Error interno SQL: " . $e->getMessage()]);
}
?>
