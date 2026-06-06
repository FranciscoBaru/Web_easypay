<?php
// dashboard_user_sop.php - Panel de administración (roles 4,5,9) - easypay
require_once 'config.php';

// Cabeceras para NO cachear (evitar problemas de sesión y datos antiguos)
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Sat, 26 Jul 1997 05:00:00 GMT");

if (!esUsuario() || !in_array($_SESSION['user_rol'], [4,5,9])) {
    redirigir('login.php');
}

// ====================== DETECTAR COLUMNAS DE LA TABLA sites ======================
$columnas_sites = [];
$result = $conn_mp->query("SHOW COLUMNS FROM sites");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $columnas_sites[] = $row['Field'];
    }
    $result->free();
}
// Columnas mínimas que esperamos (site, email, telefono, password)
// Si no existe 'nombre', usamos 'site' como identificador o una columna alternativa
$col_nombre = in_array('nombre', $columnas_sites) ? 'nombre' : (in_array('name', $columnas_sites) ? 'name' : 'site');
$col_email = in_array('email', $columnas_sites) ? 'email' : 'mail';
$col_telefono = in_array('telefono', $columnas_sites) ? 'telefono' : (in_array('phone', $columnas_sites) ? 'phone' : '');
$col_password = in_array('password', $columnas_sites) ? 'password' : 'pass';

// Construir consulta dinámica
$select_fields = ["site"];
if ($col_nombre != 'site') $select_fields[] = "$col_nombre as nombre";
else $select_fields[] = "site as nombre";
if ($col_email) $select_fields[] = "$col_email as email";
if ($col_telefono) $select_fields[] = "$col_telefono as telefono";
$sql_sites = "SELECT " . implode(', ', $select_fields) . " FROM sites WHERE site != 9999 ORDER BY site";
$all_sites = $conn_mp->query($sql_sites)->fetch_all(MYSQLI_ASSOC);

// Enriquecer con número de dispositivos
foreach ($all_sites as &$s) {
    $stmt = $conn_iot->prepare("SELECT COUNT(*) as total FROM Dispositivos WHERE site = ?");
    $stmt->bind_param("i", $s['site']);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $s['num_dispositivos'] = $res['total'] ?? 0;
    $stmt->close();
}
unset($s);

// Filtros
$filter_site = isset($_GET['site']) ? intval($_GET['site']) : 0;
$search = trim($_GET['search'] ?? '');

$filtered_sites = array_filter($all_sites, function($s) use ($filter_site, $search) {
    if ($filter_site && $s['site'] != $filter_site) return false;
    if ($search) {
        $match = stripos((string)$s['site'], $search) !== false ||
                 stripos($s['nombre'], $search) !== false ||
                 (isset($s['email']) && stripos($s['email'], $search) !== false);
        if (!$match) return false;
    }
    return true;
});

