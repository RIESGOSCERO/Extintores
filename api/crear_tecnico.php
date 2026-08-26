<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['admin', 'admin_empresa']);

$json = file_get_contents('php://input');
$data = json_decode($json, true);

// Verificamos que lleguen los datos del formulario JS
if (empty($data['nombre']) || empty($data['correo']) || empty($data['contrasena'])) {
    echo json_encode(["error" => true, "mensaje" => "Faltan datos obligatorios."]); exit;
}

try {
    $limite = limite_plan($conexion, 'limite_tecnicos');
    if ($limite !== null) {
        $stmtCount = $conexion->prepare("SELECT COUNT(*) FROM usuarios WHERE taller_id = ? AND rol = 'tecnico' AND estatus = 'Activo'");
        $stmtCount->execute([taller_id_sesion()]);
        if ($stmtCount->fetchColumn() >= $limite) {
            echo json_encode(["error" => true, "mensaje" => "Alcanzaste el límite de técnicos de tu plan ($limite). Mejora tu plan para agregar más."]);
            exit;
        }
    }

    // Insertamos mapeando 'correo' del JS a la columna 'email' de tu BD
    $query = "INSERT INTO usuarios (nombre, email, password, rol, taller_id, estatus) 
              VALUES (:nombre, :email, :pass, 'tecnico', :taller, 'Activo')";
              
    $stmt = $conexion->prepare($query);
    $stmt->execute([
        ':nombre' => $data['nombre'],
        ':email'  => $data['correo'], 
        ':pass'   => password_hash($data['contrasena'], PASSWORD_DEFAULT),
        ':taller' => taller_id_sesion()
    ]);
    
    echo json_encode(["error" => false, "mensaje" => "Técnico registrado con éxito."]);

} catch (PDOException $e) {
    echo json_encode(["error" => true, "mensaje" => "Error BD: " . $e->getMessage()]);
}
?>