<?php
/**
 * includes/security.php — Capa de seguridad activa de EasyPay
 *
 * - Protección anti brute-force en login (rate limiting por IP)
 * - Validación de tokens CSRF con timing-safe compare (ya en auth.php)
 * - Detección de intentos de path traversal / LFI
 * - Log de eventos de seguridad
 */

// ==================== CONSTANTES ====================
define('RATE_LIMIT_MAX_ATTEMPTS', 5);         // Intentos antes de bloqueo suave
define('RATE_LIMIT_SOFT_WAIT',    30);        // Segundos de espera tras 5 intentos
define('RATE_LIMIT_MAX_HARD',     15);        // Intentos antes de bloqueo duro
define('RATE_LIMIT_HARD_WAIT',    600);       // Segundos (10 min) de bloqueo duro
define('RATE_LIMIT_WINDOW',       300);       // Ventana de tiempo (5 min)

// ==================== HELPERS ====================

/**
 * Devuelve la IP real del cliente (considera proxies de confianza).
 */
function getClientIP(): string {
    $headers = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'];
    foreach ($headers as $h) {
        if (isset($_SERVER[$h]) && $_SERVER[$h] !== '') {
            $ip = trim(explode(',', $_SERVER[$h])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $ip;
            }
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/**
 * Registra un evento de seguridad en el log.
 */
function logSecurityEvent(string $event, string $detail = ''): void {
    $ip   = getClientIP();
    $ua   = substr($_SERVER['HTTP_USER_AGENT'] ?? 'unknown', 0, 120);
    $uri  = $_SERVER['REQUEST_URI'] ?? '';
    $ts   = date('Y-m-d H:i:s');
    error_log("[EASYPAY SECURITY] [{$ts}] [{$event}] IP={$ip} URI={$uri} UA={$ua}" . ($detail ? " | {$detail}" : ''));
}

// ==================== RATE LIMITING ====================

/**
 * Almacena contadores de intentos fallidos por IP en $_SESSION.
 * Clave: 'ep_rl_{sha256(ip)}' para no exponer la IP literal en sesión.
 */
function _getRLKey(string $ip): string {
    return 'ep_rl_' . hash('sha256', $ip . 'easypay_salt_2025');
}

/**
 * Registra un intento fallido de login para la IP actual.
 * Retorna ['blocked' => bool, 'wait' => int, 'attempts' => int]
 */
function registrarIntentoFallido(): array {
    $ip  = getClientIP();
    $key = _getRLKey($ip);
    $now = time();

    $data = $_SESSION[$key] ?? ['attempts' => 0, 'first_attempt' => $now, 'blocked_until' => 0];

    // ¿Sigue bloqueado duro?
    if ($data['blocked_until'] > $now) {
        logSecurityEvent('BRUTE_FORCE_BLOCKED', "IP={$ip} wait=" . ($data['blocked_until'] - $now) . "s");
        return ['blocked' => true, 'wait' => $data['blocked_until'] - $now, 'attempts' => $data['attempts']];
    }

    // Resetear ventana si pasó RATE_LIMIT_WINDOW
    if (($now - $data['first_attempt']) > RATE_LIMIT_WINDOW) {
        $data = ['attempts' => 0, 'first_attempt' => $now, 'blocked_until' => 0];
    }

    $data['attempts']++;

    // Bloqueo duro
    if ($data['attempts'] >= RATE_LIMIT_MAX_HARD) {
        $data['blocked_until'] = $now + RATE_LIMIT_HARD_WAIT;
        $_SESSION[$key] = $data;
        logSecurityEvent('BRUTE_FORCE_HARD_BLOCK', "IP={$ip} attempts={$data['attempts']}");
        return ['blocked' => true, 'wait' => RATE_LIMIT_HARD_WAIT, 'attempts' => $data['attempts']];
    }

    // Bloqueo suave
    if ($data['attempts'] >= RATE_LIMIT_MAX_ATTEMPTS) {
        $_SESSION[$key] = $data;
        $wait = RATE_LIMIT_SOFT_WAIT - ($now - $data['first_attempt']);
        if ($wait > 0) {
            logSecurityEvent('BRUTE_FORCE_SOFT_BLOCK', "IP={$ip} attempts={$data['attempts']} wait={$wait}s");
            return ['blocked' => true, 'wait' => $wait, 'attempts' => $data['attempts']];
        }
    }

    $_SESSION[$key] = $data;
    return ['blocked' => false, 'wait' => 0, 'attempts' => $data['attempts']];
}

/**
 * Verifica si la IP actual está bloqueada SIN incrementar el contador.
 */
function verificarBloqueLogin(): array {
    $ip  = getClientIP();
    $key = _getRLKey($ip);
    $now = time();
    $data = $_SESSION[$key] ?? ['attempts' => 0, 'first_attempt' => $now, 'blocked_until' => 0];

    if ($data['blocked_until'] > $now) {
        return ['blocked' => true, 'wait' => $data['blocked_until'] - $now, 'attempts' => $data['attempts']];
    }
    if ($data['attempts'] >= RATE_LIMIT_MAX_ATTEMPTS) {
        $wait = RATE_LIMIT_SOFT_WAIT - ($now - ($data['first_attempt'] ?? $now));
        if ($wait > 0) {
            return ['blocked' => true, 'wait' => $wait, 'attempts' => $data['attempts']];
        }
    }
    return ['blocked' => false, 'wait' => 0, 'attempts' => $data['attempts']];
}

/**
 * Resetea el contador de intentos fallidos (login exitoso).
 */
function resetearIntentosFallidos(): void {
    $key = _getRLKey(getClientIP());
    unset($_SESSION[$key]);
}

// ==================== DETECCIÓN DE ATAQUES ====================

/**
 * Detecta intentos de path traversal o LFI en los parámetros GET/POST.
 * Si detecta uno, lo logea y termina con 400.
 */
function detectarPathTraversal(): void {
    $peligrosos = ['../', '..\\', '%2e%2e', '%252e', 'etc/passwd', 'proc/self', 'php://'];
    $inputs = array_merge($_GET, $_POST);
    foreach ($inputs as $k => $v) {
        if (!is_string($v)) continue;
        $vlow = strtolower(urldecode($v));
        foreach ($peligrosos as $p) {
            if (str_contains($vlow, $p)) {
                logSecurityEvent('PATH_TRAVERSAL_ATTEMPT', "param={$k} val=" . substr($v, 0, 60));
                http_response_code(400);
                die('Solicitud inválida.');
            }
        }
    }
}

// Ejecutar detección automáticamente al cargar este archivo
detectarPathTraversal();
