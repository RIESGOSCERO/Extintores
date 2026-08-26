<?php
ob_start();
require('fpdf.php');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa', 'cliente']);

// Misma técnica de texto girado que ya usa el dictamen de extintores
// (fpdf.org), separada aquí para no tocar el archivo compartido.
class PDF_Generico extends FPDF {
    var $angulo = 0;
    function Rotar($angulo, $x = -1, $y = -1) {
        if ($x == -1) $x = $this->x;
        if ($y == -1) $y = $this->y;
        if ($this->angulo != 0) $this->_out('Q');
        $this->angulo = $angulo;
        if ($angulo != 0) {
            $angulo *= M_PI / 180;
            $c = cos($angulo); $s = sin($angulo);
            $cx = $x * $this->k; $cy = ($this->h - $y) * $this->k;
            $this->_out(sprintf('q %.5F %.5F %.5F %.5F %.5F %.5F cm 1 0 0 1 %.2F %.2F cm', $c, $s, -$s, $c, $cx, $cy, -$cx, -$cy));
        }
    }
    function TextoGirado($x, $y, $texto, $angulo = 90) {
        $this->Rotar($angulo, $x, $y);
        $this->Text($x, $y, $texto);
        $this->Rotar(0);
    }
    function _endpage() {
        if ($this->angulo != 0) { $this->angulo = 0; $this->_out('Q'); }
        parent::_endpage();
    }
}

$rol = $_SESSION['usuario_rol'] ?? '';
$empresa_id = intval($_GET['empresa_id'] ?? 0);
$modulo_id = intval($_GET['modulo_id'] ?? 0);

if ($rol === 'cliente') {
    $empresa_id = intval(empresa_id_sesion());
} elseif ($empresa_id) {
    verificar_pertenece_taller($conexion, 'empresas', 'taller_id', $empresa_id);
}

if (!$empresa_id || !$modulo_id) { ob_end_clean(); die("Error: faltan datos (cliente o módulo)."); }

function recortarTexto($pdf, $texto, $anchoDisponible) {
    $texto = (string)$texto;
    if ($texto === '') return '';
    if ($pdf->GetStringWidth($texto) <= $anchoDisponible) return $texto;
    while ($texto !== '' && $pdf->GetStringWidth($texto . '...') > $anchoDisponible) {
        $texto = substr($texto, 0, -1);
    }
    return $texto . '...';
}

// Esta función se declara aquí, FUERA de cualquier bloque condicional o
// try/catch a propósito — declarar una función con nombre dentro de un
// bloque en PHP es frágil (riesgo real de "Cannot redeclare" si el
// archivo llegara a ejecutarse más de una vez en el mismo proceso, como
// puede pasar bajo ciertas configuraciones de PHP-FPM con opcache).
function dibujarEncabezado($pdf, $empresa, $modulo, $grupoCampos, $anchoFolio, $anchoUbicacion, $anchoEstatus, $anchoFecha, $anchoDisponibleChecklist, $numPasada, $totalPasadas) {
    $pdf->AddPage();
    if (!empty($empresa['logo_url_taller']) && file_exists("../" . $empresa['logo_url_taller'])) {
        $pdf->Image("../" . $empresa['logo_url_taller'], 5, 6, 22);
    }
    if (!empty($empresa['logo_url_cliente']) && file_exists("../" . $empresa['logo_url_cliente'])) {
        $pdf->Image("../" . $empresa['logo_url_cliente'], 260, 6, 22);
    }
    $pdf->SetXY(0, 6);
    $pdf->SetFont('Arial', 'B', 14);
    $pdf->SetTextColor(30, 58, 138);
    $pdf->Cell(287, 6, utf8_decode(strtoupper($empresa['nombre_taller'] ?? '')), 0, 1, 'C');

    $pdf->SetX(0);
    $pdf->SetFont('Arial', 'B', 11);
    $pdf->SetTextColor(220, 38, 38);
    $titulo = strtoupper($modulo['nombre']) . ($totalPasadas > 1 ? " (" . $numPasada . "/" . $totalPasadas . ")" : "");
    $pdf->Cell(287, 5, utf8_decode($titulo), 0, 1, 'C');

    $pdf->SetX(0);
    $pdf->SetFont('Arial', 'B', 9);
    $pdf->SetTextColor(50, 50, 50);
    $pdf->Cell(287, 5, utf8_decode($empresa['nombre_comercial'] . ' · ' . date('d/m/Y')), 0, 1, 'C');
    $pdf->Ln(3);

    // Encabezado de la tabla — folio/ubicación horizontal, cada
    // punto de revisión girado 90 grados (siempre, para no
    // complicar el cálculo de si "cabe" o no).
    //
    // El ancho de cada columna de checklist se calcula DIVIDIENDO el
    // espacio disponible entre cuántas columnas trae ESTA pasada en
    // particular — así la tabla siempre llena el 100% del ancho de la
    // hoja, sin importar si el módulo tiene 6 puntos de revisión o 40
    // (antes era un ancho fijo, y los módulos con pocos puntos dejaban
    // un hueco en blanco a la derecha).
    $numColumnas = max(1, count($grupoCampos));
    $anchoPorColumna = $anchoDisponibleChecklist / $numColumnas;

    $yFlujo = $pdf->GetY();
    $alturaEncabezado = 32;
    $pdf->SetFont('Arial', 'B', 7);
    $pdf->SetFillColor(30, 58, 138);
    $pdf->SetTextColor(255, 255, 255);

    $pdf->SetXY(5, $yFlujo);
    $pdf->Cell($anchoFolio, $alturaEncabezado, utf8_decode('Folio'), 1, 0, 'C', true);
    $pdf->Cell($anchoUbicacion, $alturaEncabezado, utf8_decode('Ubicación'), 1, 0, 'C', true);
    $pdf->Cell($anchoEstatus, $alturaEncabezado, utf8_decode('Estatus'), 1, 0, 'C', true);
    $pdf->Cell($anchoFecha, $alturaEncabezado, utf8_decode('Fecha'), 1, 0, 'C', true);

    $xCol = 5 + $anchoFolio + $anchoUbicacion + $anchoEstatus + $anchoFecha;
    foreach ($grupoCampos as $campo) {
        $pdf->Rect($xCol, $yFlujo, $anchoPorColumna, $alturaEncabezado, 'F');
        $pdf->TextoGirado($xCol + $anchoPorColumna - 1.5, $yFlujo + $alturaEncabezado - 1, utf8_decode($campo['etiqueta']), 90);
        $pdf->Rect($xCol, $yFlujo, $anchoPorColumna, $alturaEncabezado);
        $xCol += $anchoPorColumna;
    }
    $pdf->SetXY(5, $yFlujo + $alturaEncabezado);
    return ['y' => $yFlujo + $alturaEncabezado, 'ancho_columna' => $anchoPorColumna];
}

