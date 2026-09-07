<?php
// dashboard_user_sop.php - Panel de administración de estaciones (roles 4,5,9)
require_once 'config.php';

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Sat, 26 Jul 1997 05:00:00 GMT");

if (!esUsuario() || !in_array((int)$_SESSION['user_rol'], [4, 5, 9], true)) {
    redirigir('login.php');
}

$col_nombre   = $MP_SITE['nombre'] ?? 'site';
$col_email    = $MP_SITE['email'] ?? null;
$col_telefono = $MP_SITE['telefono'] ?? null;
$col_password = $MP_SITE['password'] ?? null;
$col_site     = $MP_SITE['site'] ?? 'site';

$select_fields = ["{$col_site} as site"];
$select_fields[] = ($col_nombre && $col_nombre !== 'site')
    ? "{$col_nombre} as nombre"
    : "{$col_site} as nombre";
if ($col_email) {
    $select_fields[] = "{$col_email} as email";
}
if ($col_telefono) {
    $select_fields[] = "{$col_telefono} as telefono";
}

$sql_sites = "SELECT " . implode(', ', $select_fields) . " FROM sites WHERE {$col_site} != 9999 ORDER BY {$col_site}";
$all_sites = $conn_mp->query($sql_sites)->fetch_all(MYSQLI_ASSOC);

foreach ($all_sites as &$s) {
    $stmt = $conn_iot->prepare("SELECT COUNT(*) as total FROM Dispositivos WHERE site = ?");
    $stmt->bind_param("i", $s['site']);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $s['num_dispositivos'] = $res['total'] ?? 0;
    $stmt->close();
}
unset($s);

$filter_site = isset($_GET['site']) ? intval($_GET['site']) : 0;
$search = trim($_GET['search'] ?? '');

$filtered_sites = array_filter($all_sites, function ($s) use ($filter_site, $search) {
    if ($filter_site && (int)$s['site'] !== $filter_site) {
        return false;
    }
    if ($search !== '') {
        $match = stripos((string)$s['site'], $search) !== false
            || stripos((string)$s['nombre'], $search) !== false
            || (isset($s['email']) && stripos((string)$s['email'], $search) !== false);
        if (!$match) {
            return false;
        }
    }
    return true;
});

$selected_site = isset($_GET['site_detalle']) ? intval($_GET['site_detalle']) : 0;
$mensaje = isset($_GET['mensaje']) ? trim((string)$_GET['mensaje']) : '';
$error = isset($_GET['error']) ? trim((string)$_GET['error']) : '';

/**
 * Redirige al detalle de la estación preservando filtros.
 */
function _redirigirDetalleEstacion(int $site_id, string $mensaje = '', string $error = ''): void {
    $params = array_filter([
        'site_detalle' => $site_id,
        'site' => isset($_GET['site']) ? intval($_GET['site']) : null,
        'search' => trim($_GET['search'] ?? ''),
        'mensaje' => $mensaje,
        'error' => $error,
    ], static fn($v) => $v !== null && $v !== '' && $v !== 0);
    header('Location: dashboard_user_sop.php?' . http_build_query($params));
    exit;
}

