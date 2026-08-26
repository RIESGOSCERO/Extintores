<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);
exigir_plan_incluye($conexion, 'acceso_carga_masiva', 'La carga masiva de equipos');

$data = json_decode(file_get_contents('php://input'), true);
$empresa_id = intval($data['empresa_id'] ?? 0);
$modulo_id = intval($data['modulo_id'] ?? 0);
$filas = $data['filas'] ?? [];

if (!$empresa_id || !$modulo_id || empty($filas)) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Faltan datos: elige un cliente, un módulo, y llena al menos una fila."]);
    exit;
}
if (count($filas) > 500) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Máximo 500 equipos por carga."]);
    exit;
}

try {
    verificar_pertenece_taller($conexion, 'empresas', 'taller_id', $empresa_id);
    $taller_id = taller_id_sesion();

    // El taller y este cliente en particular tienen que tener el
    // módulo activo -- mismo blindaje que el alta individual.
    $stmtCheck = $conexion->prepare("SELECT activo FROM talleres_modulos WHERE taller_id = ? AND modulo_id = ?");
    $stmtCheck->execute([$taller_id, $modulo_id]);
    if ($stmtCheck->fetchColumn() != 1) {
        ob_end_clean();
        echo json_encode(["error" => true, "mensaje" => "Tu taller no tiene este módulo activo."]);
        exit;
    }
    $stmtCheckCliente = $conexion->prepare("SELECT activo FROM empresas_modulos WHERE empresa_id = ? AND modulo_id = ?");
    $stmtCheckCliente->execute([$empresa_id, $modulo_id]);
    if ($stmtCheckCliente->fetchColumn() != 1) {
        ob_end_clean();
        echo json_encode(["error" => true, "mensaje" => "Este cliente no tiene contratado este servicio."]);
        exit;
    }

    $stmtModulo = $conexion->prepare("SELECT clave, campos_equipo FROM modulos_sistema WHERE id = ?");
    $stmtModulo->execute([$modulo_id]);
    $modulo = $stmtModulo->fetch(PDO::FETCH_ASSOC);
    if (!$modulo) { ob_end_clean(); echo json_encode(["error" => true, "mensaje" => "Módulo no válido."]); exit; }
    $camposDefinidos = json_decode($modulo['campos_equipo'], true) ?: [];
    $idsCamposValidos = array_column($camposDefinidos, 'id');

    $prefijo = strtoupper(substr(preg_replace('/[^a-z]/i', '', $modulo['clave']), 0, 4)) ?: 'EQP';
    $stmtCount = $conexion->prepare("SELECT COUNT(*) FROM equipos_generales WHERE empresa_id = ? AND modulo_id = ?");
    $stmtCount->execute([$empresa_id, $modulo_id]);
    $siguiente = $stmtCount->fetchColumn() + 1;

    $stmtCheckQr = $conexion->prepare("SELECT id FROM equipos_generales WHERE codigo_qr = ?");
    $stmtInsert = $conexion->prepare("
        INSERT INTO equipos_generales (taller_id, empresa_id, modulo_id, codigo_qr, ubicacion, zona, datos, estatus)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'Operativo')
    ");

    $insertados = 0;
    $errores = [];

    $conexion->beginTransaction();

    foreach ($filas as $i => $fila) {
        $numeroFila = $i + 2; // la fila 1 del CSV es el encabezado

        $ubicacion = trim($fila['ubicacion'] ?? '') ?: 'General';
        $zona = trim($fila['zona'] ?? '') ?: null;
        $codigo_qr_manual = trim($fila['codigo_qr'] ?? '');

        // Solo guardamos los campos que de verdad están definidos para
        // este módulo -- cualquier columna extra en el CSV se ignora,
        // sin tronar la carga por eso.
        $datos = [];
        foreach ($idsCamposValidos as $campoId) {
            if (isset($fila[$campoId])) $datos[$campoId] = trim($fila[$campoId]);
        }

        if ($codigo_qr_manual !== '') {
            $stmtCheckQr->execute([$codigo_qr_manual]);
            $qr_generado = ($stmtCheckQr->rowCount() > 0) ? null : $codigo_qr_manual;
            if ($qr_generado === null) $errores[] = "Fila $numeroFila: el folio \"$codigo_qr_manual\" ya existe, se generó uno nuevo en su lugar.";
        } else {
            $qr_generado = null;
        }

        if ($qr_generado === null) {
            $qr_generado = $prefijo . '-' . str_pad($siguiente, 3, '0', STR_PAD_LEFT);
            $stmtCheckQr->execute([$qr_generado]);
            while ($stmtCheckQr->rowCount() > 0) {
                $siguiente++;
                $qr_generado = $prefijo . '-' . str_pad($siguiente, 3, '0', STR_PAD_LEFT);
                $stmtCheckQr->execute([$qr_generado]);
            }
            $siguiente++;
        }

        $stmtInsert->execute([$taller_id, $empresa_id, $modulo_id, $qr_generado, $ubicacion, $zona, json_encode($datos, JSON_UNESCAPED_UNICODE)]);
        $insertados++;
    }

    $conexion->commit();
    ob_end_clean();
    echo json_encode(["error" => false, "mensaje" => "$insertados equipo(s) cargado(s) correctamente.", "insertados" => $insertados, "errores" => $errores]);

} catch (PDOException $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Error BD: " . $e->getMessage()]);
}
?>