// Estación seleccionada
$selected_site = isset($_GET['site_detalle']) ? intval($_GET['site_detalle']) : 0;
$selected_site_data = null;
foreach ($filtered_sites as $s) {
    if ($s['site'] == $selected_site) {
        $selected_site_data = $s;
        $stmt = $conn_iot->prepare("SELECT MAC, Producto, Descripcion, firmware, Tiempo FROM Dispositivos WHERE site = ?");
        $stmt->bind_param("i", $selected_site);
        $stmt->execute();
        $selected_site_data['dispositivos'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        break;
    }
}

// Procesar actualización de estación
$mensaje = $error = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'update_site') {
    if (!verificarTokenCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Error de seguridad';
    } else {
        $site_id = intval($_POST['site_id']);
        $email = trim($_POST['email']);
        $telefono = trim($_POST['telefono']);
        $new_password = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $update_fields = [];
        $params = [];
        $types = '';

        if ($email !== '') {
            $update_fields[] = "$col_email = ?";
            $params[] = $email;
            $types .= 's';
        }
        if ($telefono !== '' && $col_telefono) {
            $update_fields[] = "$col_telefono = ?";
            $params[] = $telefono;
            $types .= 's';
        }
        if (!empty($new_password)) {
            if ($new_password !== $confirm) $error = 'Las contraseñas no coinciden';
            elseif (strlen($new_password) < 6) $error = 'Mínimo 6 caracteres';
            else {
                $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
                $update_fields[] = "$col_password = ?";
                $params[] = $new_hash;
                $types .= 's';
            }
        }

        if (empty($error) && !empty($update_fields)) {
            $sql = "UPDATE sites SET " . implode(', ', $update_fields) . " WHERE site = ?";
            $params[] = $site_id;
            $types .= 'i';
            $stmt = $conn_mp->prepare($sql);
            $stmt->bind_param($types, ...$params);
            if ($stmt->execute()) {
                // Sincronizar con CARTELES.sites
                $nombre = $selected_site_data['nombre'] ?? '';
                $password_hash = isset($new_hash) ? $new_hash : '';
                if (!$password_hash) {
                    $stmt_p = $conn_mp->prepare("SELECT $col_password FROM sites WHERE site = ?");
                    $stmt_p->bind_param("i", $site_id);
                    $stmt_p->execute();
                    $password_hash = $stmt_p->get_result()->fetch_assoc()[$col_password] ?? '';
                    $stmt_p->close();
                }
                $stmt_sync = $conn->prepare("INSERT INTO sites (site, nombre, email, telefono, password, updated_at) VALUES (?, ?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE nombre=VALUES(nombre), email=VALUES(email), telefono=VALUES(telefono), password=VALUES(password), updated_at=NOW()");
                $stmt_sync->bind_param("issss", $site_id, $nombre, $email, $telefono, $password_hash);
                $stmt_sync->execute();
                $stmt_sync->close();

                $mensaje = "Estación actualizada correctamente";
                header("Location: dashboard_user_sop.php?mensaje=" . urlencode($mensaje) . "&site_detalle=$site_id");
                exit;
            } else {
                $error = "Error al actualizar: " . $stmt->error;
            }
            $stmt->close();
        } elseif (empty($error)) {
            $mensaje = "No se realizaron cambios";
        }
    }
}

// Gestión de usuarios (simplificada, puedes expandir)
$usuarios = $conn_clientes->query("SELECT id, Nombre, Usuario, Email, DNI, rol, Petrolera, email_verified FROM Usuarios ORDER BY id")->fetch_all(MYSQLI_ASSOC);

