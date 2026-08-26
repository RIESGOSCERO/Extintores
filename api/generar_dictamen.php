<?php
ob_start();
require('fpdf.php');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa', 'cliente']);

// Sub-clase local que le agrega a FPDF la capacidad de escribir texto
// girado (FPDF no lo trae de fábrica). Ponerla aquí, en vez de en
// fpdf.php, evita tocar el archivo compartido que también usa la
// cotización en PDF. Es la técnica estándar publicada en fpdf.org.
class PDF_Extintores extends FPDF {
    var $angulo = 0;

    function Rotar($angulo, $x = -1, $y = -1) {
        if ($x == -1) $x = $this->x;
        if ($y == -1) $y = $this->y;
        if ($this->angulo != 0) $this->_out('Q');
        $this->angulo = $angulo;
        if ($angulo != 0) {
            $angulo *= M_PI / 180;
            $c = cos($angulo);
            $s = sin($angulo);
            $cx = $x * $this->k;
            $cy = ($this->h - $y) * $this->k;
            $this->_out(sprintf('q %.5F %.5F %.5F %.5F %.5F %.5F cm 1 0 0 1 %.2F %.2F cm', $c, $s, -$s, $c, $cx, $cy, -$cx, -$cy));
        }
    }

    // Escribe $texto empezando en ($x, $y) y girado $angulo grados.
    // Con 90°, el texto se lee de abajo hacia arriba (igual que
    // "Girar texto hacia arriba" en Excel).
    function TextoGirado($x, $y, $texto, $angulo = 90) {
        $this->Rotar($angulo, $x, $y);
        $this->Text($x, $y, $texto);
        $this->Rotar(0);
    }

    function _endpage() {
        // Por si queda una rotación sin cerrar al terminar la página
        if ($this->angulo != 0) { $this->angulo = 0; $this->_out('Q'); }
        parent::_endpage();
    }
}

$rol = $_SESSION['usuario_rol'] ?? '';

if ($rol === 'cliente') {
    // Un cliente final SOLO puede ver el dictamen de su propia empresa,
    // sin importar qué empresa_id mande el navegador.
    $empresa_id = intval(empresa_id_sesion());
} else {
    $empresa_id = isset($_GET['empresa_id']) ? intval($_GET['empresa_id']) : 0;
    if ($empresa_id === 0) { ob_end_clean(); die("Error: Cliente no especificado."); }
    verificar_pertenece_taller($conexion, 'empresas', 'taller_id', $empresa_id);
}

if ($empresa_id === 0) { ob_end_clean(); die("Error: Cliente no especificado."); }

// Convierte 'YYYY-MM' o 'YYYY-MM-DD' a 'mmm-aa' (ej. 'mar-25'), igual
// que en tu hoja de campo. Devuelve '' si no hay dato.
function formatoCorto($fecha) {
    if (empty($fecha)) return '';
    $meses = ['01'=>'ene','02'=>'feb','03'=>'mar','04'=>'abr','05'=>'may','06'=>'jun',
              '07'=>'jul','08'=>'ago','09'=>'sep','10'=>'oct','11'=>'nov','12'=>'dic'];
    $partes = explode('-', $fecha);
    if (count($partes) < 2) return $fecha;
    $anio = substr($partes[0], -2);
    $mes = $meses[$partes[1]] ?? $partes[1];
    return $mes . '-' . $anio;
}

// Traduce el checklist ('Bien'/'Mal'/'N/A') al símbolo de la leyenda.
function simbolo($valor) {
    if ($valor === 'Mal') return 'X';
    if ($valor === 'N/A') return 'N/A';
    if ($valor === 'Bien') return 'OK';
    return '-';
}

// Parte un texto en líneas que sí caben dentro de $anchoDisponible,
// midiendo el ancho REAL del texto con la fuente activa (no adivinando
// por número de caracteres) — así nunca se derrama sobre la columna
// vecina, sea cual sea la palabra o el idioma. Si una sola palabra ya es
// más ancha que la columna (ej. "Verificado", "Manómetro"), la parte
// letra por letra en vez de dejarla salirse completa.
function envolverTexto($pdf, $texto, $anchoDisponible) {
    $palabras = explode(' ', (string)$texto);
    $lineas = [];
    $actual = '';
    foreach ($palabras as $palabra) {
        if ($pdf->GetStringWidth($palabra) > $anchoDisponible) {
            if ($actual !== '') { $lineas[] = $actual; $actual = ''; }
            $trozo = '';
            foreach (str_split($palabra) as $letra) {
                $pruebaTrozo = $trozo . $letra;
                if ($pdf->GetStringWidth($pruebaTrozo) <= $anchoDisponible || $trozo === '') {
                    $trozo = $pruebaTrozo;
                } else {
                    $lineas[] = $trozo;
                    $trozo = $letra;
                }
            }
            $actual = $trozo;
            continue;
        }

        $prueba = ($actual === '') ? $palabra : ($actual . ' ' . $palabra);
        if ($pdf->GetStringWidth($prueba) <= $anchoDisponible || $actual === '') {
            $actual = $prueba;
        } else {
            $lineas[] = $actual;
            $actual = $palabra;
        }
    }
    if ($actual !== '') $lineas[] = $actual;
    return $lineas ?: [''];
}

