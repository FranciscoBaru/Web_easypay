<?php
// dashboard_sop.php - Panel de soporte (con pos_1 0-99, campo Origen y MAC en amarillo)
require_once __DIR__ . '/config.php';

if (!esUsuario() || !in_array($_SESSION['user_rol'], [4,5,9])) {
    redirigir('login.php');
}

$mensaje = '';
$error = '';

$tipos_dispositivo = [
    1 => 'Aspiradora',
    2 => 'Dispenser agua caliente',
    3 => 'Acceso sanitarios',
    4 => 'Poste Inflado',
    5 => 'Cartel Stilux'
];

$origen_opciones = ['Boxes', 'Tienda', 'Playa'];

// Procesar edición de dispositivo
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
        $site = intval($_POST['site']);
        $serial = trim($_POST['serial']);
        $origen = trim($_POST['origen']);
        $password = trim($_POST['password']);  // <-- NUEVO: campo password

        $dispositivo_nombre = $tipos_dispositivo[$tipo] ?? 'Dispositivo';

        if ($caja === '') $caja = '0';
        $caja_int = intval($caja);
        if ($caja_int < 0 || $caja_int > 99) {
            $error = 'La caja debe ser un número entre 0 y 99';
        } elseif ($tiempo < 1 || $tiempo > 69) {
            $error = 'El tiempo debe estar entre 1 y 69 minutos';
        } elseif ($codigo_producto < 1 || $codigo_producto > 99999) {
            $error = 'El código de producto debe estar entre 1 y 99999';
        } elseif (strlen($nombre_producto) > 35) {
            $error = 'El nombre del producto no puede superar los 35 caracteres';
        } elseif (!in_array($origen, $origen_opciones)) {
            $error = 'El origen debe ser Boxes, Tienda o Playa';
		} else {
			$caja_int = intval($caja); // ya se calculó antes, pero lo usamos aquí

			$sql_upd = "UPDATE Dispositivos SET 
							Tipo = ?, Dispositivo = ?, Descripcion = ?, pos_1 = ?, 
							Tiempo = ?, PreUni = ?, IdProducto = ?, Producto = ?, 
							site = ?, Serial = ?, Origen = ?, password = ?
						WHERE id = ?";
			$stmt_upd = $conn_iot->prepare($sql_upd);
			if ($stmt_upd) {
				// Tipos: i s s i i d i s i s s s i
				$stmt_upd->bind_param("issiidisisssi", 
					$tipo, $dispositivo_nombre, $descripcion, $caja_int, 
					$tiempo, $monto, $codigo_producto, $nombre_producto, 
					$site, $serial, $origen, $password, $id);  // <-- añadido $password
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
    }
    header("Location: dashboard_sop.php?mensaje=" . urlencode($mensaje) . "&error=" . urlencode($error));
    exit;
}

// Procesar cambio de reset vía AJAX
if (isset($_POST['ajax']) && $_POST['ajax'] == 'toggle_reset') {
    header('Content-Type: application/json');
    if (!verificarTokenCSRF($_POST['csrf_token'] ?? '')) {
        echo json_encode(['success' => false, 'error' => 'Error de seguridad']);
        exit;
    }
    $id = intval($_POST['id']);
    $reset = intval($_POST['reset']);
    $stmt = $conn_iot->prepare("UPDATE Dispositivos SET reset = ? WHERE id = ?");
    $stmt->bind_param("ii", $reset, $id);
    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => $stmt->error]);
    }
    $stmt->close();
    exit;
}

// Obtener filtros
$filter_serial = trim($_GET['serial'] ?? '');
$filter_mac = trim($_GET['mac'] ?? '');
$filter_site = isset($_GET['site']) ? intval($_GET['site']) : 0;
$filter_nombre = trim($_GET['nombre'] ?? '');
$filter_nombre_estacion = trim($_GET['nombre_estacion'] ?? '');

