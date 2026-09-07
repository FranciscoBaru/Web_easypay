<?php
/**
 * includes/functions.php — Funciones de negocio reutilizables
 */

// ==================== ESTACIONES ====================
function obtenerSites(): array {
    global $conn_mp, $MP_SITE;
    $fields = ["{$MP_SITE['site']} as site", "{$MP_SITE['nombre']} as nombre"];
    if ($MP_SITE['email'])    $fields[] = "{$MP_SITE['email']} as email";
    if ($MP_SITE['telefono']) $fields[] = "{$MP_SITE['telefono']} as telefono";
    $sql    = "SELECT " . implode(',', $fields) . " FROM sites ORDER BY {$MP_SITE['site']}";
    $result = $conn_mp->query($sql);
    return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
}

function obtenerEstacionPorId(int $site_id): ?array {
    global $conn_mp, $MP_SITE;
    $fields = ["{$MP_SITE['site']} as site", "{$MP_SITE['nombre']} as nombre"];
    if ($MP_SITE['email'])    $fields[] = "{$MP_SITE['email']} as email";
    if ($MP_SITE['telefono']) $fields[] = "{$MP_SITE['telefono']} as telefono";
    $sql  = "SELECT " . implode(',', $fields) . " FROM sites WHERE {$MP_SITE['site']} = ?";
    $stmt = $conn_mp->prepare($sql);
    if (!$stmt) return null;
    $stmt->bind_param("i", $site_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $result ?: null;
}

function sincronizarSiteConCarteles(int $site_num, string $nombre, string $email, string $telefono, string $password_hash): bool {
    global $conn, $defaults;

    // Preferir UPDATE: evita INSERT fallido por columnas NOT NULL (ej. MAC).
    // IMPORTANTE: no usar solo ON DUPLICATE KEY si `site` no es UNIQUE.
    $stmt_upd = $conn->prepare(
        "UPDATE sites
         SET nombre = ?, email = ?, telefono = ?, password = ?, updated_at = NOW()
         WHERE site = ?"
    );
    if ($stmt_upd) {
        try {
            $stmt_upd->bind_param('ssssi', $nombre, $email, $telefono, $password_hash, $site_num);
            $stmt_upd->execute();
            $afectadas = $stmt_upd->affected_rows;
            $stmt_upd->close();
            if ($afectadas > 0) {
                return true;
            }
        } catch (Throwable $e) {
            if (isset($stmt_upd) && $stmt_upd instanceof mysqli_stmt) {
                @$stmt_upd->close();
            }
            $stmt_upd2 = $conn->prepare(
                "UPDATE sites SET nombre = ?, email = ?, telefono = ?, password = ? WHERE site = ?"
            );
            if (!$stmt_upd2) {
                error_log('EasyPay sync CARTELES UPDATE error: ' . $e->getMessage());
                return false;
            }
            try {
                $stmt_upd2->bind_param('ssssi', $nombre, $email, $telefono, $password_hash, $site_num);
                $stmt_upd2->execute();
                $afectadas = $stmt_upd2->affected_rows;
                $stmt_upd2->close();
                if ($afectadas > 0) {
                    return true;
                }
            } catch (Throwable $e2) {
                error_log('EasyPay sync CARTELES UPDATE fallback error: ' . $e2->getMessage());
                @$stmt_upd2->close();
                return false;
            }
        }
    }

    // Si no cambio filas, chequear si ya existe (valores identicos).
    $stmt_chk = $conn->prepare("SELECT site FROM sites WHERE site = ? LIMIT 1");
    if ($stmt_chk) {
        $stmt_chk->bind_param('i', $site_num);
        $stmt_chk->execute();
        $existe = (bool)$stmt_chk->get_result()->fetch_assoc();
        $stmt_chk->close();
        if ($existe) {
            return true;
        }
    }

    // INSERT inicial: completar columnas NOT NULL sin DEFAULT (MAC, Fecha, etc.).
    $columns = ['site', 'nombre', 'email', 'telefono', 'password'];
    $base_cols = $columns;
    $values = [$site_num, $nombre, $email, $telefono, $password_hash];
    $defaults_local = is_array($defaults ?? null) ? $defaults : [];

    foreach ($defaults_local as $field => $default_expr) {
        if (!in_array($field, $columns, true)) {
            $columns[] = $field;
        }
    }

    $placeholders = [];
    $params = [];
    $types = '';
    foreach ($columns as $col) {
        if (isset($defaults_local[$col]) && !in_array($col, $base_cols, true)) {
            $placeholders[] = $defaults_local[$col];
        } else {
            $placeholders[] = '?';
            $idx = array_search($col, $base_cols, true);
            if ($idx !== false) {
                $params[] = $values[$idx];
                $types .= is_int($values[$idx]) ? 'i' : 's';
            }
        }
    }

    $sql = "INSERT INTO sites (" . implode(',', $columns) . ")
            VALUES (" . implode(',', $placeholders) . ")";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log('EasyPay sync CARTELES prepare error: ' . $conn->error);
        return false;
    }
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    try {
        $result = $stmt->execute();
    } catch (Throwable $e) {
        error_log('EasyPay sync CARTELES INSERT error: ' . $e->getMessage());
        $stmt->close();
        return false;
    }
    $stmt->close();
    return $result;
}


