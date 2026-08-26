<?php
// ==========================================
// CONFIGURACIÓN INICIAL DE WHATSAPP — úsalo así:
//
// PASO 1: Visita  api/whatsapp_setup.php?accion=crear_instancia
//         Te dará un instance_id. Pégalo en WHATSAPP_INSTANCE_ID
//         dentro de api/whatsapp_config.php y sube ese archivo de nuevo.
//
// PASO 2: Visita  api/whatsapp_setup.php?accion=ver_qr
//         Verás un código QR — escanéalo con la app de WhatsApp que
//         quieres usar para enviar los avisos (Ajustes > Dispositivos
//         vinculados > Vincular dispositivo).
//
// PASO 3 (opcional pero recomendado): visita
//         api/whatsapp_setup.php?accion=configurar_webhook
//         para que tu app se entere si WhatsApp se desconecta.
//
// Cuando termines, borra este archivo o al menos no compartas su URL.
// ==========================================
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'auth_check.php';
verificar_sesion(['super_admin']);
require_once 'whatsapp_helper.php';

$accion = $_GET['accion'] ?? '';

switch ($accion) {
    case 'crear_instancia':
        $res = whatsapp_crear_instancia();
        echo json_encode([
            "paso" => "1 de 3",
            "instruccion" => "Copia el instance_id de abajo y pégalo en WHATSAPP_INSTANCE_ID dentro de api/whatsapp_config.php",
            "respuesta" => $res['data']
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        break;

    case 'ver_qr':
        if (empty(WHATSAPP_INSTANCE_ID)) {
            echo json_encode(["error" => true, "mensaje" => "Primero corre el paso 1 y guarda el instance_id en whatsapp_config.php"]);
            exit;
        }
        $res = whatsapp_obtener_qr(WHATSAPP_INSTANCE_ID);
        // Si la respuesta trae una imagen base64 o URL, la mostramos directo como HTML para que sea fácil escanear
        $qr = $res['data']['qrcode'] ?? $res['data']['qr'] ?? null;
        header('Content-Type: text/html; charset=utf-8');
        if ($qr) {
            echo "<h3>Escanea este código con WhatsApp (Dispositivos vinculados)</h3>";
            echo "<img src=\"" . htmlspecialchars($qr) . "\" style='max-width:300px'>";
        } else {
            echo "<pre>" . htmlspecialchars(json_encode($res['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) . "</pre>";
        }
        exit;

    case 'configurar_webhook':
        if (empty(WHATSAPP_INSTANCE_ID)) {
            echo json_encode(["error" => true, "mensaje" => "Falta configurar WHATSAPP_INSTANCE_ID."]);
            exit;
        }
        $protocolo = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $webhook_url = $protocolo . '://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI']) . '/whatsapp_webhook.php?secreto=' . WHATSAPP_WEBHOOK_SECRETO;
        $res = whatsapp_establecer_webhook(WHATSAPP_INSTANCE_ID, $webhook_url);
        echo json_encode(["paso" => "3 de 3", "webhook_configurado" => $webhook_url, "respuesta" => $res['data']], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        break;

    case 'prueba':
        // Prueba rápida: ?accion=prueba&numero=5281XXXXXXXX
        $numero = $_GET['numero'] ?? '';
        if (empty($numero)) { echo json_encode(["error" => true, "mensaje" => "Agrega &numero=52XXXXXXXXXX a la URL."]); exit; }
        $res = whatsapp_enviar_texto(whatsapp_normalizar_numero($numero), "✅ Prueba desde tu plataforma de extintores. Si ves este mensaje, WhatsApp ya está conectado.");
        echo json_encode(["respuesta" => $res['data']], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        break;

    default:
        echo json_encode([
            "mensaje" => "Agrega ?accion=crear_instancia (paso 1), luego ?accion=ver_qr (paso 2), luego ?accion=configurar_webhook (paso 3), y ?accion=prueba&numero=52XXXXXXXXXX para probar."
        ]);
}
?>
