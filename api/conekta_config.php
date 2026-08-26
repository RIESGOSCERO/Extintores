<?php
// ==========================================
// CONFIGURACIÓN DE CONEKTA
// ==========================================
// Consigue tus llaves en: https://panel.conekta.com/ > Desarrollo > API Keys
//
// IMPORTANTE (aprendimos esto con la contraseña de la BD, no lo repitas):
// - La LLAVE PRIVADA nunca debe salir del servidor ni subirse a un
//   repositorio público. Solo vive aquí.
// - La LLAVE PÚBLICA sí es segura de usar en el navegador (JS de la página
//   de registro) — es la que tokeniza la tarjeta del cliente.
// - Usa las llaves que empiezan con "key_test_" mientras pruebas. Cámbialas
//   por las de "key_live_" solo cuando quieras cobrar de verdad.

define('CONEKTA_PRIVATE_KEY', 'key_test_TU_LLAVE_PRIVADA_AQUI'); // <-- reemplaza
define('CONEKTA_PUBLIC_KEY',  'key_test_TU_LLAVE_PUBLICA_AQUI'); // <-- reemplaza (esta se usa también en el HTML)
define('CONEKTA_API_URL', 'https://api.conekta.io');
define('CONEKTA_API_VERSION', '2.1.0');

// Token secreto propio (no de Conekta) para blindar la URL del webhook.
// Genera uno largo y aleatorio y ponlo también al configurar el webhook
// en el panel de Conekta como parte de la URL, ej:
// https://tudominio.com/api/conekta_webhook.php?secreto=ESTE_VALOR
define('CONEKTA_WEBHOOK_SECRETO', 'CAMBIA_ESTO_POR_ALGO_LARGO_Y_UNICO_2026'); // <-- reemplaza
?>