/**
 * Actualiza la clave de acceso de una estación en MercadoPago y sincroniza CARTELES.
 */
function actualizarPasswordEstacion(int $site_id, string $password_plain): array {
    global $conn_mp, $MP_SITE;

    if ($site_id <= 0) {
        return ['ok' => false, 'error' => 'Estación inválida'];
    }
    if (strlen($password_plain) < 6) {
        return ['ok' => false, 'error' => 'La clave debe tener al menos 6 caracteres'];
    }
    if (empty($MP_SITE['password']) || empty($MP_SITE['site'])) {
        return ['ok' => false, 'error' => 'Configuración de password no disponible'];
    }

    $estacion = obtenerEstacionPorId($site_id);
    if (!$estacion) {
        return ['ok' => false, 'error' => 'Estación no encontrada'];
    }

    $hash = password_hash($password_plain, PASSWORD_DEFAULT);
    $sql = "UPDATE sites SET {$MP_SITE['password']} = ? WHERE {$MP_SITE['site']} = ?";
    $stmt = $conn_mp->prepare($sql);
    if (!$stmt) {
        return ['ok' => false, 'error' => 'No se pudo preparar la actualización'];
    }
    $stmt->bind_param('si', $hash, $site_id);
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
        return ['ok' => false, 'error' => 'No se pudo guardar la nueva clave'];
    }

    $email = (string)($estacion['email'] ?? '');
    $telefono = (string)($estacion['telefono'] ?? '');
    $nombre = (string)($estacion['nombre'] ?? $site_id);
    $sync_ok = sincronizarSiteConCarteles($site_id, $nombre, $email, $telefono, $hash);

    return [
        'ok' => true,
        'site' => $site_id,
        'nombre' => $nombre,
        'email' => $email,
        'hash' => $hash,
        'sync_ok' => $sync_ok,
    ];
}

/**
 * Envía enlace de blanqueo/recuperación a la casilla registrada de la estación.
 * Sincroniza email en CARTELES antes del envío para que el token sea válido.
 */
function enviarBlanqueoPasswordEstacion(int $site_id): array {
    global $conn_mp, $MP_SITE;

    $estacion = obtenerEstacionPorId($site_id);
    if (!$estacion) {
        return ['ok' => false, 'error' => 'Estación no encontrada'];
    }

    $email = trim((string)($estacion['email'] ?? ''));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'La estación no tiene una casilla de correo válida registrada'];
    }

    $password_hash = '';
    if (!empty($MP_SITE['password'])) {
        $stmt = $conn_mp->prepare("SELECT {$MP_SITE['password']} AS password FROM sites WHERE {$MP_SITE['site']} = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $site_id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $password_hash = (string)($row['password'] ?? '');
        }
    }

    $nombre = (string)($estacion['nombre'] ?? $site_id);
    $telefono = (string)($estacion['telefono'] ?? '');
    sincronizarSiteConCarteles($site_id, $nombre, $email, $telefono, $password_hash);

    if (!enviarEmailRecuperacionEstacion($email, $site_id)) {
        return ['ok' => false, 'error' => 'No se pudo enviar el correo de blanqueo'];
    }

    return ['ok' => true, 'email' => $email, 'site' => $site_id, 'nombre' => $nombre];
}

