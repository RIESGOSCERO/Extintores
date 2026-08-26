<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['super_admin']);
require_once 'conekta_helper.php';

$data = json_decode(file_get_contents("php://input"), true);

$dias_prueba = 14; // <-- ajusta aquí si quieres 7, 14, etc.

if (isset($data['nombre_taller']) && isset($data['admin_email']) && isset($data['plan_id']) && isset($data['token_id'])) {
    try {
        // 1. Verificamos que el plan exista y esté activo
        $stmtPlan = $conexion->prepare("SELECT * FROM planes WHERE id = ? AND activo = 1");
        $stmtPlan->execute([$data['plan_id']]);
        $plan = $stmtPlan->fetch(PDO::FETCH_ASSOC);
        if (!$plan) {
            echo json_encode(["error" => true, "mensaje" => "El plan seleccionado no es válido."]); exit;
        }

        // 2. Creamos el cliente en Conekta con la tarjeta ya tokenizada
        $resCliente = conekta_crear_cliente(trim($data['nombre_taller']), trim($data['admin_email']), $data['token_id']);
        if (!$resCliente['ok']) {
            $msg = $resCliente['data']['details'][0]['message'] ?? 'No se pudo validar la tarjeta.';
            echo json_encode(["error" => true, "mensaje" => "Conekta: " . $msg]); exit;
        }
        $conekta_customer_id = $resCliente['data']['id'];

        // 3. Creamos la suscripción con periodo de prueba (Conekta no cobra
        //    nada hasta que termine fecha_fin_prueba)
        $fecha_fin_prueba = date('Y-m-d', strtotime("+{$dias_prueba} days"));
        $trial_end_ts = strtotime($fecha_fin_prueba);

        $resSuscripcion = conekta_crear_suscripcion($conekta_customer_id, $plan['conekta_plan_id'], $trial_end_ts);
        if (!$resSuscripcion['ok']) {
            $msg = $resSuscripcion['data']['details'][0]['message'] ?? 'No se pudo crear la suscripción.';
            echo json_encode(["error" => true, "mensaje" => "Conekta: " . $msg]); exit;
        }
        $conekta_subscription_id = $resSuscripcion['data']['id'];

        // 4. Ya que Conekta confirmó todo, creamos el Taller y su Admin en nuestra BD
        $conexion->beginTransaction();

        $stmtTaller = $conexion->prepare("
            INSERT INTO talleres
                (nombre, estatus, plan_contratado, plan_id, conekta_customer_id, conekta_subscription_id,
                 fecha_fin_prueba, estatus_pago, fecha_proximo_pago)
            VALUES (?, 'Activo', ?, ?, ?, ?, ?, 'en_prueba', ?)
        ");
        $stmtTaller->execute([
            trim($data['nombre_taller']),
            $plan['nombre'],
            $plan['id'],
            $conekta_customer_id,
            $conekta_subscription_id,
            $fecha_fin_prueba,
            $fecha_fin_prueba // el primer cobro cae justo cuando termina la prueba
        ]);
        $taller_id = $conexion->lastInsertId();

        $stmtUser = $conexion->prepare("INSERT INTO usuarios (taller_id, nombre, email, password, rol) VALUES (?, ?, ?, ?, 'admin')");
        $stmtUser->execute([
            $taller_id,
            trim($data['admin_nombre']),
            trim($data['admin_email']),
            password_hash($data['admin_pass'], PASSWORD_DEFAULT)
        ]);

        $conexion->commit();
        registrar_bitacora($conexion, 'crear_taller', "taller_id=$taller_id nombre=" . trim($data['nombre_taller']));
        echo json_encode([
            "error" => false,
            "mensaje" => "Taller creado con éxito. Prueba gratis hasta el $fecha_fin_prueba."
        ]);

    } catch(Exception $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        echo json_encode(["error" => true, "mensaje" => "El correo ya existe o hubo un error: " . $e->getMessage()]);
    }
} else {
    echo json_encode(["error" => true, "mensaje" => "Faltan datos (incluye plan y método de pago)."]);
}
?>
