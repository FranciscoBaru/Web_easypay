<?php
/**
 * includes/mailer.php — Funciones de envío de emails via PHPMailer
 */

// ==================== BOOTSTRAP PHPMAILER ====================
$_phpmailer_base = dirname(__DIR__) . '/vendor/src/';
if (
    !file_exists($_phpmailer_base . 'PHPMailer.php') ||
    !file_exists($_phpmailer_base . 'SMTP.php') ||
    !file_exists($_phpmailer_base . 'Exception.php')
) {
    error_log("EasyPay ERROR: PHPMailer no encontrado en {$_phpmailer_base}");
    die("Error de configuración del servidor (mailer). Contacte al administrador.");
}
require_once $_phpmailer_base . 'Exception.php';
require_once $_phpmailer_base . 'PHPMailer.php';
require_once $_phpmailer_base . 'SMTP.php';
unset($_phpmailer_base);

// ==================== HELPER INTERNO ====================
function _crearMailer(): PHPMailer\PHPMailer\PHPMailer {
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    $mail->CharSet   = 'UTF-8';
    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = SMTP_USER;
    $mail->Password   = SMTP_PASS;
    $mail->SMTPSecure = SMTP_SECURE;
    $mail->Port       = SMTP_PORT;
    $mail->setFrom(FROM_EMAIL, FROM_NAME);
    return $mail;
}

function _getBaseUrl(): string {
    $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $path   = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
    return "{$scheme}://{$host}{$path}";
}

// ==================== EMAIL: VERIFICACIÓN USUARIO ====================
function enviarEmailVerificacionUsuario(string $email, string $token, string $nombre): bool {
    try {
        $mail = _crearMailer();
        $mail->addAddress($email, $nombre);
        $link = _getBaseUrl() . "/verify_user.php?token={$token}";
        $mail->isHTML(true);
        $mail->Subject = 'Verificación de cuenta — ' . APP_NAME;
        $mail->Body    = "
            <div style='font-family:Arial,sans-serif;max-width:500px;margin:auto;'>
                <h2 style='color:#ffc107;'>Bienvenido a " . htmlspecialchars(APP_NAME) . "</h2>
                <p>Hola <strong>" . htmlspecialchars($nombre) . "</strong>,</p>
                <p>Para activar su cuenta, haga clic en el siguiente enlace:</p>
                <p><a href='{$link}' style='background:#ffc107;color:#212529;padding:10px 20px;border-radius:5px;text-decoration:none;font-weight:bold;'>Verificar mi cuenta</a></p>
                <p style='color:#999;font-size:0.85em;'>Si no creó esta cuenta, ignore este mensaje.</p>
                <p style='color:#999;font-size:0.85em;'>Enlace: {$link}</p>
            </div>";
        $mail->AltBody = "Para activar su cuenta visite: {$link}\n\nSi no creó esta cuenta, ignore este mensaje.";
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("EasyPay Mailer ERROR [verificacion usuario]: " . ($mail->ErrorInfo ?? $e->getMessage()));
        return false;
    }
}

// ==================== EMAIL: VERIFICACIÓN DISPOSITIVO ====================
function enviarEmailVerificacionDispositivo(string $email, string $token, string $mac): bool {
    try {
        $mail = _crearMailer();
        $mail->addAddress($email);
        $link = _getBaseUrl() . "/verify_device.php?token={$token}&mac=" . urlencode($mac);
        $mail->isHTML(false);
        $mail->Subject = 'Verificación de registro de dispositivo — ' . APP_NAME;
        $mail->Body    = "Para completar el registro del dispositivo con MAC {$mac}, visite:\n{$link}\n\nSi no solicitó esto, ignore este mensaje.";
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("EasyPay Mailer ERROR [verificacion dispositivo]: " . ($mail->ErrorInfo ?? $e->getMessage()));
        return false;
    }
}