// ==================== DISPOSITIVOS ====================
function obtenerDispositivosPorSite(int $site_num): array {
    global $conn_iot;
    $stmt = $conn_iot->prepare("SELECT * FROM Dispositivos WHERE site = ? ORDER BY id DESC");
    if (!$stmt) return [];
    $stmt->bind_param("i", $site_num);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $result;
}

function existeMAC(string $mac): bool {
    global $conn_iot;
    $stmt = $conn_iot->prepare("SELECT id FROM Dispositivos WHERE MAC = ?");
    if (!$stmt) return false;
    $stmt->bind_param("s", $mac);
    $stmt->execute();
    $existe = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $existe;
}

function asignarDispositivo(string $mac, int $site_num): bool {
    global $conn_iot;
    $stmt = $conn_iot->prepare("UPDATE Dispositivos SET site = ?, reset = 1 WHERE MAC = ?");
    if (!$stmt) return false;
    $stmt->bind_param("is", $site_num, $mac);
    $result = $stmt->execute();
    $stmt->close();
    return $result;
}

// ==================== PROVINCIAS ====================
function obtenerProvincias(): array {
    global $conn;
    $result = $conn->query("SELECT id, nombre FROM Provincias ORDER BY nombre");
    return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
}

// ==================== UTILIDADES ====================
function sanitizarTexto(string $texto): string {
    return trim(preg_replace('/\s+/', ' ', str_replace(['"', "'", ',', '`'], ' ', $texto)));
}

function generarTokenVerificacion(): string {
    return bin2hex(random_bytes(32));
}

function formatearFechaHora(string $fecha, string $hora): string {
    return $fecha . ' ' . $hora;
}

// ==================== SOPORTE DE APLICACION ====================
function appBaseUrl(): string {
    $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
    return ($base === '.' || $base === '/') ? '' : $base;
}

function appAsset(string $path): string {
    return appBaseUrl() . '/' . ltrim($path, '/\\');
}

function formatearPrecio($precio): string {
    return number_format((float)$precio, 2, ',', '.');
}

function _tablaExiste(mysqli $conn, string $tabla): bool {
    $tabla = $conn->real_escape_string($tabla);
    $res = $conn->query("SHOW TABLES LIKE '{$tabla}'");
    return $res ? $res->num_rows > 0 : false;
}

function _columnasTabla(mysqli $conn, string $tabla): array {
    $tabla = preg_replace('/[^a-zA-Z0-9_]/', '', $tabla);
    $res = $conn->query("SHOW COLUMNS FROM `{$tabla}`");
    if (!$res) {
        return [];
    }

    $columnas = [];
    while ($row = $res->fetch_assoc()) {
        $columnas[] = $row['Field'];
    }
    $res->free();
    return $columnas;
}

function _primeraColumna(array $columnas, array $candidatas): ?string {
    foreach ($candidatas as $candidata) {
        foreach ($columnas as $columna) {
            if (strcasecmp($columna, $candidata) === 0) {
                return $columna;
            }
        }
    }
    return null;
}

function _valorColumna(array $row, array $candidatas, $default = '') {
    foreach ($candidatas as $candidata) {
        foreach ($row as $columna => $valor) {
            if (strcasecmp((string)$columna, $candidata) === 0) {
                return $valor;
            }
        }
    }
    return $default;
}

// ==================== CATALOGOS Y FORMATEO ====================
function obtenerPetroleras(): array {
    global $conn;
    $result = $conn->query("SELECT id, nombre FROM Petroleras ORDER BY nombre");
    return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
}

function obtenerNombreProducto(int $petrolera_id, $producto_id): string {
    global $conn;

    if ($producto_id === null || $producto_id === '') {
        return 'Producto sin nombre';
    }

    $tablas = ['Productos', 'productos'];
    foreach ($tablas as $tabla) {
        if (!_tablaExiste($conn, $tabla)) {
            continue;
        }

        $columnas = _columnasTabla($conn, $tabla);
        $idCol = _primeraColumna($columnas, ['id', 'idproducto', 'id_producto', 'codigo']);
        $nombreCol = _primeraColumna($columnas, ['nombre', 'Nombre', 'producto', 'Producto', 'descripcion', 'Descripcion']);
        $petroleraCol = _primeraColumna($columnas, ['petrolera_id', 'Petrolera', 'id_petrolera']);
        if (!$idCol || !$nombreCol) {
            continue;
        }

        $sql = "SELECT `{$nombreCol}` AS nombre FROM `{$tabla}` WHERE `{$idCol}` = ?";
        $types = 's';
        $params = [(string)$producto_id];
        if ($petroleraCol) {
            $sql .= " AND `{$petroleraCol}` = ?";
            $types .= 'i';
            $params[] = $petrolera_id;
        }
        $sql .= " LIMIT 1";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            continue;
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row && ($row['nombre'] ?? '') !== '') {
            return (string)$row['nombre'];
        }
    }

    return 'Producto sin nombre';
}

