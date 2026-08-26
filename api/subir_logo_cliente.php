<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);
exigir_plan_incluye($conexion, 'acceso_marca_blanca', 'La marca blanca (logo del cliente)');

$empresa_id = intval($_POST['empresa_id'] ?? 0);

if (!$empresa_id || !isset($_FILES['logo'])) {
    echo json_encode(["error" => true, "mensaje" => "Faltan datos o el archivo."]);
    exit;
}

verificar_pertenece_taller($conexion, 'empresas', 'taller_id', $empresa_id);

$archivo = $_FILES['logo'];
$extension = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));
$permitidos = ['jpg', 'jpeg', 'png'];

if (!in_array($extension, $permitidos)) {
    echo json_encode(["error" => true, "mensaje" => "Solo se permiten imágenes JPG o PNG."]);
    exit;
}

if ($archivo['size'] > 2 * 1024 * 1024) {
    echo json_encode(["error" => true, "mensaje" => "El archivo supera el máximo de 2MB."]);
    exit;
}

$directorio = "../uploads/logos_clientes/";
if (!file_exists($directorio)) {
    mkdir($directorio, 0777, true);
}

// Nombre único por empresa, para que un logo nuevo reemplace al anterior
// sin ir dejando archivos huérfanos acumulados en el servidor.
$nombre_archivo = "logo_empresa_" . $empresa_id . "_" . time() . "." . $extension;
$ruta_destino = $directorio . $nombre_archivo;
$ruta_bd = "uploads/logos_clientes/" . $nombre_archivo;

if (move_uploaded_file($archivo['tmp_name'], $ruta_destino)) {
    $stmt = $conexion->prepare("SELECT logo_url FROM empresas WHERE id = ?");
    $stmt->execute([$empresa_id]);
    $logoAnterior = $stmt->fetchColumn();

    $stmt = $conexion->prepare("UPDATE empresas SET logo_url = ? WHERE id = ?");
    $stmt->execute([$ruta_bd, $empresa_id]);

    if ($logoAnterior && file_exists("../" . $logoAnterior)) {
        @unlink("../" . $logoAnterior);
    }

    echo json_encode(["error" => false, "mensaje" => "Logo del cliente actualizado.", "logo_url" => $ruta_bd]);
} else {
    echo json_encode(["error" => true, "mensaje" => "Error del servidor al guardar el archivo."]);
}
?>