try {
    $stmtEmp = $conexion->prepare("
        SELECT e.nombre_comercial, e.logo_url as logo_url_cliente, t.logo_url as logo_url_taller, t.nombre as nombre_taller
        FROM empresas e JOIN talleres t ON e.taller_id = t.id WHERE e.id = ?
    ");
    $stmtEmp->execute([$empresa_id]);
    $empresa = $stmtEmp->fetch(PDO::FETCH_ASSOC);
    if (!$empresa) { ob_end_clean(); die("Error: Cliente no encontrado."); }

    $stmtModulo = $conexion->prepare("SELECT nombre, campos_checklist FROM modulos_sistema WHERE id = ?");
    $stmtModulo->execute([$modulo_id]);
    $modulo = $stmtModulo->fetch(PDO::FETCH_ASSOC);
    if (!$modulo) { ob_end_clean(); die("Error: Módulo no encontrado."); }
    $campos = json_decode($modulo['campos_checklist'], true) ?: [];

    $stmtDatos = $conexion->prepare("
        SELECT eg.codigo_qr, eg.ubicacion, eg.zona, eg.estatus,
               d.resultados, d.observaciones, d.estatus_final, i.fecha_inspeccion
        FROM equipos_generales eg
        LEFT JOIN inspeccion_generales_detalles d ON d.id = (
            SELECT MAX(d2.id) FROM inspeccion_generales_detalles d2 WHERE d2.equipo_id = eg.id
        )
        LEFT JOIN inspecciones_generales i ON i.id = d.inspeccion_id
        WHERE eg.empresa_id = ? AND eg.modulo_id = ?
        ORDER BY eg.ubicacion ASC, eg.codigo_qr ASC
    ");
    $stmtDatos->execute([$empresa_id, $modulo_id]);
    $filas = $stmtDatos->fetchAll(PDO::FETCH_ASSOC);
    foreach ($filas as &$f) { $f['resultados'] = $f['resultados'] ? json_decode($f['resultados'], true) : []; }
    unset($f);

    $pdf = new PDF_Generico('L', 'mm', 'A4');
    $pdf->SetMargins(5, 8, 5);
    $pdf->SetAutoPageBreak(false);
    $pdf->AliasNbPages();

    // Ancho fijo de las columnas de folio/ubicación (se repiten en cada
    // "pasada" de columnas si el checklist tiene demasiados puntos para
    // caber todos en una sola tabla horizontal).
    $anchoFolio = 22; $anchoUbicacion = 30; $anchoEstatus = 18; $anchoFecha = 16;
    $anchoBase = $anchoFolio + $anchoUbicacion + $anchoEstatus + $anchoFecha;
    $anchoDisponibleChecklist = 287 - $anchoBase;
    // Este "8" solo se usa para decidir cuántas columnas caben CÓMODAS
    // en una sola pasada (para que el texto girado del encabezado no
    // quede demasiado apretado) — el ancho REAL de cada columna se
    // recalcula dentro de dibujarEncabezado() dividiendo entre cuántas
    // trae esa pasada, así la tabla siempre llena el 100% del ancho de
    // la hoja sin importar si el módulo tiene pocos o muchos puntos.
    $anchoMinimoPorColumna = 8;
    $columnasPorPasada = max(1, floor($anchoDisponibleChecklist / $anchoMinimoPorColumna));
    $grupos = array_chunk($campos, $columnasPorPasada);
    if (empty($grupos)) $grupos = [[]]; // módulos sin checklist configurado igual muestran folio/ubicación

    $totalPasadas = count($grupos);
    foreach ($grupos as $numGrupo => $grupoCampos) {
        $resultadoEncabezado = dibujarEncabezado($pdf, $empresa, $modulo, $grupoCampos, $anchoFolio, $anchoUbicacion, $anchoEstatus, $anchoFecha, $anchoDisponibleChecklist, $numGrupo + 1, $totalPasadas);
        $yActual = $resultadoEncabezado['y'];
        $anchoPorColumna = $resultadoEncabezado['ancho_columna'];

        $pdf->SetFont('Arial', '', 7);
        $pdf->SetTextColor(20, 20, 20);
        $alturaFila = 6;

        foreach ($filas as $fila) {
            if ($yActual + $alturaFila > 200) {
                $resultadoEncabezado = dibujarEncabezado($pdf, $empresa, $modulo, $grupoCampos, $anchoFolio, $anchoUbicacion, $anchoEstatus, $anchoFecha, $anchoDisponibleChecklist, $numGrupo + 1, $totalPasadas);
                $yActual = $resultadoEncabezado['y'];
                $anchoPorColumna = $resultadoEncabezado['ancho_columna'];
            }

            $pdf->SetXY(5, $yActual);
            $pdf->SetFont('Arial', 'B', 7);
            $pdf->Cell($anchoFolio, $alturaFila, utf8_decode($fila['codigo_qr']), 1, 0, 'C');
            $pdf->SetFont('Arial', '', 7);
            $pdf->Cell($anchoUbicacion, $alturaFila, recortarTexto($pdf, $fila['ubicacion'] ?: 'General', $anchoUbicacion - 2), 1, 0, 'L');

            $estatusTexto = $fila['estatus_final'] ?: 'Sin revisar';
            if ($estatusTexto === 'Aprobado') $pdf->SetTextColor(5, 150, 105);
            elseif ($estatusTexto === 'Rechazado') $pdf->SetTextColor(220, 38, 38);
            elseif ($estatusTexto === 'Condicionado') $pdf->SetTextColor(217, 119, 6);
            else $pdf->SetTextColor(150, 150, 150);
            $pdf->Cell($anchoEstatus, $alturaFila, utf8_decode($estatusTexto), 1, 0, 'C');
            $pdf->SetTextColor(20, 20, 20);
            $pdf->Cell($anchoFecha, $alturaFila, $fila['fecha_inspeccion'] ?: '—', 1, 0, 'C');

            foreach ($grupoCampos as $campo) {
                $valor = $fila['resultados'][$campo['id']] ?? null;
                if ($campo['tipo'] === 'texto') {
                    $pdf->Cell($anchoPorColumna, $alturaFila, recortarTexto($pdf, $valor, $anchoPorColumna - 1), 1, 0, 'C');
                } else {
                    if ($valor === 'Bien') { $pdf->SetTextColor(5, 150, 105); $simbolo = 'OK'; }
                    elseif ($valor === 'Mal') { $pdf->SetTextColor(220, 38, 38); $simbolo = 'X'; }
                    elseif ($valor === 'N/A') { $pdf->SetTextColor(150, 150, 150); $simbolo = '—'; }
                    else { $pdf->SetTextColor(200, 200, 200); $simbolo = '·'; }
                    $pdf->Cell($anchoPorColumna, $alturaFila, $simbolo, 1, 0, 'C');
                    $pdf->SetTextColor(20, 20, 20);
                }
            }
            $yActual += $alturaFila;
        }
    }

    if (empty($filas)) {
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(287, 10, utf8_decode('Este cliente aún no tiene equipos registrados en este módulo.'), 1, 1, 'C');
    } else {
        // Leyenda de símbolos, para que "OK / X / — / ·" no se preste a
        // confusión sobre qué significa cada uno.
        $pdf->SetY($yActual + 4);
        $pdf->SetX(5);
        $pdf->SetFont('Arial', 'I', 7);
        $pdf->SetTextColor(90, 90, 90);
        $pdf->Cell(287, 4, utf8_decode('OK = Bien   X = Mal, requiere atención   — = No aplica   · = Sin revisar todavía'), 0, 1, 'L');
    }

    ob_end_clean();
    $pdf->Output('I', 'Reporte_' . $modulo['nombre'] . '_' . $empresa_id . '.pdf');

} catch (Exception $e) {
    ob_end_clean();
    die("Error al generar el PDF: " . $e->getMessage());
}
?>