// Recorta un texto de una sola línea para que quepa en $anchoDisponible,
// agregando "…" si tuvo que cortarlo. Igual que arriba, mide el ancho
// real en vez de contar caracteres a ciegas.
function recortarTexto($pdf, $texto, $anchoDisponible) {
    $texto = (string)$texto;
    if ($pdf->GetStringWidth($texto) <= $anchoDisponible) return $texto;
    while ($texto !== '' && $pdf->GetStringWidth($texto . '...') > $anchoDisponible) {
        $texto = substr($texto, 0, -1);
    }
    return $texto . '...';
}

try {
    $stmtEmp = $conexion->prepare("
        SELECT e.nombre_comercial, e.razon_social, e.direccion, e.logo_url as logo_url_cliente,
               t.logo_url as logo_url_taller, t.nombre as nombre_taller
        FROM empresas e 
        JOIN talleres t ON e.taller_id = t.id 
        WHERE e.id = ?
    ");
    $stmtEmp->execute([$empresa_id]);
    $empresa = $stmtEmp->fetch(PDO::FETCH_ASSOC);

    if (!$empresa) { ob_end_clean(); die("Error: Cliente no encontrado."); }

    // Un renglón por extintor, con el checklist de SU ÚLTIMA inspección
    // (si nunca se ha inspeccionado, las columnas de checklist salen en
    // blanco pero el equipo igual aparece en el listado).
    $stmtDatos = $conexion->prepare("
        SELECT x.zona, x.ubicacion_especifica, x.tipo_agente, x.capacidad, x.codigo_qr,
               x.ano_fabricacion, x.ultima_recarga, x.fecha_ph, x.proxima_ph,
               d.salio_a_recarga, d.chk_obstruido, d.chk_valvula, d.chk_manometro, d.chk_presion,
               d.chk_marchamo, d.chk_difusor, d.chk_manguera, d.chk_cilindro, d.chk_gancho,
               d.chk_cubierta, d.chk_senaletica, d.chk_etiquetas, d.chk_garantia, d.observaciones,
               (d.id IS NOT NULL) as fue_verificado
        FROM extintores x
        LEFT JOIN inspeccion_detalles d ON d.id = (
            SELECT MAX(d2.id) FROM inspeccion_detalles d2
            JOIN inspecciones i2 ON d2.inspeccion_id = i2.id
            WHERE d2.extintor_id = x.id AND i2.empresa_id = x.empresa_id
        )
        WHERE x.empresa_id = ?
        ORDER BY x.zona ASC, x.ubicacion_especifica ASC, x.codigo_qr ASC
    ");
    $stmtDatos->execute([$empresa_id]);
    $filas = $stmtDatos->fetchAll(PDO::FETCH_ASSOC);

    // Definición de columnas: [ etiqueta, ancho_mm, clave_en_fila ]
    // Los anchos son los que realmente necesita el DATO (folio, símbolo
    // OK/X/N-A, fecha corta, etc.) — el encabezado ya no necesita espacio
    // extra porque, si no cabe horizontal, se escribe girado hacia arriba.
    $columnas = [
        ['#', 6, null],
        ['Zona', 8, 'zona'],
        ['Ubicación', 20, 'ubicacion_especifica'],
        ['Tipo', 9, 'tipo_agente'],
        ['Salió a Recarga', 8, 'salio_a_recarga'],
        ['Verificado', 8, 'fue_verificado'],
        ['Capacidad', 9, 'capacidad'],
        ['Últ. Recarga', 9, 'ultima_recarga'],
        ['Obstruido', 8, 'chk_obstruido'],
        ['Válvula', 8, 'chk_valvula'],
        ['Manómetro', 8, 'chk_manometro'],
        ['Presión', 8, 'chk_presion'],
        ['Márchamo', 8, 'chk_marchamo'],
        ['Difusor', 8, 'chk_difusor'],
        ['Manguera', 8, 'chk_manguera'],
        ['Cilindro', 8, 'chk_cilindro'],
        ['Señalamiento', 8, 'chk_senaletica'],
        ['Gancho', 8, 'chk_gancho'],
        ['Cubierta', 8, 'chk_cubierta'],
        ['Etiquetas', 8, 'chk_etiquetas'],
        ['PH', 8, 'fecha_ph'],
        ['Próx. PH', 9, 'proxima_ph'],
        ['Año Fab.', 8, 'ano_fabricacion'],
        ['Garantía', 8, 'chk_garantia'],
        ['Observaciones', 81, 'observaciones'],
    ];

    $pdf = new PDF_Extintores('L', 'mm', 'A4');
    $pdf->SetMargins(5, 8, 5);
    $pdf->SetAutoPageBreak(false);
    $pdf->AliasNbPages();

    function dibujarEncabezado($pdf, $empresa, $columnas) {
        $pdf->AddPage();

        // Logo del taller a la izquierda (el prestador del servicio)
        if (!empty($empresa['logo_url_taller']) && file_exists("../" . $empresa['logo_url_taller'])) {
            $pdf->Image("../" . $empresa['logo_url_taller'], 5, 6, 22);
        }

        // Logo del cliente a la derecha (si no subió uno, se deja en
        // blanco — no se inventa nada ni se repite el del taller).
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
        $pdf->Cell(287, 5, utf8_decode('REPORTE DE EXTINTORES'), 0, 1, 'C');

        $pdf->SetX(0);
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetTextColor(50, 50, 50);
        $pdf->Cell(287, 5, utf8_decode($empresa['nombre_comercial'] ?? ''), 0, 1, 'C');

        // Guardamos aquí la posición real del cursor (justo debajo del
        // nombre de la empresa). La caja de la FECHA de abajo mueve el
        // cursor a propósito para dibujarse arriba a la derecha — sin
        // este guardado/restaurado, el cursor se quedaba en Y=6 (donde
        // vive la fecha) y TODO lo de abajo (leyenda, encabezado) se
        // dibujaba pegado al título, encimado. Este era el bug real.
        $yFlujo = $pdf->GetY();

        // Fecha, en su propia caja — movida un poco a la izquierda del
        // borde derecho para dejarle espacio limpio al logo del cliente
        // que ahora vive justo en la esquina superior derecha.
        $pdf->SetXY(190, 6);
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->SetTextColor(80, 80, 80);
        $pdf->Cell(65, 5, 'FECHA: ' . date('d/m/Y'), 0, 0, 'R');

        // Restauramos el cursor a donde de verdad iba el flujo del documento
        $pdf->SetXY(5, $yFlujo);

        // Leyenda — un pequeño respiro (Ln) después del nombre de la empresa
        $pdf->Ln(2);
        $pdf->SetX(5);
        $pdf->SetFont('Arial', 'B', 7);
        $pdf->SetTextColor(80, 80, 80);
        $pdf->Cell(287, 4, utf8_decode('(OK) Satisfactorio     (X) No Satisfactorio     (N/A) No Aplica'), 0, 1, 'C');

        $pdf->Ln(1);

        // ================================================================
        // Encabezado de la tabla: si el nombre de la columna cabe
        // horizontal (ej. "Zona", "PH", "Tipo"), se escribe normal. Si NO
        // cabe (ej. "Verificado", "Manómetro", "Salió a Recarga"), se
        // escribe girado 90° hacia arriba — igual que tu hoja original —
        // en vez de partirlo en varias líneas, que era lo que obligaba a
        // ensanchar las columnas más de lo necesario.
        // ================================================================
        $pdf->SetFont('Arial', 'B', 6.3);
        $margenTexto = 1.2;
        $decision = [];
        $altoNecesarioGirado = 0;

        foreach ($columnas as $col) {
            $etiqueta = utf8_decode($col[0]);
            $anchoDisponible = $col[1] - $margenTexto;
            $anchoTexto = $pdf->GetStringWidth($etiqueta);

            if ($anchoTexto <= $anchoDisponible) {
                $decision[] = ['modo' => 'h', 'texto' => $etiqueta];
            } else {
                $decision[] = ['modo' => 'v', 'texto' => $etiqueta, 'largo' => $anchoTexto];
                $altoNecesarioGirado = max($altoNecesarioGirado, $anchoTexto);
            }
        }

        // Alto del encabezado: el mínimo que se necesite. Si nada se giró,
        // basta una fila sencilla; si algo se giró, el alto es el largo
        // del texto girado más largo (más un margen para que no se pegue
        // al borde).
        $altoEncabezado = ($altoNecesarioGirado > 0) ? ($altoNecesarioGirado + 3) : 6;
        $xInicio = 5;
        $yInicio = $pdf->GetY();

        $pdf->SetFillColor(30, 58, 138);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetDrawColor(255, 255, 255);

        $x = $xInicio;
        foreach ($columnas as $i => $col) {
            $ancho = $col[1];
            // Caja de fondo azul + borde para toda la celda del encabezado
            $pdf->Rect($x, $yInicio, $ancho, $altoEncabezado, 'DF');

            $d = $decision[$i];
            if ($d['modo'] === 'h') {
                $pdf->SetXY($x, $yInicio + ($altoEncabezado - 3) / 2);
                $pdf->Cell($ancho, 3, $d['texto'], 0, 0, 'C');
            } else {
                // Texto girado: el punto de partida es la esquina inferior
                // del texto (empieza abajo y "sube"), centrado en el ancho
                // de la columna y en el alto disponible del encabezado.
                $xTexto = $x + $ancho / 2 + 1.1;
                $yTexto = $yInicio + $altoEncabezado - ($altoEncabezado - $d['largo']) / 2;
                $pdf->TextoGirado($xTexto, $yTexto, $d['texto'], 90);
            }
            $x += $ancho;
        }

        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetXY($xInicio, $yInicio + $altoEncabezado);
    }

    dibujarEncabezado($pdf, $empresa, $columnas);

    $pdf->SetFont('Arial', '', 6.5);
    $alturaFila = 6;
    $numero = 1;

    foreach ($filas as $fila) {
        // Salto de página manual si ya no cabe otro renglón
        if ($pdf->GetY() + $alturaFila > 195) {
            dibujarEncabezado($pdf, $empresa, $columnas);
            $pdf->SetFont('Arial', '', 6.5);
        }

        $pdf->SetX(5);
        foreach ($columnas as $col) {
            [$etiqueta, $ancho, $clave] = $col;
            $pdf->SetTextColor(50, 50, 50);
            $pdf->SetFillColor(255, 255, 255);
            $pdf->SetFont('Arial', '', 6.5);

            if ($clave === null) {
                $pdf->Cell($ancho, $alturaFila, $numero, 1, 0, 'C');
                continue;
            }

            $valor = $fila[$clave] ?? null;

            if (in_array($clave, ['ultima_recarga', 'fecha_ph', 'proxima_ph'], true)) {
                $texto = formatoCorto($valor);
                $pdf->Cell($ancho, $alturaFila, utf8_decode($texto), 1, 0, 'C');
            } elseif ($clave === 'salio_a_recarga') {
                $pdf->Cell($ancho, $alturaFila, $valor ? utf8_decode('Sí') : '-', 1, 0, 'C');
            } elseif ($clave === 'fue_verificado') {
                $pdf->Cell($ancho, $alturaFila, $valor ? 'OK' : '-', 1, 0, 'C');
            } elseif ($clave === 'chk_garantia') {
                // La garantía real (años de fábrica) no se captura hoy en el
                // checklist del técnico, así que mostramos vacío en vez de
                // inventar un "Sí" por defecto que no refleja nada capturado.
                $texto = ($valor === 'Bien' || $valor === 'Si' || $valor === 'Sí') ? 'Sí' : '';
                $pdf->Cell($ancho, $alturaFila, utf8_decode($texto), 1, 0, 'C');
            } elseif (strpos($clave, 'chk_') === 0) {
                $texto = simbolo($valor);
                if ($texto === 'X') $pdf->SetTextColor(220, 38, 38);
                else if ($texto === 'OK') $pdf->SetTextColor(16, 150, 90);
                else $pdf->SetTextColor(150, 150, 150);
                $pdf->SetFont('Arial', 'B', 6.5);
                $pdf->Cell($ancho, $alturaFila, $texto, 1, 0, 'C');
            } elseif ($clave === 'observaciones') {
                $texto = recortarTexto($pdf, utf8_decode((string)($valor ?? '')), $ancho - 2);
                $pdf->Cell($ancho, $alturaFila, $texto, 1, 0, 'L');
            } else {
                // Ubicación (con el folio QR como referencia chica), Tipo, Zona, Capacidad, Año
                $texto = (string)($valor ?? '');
                if ($clave === 'ubicacion_especifica' && !empty($fila['codigo_qr'])) {
                    $texto .= ' (' . $fila['codigo_qr'] . ')';
                }
                $texto = recortarTexto($pdf, utf8_decode($texto), $ancho - 2);
                $pdf->Cell($ancho, $alturaFila, $texto, 1, 0, 'L');
            }
        }
        $pdf->Ln();
        $numero++;
    }

    if (empty($filas)) {
        $pdf->SetX(5);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(287, 10, utf8_decode('Este cliente aún no tiene extintores registrados.'), 1, 1, 'C');
    }

    ob_end_clean();
    $pdf->Output('I', 'Reporte_Extintores_' . $empresa_id . '.pdf');

} catch(Exception $e) { 
    ob_end_clean(); die("Error en el sistema: " . $e->getMessage()); 
}
?>