// ==================== CARTELES / ESTADO ====================
function obtenerCartelPorId(int $cartel_id): ?array {
    global $conn;
    $stmt = $conn->prepare("SELECT * FROM Cartel WHERE id = ? LIMIT 1");
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $cartel_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function obtenerCartelPorSite(int $site): ?array {
    global $conn;
    $stmt = $conn->prepare("SELECT * FROM Cartel WHERE site = ? ORDER BY id DESC LIMIT 1");
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $site);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function normalizarMac(string $mac): string {
    $mac = strtoupper(trim($mac));
    $hex = preg_replace('/[^A-F0-9]/', '', $mac);
    if (strlen($hex) === 12) {
        return implode(':', str_split($hex, 2));
    }
    return str_replace('-', ':', $mac);
}

function _estadoDesdeTiempo($tiempo): string {
    if ($tiempo === null || $tiempo === '') {
        return 'Error';
    }
    $timestamp = strtotime((string)$tiempo);
    if ($timestamp === false) {
        return 'OK';
    }
    return (time() - $timestamp) <= 900 ? 'OK' : 'Error';
}

function obtenerEstadoWFT(string $mac): string {
    global $conn_iot;
    $mac = normalizarMac($mac);
    $stmt = $conn_iot->prepare("SELECT Tiempo FROM Dispositivos WHERE MAC = ? LIMIT 1");
    if (!$stmt) {
        return 'Error';
    }
    $stmt->bind_param('s', $mac);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? _estadoDesdeTiempo($row['Tiempo'] ?? null) : 'Error';
}

function obtenerEstadosWFTMultiples(array $macs): array {
    global $conn_iot;
    $macsOriginales = array_values(array_unique(array_filter($macs)));
    $macsNormalizadas = array_values(array_unique(array_map('normalizarMac', $macsOriginales)));
    if (!$macsNormalizadas) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($macsNormalizadas), '?'));
    $stmt = $conn_iot->prepare("SELECT MAC, Tiempo FROM Dispositivos WHERE MAC IN ({$placeholders})");
    if (!$stmt) {
        return array_fill_keys($macsOriginales, 'Error');
    }
    $types = str_repeat('s', count($macsNormalizadas));
    $stmt->bind_param($types, ...$macsNormalizadas);
    $stmt->execute();
    $result = $stmt->get_result();

    $estadosNormalizados = array_fill_keys($macsNormalizadas, 'Error');
    while ($row = $result->fetch_assoc()) {
        $estadosNormalizados[normalizarMac($row['MAC'])] = _estadoDesdeTiempo($row['Tiempo'] ?? null);
    }
    $stmt->close();

    $estados = [];
    foreach ($macsOriginales as $macOriginal) {
        $estados[$macOriginal] = $estadosNormalizados[normalizarMac($macOriginal)] ?? 'Error';
    }
    return $estados;
}

// ==================== IP SERVICE / DATAREP ====================
function usuarioPuedeGestionarIPService(): bool {
    return esUsuario() && in_array((int)($_SESSION['user_rol'] ?? 0), [4, 5, 9], true);
}

function nombreColumnaIPService(): string {
    global $conn;
    $columnas = _columnasTabla($conn, 'Cartel');
    $columna = _primeraColumna($columnas, ['IP_Service', 'ip_service', 'IPService']);
    if ($columna) {
        return $columna;
    }

    if (@$conn->query("ALTER TABLE Cartel ADD COLUMN IP_Service TINYINT(1) NOT NULL DEFAULT 0")) {
        return 'IP_Service';
    }
    return 'IP_Service';
}

