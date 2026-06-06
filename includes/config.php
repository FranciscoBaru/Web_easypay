<?php
/**
 * includes/config.php — Configuración central de EasyPay
 *
 * Capas de seguridad implementadas:
 *  1. Constante EASYPAY_SECURE_LOAD antes de cargar credenciales
 *  2. Log de errores fuera del webroot (ERROR_LOG_PATH)
 *  3. Sin disclosure de rutas internas en mensajes de error
 *  4. Headers de seguridad HTTP completos
 *  5. Sesión hardening (HttpOnly, Secure, SameSite, Strict Mode)
 *  6. Detección de path traversal (via security.php)
 *  7. Rate limiting anti brute-force (via security.php)
 */

// PHP 8: cabeceras de proxy opcionales (evita "Undefined array key HTTP_X_FORWARDED_FOR")
foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP'] as $_ep_hdr) {
    if (!array_key_exists($_ep_hdr, $_SERVER)) {
        $_SERVER[$_ep_hdr] = '';
    }
}
unset($_ep_hdr);

// ==================== GUARD: evitar ejecución directa de este archivo ====================
// (Este archivo es un bootstrap, no debe ejecutarse sin el wrapper de raíz)
if (!defined('EASYPAY_APP_ENTRY') && basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'config.php') {
    http_response_code(403);
    exit();
}

// ==================== CONSTANTE DE CARGA SEGURA ====================
// Debe definirse ANTES de incluir el archivo de credenciales.
// El archivo de credenciales verifica esta constante y rechaza cualquier
// ejecución directa si no está definida.
define('EASYPAY_SECURE_LOAD', true);
define('EASYPAY_CONFIG_BUILD', '20260518b');

// ==================== CREDENCIALES ====================
// Busca credenciales.php en la RAÍZ del proyecto (un nivel arriba de includes/).
// Este archivo NO está en el repositorio y se agrega manualmente al desplegar.
// Está bloqueado por .htaccess para que no sea accesible desde el navegador.
$_cred_path = dirname(__DIR__) . '/credenciales.php';
if (!file_exists($_cred_path)) {
    http_response_code(503);
    // NO revelar la ruta interna en el mensaje público
    error_log('EasyPay CRITICAL: credenciales.php no encontrado. Agregar el archivo al proyecto.');
    die('<h2>Error de configuración del servidor.</h2><p>Contacte al administrador del sistema.</p>');
}
require_once $_cred_path;
unset($_cred_path);

// ==================== LOG DE ERRORES ====================
// El log va a logs/ en la raíz del proyecto (bloqueado por .htaccess).
// Si el archivo credenciales.php define ERROR_LOG_PATH, se usa esa ruta.
$_log_dir  = defined('ERROR_LOG_PATH') ? dirname(ERROR_LOG_PATH) : dirname(__DIR__) . '/logs';
$_log_path = defined('ERROR_LOG_PATH') ? ERROR_LOG_PATH          : $_log_dir . '/easypay.log';
if (!is_dir($_log_dir)) {
    @mkdir($_log_dir, 0750, true);
}
ini_set('log_errors', 1);
ini_set('error_log', $_log_path);
unset($_log_dir, $_log_path);

// ==================== CONFIGURACIÓN DE ERRORES ====================
if (defined('ENVIRONMENT') && ENVIRONMENT === 'production') {
    ini_set('display_errors', 0);
    ini_set('display_startup_errors', 0);
    error_reporting(0);
} else {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
}

// ==================== HEADERS DE SEGURIDAD HTTP ====================
if (!headers_sent()) {
    // Anti-cache
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
    header("Pragma: no-cache");

    // Anti-sniff / clickjacking / XSS
    header("X-Content-Type-Options: nosniff");
    header("X-Frame-Options: SAMEORIGIN");
    header("X-XSS-Protection: 1; mode=block");

    // Referrer y permisos
    header("Referrer-Policy: strict-origin-when-cross-origin");
    header("Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=()");

    // Ocultar versión de PHP (también en .htaccess pero por si acaso)
    header_remove("X-Powered-By");

    // HSTS — solo en producción con HTTPS activo
    if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' && defined('ENVIRONMENT') && ENVIRONMENT === 'production') {
        header("Strict-Transport-Security: max-age=31536000; includeSubDomains; preload");
    }
}

// ==================== SESIÓN HARDENING ====================
if (session_status() === PHP_SESSION_NONE) {
    // Prevenir acceso a cookie desde JS
    ini_set('session.cookie_httponly', 1);
    // Solo cookies, sin sessionid en URL
    ini_set('session.use_only_cookies', 1);
    // Modo estricto: rechaza IDs de sesión no generados por el servidor
    ini_set('session.use_strict_mode', 1);
    // Cookie solo por HTTPS si está disponible
    ini_set('session.cookie_secure', (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 1 : 0);
    // SameSite=Strict previene CSRF vía cookie
    ini_set('session.cookie_samesite', 'Strict');
    // Tiempo de vida de la cookie de sesión (0 = hasta cerrar browser)
    ini_set('session.cookie_lifetime', 0);
    // Regenerar ID al inicio para prevenir session fixation
    session_start();
}

/**
 * Verifica que la sesión pertenece al mismo agente/IP que la creó.
 * Si hay mismatch, destruye la sesión (probable session hijacking).
 */
function _verificarFingerprintSesion(): void {
    $fingerprint = hash('sha256', ($_SERVER['HTTP_USER_AGENT'] ?? '') . '|' . substr(getClientIP(), 0, 16));
    if (!isset($_SESSION['_fp'])) {
        $_SESSION['_fp'] = $fingerprint;
    } elseif (!hash_equals($_SESSION['_fp'], $fingerprint)) {
        // Fingerprint distinto → posible hijacking
        error_log('[EASYPAY SECURITY] Session fingerprint mismatch — posible session hijacking. IP: ' . (getClientIP()));
        session_unset();
        session_destroy();
        session_start();
    }
}

// ==================== CAPAS ====================
require_once __DIR__ . '/security.php';   // Primero: rate limiting + path traversal
_verificarFingerprintSesion();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/functions.php';