// ====================== ACCIONES POST ======================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $site_id = intval($_POST['site_id'] ?? 0);

    if (!verificarTokenCSRF($_POST['csrf_token'] ?? '')) {
        _redirigirDetalleEstacion($site_id > 0 ? $site_id : $selected_site, '', 'Error de seguridad. Recargue la página.');
    }

    if ($site_id <= 0) {
        $error = 'Estación inválida';
    } elseif ($action === 'update_site') {
        $estacion = obtenerEstacionPorId($site_id);
        if (!$estacion) {
            _redirigirDetalleEstacion($site_id, '', 'Estación no encontrada');
        }

        $email = trim($_POST['email'] ?? '');
        $telefono = trim($_POST['telefono'] ?? '');
        $nombre = trim($_POST['nombre'] ?? (string)($estacion['nombre'] ?? $site_id));

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            _redirigirDetalleEstacion($site_id, '', 'Email inválido');
        }

        $update_fields = [];
        $params = [];
        $types = '';

        if ($col_nombre && $col_nombre !== 'site' && $nombre !== '') {
            $update_fields[] = "{$col_nombre} = ?";
            $params[] = $nombre;
            $types .= 's';
        }
        if ($col_email) {
            $update_fields[] = "{$col_email} = ?";
            $params[] = $email;
            $types .= 's';
        }
        if ($col_telefono) {
            $update_fields[] = "{$col_telefono} = ?";
            $params[] = $telefono;
            $types .= 's';
        }

        if (empty($update_fields)) {
            _redirigirDetalleEstacion($site_id, '', 'No hay campos editables disponibles');
        }

        $sql = "UPDATE sites SET " . implode(', ', $update_fields) . " WHERE {$col_site} = ?";
        $params[] = $site_id;
        $types .= 'i';
        $stmt = $conn_mp->prepare($sql);
        if (!$stmt) {
            _redirigirDetalleEstacion($site_id, '', 'Error al preparar la actualización');
        }
        $stmt->bind_param($types, ...$params);
        if (!$stmt->execute()) {
            $stmt->close();
            _redirigirDetalleEstacion($site_id, '', 'Error al actualizar la estación');
        }
        $stmt->close();

        $password_hash = '';
        if ($col_password) {
            $stmt_p = $conn_mp->prepare("SELECT {$col_password} AS password FROM sites WHERE {$col_site} = ? LIMIT 1");
            if ($stmt_p) {
                $stmt_p->bind_param('i', $site_id);
                $stmt_p->execute();
                $password_hash = (string)($stmt_p->get_result()->fetch_assoc()['password'] ?? '');
                $stmt_p->close();
            }
        }

        sincronizarSiteConCarteles(
            $site_id,
            $nombre !== '' ? $nombre : (string)$site_id,
            $email,
            $telefono,
            $password_hash
        );

        _redirigirDetalleEstacion($site_id, 'Datos de la estación actualizados correctamente');
    } elseif ($action === 'assign_password') {
        $new_password = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        $notificar = isset($_POST['notificar_email']);

        if ($new_password === '' || $confirm === '') {
            _redirigirDetalleEstacion($site_id, '', 'Complete la nueva clave y su confirmación');
        }
        if ($new_password !== $confirm) {
            _redirigirDetalleEstacion($site_id, '', 'Las claves no coinciden');
        }

        $resultado = actualizarPasswordEstacion($site_id, $new_password);
        if (empty($resultado['ok'])) {
            _redirigirDetalleEstacion($site_id, '', $resultado['error'] ?? 'No se pudo asignar la clave');
        }

        $msg = 'Clave de acceso asignada correctamente';
        if ($notificar) {
            $email = trim((string)($resultado['email'] ?? ''));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                _redirigirDetalleEstacion($site_id, $msg . '. No se envió mail: casilla inválida o vacía.');
            }
            if (enviarEmailClaveAsignadaEstacion($email, $site_id, $new_password, (string)($resultado['nombre'] ?? ''))) {
                $msg .= '. Se notificó a ' . $email;
            } else {
                $msg .= '. La clave se guardó, pero falló el envío del mail';
            }
        }

        _redirigirDetalleEstacion($site_id, $msg);
    } elseif ($action === 'send_reset_email') {
        $resultado = enviarBlanqueoPasswordEstacion($site_id);
        if (empty($resultado['ok'])) {
            _redirigirDetalleEstacion($site_id, '', $resultado['error'] ?? 'No se pudo enviar el blanqueo');
        }
        _redirigirDetalleEstacion(
            $site_id,
            'Se envió el enlace de blanqueo a ' . ($resultado['email'] ?? 'la casilla registrada')
        );
    } else {
        _redirigirDetalleEstacion($site_id > 0 ? $site_id : $selected_site, '', 'Acción no válida');
    }
}

