<?php
// dashboard_user_dispositivos.php - Dispositivos de las estaciones del usuario (rol=1)
require_once __DIR__ . '/config.php';

if (!esUsuario() || $_SESSION['user_rol'] != 1) {
    redirigir('login.php');
}

$user_dni = $_SESSION['user_dni'];
$mensaje = '';
$error = '';

// Mapeo de tipo a nombre de dispositivo (para el modal)
$tipos_dispositivo = [
    1 => 'Aspiradora',
    2 => 'Dispenser agua caliente',
    3 => 'Acceso sanitarios',
    4 => 'Poste Inflado',
    5 => 'Cartel de precios'
];

// Obtener las estaciones del usuario (activas)
$mis_sites = [];
$sql_mis_sites = "SELECT apies FROM Relaciones WHERE DNI = ? AND estado = 0 ORDER BY apies";
$stmt = $conn_clientes->prepare($sql_mis_sites);
if ($stmt) {
    $stmt->bind_param("s", $user_dni);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $mis_sites[] = $row['apies'];
    }
    $stmt->close();
}
if (empty($mis_sites)) {
    // No tiene estaciones asociadas
    include 'header.php';
    echo '<div class="container"><div class="alert alert-warning">No tiene estaciones asociadas. Contacte al administrador.</div></div>';
    include 'footer.php';
    exit;
}

// Lista de sitios para el filtro (solo los suyos)
$sites_list = [];
$placeholders = implode(',', array_fill(0, count($mis_sites), '?'));
$sql_sites = "SELECT site, nombreEstacion as nombre FROM sites WHERE site IN ($placeholders) ORDER BY site";
$stmt = $conn_mp->prepare($sql_sites);
if ($stmt) {
    $types = str_repeat('i', count($mis_sites));
    $stmt->bind_param($types, ...$mis_sites);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $sites_list[$row['site']] = $row['nombre'] ?? $row['site'];
    }
    $stmt->close();
}

// Procesar actualización de dispositivo (solo si pertenece a una estación del usuario)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'edit_device') {
    if (!verificarTokenCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Error de seguridad';
    } else {
        $id = intval($_POST['id']);
        $tipo = intval($_POST['tipo']);
        $descripcion = trim($_POST['descripcion']);
        $caja = trim($_POST['caja']);
        $tiempo = intval($_POST['tiempo']);
        $monto = floatval($_POST['monto']);
        $codigo_producto = intval($_POST['codigo_producto']);
        $nombre_producto = trim($_POST['nombre_producto']);

        $dispositivo_nombre = $tipos_dispositivo[$tipo] ?? 'Dispositivo';

        // Validar que el dispositivo pertenezca a una estación del usuario
        $check_sql = "SELECT d.id FROM Dispositivos d 
                      INNER JOIN Relaciones r ON d.site = r.apies 
                      WHERE d.id = ? AND r.DNI = ? AND r.estado = 0";
        $check = $conn_iot->prepare($check_sql);
        $check->bind_param("is", $id, $user_dni);
        $check->execute();
        if ($check->get_result()->num_rows == 0) {
            $error = 'No tiene permiso para editar este dispositivo.';
        } elseif ($tiempo < 1 || $tiempo > 69) {
            $error = 'El tiempo debe estar entre 1 y 69 minutos';
        } elseif ($codigo_producto < 1 || $codigo_producto > 99999) {
            $error = 'El código de producto debe estar entre 1 y 99999';
        } elseif (strlen($nombre_producto) > 35) {
            $error = 'El nombre del producto no puede superar los 35 caracteres';
        } else {
            $sql_upd = "UPDATE Dispositivos SET 
                            Tipo = ?, Dispositivo = ?, Descripcion = ?, pos_1 = ?, 
                            Tiempo = ?, PreUni = ?, IdProducto = ?, Producto = ?
                        WHERE id = ?";
            $stmt_upd = $conn_iot->prepare($sql_upd);
            if ($stmt_upd) {
                $stmt_upd->bind_param("issssdisi", 
                    $tipo, $dispositivo_nombre, $descripcion, $caja, $tiempo, $monto, $codigo_producto, $nombre_producto, $id);
                if ($stmt_upd->execute()) {
                    $mensaje = "Dispositivo actualizado correctamente";
                } else {
                    $error = "Error al actualizar: " . $stmt_upd->error;
                }
                $stmt_upd->close();
            } else {
                $error = "Error en la preparación de la consulta";
            }
        }
        $check->close();
    }
    header("Location: dashboard_user_dispositivos.php?mensaje=" . urlencode($mensaje) . "&error=" . urlencode($error));
    exit;
}

// Obtener filtros
$filter_serial = trim($_GET['serial'] ?? '');
$filter_mac = trim($_GET['mac'] ?? '');
$filter_site = isset($_GET['site']) ? intval($_GET['site']) : 0;

// Construir consulta de dispositivos limitada a las estaciones del usuario
$sql = "SELECT d.*, s.nombreEstacion as site_nombre 
        FROM Dispositivos d
        LEFT JOIN sites s ON d.site = s.site
        WHERE d.site IN (" . implode(',', array_fill(0, count($mis_sites), '?')) . ")";
