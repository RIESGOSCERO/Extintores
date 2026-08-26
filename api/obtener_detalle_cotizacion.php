<?php
ob_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$empresa_id = isset($_GET['empresa_id']) ? intval($_GET['empresa_id']) : 0;
$taller_id = taller_id_sesion();

if ($empresa_id === 0) {
    ob_end_clean(); echo json_encode(["error" => true, "mensaje" => "Empresa no válida."]); exit;
}
verificar_pertenece_taller($conexion, 'empresas', 'taller_id', $empresa_id);

// Conceptos posibles según lo que se marcó en el checklist de campo.
// Cada bandera cot_* que dejó el técnico se convierte en su propia línea
// de cotización, en vez de una sola línea genérica de "Mantenimiento" —
// así el admin ve exactamente qué se necesita cotizar por cada equipo.
$CONCEPTOS = [
    'cot_recarga_fg'  => 'Recarga / Mantenimiento Anual',
    'cot_refaccion'   => 'Cambio de Refacciones (Válvula, manguera, difusor, gancho)',
    'cot_senaletica'  => 'Señalética / Etiquetas / Márchamo',
    'cot_funda'       => 'Funda / Cubierta / Gabinete',
    'cot_soporte'     => 'Soporte / Base de instalación',
];

try {
    // 1. Última inspección (la más reciente) de cada equipo rechazado o
    // condicionado de esta empresa, con sus banderas de cotización.
    $stmt = $conexion->prepare("
        SELECT d.*, x.codigo_qr, x.tipo_agente, x.capacidad
        FROM inspeccion_detalles d
        JOIN inspecciones i ON d.inspeccion_id = i.id
        JOIN extintores x ON d.extintor_id = x.id
        WHERE i.empresa_id = ? AND d.estatus_final_extintor != 'Aprobado'
          AND d.id = (
              SELECT MAX(d2.id) FROM inspeccion_detalles d2
              WHERE d2.extintor_id = d.extintor_id
          )
        ORDER BY x.codigo_qr ASC
    ");
    $stmt->execute([$empresa_id]);
    $inspecciones = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $lineas = [];

    foreach ($inspecciones as $insp) {
        $huboConcepto = false;

        foreach ($CONCEPTOS as $campo => $nombreBase) {
            if (!empty($insp[$campo])) {
                $huboConcepto = true;
                $concepto = $nombreBase . " — " . $insp['tipo_agente'] . " " . $insp['capacidad'];

                $stmtPrecio = $conexion->prepare("SELECT precio FROM catalogo_precios WHERE taller_id = ? AND concepto = ?");
                $stmtPrecio->execute([$taller_id, $concepto]);
                $precio = $stmtPrecio->fetchColumn();

                $lineas[] = [
                    'extintor_id' => $insp['extintor_id'],
                    'codigo_qr' => $insp['codigo_qr'],
                    'tipo_agente' => $insp['tipo_agente'],
                    'capacidad' => $insp['capacidad'],
                    'estatus_final_extintor' => $insp['estatus_final_extintor'],
                    'concepto' => $concepto,
                    'precio_sugerido' => $precio ? floatval($precio) : ''
                ];
            }
        }

        // Si el equipo quedó Rechazado/Condicionado pero el técnico no
        // marcó ninguna bandera específica, dejamos la línea genérica de
        // respaldo para no perder el equipo de la cotización.
        if (!$huboConcepto) {
            $concepto = "Mantenimiento " . $insp['tipo_agente'] . " " . $insp['capacidad'];
            $stmtPrecio = $conexion->prepare("SELECT precio FROM catalogo_precios WHERE taller_id = ? AND concepto = ?");
            $stmtPrecio->execute([$taller_id, $concepto]);
            $precio = $stmtPrecio->fetchColumn();

            $lineas[] = [
                'extintor_id' => $insp['extintor_id'],
                'codigo_qr' => $insp['codigo_qr'],
                'tipo_agente' => $insp['tipo_agente'],
                'capacidad' => $insp['capacidad'],
                'estatus_final_extintor' => $insp['estatus_final_extintor'],
                'concepto' => $concepto,
                'precio_sugerido' => $precio ? floatval($precio) : ''
            ];
        }
    }

    ob_end_clean();
    echo json_encode(["error" => false, "datos" => $lineas]);
} catch(PDOException $e) {
    ob_end_clean(); echo json_encode(["error" => true, "mensaje" => "Error de BD: " . $e->getMessage()]);
}
?>
