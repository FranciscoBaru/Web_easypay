<?php
/**
 * credenciales.example.php — PLANTILLA de credenciales EasyPay
 * ─────────────────────────────────────────────────────────────
 * INSTRUCCIONES:
 *  1. Copiar este archivo y renombrarlo a: credenciales.php
 *  2. Completar los valores marcados con "← completar"
 *  3. credenciales.php está en .gitignore → NO se sube al repo
 *  4. Agregar credenciales.php manualmente al servidor (XAMPP / hosting)
 *
 * SEGURIDAD:
 *  • credenciales.php está bloqueado por .htaccess (no accesible vía web)
 *  • Solo puede ser cargado desde includes/config.php (guarda EASYPAY_SECURE_LOAD)
 *  • Si se ejecuta directamente, no devuelve nada
 */

// ── GUARDA DE SEGURIDAD ──────────────────────────────────────────────────────
// Bloquea ejecución directa vía web o CLI sin pasar por config.php
if (!defined('EASYPAY_SECURE_LOAD')) {
    if (php_sapi_name() !== 'cli') http_response_code(403);
    exit();
}

// ==================== ENTORNO ====================
define('ENVIRONMENT', 'development');   // Cambiar a 'production' en el servidor

// ==================== APP ====================
define('APP_NAME', 'EasyPay');

// ==================== LOG DE ERRORES (opcional) ====================
// Si no se define ERROR_LOG_PATH, los logs van a logs/easypay.log en el proyecto.
// Para mayor seguridad en producción, usar una ruta fuera del webroot:
// define('ERROR_LOG_PATH', '/var/www/clients/client1/web8/logs/easypay.log');

// ==================== BASE DE DATOS: CARTELES ====================
define('DB_HOST', 'localhost');
define('DB_USER', '');         // ← completar
define('DB_PASS', '');         // ← completar
define('DB_NAME', '');         // ← completar (nombre exacto de la BD)

// ==================== BASE DE DATOS: CLIENTES ====================
define('CLIENTES_DB_HOST', 'localhost');
define('CLIENTES_DB_USER', '');         // ← completar
define('CLIENTES_DB_PASS', '');         // ← completar
define('CLIENTES_DB_NAME', '');         // ← completar

// ==================== BASE DE DATOS: IOT ====================
define('IOT_DB_HOST', 'localhost');
define('IOT_DB_USER', '');         // ← completar
define('IOT_DB_PASS', '');         // ← completar
define('IOT_DB_NAME', '');         // ← completar

// ==================== BASE DE DATOS: MERCADOPAGO ====================
define('MP_DB_HOST', 'localhost');
define('MP_DB_USER', '');         // ← completar
define('MP_DB_PASS', '');         // ← completar
define('MP_DB_NAME', 'MercadoPago');  // ← verificar nombre exacto

// ==================== SMTP / EMAIL ====================
define('SMTP_HOST',   '');        // ← completar (ej: smtp.gmail.com)
define('SMTP_USER',   '');        // ← completar
define('SMTP_PASS',   '');        // ← completar
define('SMTP_SECURE', 'tls');     // 'tls' (port 587) o 'ssl' (port 465)
define('SMTP_PORT',   587);

define('FROM_EMAIL', '');         // ← completar
define('FROM_NAME',  APP_NAME);