$params = $mis_sites;
$types = str_repeat('i', count($mis_sites));

if ($filter_serial !== '') {
    $sql .= " AND d.Serial LIKE ?";
    $params[] = "%$filter_serial%";
    $types .= 's';
}
if ($filter_mac !== '') {
    $sql .= " AND d.MAC LIKE ?";
    $params[] = "%$filter_mac%";
    $types .= 's';
}
if ($filter_site > 0 && in_array($filter_site, $mis_sites)) {
    $sql .= " AND d.site = ?";
    $params[] = $filter_site;
    $types .= 'i';
}
$sql .= " ORDER BY d.site, d.id DESC";

$stmt = $conn_iot->prepare($sql);
if ($stmt) {
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $dispositivos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $dispositivos = [];
    $error = "Error en consulta: " . $conn_iot->error;
}

// Exportar a CSV
if (isset($_GET['export_csv']) && !empty($dispositivos)) {
    $filename = "mis_dispositivos_" . date('Ymd') . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Dispositivo', 'Detalle', 'Caja', 'Tiempo (min)', 'Monto', 'Código Producto', 'Producto', 'Nro Serie', 'MAC', 'IP LAN', 'Estación (site)', 'Nombre Estación']);
    foreach ($dispositivos as $d) {
        fputcsv($output, [
            $d['Dispositivo'],
            $d['Descripcion'],
            $d['pos_1'],
            $d['Tiempo'],
            $d['PreUni'],
            $d['IdProducto'],
            $d['Producto'],
            $d['Serial'],
            $d['MAC'],
            $d['IP_LAN'],
            $d['site'],
            $d['site_nombre'] ?? ''
        ]);
    }
    fclose($output);
    exit;
}