function actualizarIPServiceCartel(int $cartel_id, int $valor): array {
    global $conn, $conn_iot;

    $columna = nombreColumnaIPService();
    $valor = $valor === 1 ? 1 : 0;
    $stmt = $conn->prepare("UPDATE Cartel SET `{$columna}` = ? WHERE id = ?");
    if (!$stmt) {
        return ['ok' => false, 'error' => 'No se pudo preparar la actualizacion'];
    }
    $stmt->bind_param('ii', $valor, $cartel_id);
    $ok = $stmt->execute();
    $stmt->close();

    $cartel = obtenerCartelPorId($cartel_id);
    if ($ok && $cartel && !empty($cartel['MAC'])) {
        $mac = normalizarMac($cartel['MAC']);
        $stmtReset = $conn_iot->prepare("UPDATE Dispositivos SET reset = 1 WHERE MAC = ?");
        if ($stmtReset) {
            $stmtReset->bind_param('s', $mac);
            $stmtReset->execute();
            $stmtReset->close();
        }
    }

    return ['ok' => $ok, 'value' => $valor];
}

function _dataRepDefaults(string $mac): array {
    return [
        'Id' => 0,
        'MAC' => normalizarMac($mac),
        'deviceId' => 'ER-001',
        'repSSID' => 'Service',
        'repPassword' => 'Sopservice26',
        'repIP' => '192.10.10.1',
        'repSubnet' => '255.255.255.0',
    ];
}

function _normalizarDataRep(array $row, string $mac = ''): array {
    $defaults = _dataRepDefaults($mac !== '' ? $mac : (string)_valorColumna($row, ['MAC', 'mac'], ''));
    return array_merge($defaults, [
        'Id' => (int)_valorColumna($row, ['Id', 'id', 'ID'], $defaults['Id']),
        'MAC' => normalizarMac((string)_valorColumna($row, ['MAC', 'mac'], $defaults['MAC'])),
        'deviceId' => (string)_valorColumna($row, ['deviceId', 'device_id'], $defaults['deviceId']),
        'repSSID' => (string)_valorColumna($row, ['repSSID', 'rep_ssid'], $defaults['repSSID']),
        'repPassword' => (string)_valorColumna($row, ['repPassword', 'rep_password'], $defaults['repPassword']),
        'repIP' => (string)_valorColumna($row, ['repIP', 'rep_ip'], $defaults['repIP']),
        'repSubnet' => (string)_valorColumna($row, ['repSubnet', 'rep_subnet'], $defaults['repSubnet']),
    ]);
}

function obtenerDataRepPorMac(string $mac): ?array {
    global $conn_iot;
    $mac = normalizarMac($mac);
    if (!_tablaExiste($conn_iot, 'DataRep')) {
        return null;
    }

    $columnas = _columnasTabla($conn_iot, 'DataRep');
    $macCol = _primeraColumna($columnas, ['MAC', 'mac']);
    if (!$macCol) {
        return null;
    }

    $stmt = $conn_iot->prepare("SELECT * FROM DataRep WHERE `{$macCol}` = ? LIMIT 1");
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $mac);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? _normalizarDataRep($row, $mac) : null;
}

function asegurarDataRepParaMac(string $mac): array {
    global $conn_iot;
    $mac = normalizarMac($mac);
    $existente = obtenerDataRepPorMac($mac);
    if ($existente) {
        return $existente;
    }

    if (!_tablaExiste($conn_iot, 'DataRep')) {
        return _dataRepDefaults($mac);
    }

    $columnas = _columnasTabla($conn_iot, 'DataRep');
    $defaults = _dataRepDefaults($mac);
    $map = [
        'MAC' => ['MAC', 'mac'],
        'deviceId' => ['deviceId', 'device_id'],
        'repSSID' => ['repSSID', 'rep_ssid'],
        'repPassword' => ['repPassword', 'rep_password'],
        'repIP' => ['repIP', 'rep_ip'],
        'repSubnet' => ['repSubnet', 'rep_subnet'],
    ];

    $insertCols = [];
    $values = [];
    foreach ($map as $key => $candidatas) {
        $col = _primeraColumna($columnas, $candidatas);
        if ($col) {
            $insertCols[] = $col;
            $values[] = $defaults[$key];
        }
    }

    if ($insertCols) {
        $placeholders = implode(',', array_fill(0, count($insertCols), '?'));
        $colsSql = '`' . implode('`,`', $insertCols) . '`';
        $stmt = $conn_iot->prepare("INSERT INTO DataRep ({$colsSql}) VALUES ({$placeholders})");
        if ($stmt) {
            $types = str_repeat('s', count($values));
            $stmt->bind_param($types, ...$values);
            $stmt->execute();
            $stmt->close();
        }
    }

    return obtenerDataRepPorMac($mac) ?: _dataRepDefaults($mac);
}

