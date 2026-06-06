<?php
/**
 * includes/db.php — Conexiones a las 4 bases de datos
 *
 * Establece $conn (CARTELES), $conn_clientes (CLIENTES),
 * $conn_iot (IOT) y $conn_mp (MercadoPago).
 * También detecta columnas de MercadoPago.sites y CARTELES.sites.
 */

// ==================== CONEXIONES ====================
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    error_log("EasyPay DB ERROR [CARTELES]: " . $conn->connect_error);
    die("Error de conexión al servidor. Intente más tarde.");
}
$conn->set_charset("utf8mb4");

$conn_clientes = new mysqli(CLIENTES_DB_HOST, CLIENTES_DB_USER, CLIENTES_DB_PASS, CLIENTES_DB_NAME);
if ($conn_clientes->connect_error) {
    error_log("EasyPay DB ERROR [CLIENTES]: " . $conn_clientes->connect_error);
    die("Error de conexión al servidor. Intente más tarde.");
}
$conn_clientes->set_charset("utf8mb4");

$conn_iot = new mysqli(IOT_DB_HOST, IOT_DB_USER, IOT_DB_PASS, IOT_DB_NAME);
if ($conn_iot->connect_error) {
    error_log("EasyPay DB ERROR [IOT]: " . $conn_iot->connect_error);
    die("Error de conexión al servidor. Intente más tarde.");
}
$conn_iot->set_charset("utf8mb4");

$conn_mp = new mysqli(MP_DB_HOST, MP_DB_USER, MP_DB_PASS, MP_DB_NAME);
if ($conn_mp->connect_error) {
    error_log("EasyPay DB ERROR [MercadoPago]: " . $conn_mp->connect_error);
    die("Error de conexión al servidor. Intente más tarde.");
}
$conn_mp->set_charset("utf8mb4");

// ==================== DETECTAR COLUMNAS DE MercadoPago.sites ====================
$MP_SITE = ['site' => null, 'nombre' => null, 'email' => null, 'telefono' => null, 'password' => null];

$_mp_res = $conn_mp->query("SHOW COLUMNS FROM sites");
if ($_mp_res) {
    $_mp_cols = [];
    while ($_mp_row = $_mp_res->fetch_assoc()) $_mp_cols[] = $_mp_row['Field'];
    $MP_SITE['site']     = in_array('site', $_mp_cols)            ? 'site'           : (in_array('id_site', $_mp_cols)  ? 'id_site'  : null);
    $MP_SITE['nombre']   = in_array('nombreEstacion', $_mp_cols)  ? 'nombreEstacion' : (in_array('name', $_mp_cols)     ? 'name'     : null);
    $MP_SITE['email']    = in_array('mail', $_mp_cols)            ? 'mail'           : (in_array('email', $_mp_cols)    ? 'email'    : null);
    $MP_SITE['telefono'] = in_array('telefono', $_mp_cols)        ? 'telefono'       : (in_array('phone', $_mp_cols)    ? 'phone'    : null);
    $MP_SITE['password'] = in_array('password', $_mp_cols)        ? 'password'       : null;
    $_mp_res->free();
    unset($_mp_cols, $_mp_row);
}

if (!$MP_SITE['site']) {
    error_log("EasyPay CRITICAL: MercadoPago.sites sin columna 'site'.");
    die("Error crítico de configuración de base de datos. Contacte al administrador.");
}

// Crear columna password si no existe (solo si ALTER TABLE tiene éxito)
if (!$MP_SITE['password']) {
    if (@$conn_mp->query("ALTER TABLE sites ADD COLUMN password VARCHAR(255) DEFAULT NULL")) {
        $MP_SITE['password'] = 'password';
    } else {
        error_log("EasyPay WARNING: No se pudo crear columna password en MercadoPago.sites");
    }
}

if (!$MP_SITE['nombre'])   $MP_SITE['nombre']   = $MP_SITE['site'];
if (!$MP_SITE['email'])    $MP_SITE['email']    = null;
if (!$MP_SITE['telefono']) $MP_SITE['telefono'] = null;

unset($_mp_res);

// ==================== DETECTAR COLUMNAS DE CARTELES.sites ====================
$carteles_columns = [];
$_cart_res = $conn->query("SHOW COLUMNS FROM sites");
if ($_cart_res) {
    while ($_cart_row = $_cart_res->fetch_assoc()) {
        $carteles_columns[$_cart_row['Field']] = $_cart_row;
    }
    $_cart_res->free();
    unset($_cart_row);
}

// Valores por defecto para columnas NOT NULL sin DEFAULT
$defaults = [];
foreach ($carteles_columns as $_field => $_info) {
    if ($_info['Null'] === 'NO' && $_info['Default'] === null && $_field !== 'id') {
        if ($_field === 'MAC')                                    $defaults[$_field] = "'N/A'";
        elseif ($_field === 'Fecha')                              $defaults[$_field] = 'CURDATE()';
        elseif ($_field === 'hora')                               $defaults[$_field] = 'CURTIME()';
        elseif ($_field === 'email_verified')                     $defaults[$_field] = '0';
        elseif (in_array($_field, ['created_at', 'updated_at'])) $defaults[$_field] = 'NOW()';
        else                                                      $defaults[$_field] = "''";
    }
}
unset($_cart_res, $_field, $_info);
