<?php
// ==========================================
// CONFIGURACIÓN DE WHATSAPP (API REST propia)
// ==========================================
// Este token NUNCA debe usarse en el navegador (HTML/JS) — solo aquí, en
// el servidor. Quien tenga este token puede enviar mensajes desde tu
// WhatsApp conectado.

define('WHATSAPP_BASE_URL', 'https://app.riesgoscero.org/api');
define('WHATSAPP_ACCESS_TOKEN', '6a528d3edf73b');

// Déjalo vacío por ahora. Lo llenamos en el PASO 1 de configuración
// (api/whatsapp_setup.php) y lo pegas aquí después de escanear el QR.
define('WHATSAPP_INSTANCE_ID', '');

// Secreto propio para blindar la URL del webhook de WhatsApp (mismo patrón
// que usamos con Conekta). Cámbialo por algo largo y único.
define('WHATSAPP_WEBHOOK_SECRETO', 'CAMBIA_ESTO_WSP_2026_XYZ');
?>