function guardarDataRep(int $id, array $data): array {
    global $conn_iot;
    if ($id <= 0 || !_tablaExiste($conn_iot, 'DataRep')) {
        return ['ok' => false, 'error' => 'Registro DataRep invalido'];
    }

    if (($data['repPassword'] ?? '') !== '' && strlen((string)$data['repPassword']) < 8) {
        return ['ok' => false, 'error' => 'La contrasena debe tener al menos 8 caracteres'];
    }

    $columnas = _columnasTabla($conn_iot, 'DataRep');
    $idCol = _primeraColumna($columnas, ['Id', 'id', 'ID']);
    if (!$idCol) {
        return ['ok' => false, 'error' => 'DataRep no tiene columna ID'];
    }

    $map = [
        'deviceId' => ['deviceId', 'device_id'],
        'repSSID' => ['repSSID', 'rep_ssid'],
        'repPassword' => ['repPassword', 'rep_password'],
        'repIP' => ['repIP', 'rep_ip'],
        'repSubnet' => ['repSubnet', 'rep_subnet'],
    ];

    $sets = [];
    $values = [];
    foreach ($map as $key => $candidatas) {
        $col = _primeraColumna($columnas, $candidatas);
        if ($col && array_key_exists($key, $data)) {
            $sets[] = "`{$col}` = ?";
            $values[] = trim((string)$data[$key]);
        }
    }

    if (!$sets) {
        return ['ok' => false, 'error' => 'No hay campos validos para guardar'];
    }

    $values[] = $id;
    $types = str_repeat('s', count($values) - 1) . 'i';
    $sql = "UPDATE DataRep SET " . implode(', ', $sets) . " WHERE `{$idCol}` = ?";
    $stmt = $conn_iot->prepare($sql);
    if (!$stmt) {
        return ['ok' => false, 'error' => 'No se pudo preparar el guardado'];
    }
    $stmt->bind_param($types, ...$values);
    $ok = $stmt->execute();
    $stmt->close();

    $row = null;
    $stmtGet = $conn_iot->prepare("SELECT * FROM DataRep WHERE `{$idCol}` = ? LIMIT 1");
    if ($stmtGet) {
        $stmtGet->bind_param('i', $id);
        $stmtGet->execute();
        $row = $stmtGet->get_result()->fetch_assoc();
        $stmtGet->close();
    }

    return ['ok' => $ok, 'datarep' => $row ? _normalizarDataRep($row) : ['Id' => $id] + $data];
}

function registrarLog(string $tabla, string $campo, $valor_anterior, $valor_nuevo, string $usuario): bool {
    global $conn_clientes;
    if (!_tablaExiste($conn_clientes, 'log_cambios')) {
        return false;
    }

    $columnas = _columnasTabla($conn_clientes, 'log_cambios');
    $data = [
        'usuario' => $usuario,
        'tabla' => $tabla,
        'campo' => $campo,
        'valor_anterior' => $valor_anterior === null ? null : (string)$valor_anterior,
        'valor_nuevo' => $valor_nuevo === null ? null : (string)$valor_nuevo,
    ];

    $cols = [];
    $values = [];
    foreach ($data as $col => $value) {
        $columnaReal = _primeraColumna($columnas, [$col]);
        if ($columnaReal) {
            $cols[] = $columnaReal;
            $values[] = $value;
        }
    }

    if (!$cols) {
        return false;
    }

    $placeholders = implode(',', array_fill(0, count($cols), '?'));
    $colsSql = '`' . implode('`,`', $cols) . '`';
    $stmt = $conn_clientes->prepare("INSERT INTO log_cambios ({$colsSql}) VALUES ({$placeholders})");
    if (!$stmt) {
        return false;
    }
    $types = str_repeat('s', count($values));
    $stmt->bind_param($types, ...$values);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}
