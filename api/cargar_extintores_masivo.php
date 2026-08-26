<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);
exigir_plan_incluye($conexion, 'acceso_carga_masiva', 'La carga masiva de extintores');

$data = json_decode(file_get_contents('php://input'), true);
$empresa_id = intval($data['empresa_id'] ?? 0);
$filas = $data['filas'] ?? [];

if ($empresa_id === 0 || empty($filas)) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Faltan datos: elige un cliente y llena al menos una fila."]);
    exit;
}
if (count($filas) > 500) {
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Máximo 500 equipos por carga. Divide el archivo en partes más chicas."]);
    exit;
}

try {
    verificar_pertenece_taller($conexion, 'empresas', 'taller_id', $empresa_id);
    $taller_id = taller_id_sesion();

    $stmtEmp = $conexion->prepare("SELECT nombre_comercial FROM empresas WHERE id = ?");
    $stmtEmp->execute([$empresa_id]);
    $empresa = $stmtEmp->fetch(PDO::FETCH_ASSOC);

    // Límite del plan: contamos lo que ya existe + lo que se va a agregar
    $limite = limite_plan($conexion, 'limite_extintores');
    if ($limite !== null) {
        $stmtCount = $conexion->prepare("SELECT COUNT(*) FROM extintores WHERE taller_id = ?");
        $stmtCount->execute([$taller_id]);
        $actuales = $stmtCount->fetchColumn();
        if ($actuales + count($filas) > $limite) {
            ob_end_clean();
            echo json_encode(["error" => true, "mensaje" => "Esta carga excede el límite de tu plan ($limite equipos). Tienes $actuales registrados y estás subiendo " . count($filas) . " más."]);
            exit;
        }
    }

    // Abreviatura para el folio QR, igual que en el alta individual
    $nombre_limpio = preg_replace('/[^A-Za-z]/', '', $empresa['nombre_comercial']);
    $abreviatura = strtoupper(substr($nombre_limpio, 0, 3));
    if (strlen($abreviatura) < 3) $abreviatura = "EXT";

    $stmtCount = $conexion->prepare("SELECT COUNT(*) FROM extintores WHERE empresa_id = ?");
    $stmtCount->execute([$empresa_id]);
    $siguiente_numero = $stmtCount->fetchColumn() + 1;

    $stmtCheckQr = $conexion->prepare("SELECT id FROM extintores WHERE codigo_qr = ?");
    $stmtInsert = $conexion->prepare("
        INSERT INTO extintores
            (taller_id, empresa_id, codigo_qr, tipo_agente, capacidad, ubicacion_especifica, zona,
             ano_fabricacion, ultima_recarga, proxima_recarga, fecha_ph, proxima_ph, estatus)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Operativo')
    ");

    // Valida que una fecha venga en formato YYYY-MM-DD real (no solo que
    // "parezca" fecha) — si viene mal, se ignora ese campo en vez de
    // tronar toda la fila.
    $validarFecha = function($valor) {
        $valor = trim((string)$valor);
        if ($valor === '') return null;
        $d = DateTime::createFromFormat('Y-m-d', $valor);
        return ($d && $d->format('Y-m-d') === $valor) ? $valor : null;
    };
    // "Última Recarga" se guarda como 'YYYY-MM' (mismo formato que usa
    // el resto del sistema, ej. el checklist del técnico).
    $validarMesAno = function($valor) {
        $valor = trim((string)$valor);
        if ($valor === '') return null;
        return preg_match('/^\d{4}-\d{2}$/', $valor) ? $valor : null;
    };

    $TIPOS_VALIDOS = ['PQS', 'Co2', 'AFFF'];
    $insertados = 0;
    $errores = [];

    $conexion->beginTransaction();

    foreach ($filas as $i => $fila) {
        $numeroFila = $i + 2; // +2 porque la fila 1 del CSV es el encabezado

        $tipo = trim($fila['tipo_agente'] ?? '');
        $capacidad = trim($fila['capacidad'] ?? '');
        $ubicacion = trim($fila['ubicacion_especifica'] ?? '') ?: 'General';
        $zona = trim($fila['zona'] ?? '') ?: null;
        $anio = trim($fila['ano_fabricacion'] ?? '');
        $anio = (ctype_digit($anio) && strlen($anio) === 4) ? $anio : null;
        $ultima_recarga = $validarMesAno($fila['ultima_recarga'] ?? '');
        $proxima_recarga = $validarFecha($fila['proxima_recarga'] ?? '');
        $fecha_ph = $validarFecha($fila['fecha_ph'] ?? '');
        $proxima_ph = $validarFecha($fila['proxima_ph'] ?? '');
        $codigo_qr_manual = trim($fila['codigo_qr'] ?? '');

        if ($tipo === '' || $capacidad === '') {
            $errores[] = "Fila $numeroFila: falta Tipo o Capacidad, se omitió.";
            continue;
        }
        if (!in_array($tipo, $TIPOS_VALIDOS, true)) {
            $errores[] = "Fila $numeroFila: \"$tipo\" no es un tipo válido (usa PQS, Co2 o AFFF), se omitió.";
            continue;
        }

        // Si el archivo trae su propio folio (equipos que ya tenían un
        // número de activo antes de usar el sistema), lo respetamos
        // mientras esté libre; si no, o ya existe, se autogenera uno.
        if ($codigo_qr_manual !== '') {
            $stmtCheckQr->execute([$codigo_qr_manual]);
            if ($stmtCheckQr->rowCount() > 0) {
                $errores[] = "Fila $numeroFila: el folio \"$codigo_qr_manual\" ya existe, se generó uno nuevo en su lugar.";
                $qr_generado = null;
            } else {
                $qr_generado = $codigo_qr_manual;
            }
        } else {
            $qr_generado = null;
        }

        if ($qr_generado === null) {
            // Folio QR secuencial, saltando cualquiera que ya exista
            $qr_generado = $abreviatura . "-EXT-" . str_pad($siguiente_numero, 3, '0', STR_PAD_LEFT);
            $stmtCheckQr->execute([$qr_generado]);
            while ($stmtCheckQr->rowCount() > 0) {
                $siguiente_numero++;
                $qr_generado = $abreviatura . "-EXT-" . str_pad($siguiente_numero, 3, '0', STR_PAD_LEFT);
                $stmtCheckQr->execute([$qr_generado]);
            }
            $siguiente_numero++;
        }

        // Si no dieron próxima recarga explícita, pero sí última recarga,
        // la calculamos igual que lo hace el resto del sistema (+1 año).
        if (!$proxima_recarga && $ultima_recarga) {
            $proxima_recarga = date('Y-m-d', strtotime($ultima_recarga . '-01 +1 year'));
        }

        $stmtInsert->execute([
            $taller_id, $empresa_id, $qr_generado, $tipo, $capacidad, $ubicacion, $zona,
            $anio, $ultima_recarga, $proxima_recarga, $fecha_ph, $proxima_ph
        ]);
        $insertados++;
    }

    $conexion->commit();

    ob_end_clean();
    echo json_encode([
        "error" => false,
        "mensaje" => "$insertados equipo(s) cargado(s) correctamente.",
        "insertados" => $insertados,
        "errores" => $errores
    ]);

} catch (PDOException $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    ob_end_clean();
    echo json_encode(["error" => true, "mensaje" => "Error BD: " . $e->getMessage()]);
}
?>