// Recargar detalle después de posibles updates vía redirect/GET
$selected_site_data = null;
foreach ($filtered_sites as $s) {
    if ((int)$s['site'] === $selected_site) {
        $selected_site_data = $s;
        break;
    }
}
if (!$selected_site_data && $selected_site > 0) {
    $selected_site_data = obtenerEstacionPorId($selected_site);
}
if ($selected_site_data) {
    $stmt = $conn_iot->prepare("SELECT MAC, Producto, Descripcion, firmware, Tiempo FROM Dispositivos WHERE site = ?");
    $stmt->bind_param("i", $selected_site);
    $stmt->execute();
    $selected_site_data['dispositivos'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$usuarios = $conn_clientes->query(
    "SELECT id, Nombre, Usuario, Email, DNI, rol, Petrolera, email_verified FROM Usuarios ORDER BY id"
)->fetch_all(MYSQLI_ASSOC);

include 'header.php';
?>
<meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
<meta http-equiv="Pragma" content="no-cache">
<meta http-equiv="Expires" content="0">
<style>
    body { background-color: #121212; color: #fff; }
    .dashboard-container { max-width: 100% !important; padding-left: 5% !important; padding-right: 5% !important; }
    .stations-table { background-color: #1e1e1e; border-radius: 12px; width: 100%; white-space: nowrap; }
    .stations-table th { background-color: #121212; color: #ffc107; border-bottom: 2px solid #ffc107; padding: 12px; }
    .stations-table td { padding: 12px; vertical-align: middle; }
    .stations-table tr { cursor: pointer; transition: background-color 0.2s; }
    .stations-table tr.active { background-color: #2a2a2a; border-left: 3px solid #ffc107; }
    .filter-card { background-color: #1e1e1e; border-radius: 12px; padding: 20px; margin-bottom: 20px; }
    .card.bg-dark { background-color: #1e1e1e; }
    .section-title { color: #ffc107; font-size: 0.95rem; font-weight: 700; margin-bottom: 12px; }
    .hint { color: #9aa3af; font-size: 0.85rem; }
</style>
<div class="dashboard-container">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <h2><i class="bi bi-building-gear"></i> Gestión de Estaciones</h2>
        <div>
            <a href="dashboard_sop.php" class="btn btn-outline-info me-2">
                <i class="bi bi-hdd-stack"></i> Dispositivos
            </a>
            <a href="reporte_transacciones_admin.php<?php echo $selected_site > 0 ? '?site_sel=' . $selected_site : ''; ?>"
               class="btn btn-outline-warning me-2">
                <i class="bi bi-file-text"></i> Reporte de Transacciones
            </a>
            <button type="button" class="btn btn-outline-warning me-2" data-bs-toggle="modal" data-bs-target="#userManagerModal">
                <i class="bi bi-people"></i> Usuarios
            </button>
            <a href="logout.php" class="btn btn-outline-warning"><i class="bi bi-box-arrow-right"></i> Salir</a>
        </div>
    </div>

    <?php if ($mensaje): ?><div class="alert alert-success"><?php echo htmlspecialchars($mensaje); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <div class="filter-card">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label>N° Estación</label>
                <input type="text" name="site" class="form-control" value="<?php echo htmlspecialchars((string)$filter_site); ?>" placeholder="Número">
            </div>
            <div class="col-md-4">
                <label>Buscar</label>
                <input type="text" name="search" class="form-control" value="<?php echo htmlspecialchars($search); ?>" placeholder="Nombre o email">
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-warning w-100">Filtrar</button>
            </div>
        </form>
    </div>

    <?php if ($selected_site_data): ?>
    <div class="row mb-4">
        <div class="col-lg-6 mb-3">
            <div class="card bg-dark h-100">
                <div class="card-header text-warning">
                    <h5 class="mb-0">
                        Estación <?php echo (int)$selected_site_data['site']; ?>
                        — <?php echo htmlspecialchars((string)$selected_site_data['nombre']); ?>
                    </h5>
                </div>
                <div class="card-body">
                    <div class="section-title"><i class="bi bi-pencil-square"></i> Editar datos de la estación</div>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generarTokenCSRF()); ?>">
                        <input type="hidden" name="action" value="update_site">
                        <input type="hidden" name="site_id" value="<?php echo (int)$selected_site_data['site']; ?>">

                        <div class="mb-3">
                            <label class="form-label">N° Estación</label>
                            <input type="text" class="form-control" value="<?php echo (int)$selected_site_data['site']; ?>" disabled>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Nombre</label>
                            <input type="text" name="nombre" class="form-control"
                                   value="<?php echo htmlspecialchars((string)$selected_site_data['nombre']); ?>"
                                   <?php echo (!$col_nombre || $col_nombre === 'site') ? 'disabled' : ''; ?>>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Casilla / Email</label>
                            <input type="email" name="email" class="form-control"
                                   value="<?php echo htmlspecialchars((string)($selected_site_data['email'] ?? '')); ?>"
                                   <?php echo $col_email ? '' : 'disabled'; ?>>
                            <div class="hint">Se usa para blanqueo de clave y notificaciones.</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Teléfono</label>
                            <input type="text" name="telefono" class="form-control"
                                   value="<?php echo htmlspecialchars((string)($selected_site_data['telefono'] ?? '')); ?>"
                                   <?php echo $col_telefono ? '' : 'disabled'; ?>>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save"></i> Guardar datos
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-6 mb-3">
            <div class="card bg-dark h-100">
                <div class="card-header text-warning">
                    <h5 class="mb-0"><i class="bi bi-key"></i> Clave de acceso</h5>
                </div>
                <div class="card-body">
                    <div class="section-title">1) Blanqueo por email</div>
                    <p class="hint mb-3">
                        Envía un enlace a la casilla registrada para que el cliente cree su nueva clave.
                    </p>
                    <form method="POST" class="mb-4"
                          onsubmit="return confirm('¿Enviar enlace de blanqueo a la casilla registrada?');">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generarTokenCSRF()); ?>">
                        <input type="hidden" name="action" value="send_reset_email">
                        <input type="hidden" name="site_id" value="<?php echo (int)$selected_site_data['site']; ?>">
                        <button type="submit" class="btn btn-outline-info"
                            <?php echo empty($selected_site_data['email']) ? 'disabled' : ''; ?>>
                            <i class="bi bi-envelope-paper"></i>
                            Enviar blanqueo a
                            <?php echo htmlspecialchars((string)($selected_site_data['email'] ?? 'sin casilla')); ?>
                        </button>
                    </form>

                    <hr class="border-secondary">

                    <div class="section-title mt-3">2) Asignar clave como soporte</div>
                    <p class="hint mb-3">
                        Define una clave temporal para simplificarle el acceso al cliente.
                    </p>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generarTokenCSRF()); ?>">
                        <input type="hidden" name="action" value="assign_password">
                        <input type="hidden" name="site_id" value="<?php echo (int)$selected_site_data['site']; ?>">
                        <div class="mb-3">
                            <label class="form-label">Nueva clave</label>
                            <input type="password" name="new_password" class="form-control" autocomplete="new-password" minlength="6" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Confirmar clave</label>
                            <input type="password" name="confirm_password" class="form-control" autocomplete="new-password" minlength="6" required>
                        </div>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" value="1" id="notificar_email" name="notificar_email"
                                <?php echo empty($selected_site_data['email']) ? 'disabled' : 'checked'; ?>>
                            <label class="form-check-label" for="notificar_email">
                                Notificar la clave por email a la casilla registrada
                            </label>
                        </div>
                        <button type="submit" class="btn btn-warning"
                                onclick="return confirm('¿Asignar esta nueva clave de acceso a la estación?');">
                            <i class="bi bi-shield-lock"></i> Asignar clave
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="card bg-dark">
                <div class="card-header text-warning"><h5 class="mb-0">Dispositivos</h5></div>
                <div class="card-body">
                    <?php if (empty($selected_site_data['dispositivos'])): ?>
                        <div class="alert alert-info mb-0">No hay dispositivos</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-dark table-sm mb-0">
                                <thead><tr><th>MAC</th><th>Producto</th><th>Firmware</th></tr></thead>
                                <tbody>
                                    <?php foreach ($selected_site_data['dispositivos'] as $d): ?>
                                    <tr>
                                        <td><code><?php echo htmlspecialchars((string)$d['MAC']); ?></code></td>
                                        <td><?php echo htmlspecialchars((string)($d['Producto'] ?? '')); ?></td>
                                        <td><?php echo htmlspecialchars((string)($d['firmware'] ?? '')); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table stations-table">
            <thead>
                <tr class="text-center">
                    <th>Site</th>
                    <th>Nombre</th>
                    <th>Email</th>
                    <th>Teléfono</th>
                    <th>Dispositivos</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($filtered_sites as $s): ?>
                <?php
                    $click_params = array_filter([
                        'site_detalle' => (int)$s['site'],
                        'site' => $filter_site ?: null,
                        'search' => $search !== '' ? $search : null,
                    ]);
                    $click_url = '?' . http_build_query($click_params);
                ?>
                <tr class="text-center <?php echo ($selected_site == $s['site']) ? 'active' : ''; ?>"
                    onclick="window.location.href='<?php echo htmlspecialchars($click_url); ?>'">
                    <td><?php echo (int)$s['site']; ?></td>
                    <td><?php echo htmlspecialchars((string)$s['nombre']); ?></td>
                    <td><?php echo htmlspecialchars((string)($s['email'] ?? '')); ?></td>
                    <td><?php echo htmlspecialchars((string)($s['telefono'] ?? '')); ?></td>
                    <td><?php echo (int)$s['num_dispositivos']; ?></td>
                    <td>
                        <a class="btn btn-sm btn-outline-warning" href="<?php echo htmlspecialchars($click_url); ?>"
                           onclick="event.stopPropagation();">
                            Gestionar
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="userManagerModal" tabindex="-1">
    <div class="modal-dialog modal-xl"><div class="modal-content bg-dark text-white">
        <div class="modal-header">
            <h5>Usuarios</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <div class="d-flex justify-content-between mb-3">
                <input type="text" id="userSearchInput" class="form-control w-50" placeholder="Buscar...">
                <button type="button" class="btn btn-success" onclick="openCreateUserModal()">Nuevo usuario</button>
            </div>
            <table class="table table-dark" id="usersTable">
                <thead>
                    <tr>
                        <th>ID</th><th>Nombre</th><th>Usuario</th><th>Email</th>
                        <th>DNI</th><th>Rol</th><th>Verificado</th><th>Acciones</th>
                    </tr>
                </thead>
                <tbody id="usersTableBody"></tbody>
            </table>
        </div>
    </div></div>
</div>

<script>
let allUsers = <?php echo json_encode($usuarios, JSON_UNESCAPED_UNICODE); ?>;
function renderUsersTable(users) {
    const tbody = document.getElementById('usersTableBody');
    tbody.innerHTML = '';
    users.forEach(u => {
        const row = tbody.insertRow();
        row.insertCell(0).innerText = u.id;
        row.insertCell(1).innerText = u.Nombre;
        row.insertCell(2).innerText = u.Usuario;
        row.insertCell(3).innerText = u.Email;
        row.insertCell(4).innerText = u.DNI;
        row.insertCell(5).innerText = `${u.rol} - ${getRolNombre(u.rol)}`;
        row.insertCell(6).innerHTML = u.email_verified ? '<span class="text-success">Sí</span>' : '<span class="text-danger">No</span>';
        const actions = row.insertCell(7);
        actions.innerHTML = `<button class="btn btn-sm btn-warning" onclick="editUser(${u.id})">✏️</button>
                             <button class="btn btn-sm btn-info" onclick="resetUserPassword(${u.id})">📧</button>
                             <button class="btn btn-sm btn-danger" onclick="deleteUser(${u.id})">🗑️</button>`;
    });
}
function getRolNombre(rol) { return {1:'Usuario',4:'Petrolera',5:'Técnico',9:'Soporte'}[rol]||'?'; }
function openCreateUserModal() { alert('Función por implementar.'); }
function editUser(id) { alert('Función por implementar.'); }
function resetUserPassword(id) { alert('Función por implementar.'); }
function deleteUser(id) { alert('Función por implementar.'); }
document.getElementById('userSearchInput').addEventListener('keyup', function() {
    const term = this.value.toLowerCase();
    renderUsersTable(allUsers.filter(u =>
        (u.Nombre || '').toLowerCase().includes(term) ||
        (u.Email || '').toLowerCase().includes(term)
    ));
});
renderUsersTable(allUsers);
</script>
<?php include 'footer.php'; ?>
