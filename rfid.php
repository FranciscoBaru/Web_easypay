<?php
// rfid.php - Gestión de pulseras RFID para la estación (solo si tiene dispositivos tipo 3)
require_once __DIR__ . '/config.php';

if (!esEstacion()) {
    redirigir('login.php');
}

$site_num = $_SESSION['site_numero'];

// Verificar que la estación tenga al menos un dispositivo tipo 3 (Acceso sanitarios)
$tiene_acceso_sanitario = false;
$stmt_tipo3 = $conn_iot->prepare("SELECT COUNT(*) as total FROM Dispositivos WHERE site = ? AND Tipo = 3");
if ($stmt_tipo3) {
    $stmt_tipo3->bind_param("i", $site_num);
    $stmt_tipo3->execute();
    $res_tipo3 = $stmt_tipo3->get_result()->fetch_assoc();
    $tiene_acceso_sanitario = ($res_tipo3['total'] > 0);
    $stmt_tipo3->close();
}
if (!$tiene_acceso_sanitario) {
    redirigir('dashboard_site.php');
}

$mensaje = '';
$error = '';

// Procesar acciones
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verificarTokenCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Error de seguridad';
    } else {
        $action = $_POST['action'] ?? '';
        
        if ($action == 'agregar') {
            $id_rfid = trim($_POST['id_rfid']);
            $nombre = trim($_POST['nombre']);
            $dni = trim($_POST['dni']);
            if (empty($id_rfid) || empty($nombre) || empty($dni)) {
                $error = 'Todos los campos son obligatorios';
            } else {
                $check = $conn_iot->prepare("SELECT id FROM RFID WHERE Site = ? AND ID_RFID = ?");
                $check->bind_param("is", $site_num, $id_rfid);
                $check->execute();
                if ($check->get_result()->num_rows > 0) {
                    $error = 'Ya existe una pulsera con ese ID_RFID';
                } else {
                    $insert = $conn_iot->prepare("INSERT INTO RFID (Site, ID_RFID, Nombre, DNI, Estado) VALUES (?, ?, ?, ?, 1)");
                    $insert->bind_param("isss", $site_num, $id_rfid, $nombre, $dni);
                    if ($insert->execute()) {
                        $mensaje = "Pulsera agregada correctamente";
                    } else {
                        $error = "Error al agregar: " . $insert->error;
                    }
                    $insert->close();
                }
                $check->close();
            }
        } elseif ($action == 'editar') {
            $id = intval($_POST['id']);
            $id_rfid = trim($_POST['id_rfid']);
            $nombre = trim($_POST['nombre']);
            $dni = trim($_POST['dni']);
            $estado = intval($_POST['estado']);
            if (empty($id_rfid) || empty($nombre) || empty($dni)) {
                $error = 'Todos los campos son obligatorios';
            } else {
                $check = $conn_iot->prepare("SELECT id FROM RFID WHERE Site = ? AND ID_RFID = ? AND id != ?");
                $check->bind_param("isi", $site_num, $id_rfid, $id);
                $check->execute();
                if ($check->get_result()->num_rows > 0) {
                    $error = 'Ya existe otra pulsera con ese ID_RFID';
                } else {
                    $update = $conn_iot->prepare("UPDATE RFID SET ID_RFID = ?, Nombre = ?, DNI = ?, Estado = ? WHERE id = ? AND Site = ?");
                    $update->bind_param("sssiii", $id_rfid, $nombre, $dni, $estado, $id, $site_num);
                    if ($update->execute()) {
                        $mensaje = "Pulsera actualizada correctamente";
                    } else {
                        $error = "Error al actualizar: " . $update->error;
                    }
                    $update->close();
                }
                $check->close();
            }
        } elseif ($action == 'toggle_estado') {
            $id = intval($_POST['id']);
            $nuevo_estado = intval($_POST['nuevo_estado']);
            $update = $conn_iot->prepare("UPDATE RFID SET Estado = ? WHERE id = ? AND Site = ?");
            $update->bind_param("iii", $nuevo_estado, $id, $site_num);
            if ($update->execute()) {
                $mensaje = ($nuevo_estado == 0) ? "Pulsera dada de baja" : "Pulsera reactivada";
            } else {
                $error = "Error al cambiar estado: " . $update->error;
            }
            $update->close();
        }
    }
    header("Location: rfid.php?mensaje=" . urlencode($mensaje) . "&error=" . urlencode($error));
    exit;
}