$sql = "SELECT d.id, d.site, d.pos_1, d.Dispositivo, d.MAC, d.Serial, d.IP_LAN, d.PreUni, 
               d.Tipo, d.Descripcion, d.Producto, d.IdProducto, d.Tiempo,
               d.firmware, d.reset, d.Origen, d.password,   /* <-- NUEVO: password */
               s.nombreEstacion
        FROM Dispositivos d
        LEFT JOIN MercadoPago.sites s ON d.site = s.site
        WHERE 1=1";
$params = [];
$types = '';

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
if ($filter_site > 0) {
    $sql .= " AND d.site = ?";
    $params[] = $filter_site;
    $types .= 'i';
}
if ($filter_nombre !== '') {
    $sql .= " AND d.Dispositivo LIKE ?";
    $params[] = "%$filter_nombre%";
    $types .= 's';
}
if ($filter_nombre_estacion !== '') {
    $sql .= " AND s.nombreEstacion LIKE ?";
    $params[] = "%$filter_nombre_estacion%";
    $types .= 's';
}
$sql .= " ORDER BY d.Serial ASC";

$stmt = $conn_iot->prepare($sql);
if ($stmt) {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $dispositivos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $dispositivos = [];
    $error = "Error en consulta: " . $conn_iot->error;
}

// Exportar a CSV
if (isset($_GET['export_csv']) && !empty($dispositivos)) {
    $filename = "dispositivos_todos_" . date('Ymd') . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Site', 'Estación', 'Pos', 'Dispositivo', 'MAC', 'Serial', 'IP LAN', 'Precio', 'Firmware', 'Reset', 'Origen']);
    foreach ($dispositivos as $d) {
        $estacion_nombre = ($d['site'] == 9999 || empty($d['nombreEstacion'])) ? 'Sin asignar' : $d['nombreEstacion'];
        fputcsv($output, [
            $d['site'],
            $estacion_nombre,
            $d['pos_1'],
            $d['Dispositivo'],
            $d['MAC'],
            $d['Serial'],
            $d['IP_LAN'],
            $d['PreUni'],
            $d['firmware'],
            $d['reset'] == 1 ? '1' : '0',
            $d['Origen']
        ]);
    }
    fclose($output);
    exit;
}

include 'header.php';
?>