include 'header.php';
?>
<!-- Meta tags para evitar caché -->
<meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
<meta http-equiv="Pragma" content="no-cache">
<meta http-equiv="Expires" content="0">
<style>
    /* mismos estilos que antes */
    body { background-color: #121212; color: #fff; }
    .dashboard-container { max-width: 100% !important; padding-left: 5% !important; padding-right: 5% !important; }
    .stations-table { background-color: #1e1e1e; border-radius: 12px; width: 100%; white-space: nowrap; }
    .stations-table th { background-color: #121212; color: #ffc107; border-bottom: 2px solid #ffc107; padding: 12px; }
    .stations-table td { padding: 12px; vertical-align: middle; }
    .stations-table tr { cursor: pointer; transition: background-color 0.2s; }
    .stations-table tr.active { background-color: #2a2a2a; border-left: 3px solid #ffc107; }
    .filter-card { background-color: #1e1e1e; border-radius: 12px; padding: 20px; margin-bottom: 20px; }
    .card.bg-dark { background-color: #1e1e1e; }
</style>
<div class="dashboard-container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="bi bi-headset"></i> Panel de Administración</h2>
        <div>
            <a href="reporte_transacciones_admin.php<?php echo $selected_site > 0 ? '?site_sel='.$selected_site : ''; ?>"
               class="btn btn-outline-warning me-2">
                <i class="bi bi-file-text"></i> Reporte de Transacciones
            </a>
            <button type="button" class="btn btn-outline-warning me-2" data-bs-toggle="modal" data-bs-target="#userManagerModal"><i class="bi bi-people"></i> Usuarios</button>
            <a href="logout.php" class="btn btn-outline-warning"><i class="bi bi-box-arrow-right"></i> Salir</a>
        </div>
    </div>

    <?php if ($mensaje): ?><div class="alert alert-success"><?php echo htmlspecialchars($mensaje); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <!-- Filtros -->
    <div class="filter-card">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-4"><label>N° Estación</label><input type="text" name="site" class="form-control" value="<?php echo htmlspecialchars($filter_site); ?>" placeholder="Número"></div>
            <div class="col-md-4"><label>Buscar</label><input type="text" name="search" class="form-control" value="<?php echo htmlspecialchars($search); ?>" placeholder="Nombre o email"></div>
            <div class="col-md-4"><button type="submit" class="btn btn-warning w-100">Filtrar</button></div>
        </form>
    </div>

    <!-- Detalle estación -->
    <?php if ($selected_site_data): ?>
    <div class="row mb-4">
        <div class="col-md-6">
            <div class="card bg-dark">
                <div class="card-header text-warning"><h5>Estación <?php echo $selected_site_data['site']; ?> - <?php echo htmlspecialchars($selected_site_data['nombre']); ?></h5></div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo generarTokenCSRF(); ?>">
                        <input type="hidden" name="action" value="update_site">
                        <input type="hidden" name="site_id" value="<?php echo $selected_site_data['site']; ?>">
                        <div class="mb-3"><label>Email</label><input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($selected_site_data['email'] ?? ''); ?>"></div>
                        <div class="mb-3"><label>Teléfono</label><input type="text" name="telefono" class="form-control" value="<?php echo htmlspecialchars($selected_site_data['telefono'] ?? ''); ?>"></div>
                        <hr>
                        <div class="mb-3"><label>Nueva contraseña</label><input type="password" name="new_password" class="form-control" autocomplete="new-password"></div>
                        <div class="mb-3"><label>Confirmar</label><input type="password" name="confirm_password" class="form-control" autocomplete="new-password"></div>
                        <button type="submit" class="btn btn-primary">Guardar cambios</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card bg-dark">
                <div class="card-header text-warning"><h5>Dispositivos</h5></div>
                <div class="card-body">
                    <?php if (empty($selected_site_data['dispositivos'])): ?>
                        <div class="alert alert-info">No hay dispositivos</div>
                    <?php else: ?>
                        <table class="table table-dark table-sm">
                            <thead><tr><th>MAC</th><th>Producto</th><th>Firmware</th></tr></thead>
                            <tbody>
                                <?php foreach ($selected_site_data['dispositivos'] as $d): ?>
                                <tr><td><code><?php echo htmlspecialchars($d['MAC']); ?></code></td><td><?php echo $d['Producto']; ?></td><td><?php echo $d['firmware']; ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Tabla de estaciones -->
    <div class="table-responsive">
        <table class="table stations-table">
            <thead><tr class="text-center"><th>Site</th><th>Nombre</th><th>Email</th><th>Teléfono</th><th>Dispositivos</th></tr></thead>
            <tbody>
                <?php foreach ($filtered_sites as $s): ?>
                <tr class="text-center <?php echo ($selected_site == $s['site']) ? 'active' : ''; ?>" 
                    onclick="window.location.href='?site_detalle=<?php echo $s['site']; ?>&<?php echo http_build_query(array_filter(['site'=>$filter_site, 'search'=>$search])); ?>'">
                    <td><?php echo $s['site']; ?></td>
                    <td><?php echo htmlspecialchars($s['nombre']); ?></td>
                    <td><?php echo htmlspecialchars($s['email'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($s['telefono'] ?? ''); ?></td>
                    <td><?php echo $s['num_dispositivos']; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal de usuarios (básico) -->
<div class="modal fade" id="userManagerModal" tabindex="-1">
    <div class="modal-dialog modal-xl"><div class="modal-content bg-dark text-white">
        <div class="modal-header"><h5>Usuarios</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="d-flex justify-content-between mb-3">
                <input type="text" id="userSearchInput" class="form-control w-50" placeholder="Buscar...">
                <button type="button" class="btn btn-success" onclick="openCreateUserModal()">Nuevo usuario</button>
            </div>
            <table class="table table-dark" id="usersTable"><thead><tr><th>ID</th><th>Nombre</th><th>Usuario</th><th>Email</th><th>DNI</th><th>Rol</th><th>Verificado</th><th>Acciones</th></tr></thead><tbody id="usersTableBody"></tbody></table>
        </div>
    </div></div>
</div>

<script>
let allUsers = <?php echo json_encode($usuarios); ?>;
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
function openCreateUserModal() { alert('Función por implementar. Puedes copiar el código del proyecto anterior.'); }
function editUser(id) { alert('Función por implementar.'); }
function resetUserPassword(id) { alert('Función por implementar.'); }
function deleteUser(id) { alert('Función por implementar.'); }
document.getElementById('userSearchInput').addEventListener('keyup', function() {
    const term = this.value.toLowerCase();
    renderUsersTable(allUsers.filter(u => u.Nombre.toLowerCase().includes(term) || u.Email.toLowerCase().includes(term)));
});
renderUsersTable(allUsers);
</script>
<?php include 'footer.php'; ?>