// Obtener listado actualizado
$rfid_list = [];
$stmt = $conn_iot->prepare("SELECT id, ID_RFID, Nombre, DNI, Estado FROM RFID WHERE Site = ? ORDER BY Nombre");
if ($stmt) {
    $stmt->bind_param("i", $site_num);
    $stmt->execute();
    $rfid_list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

if (isset($_GET['mensaje'])) $mensaje = $_GET['mensaje'];
if (isset($_GET['error'])) $error = $_GET['error'];

include 'header.php';
?>

<div class="container-rfid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="bi bi-tag"></i> Pulseras RFID - Estación <?php echo $site_num; ?></h2>
        <div>
            <button type="button" class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#agregarModal"><i class="bi bi-plus-circle"></i> Nueva pulsera</button>
            <a href="dashboard_site.php" class="btn btn-outline-warning ms-2"><i class="bi bi-arrow-left"></i> Volver</a>
        </div>
    </div>

    <?php if ($mensaje): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($mensaje); ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if (empty($rfid_list)): ?>
        <div class="alert alert-info">No hay pulseras registradas para esta estación.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-dark table-hover">
                <thead>
                    <tr class="text-center">
                        <th>ID_RFID</th>
                        <th>Nombre</th>
                        <th>DNI</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rfid_list as $rf): ?>
                        <tr class="text-center">
                            <td><code><?php echo htmlspecialchars($rf['ID_RFID']); ?></code></td>
                            <td><?php echo htmlspecialchars($rf['Nombre']); ?></td>
                            <td><?php echo htmlspecialchars($rf['DNI']); ?></td>
                            <td><?php echo ($rf['Estado'] == 1) ? '<span class="text-success">Activo</span>' : '<span class="text-danger">Inactivo</span>'; ?></td>
                            <td>
                                <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#editarModal"
                                    data-id="<?php echo $rf['id']; ?>"
                                    data-id_rfid="<?php echo htmlspecialchars($rf['ID_RFID']); ?>"
                                    data-nombre="<?php echo htmlspecialchars($rf['Nombre']); ?>"
                                    data-dni="<?php echo htmlspecialchars($rf['DNI']); ?>"
                                    data-estado="<?php echo $rf['Estado']; ?>">
                                    <i class="bi bi-pencil-square"></i> Editar
                                </button>
                                <?php if ($rf['Estado'] == 1): ?>
                                    <button type="button" class="btn btn-sm btn-secondary" onclick="cambiarEstado(<?php echo $rf['id']; ?>, 0)"><i class="bi bi-x-circle"></i> Dar de baja</button>
                                <?php else: ?>
                                    <button type="button" class="btn btn-sm btn-success" onclick="cambiarEstado(<?php echo $rf['id']; ?>, 1)"><i class="bi bi-check-circle"></i> Reactivar</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Modal AGREGAR -->
<div class="modal fade" id="agregarModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generarTokenCSRF(); ?>">
                <input type="hidden" name="action" value="agregar">
                <div class="modal-header">
                    <h5 class="modal-title">Nueva pulsera RFID</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">ID_RFID *</label>
                        <input type="text" name="id_rfid" class="form-control" required placeholder="Ej: 4422612BF6685">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Nombre *</label>
                        <input type="text" name="nombre" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">DNI *</label>
                        <input type="text" name="dni" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-warning">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal EDITAR -->
<div class="modal fade" id="editarModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generarTokenCSRF(); ?>">
                <input type="hidden" name="action" value="editar">
                <input type="hidden" name="id" id="edit_id">
                <div class="modal-header">
                    <h5 class="modal-title">Editar pulsera RFID</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">ID_RFID *</label>
                        <input type="text" name="id_rfid" id="edit_id_rfid" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Nombre *</label>
                        <input type="text" name="nombre" id="edit_nombre" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">DNI *</label>
                        <input type="text" name="dni" id="edit_dni" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Estado</label>
                        <select name="estado" id="edit_estado" class="form-select">
                            <option value="1">Activo</option>
                            <option value="0">Inactivo</option>
                        </select>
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
    const editarModal = document.getElementById('editarModal');
    editarModal.addEventListener('show.bs.modal', function(event) {
        const button = event.relatedTarget;
        document.getElementById('edit_id').value = button.getAttribute('data-id');
        document.getElementById('edit_id_rfid').value = button.getAttribute('data-id_rfid');
        document.getElementById('edit_nombre').value = button.getAttribute('data-nombre');
        document.getElementById('edit_dni').value = button.getAttribute('data-dni');
        document.getElementById('edit_estado').value = button.getAttribute('data-estado');
    });

    function cambiarEstado(id, nuevoEstado) {
        if (confirm('¿Está seguro de cambiar el estado de esta pulsera?')) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="csrf_token" value="<?php echo generarTokenCSRF(); ?>">
                <input type="hidden" name="action" value="toggle_estado">
                <input type="hidden" name="id" value="${id}">
                <input type="hidden" name="nuevo_estado" value="${nuevoEstado}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
    }
</script>

<?php include 'footer.php'; ?>