include 'header.php';
?>
<style>
    .dashboard-container { max-width: 100% !important; padding-left: 5% !important; padding-right: 5% !important; }
    .filter-card { background-color: #1e1e1e; border-radius: 12px; padding: 20px; margin-bottom: 20px; }
    .table-dark { background-color: #1e1e1e; color: #fff; width: 100%; }
    .table-dark th { background-color: #121212; color: #ffc107; border-bottom: 2px solid #ffc107; text-align: center; padding: 12px; }
    .table-dark td { border-top: 1px solid #444; vertical-align: middle; padding: 10px; }
    .btn-outline-warning, .btn-warning { background-color: #ffc107; border-color: #ffc107; color: #212529; font-weight: 600; }
    .btn-outline-warning:hover, .btn-warning:hover { background-color: #e6ac00; border-color: #e6ac00; color: #212529; }
    h2, h3 { color: #ffc107; }
    .modal-content { background-color: #1e1e1e; color: #fff; }
    .modal-header { border-bottom-color: #ffc107; background-color: #121212; color: #ffc107; }
    .btn-close { filter: invert(1); }
    .form-control, .form-select { background-color: #2d2d2d; border: 1px solid #444; color: #fff; }
    .form-control:focus, .form-select:focus { border-color: #ffc107; box-shadow: 0 0 0 0.2rem rgba(255,193,7,0.25); }
    .text-start { text-align: left !important; }
    .text-end { text-align: right !important; }
</style>
<div class="dashboard-container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="bi bi-hdd-stack"></i> Mis dispositivos</h2>
        <div>
            <a href="?export_csv=1" class="btn btn-outline-warning me-2"><i class="bi bi-file-excel"></i> Exportar CSV</a>
            <a href="dashboard_user.php" class="btn btn-outline-warning me-2"><i class="bi bi-person-circle"></i> Mi Perfil</a>
            <a href="user_stations.php" class="btn btn-outline-warning me-2"><i class="bi bi-building"></i> Mis Estaciones</a>
            <a href="logout.php" class="btn btn-outline-warning"><i class="bi bi-box-arrow-right"></i> Salir</a>
        </div>
    </div>

    <?php if ($mensaje): ?><div class="alert alert-success"><?php echo htmlspecialchars($mensaje); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <!-- Filtros -->
    <div class="filter-card">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Nro Serie</label>
                <input type="text" name="serial" class="form-control" value="<?php echo htmlspecialchars($filter_serial); ?>" placeholder="Ej: 2508030009">
            </div>
            <div class="col-md-3">
                <label class="form-label">MAC</label>
                <input type="text" name="mac" class="form-control" value="<?php echo htmlspecialchars($filter_mac); ?>" placeholder="Ej: 14:33:5C:30:E5:E0">
            </div>
            <div class="col-md-3">
                <label class="form-label">Estación (site)</label>
                <select name="site" class="form-select">
                    <option value="0">Todas</option>
                    <?php foreach ($sites_list as $sid => $snombre): ?>
                        <option value="<?php echo $sid; ?>" <?php echo ($filter_site == $sid) ? 'selected' : ''; ?>><?php echo $sid . ' - ' . htmlspecialchars($snombre); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-warning w-100"><i class="bi bi-funnel"></i> Filtrar</button>
                <a href="dashboard_user_dispositivos.php" class="btn btn-secondary w-100 mt-2">Limpiar</a>
            </div>
        </form>
    </div>

    <!-- Tabla de dispositivos -->
    <div class="table-responsive">
        <table class="table table-dark table-hover">
            <thead>
                <tr class="text-center">
                    <th>Dispositivo</th>
                    <th>Detalle</th>
                    <th>Caja</th>
                    <th>Tiempo (min)</th>
                    <th>Monto</th>
                    <th>Código Producto</th>
                    <th>Producto</th>
                    <th>Nro Serie</th>
                    <th>MAC</th>
                    <th>IP LAN</th>
                    <th>Estación</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($dispositivos)): ?>
                    <tr><td colspan="12" class="text-center">No hay dispositivos en sus estaciones.</td></tr>
                <?php else: ?>
                    <?php foreach ($dispositivos as $d): ?>
                        <?php $tipo_actual = $d['Tipo'] ?? 1; ?>
                        <tr>
                            <td class="text-start"><?php echo htmlspecialchars($d['Dispositivo']); ?></td>
                            <td class="text-start"><?php echo htmlspecialchars($d['Descripcion']); ?></td>
                            <td class="text-center"><?php echo htmlspecialchars($d['pos_1']); ?></td>
                            <td class="text-center"><?php echo $d['Tiempo']; ?></td>
                            <td class="text-end">$ <?php echo number_format($d['PreUni'], 0, ',', '.'); ?></td>
                            <td class="text-center"><?php echo htmlspecialchars($d['IdProducto']); ?></td>
                            <td class="text-start"><?php echo htmlspecialchars($d['Producto']); ?></td>
                            <td class="text-center"><?php echo htmlspecialchars($d['Serial']); ?></td>
                            <td class="text-center"><code><?php echo htmlspecialchars($d['MAC']); ?></code></td>
                            <td class="text-center"><?php echo htmlspecialchars($d['IP_LAN'] ?: 'No asignada'); ?></td>
                            <td class="text-center"><?php echo $d['site'] . ' - ' . htmlspecialchars($d['site_nombre'] ?? ''); ?></td>
                            <td class="text-center">
                                <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#editModal"
                                    data-id="<?php echo $d['id']; ?>"
                                    data-tipo="<?php echo $tipo_actual; ?>"
                                    data-descripcion="<?php echo htmlspecialchars($d['Descripcion']); ?>"
                                    data-caja="<?php echo htmlspecialchars($d['pos_1']); ?>"
                                    data-tiempo="<?php echo $d['Tiempo']; ?>"
                                    data-monto="<?php echo $d['PreUni']; ?>"
                                    data-codigo_producto="<?php echo $d['IdProducto']; ?>"
                                    data-nombre_producto="<?php echo htmlspecialchars($d['Producto']); ?>">
                                    <i class="bi bi-pencil-square"></i> Editar
                                </button>
                             </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal de edición (similar al de dashboard_site.php) -->
<div class="modal fade" id="editModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generarTokenCSRF(); ?>">
                <input type="hidden" name="action" value="edit_device">
                <input type="hidden" name="id" id="edit_id">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-pencil-square"></i> Editar dispositivo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Tipo de dispositivo</label>
                            <select name="tipo" id="edit_tipo" class="form-select" required>
                                <option value="1">Aspiradora</option>
                                <option value="2">Dispenser agua caliente</option>
                                <option value="3">Acceso sanitarios</option>
                                <option value="4">Poste Inflado</option>
                                <option value="5">Cartel Stilux</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Detalle (descripción)</label>
                            <input type="text" name="descripcion" id="edit_descripcion" class="form-control" required>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Código de producto (1-99999)</label>
                            <input type="number" name="codigo_producto" id="edit_codigo_producto" class="form-control" min="1" max="99999" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Nombre del producto (max 35)</label>
                            <input type="text" name="nombre_producto" id="edit_nombre_producto" class="form-control" maxlength="35" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Caja</label>
                            <input type="text" name="caja" id="edit_caja" class="form-control" placeholder="Número de caja o 0">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Tiempo (minutos) - entre 1 y 69</label>
                            <input type="number" name="tiempo" id="edit_tiempo" class="form-control" min="1" max="69" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Monto ($)</label>
                            <input type="number" step="0.01" name="monto" id="edit_monto" class="form-control" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-warning">Guardar cambios</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    const editModal = document.getElementById('editModal');
    editModal.addEventListener('show.bs.modal', function(event) {
        const button = event.relatedTarget;
        document.getElementById('edit_id').value = button.getAttribute('data-id');
        document.getElementById('edit_tipo').value = button.getAttribute('data-tipo');
        document.getElementById('edit_descripcion').value = button.getAttribute('data-descripcion');
        document.getElementById('edit_caja').value = button.getAttribute('data-caja');
        document.getElementById('edit_tiempo').value = button.getAttribute('data-tiempo');
        document.getElementById('edit_monto').value = button.getAttribute('data-monto');
        document.getElementById('edit_codigo_producto').value = button.getAttribute('data-codigo_producto');
        document.getElementById('edit_nombre_producto').value = button.getAttribute('data-nombre_producto');
    });
</script>

<?php include 'footer.php'; ?>