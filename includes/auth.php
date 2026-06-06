<?php
/**
 * includes/auth.php — Funciones de autenticación y control de acceso
 */

// ==================== AUTENTICACIÓN DE USUARIO ====================
function autenticarUsuario($identificador, $password) {
    global $conn_clientes;
    $sql  = "SELECT id, Nombre, Usuario, Email, Password, rol, email_verified, DNI
             FROM Usuarios WHERE Usuario = ? OR Email = ? OR DNI = ?";
    $stmt = $conn_clientes->prepare($sql);
    if (!$stmt) return false;
    $stmt->bind_param("sss", $identificador, $identificador, $identificador);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($user && password_verify($password, $user['Password'])) {
        if ((int)$user['email_verified'] === 0) {
            $_SESSION['login_error'] = 'Verifique su correo antes de iniciar sesión.';
            return false;
        }
        session_regenerate_id(true);
        $_SESSION['user_id']      = $user['id'];
        $_SESSION['user_nombre']  = $user['Nombre'];
        $_SESSION['user_usuario'] = $user['Usuario'];
        $_SESSION['user_rol']     = $user['rol'];
        $_SESSION['user_dni']     = $user['DNI'] ?? '';
        return true;
    }
    return false;
}

// ==================== AUTENTICACIÓN DE ESTACIÓN ====================

/** Verifica contraseña (bcrypt o texto plano legacy). Si hay que migrar, devuelve el nuevo hash en $nuevoHash. */
function _verificarPasswordEstacion(string $password, ?string $stored, ?string &$nuevoHash = null): bool {
    $nuevoHash = null;
    if ($stored === null || $stored === '') {
        return false;
    }
    if (password_verify($password, $stored)) {
        return true;
    }
    // Instalaciones antiguas: contraseña en texto plano
    if (!preg_match('/^\$2[ayb]\$/', $stored) && hash_equals($stored, $password)) {
        $nuevoHash = password_hash($password, PASSWORD_DEFAULT);
        return true;
    }
    return false;
}

function _obtenerPasswordCarteles(int $site): ?string {
    global $conn;
    $stmt = $conn->prepare('SELECT password FROM sites WHERE site = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $site);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row['password'] ?? null;
}

function autenticarEstacion($site, $password) {
    global $conn_mp, $conn, $MP_SITE, $defaults;

    if (!$MP_SITE['password']) {
        error_log('EasyPay: login estación imposible — falta columna password en MercadoPago.sites');
        return false;
    }

    $fields = ["{$MP_SITE['site']} as site", "{$MP_SITE['nombre']} as nombre"];
    if ($MP_SITE['email'])    $fields[] = "{$MP_SITE['email']} as email";
    if ($MP_SITE['telefono']) $fields[] = "{$MP_SITE['telefono']} as telefono";
    $sql = 'SELECT ' . implode(',', $fields) . ", {$MP_SITE['password']} as password
            FROM sites WHERE {$MP_SITE['site']} = ?";

    $stmt = $conn_mp->prepare($sql);
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $site);
    $stmt->execute();
    $estacion = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$estacion) {
        return false;
    }

    $storedHash = $estacion['password'] ?? '';
    $nuevoHash  = null;
    $ok         = _verificarPasswordEstacion($password, $storedHash, $nuevoHash);

    // Respaldo: contraseña solo en CARTELES.sites (copia local)
    if (!$ok) {
        $storedCarteles = _obtenerPasswordCarteles($site);
        $ok = _verificarPasswordEstacion($password, $storedCarteles, $nuevoHash);
        if ($ok && $storedHash === '') {
            $storedHash = $storedCarteles;
        }
    }

    if (!$ok) {
        return false;
    }

    if ($nuevoHash !== null) {
        $storedHash = $nuevoHash;
        $stmtUp = $conn_mp->prepare("UPDATE sites SET {$MP_SITE['password']} = ? WHERE {$MP_SITE['site']} = ?");
        if ($stmtUp) {
            $stmtUp->bind_param('si', $storedHash, $site);
            $stmtUp->execute();
            $stmtUp->close();
        }
    }

    $nombre   = $estacion['nombre']   ?? (string)$site;
    $email    = $estacion['email']    ?? '';
    $telefono = $estacion['telefono'] ?? '';

    // Sincronizar con CARTELES.sites
    $columns = ['site', 'nombre', 'email', 'telefono', 'password'];
    $values  = [$site, $nombre, $email, $telefono, $storedHash];

    foreach ($defaults as $field => $default_expr) {
        if (!in_array($field, $columns)) {
            $columns[] = $field;
            $values[]  = $default_expr;
        }
    }

    $placeholders = [];
    $params = [];
    $types  = '';
    $base_cols = ['site', 'nombre', 'email', 'telefono', 'password'];
    foreach ($columns as $col) {
        if (isset($defaults[$col]) && !in_array($col, $base_cols)) {
            $placeholders[] = $defaults[$col];
        } else {
            $placeholders[] = '?';
            $idx = array_search($col, $base_cols);
            if ($idx !== false) {
                $params[] = $values[$idx];
                $types   .= 's';
            }
        }
    }

    $sql_sync = "INSERT INTO sites (" . implode(',', $columns) . ")
                 VALUES (" . implode(',', $placeholders) . ")
                 ON DUPLICATE KEY UPDATE
                 nombre = VALUES(nombre), email = VALUES(email),
                 telefono = VALUES(telefono), password = VALUES(password),
                 updated_at = NOW()";
    $stmt_sync = $conn->prepare($sql_sync);
    if ($stmt_sync) {
        if (!empty($params)) $stmt_sync->bind_param($types, ...$params);
        $stmt_sync->execute();
        $stmt_sync->close();
    }

    session_regenerate_id(true);
    $_SESSION['site_id']      = $site;
    $_SESSION['site_numero']  = $site;
    $_SESSION['site_nombre']  = $nombre;
    return true;
}

// ==================== HELPERS DE SESIÓN ====================
function estaLogueado()  { return isset($_SESSION['user_id']) || isset($_SESSION['site_id']); }
function esUsuario()     { return isset($_SESSION['user_id']); }
function esEstacion()    { return isset($_SESSION['site_id']); }

function redirigir($url) {
    header("Location: " . $url);
    exit;
}

function redirigirSegunRol() {
    if (!esUsuario()) redirigir('login.php');
    $rol = (int)$_SESSION['user_rol'];
    if ($rol === 1)                      redirigir('user_stations.php');
    elseif (in_array($rol, [4, 5, 9]))   redirigir('dashboard_sop.php');
    else                                 redirigir('dashboard_user.php');
}

// ==================== CSRF ====================
function generarTokenCSRF() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verificarTokenCSRF($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}