<div class="dashboard-container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="bi bi-hdd-stack"></i> Panel de Administración - Dispositivos</h2>
        <div>
            <a href="dashboard_user_sop.php" class="btn btn-outline-info me-2">
                <i class="bi bi-building-gear"></i> Estaciones / Claves
            </a>
            <a href="reporte_transacciones_admin.php<?php echo $filter_site > 0 ? '?site_sel='.$filter_site : ''; ?>"
               class="btn btn-outline-warning me-2">
                <i class="bi bi-file-text"></i> Reporte de Transacciones
            </a>
            <a href="?export_csv=1" class="btn btn-outline-warning me-2"><i class="bi bi-file-excel"></i> Exportar CSV</a>
            <a href="logout.php" class="btn btn-outline-warning"><i class="bi bi-box-arrow-right"></i> Salir</a>
        </div>
    </div>

    <?php if ($mensaje): ?><div class="alert alert-success"><?php echo htmlspecialchars($mensaje); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <!-- Filtros -->
    <div class="filter-card">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-2">
                <label class="form-label">Nro Serie</label>
                <input type="text" name="serial" class="form-control" value="<?php echo htmlspecialchars($filter_serial); ?>" placeholder="Ej: 2508030009">
            </div>
            <div class="col-md-2">
                <label class="form-label">MAC</label>
                <input type="text" name="mac" class="form-control" value="<?php echo htmlspecialchars($filter_mac); ?>" placeholder="Ej: 14:33:5C:30:E5:E0">
            </div>
            <div class="col-md-2">
                <label class="form-label">Site</label>
                <input type="number" name="site" class="form-control" value="<?php echo $filter_site ?: ''; ?>" placeholder="Número de estación">
            </div>
            <div class="col-md-2">
                <label class="form-label">Nombre estación</label>
                <input type="text" name="nombre_estacion" class="form-control" value="<?php echo htmlspecialchars($filter_nombre_estacion); ?>" placeholder="Nombre de la estación">
            </div>
            <div class="col-md-2">
                <label class="form-label">Dispositivo</label>
                <input type="text" name="nombre" class="form-control" value="<?php echo htmlspecialchars($filter_nombre); ?>" placeholder="Nombre del dispositivo">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-warning w-100"><i class="bi bi-funnel"></i> Filtrar</button>
                <a href="dashboard_sop.php" class="btn btn-secondary w-100 mt-2">Limpiar</a>
            </div>
        </form>
    </div>

    <!-- Tabla de dispositivos -->
    <div class="table-responsive">
        <table class="table table-dark table-hover">
            <thead>
                <tr class="text-center">
                    <th>Site</th>
                    <th>Estación</th>
                    <th>Pos</th>
                    <th>Dispositivo</th>
                    <th>MAC</th>
                    <th>Serial</th>
                    <th>IP LAN</th>
                    <th>Precio</th>
                    <th>Firmware</th>
                    <th>Reset</th>
                    <th>Origen</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($dispositivos)): ?>
                    <tr><td colspan="12" class="text-center">No hay dispositivos registrados.<?php if ($error) echo " Error: $error"; ?></td></tr>
                <?php else: ?>
                    <?php foreach ($dispositivos as $d): ?>
                        <?php $tipo_actual = $d['Tipo'] ?? 1; ?>
                        <?php $estacion_nombre = ($d['site'] == 9999 || empty($d['nombreEstacion'])) ? 'Sin asignar' : $d['nombreEstacion']; ?>
                        <tr>
                            <td class="text-center"><?php echo $d['site']; ?></td>
                            <td class="text-start"><?php echo htmlspecialchars($estacion_nombre); ?></td>
                            <td class="text-center"><?php echo htmlspecialchars($d['pos_1']); ?></td>
                            <td class="text-start"><?php echo htmlspecialchars($d['Dispositivo']); ?></td>
                            <td class="text-center"><code><?php echo htmlspecialchars($d['MAC']); ?></code></td>
                            <td class="text-center"><?php echo htmlspecialchars($d['Serial']); ?></td>
                            <td class="text-center"><?php echo htmlspecialchars($d['IP_LAN'] ?: 'No asignada'); ?></td>
                            <td class="text-end">$ <?php echo number_format($d['PreUni'], 0, ',', '.'); ?></td>
                            <td class="text-center"><?php echo htmlspecialchars($d['firmware']); ?></td>
                            <td class="text-center">
                                <input type="checkbox" class="reset-checkbox" data-id="<?php echo $d['id']; ?>" <?php echo $d['reset'] == 1 ? 'checked' : ''; ?>>
                            </td>
                            <td class="text-center"><?php echo htmlspecialchars($d['Origen']); ?></td>
                            <td class="text-center">
                                <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#editModal"
                                    data-id="<?php echo $d['id']; ?>"
                                    data-tipo="<?php echo $tipo_actual; ?>"
                                    data-descripcion="<?php echo htmlspecialchars($d['Descripcion']); ?>"
                                    data-caja="<?php echo htmlspecialchars($d['pos_1']); ?>"
                                    data-tiempo="<?php echo $d['Tiempo']; ?>"
                                    data-monto="<?php echo $d['PreUni']; ?>"
                                    data-codigo_producto="<?php echo $d['IdProducto']; ?>"
                                    data-nombre_producto="<?php echo htmlspecialchars($d['Producto']); ?>"
                                    data-site="<?php echo $d['site']; ?>"
                                    data-serial="<?php echo htmlspecialchars($d['Serial']); ?>"
                                    data-origen="<?php echo htmlspecialchars($d['Origen']); ?>"
                                    data-password="<?php echo htmlspecialchars($d['password']); ?>">   <!-- NUEVO -->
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