// ==================== EMAIL: RECUPERACIÓN CONTRASEÑA USUARIO ====================
function enviarEmailRecuperacionUsuario(string $email, string $nombre): bool {
    global $conn_clientes;
    try {
        $token   = bin2hex(random_bytes(32));
        $expira  = date('Y-m-d H:i:s', strtotime('+2 hours'));

        // Upsert token en password_resets
        $stmt = $conn_clientes->prepare(
            "INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE token = VALUES(token), expires_at = VALUES(expires_at)"
        );
        if (!$stmt) {
            error_log("EasyPay ERROR: No se pudo preparar insert en password_resets");
            return false;
        }
        $stmt->bind_param("sss", $email, $token, $expira);
        $stmt->execute();
        $stmt->close();

        $mail = _crearMailer();
        $mail->addAddress($email, $nombre);
        $link = _getBaseUrl() . "/reset_password_user.php?token={$token}";
        $mail->isHTML(true);
        $mail->Subject = 'Recuperación de contraseña — ' . APP_NAME;
        $mail->Body    = "
            <div style='font-family:Arial,sans-serif;max-width:500px;margin:auto;'>
                <h2 style='color:#ffc107;'>Recuperar contraseña</h2>
                <p>Hola <strong>" . htmlspecialchars($nombre) . "</strong>,</p>
                <p>Recibimos una solicitud para restablecer su contraseña. Haga clic aquí:</p>
                <p><a href='{$link}' style='background:#ffc107;color:#212529;padding:10px 20px;border-radius:5px;text-decoration:none;font-weight:bold;'>Restablecer contraseña</a></p>
                <p style='color:#999;font-size:0.85em;'>Este enlace expira en 2 horas.</p>
                <p style='color:#999;font-size:0.85em;'>Si no solicitó esto, ignore este mensaje.</p>
            </div>";
        $mail->AltBody = "Para restablecer su contraseña visite: {$link}\nEste enlace expira en 2 horas.";
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("EasyPay Mailer ERROR [recuperacion usuario]: " . ($mail->ErrorInfo ?? $e->getMessage()));
        return false;
    }
}

// ==================== EMAIL: RECUPERACIÓN CONTRASEÑA ESTACIÓN ====================
function enviarEmailRecuperacionEstacion(string $email, int $site): bool {
    global $conn;
    try {
        $token  = bin2hex(random_bytes(32));
        $expira = date('Y-m-d H:i:s', strtotime('+2 hours'));

        $stmt = $conn->prepare(
            "INSERT INTO password_resets_sites (email, token, expires_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE token = VALUES(token), expires_at = VALUES(expires_at)"
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('sss', $email, $token, $expira);
        $stmt->execute();
        $stmt->close();

        $mail = _crearMailer();
        $mail->addAddress($email);
        $link = _getBaseUrl() . "/reset_password.php?token={$token}";
        $mail->isHTML(false);
        $mail->Subject = "Recuperación contraseña estación {$site} — " . APP_NAME;
        $mail->Body    = "Para restablecer la contraseña de la estación {$site} visite:\n{$link}\n\nEste enlace expira en 2 horas.\nSi no solicitó esto, ignore este mensaje.";
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("EasyPay Mailer ERROR [recuperacion estacion]: " . ($mail->ErrorInfo ?? $e->getMessage()));
        return false;
    }
}

// ==================== EMAIL: CLAVE ASIGNADA POR SOPORTE ====================
function enviarEmailClaveAsignadaEstacion(string $email, int $site, string $password_plain, string $nombre = ''): bool {
    try {
        $mail = _crearMailer();
        $mail->addAddress($email);
        $login = _getBaseUrl() . '/login.php';
        $nombreMostrar = $nombre !== '' ? $nombre : (string)$site;
        $mail->isHTML(true);
        $mail->Subject = "Nueva clave de acceso estación {$site} — " . APP_NAME;
        $mail->Body = "
            <div style='font-family:Arial,sans-serif;max-width:520px;margin:auto;'>
                <h2 style='color:#ffc107;'>Nueva clave de acceso</h2>
                <p>Soporte asignó una nueva clave para la estación <strong>" . htmlspecialchars($nombreMostrar) . "</strong> (N° {$site}).</p>
                <p><strong>Usuario / N° de estación:</strong> {$site}<br>
                   <strong>Clave temporal:</strong> " . htmlspecialchars($password_plain) . "</p>
                <p>Ingrese desde: <a href='{$login}'>{$login}</a></p>
                <p style='color:#999;font-size:0.85em;'>Por seguridad, cambie la clave luego del primer ingreso.</p>
            </div>";
        $mail->AltBody = "Nueva clave para la estación {$site} ({$nombreMostrar}).\n"
            . "N° estación: {$site}\n"
            . "Clave temporal: {$password_plain}\n"
            . "Ingreso: {$login}\n"
            . "Cambie la clave luego del primer ingreso.";
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("EasyPay Mailer ERROR [clave asignada estacion]: " . ($mail->ErrorInfo ?? $e->getMessage()));
        return false;
    }
}