<!-- Modal de edición -->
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
                            <label class="form-label">Caja (pos_1) (0-99)</label>
                            <input type="number" name="caja" id="edit_caja" class="form-control" min="0" max="99" required>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Tiempo (minutos) - entre 1 y 69</label>
                            <input type="number" name="tiempo" id="edit_tiempo" class="form-control" min="1" max="69" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Monto ($)</label>
                            <input type="number" step="0.01" name="monto" id="edit_monto" class="form-control" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Nro Serie</label>
                            <input type="text" name="serial" id="edit_serial" class="form-control" required>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Origen</label>
                            <select name="origen" id="edit_origen" class="form-select" required>
                                <option value="Boxes">Boxes</option>
                                <option value="Tienda">Tienda</option>
                                <option value="Playa">Playa</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Estación (site)</label>
                            <input type="number" name="site" id="edit_site" class="form-control" required placeholder="Número de estación">
                        </div>
                    </div>
                    <div class="row">
                        <!-- Columna izquierda: Nombre de estación (solo lectura) -->
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Nombre de estación (solo lectura)</label>
                            <input type="text" id="edit_site_nombre" class="form-control" readonly disabled>
                        </div>
                        <!-- Columna derecha: Password con botón mostrar/ocultar -->
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Contraseña OTA</label>
                            <div class="input-group">
                                <input type="password" name="password" id="edit_password" class="form-control" autocomplete="off">
                                <button class="btn btn-outline-warning" type="button" id="togglePasswordBtn">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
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
    // Mapa de nombres de estaciones
    const nombresEstaciones = <?php
        $nombres_map = [];
        $sql_nombres = "SELECT site, nombreEstacion FROM sites";
        $res_nombres = $conn_mp->query($sql_nombres);
        if ($res_nombres) {
            while ($row = $res_nombres->fetch_assoc()) {
                $nombres_map[$row['site']] = $row['nombreEstacion'];
            }
        }
        echo json_encode($nombres_map);
    ?>;

    // Reset checkbox AJAX
    document.querySelectorAll('.reset-checkbox').forEach(function(checkbox) {
        checkbox.addEventListener('change', function() {
            const id = this.getAttribute('data-id');
            const resetValue = this.checked ? 1 : 0;
            const formData = new FormData();
            formData.append('ajax', 'toggle_reset');
            formData.append('csrf_token', '<?php echo generarTokenCSRF(); ?>');
            formData.append('id', id);
            formData.append('reset', resetValue);
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (!data.success) {
                    alert('Error al actualizar: ' + (data.error || 'Desconocido'));
                    this.checked = !this.checked;
                }
            })
            .catch(err => {
                alert('Error de red');
                this.checked = !this.checked;
            });
        });
    });

    // Modal de edición
    const editModal = document.getElementById('editModal');
    editModal.addEventListener('show.bs.modal', function(event) {
        const button = event.relatedTarget;
        const site = button.getAttribute('data-site');
        const siteNombre = nombresEstaciones[site] || (site == 9999 ? 'Sin asignar' : '');
        
        document.getElementById('edit_id').value = button.getAttribute('data-id');
        document.getElementById('edit_tipo').value = button.getAttribute('data-tipo');
        document.getElementById('edit_descripcion').value = button.getAttribute('data-descripcion');
        document.getElementById('edit_caja').value = button.getAttribute('data-caja');
        document.getElementById('edit_tiempo').value = button.getAttribute('data-tiempo');
        document.getElementById('edit_monto').value = button.getAttribute('data-monto');
        document.getElementById('edit_codigo_producto').value = button.getAttribute('data-codigo_producto');
        document.getElementById('edit_nombre_producto').value = button.getAttribute('data-nombre_producto');
        document.getElementById('edit_site').value = site;
        document.getElementById('edit_site_nombre').value = siteNombre;
        document.getElementById('edit_serial').value = button.getAttribute('data-serial');
        document.getElementById('edit_origen').value = button.getAttribute('data-origen');
        // Asignar password (nuevo)
        const passwordVal = button.getAttribute('data-password') || '';
        document.getElementById('edit_password').value = passwordVal;
    });

    // Toggle mostrar/ocultar contraseña
    const toggleBtn = document.getElementById('togglePasswordBtn');
    const passwordInput = document.getElementById('edit_password');
    if (toggleBtn && passwordInput) {
        toggleBtn.addEventListener('click', function() {
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            // Cambiar ícono
            const icon = toggleBtn.querySelector('i');
            if (icon) {
                icon.classList.toggle('bi-eye');
                icon.classList.toggle('bi-eye-slash');
            }
        });
    }
</script>

<?php include 'footer.php'; ?>