<?php
// usuario_eess.php - Gestión de usuarios para la estación (portado desde CarteleriaDigital)
require_once __DIR__ . '/config.php';

if (!esEstacion()) {
    redirigir('login.php');
}

$site_num = $_SESSION['site_numero'];
$error    = '';
$success  = '';

// ── Garantizar que la tabla Relaciones existe ────────────────────────────────
$conn_clientes->query("CREATE TABLE IF NOT EXISTS Relaciones (
    id        INT          NOT NULL AUTO_INCREMENT,
    apies     INT          NOT NULL,
    idUsuario INT          NOT NULL,
    DNI       INT          NOT NULL,
    estado    TINYINT(1)   NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uk_apies_dni (apies, DNI),
    INDEX idx_apies (apies),
    INDEX idx_idUsuario (idUsuario),
    INDEX idx_DNI (DNI)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// ── Alta de usuario ──────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion']) && $_POST['accion'] === 'alta') {
    if (!isset($_POST['csrf_token']) || !verificarTokenCSRF($_POST['csrf_token'])) {
        $error = 'Error de seguridad.';
    } else {
        $dni  = intval($_POST['dni']);
        $stmt = $conn_clientes->prepare(
            "SELECT id, Nombre, rol FROM Usuarios WHERE DNI = ?"
        );
        $stmt->bind_param("i", $dni);
        $stmt->execute();
        $usuario = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$usuario) {
            $error = "Usuario inexistente. Indicale al usuario que se dé de alta primero.";
        } elseif ((int)$usuario['rol'] !== 1) {
            $error = "Este usuario no es de tipo común (rol = 1).";
        } else {
            $stmt = $conn_clientes->prepare(
                "SELECT id, estado FROM Relaciones WHERE apies = ? AND DNI = ?"
            );
            $stmt->bind_param("ii", $site_num, $dni);
            $stmt->execute();
            $rel = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($rel) {
                $estado_texto = ((int)$rel['estado'] === 0) ? 'activo' : 'inactivo';
                $error = "El usuario ya está asociado a esta estación (estado: $estado_texto).";
            } else {
                $stmt = $conn_clientes->prepare(
                    "INSERT INTO Relaciones (apies, idUsuario, DNI, estado) VALUES (?, ?, ?, 0)"
                );
                $stmt->bind_param("iii", $site_num, $usuario['id'], $dni);
                if ($stmt->execute()) {
                    $success = "Usuario {$usuario['Nombre']} (DNI $dni) agregado correctamente.";
                } else {
                    $error = "Error al agregar: " . $stmt->error;
                }
                $stmt->close();
            }
        }
    }
}

// ── Toggle de estado (habilitar / deshabilitar) ──────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle'])) {
    if (!isset($_POST['csrf_token']) || !verificarTokenCSRF($_POST['csrf_token'])) {
        $error = 'Error de seguridad.';
    } else {
        $dni          = intval($_POST['dni']);
        $estado_actual = intval($_POST['estado_actual']);
        $nuevo_estado  = ($estado_actual === 0) ? 1 : 0;

        $stmt = $conn_clientes->prepare(
            "UPDATE Relaciones SET estado = ? WHERE apies = ? AND DNI = ?"
        );
        $stmt->bind_param("iii", $nuevo_estado, $site_num, $dni);
        if ($stmt->execute()) {
            $success = "Estado del usuario actualizado correctamente.";
        } else {
            $error = "Error al actualizar el estado: " . $stmt->error;
        }
        $stmt->close();
    }
}

// ── Dar de baja (eliminar relación) ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['baja'])) {
    if (!isset($_POST['csrf_token']) || !verificarTokenCSRF($_POST['csrf_token'])) {
        $error = 'Error de seguridad.';
    } else {
        $dni  = intval($_POST['dni']);
        $stmt = $conn_clientes->prepare(
            "DELETE FROM Relaciones WHERE apies = ? AND DNI = ?"
        );
        $stmt->bind_param("ii", $site_num, $dni);
        if ($stmt->execute()) {
            $success = "Usuario (DNI $dni) desvinculado de la estación.";
        } else {
            $error = "Error al desvincular: " . $stmt->error;
        }
        $stmt->close();
    }
}

// ── Listar usuarios asociados ────────────────────────────────────────────────
$stmt = $conn_clientes->prepare(
    "SELECT r.DNI, r.estado, u.Nombre, u.telefono
     FROM Relaciones r
     INNER JOIN Usuarios u ON r.idUsuario = u.id
     WHERE r.apies = ?
     ORDER BY u.Nombre"
);
$stmt->bind_param("i", $site_num);
$stmt->execute();
$usuarios_asociados = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

include 'header.php';
?>
<style>
    .status-active   { background-color: #28a745; color: #fff; padding: 4px 12px; border-radius: 20px; display: inline-block; font-size: .85rem; }
    .status-inactive { background-color: #6c757d; color: #fff; padding: 4px 12px; border-radius: 20px; display: inline-block; font-size: .85rem; }
    .table-users     { background-color: #1e1e1e; border-radius: 12px; overflow: hidden; }
    .table-users th  { background-color: #121212; color: #ffc107; }
    .table-users td  { vertical-align: middle; }
    h2 { color: #ffc107; }
    .card { background-color: #1e1e1e; border: 1px solid #444; }
    .card-header { background-color: #121212; color: #ffc107; border-bottom: 1px solid #ffc107; }
    .form-control, .form-select {
        background-color: #2d2d2d;
        border: 1px solid #444;
        color: #fff;
    }
    .form-control:focus, .form-select:focus {
        border-color: #ffc107;
        box-shadow: 0 0 0 0.2rem rgba(255,193,7,.25);
    }
</style>

<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="bi bi-people"></i> Gestión de Usuarios — APIES <?php echo $site_num; ?></h2>
        <a href="dashboard_site.php" class="btn btn-outline-warning">
            <i class="bi bi-arrow-left"></i> Volver al Panel
        </a>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
    <?php endif; ?>

    <!-- Formulario de alta -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="mb-0"><i class="bi bi-person-plus"></i> Agregar usuario existente por DNI</h5>
        </div>
        <div class="card-body">
            <form method="POST" class="row g-3">
                <input type="hidden" name="csrf_token" value="<?php echo generarTokenCSRF(); ?>">
                <input type="hidden" name="accion"     value="alta">
                <div class="col-md-8">
                    <label class="form-label text-white">DNI del usuario</label>
                    <input type="number" name="dni" class="form-control" placeholder="Ingrese el DNI" min="1000000" max="99999999" required>
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <button type="submit" class="btn btn-warning w-100">
                        <i class="bi bi-check-circle"></i> Dar de alta
                    </button>
                </div>
                <div class="col-12">
                    <small class="text-muted">El usuario debe haberse registrado previamente en la plataforma. Solo se pueden asociar usuarios con rol común (rol = 1).</small>
                </div>
            </form>
        </div>
    </div>

    <!-- Listado de usuarios asociados -->
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">
                <i class="bi bi-list-ul"></i> Usuarios asociados
                <span class="badge bg-secondary ms-2"><?php echo count($usuarios_asociados); ?></span>
            </h5>
        </div>
        <div class="card-body p-0">
            <?php if (count($usuarios_asociados) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-dark table-hover table-users mb-0">
                        <thead>
                            <tr class="text-center">
                                <th>DNI</th>
                                <th>Nombre</th>
                                <th>Teléfono</th>
                                <th>Estado</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($usuarios_asociados as $u): ?>
                            <tr class="text-center">
                                <td><?php echo htmlspecialchars($u['DNI']); ?></td>
                                <td class="text-start"><?php echo htmlspecialchars($u['Nombre']); ?></td>
                                <td><?php echo htmlspecialchars($u['telefono']); ?></td>
                                <td>
                                    <span class="<?php echo ((int)$u['estado'] === 0) ? 'status-active' : 'status-inactive'; ?>">
                                        <?php echo ((int)$u['estado'] === 0) ? 'Activo' : 'Inactivo'; ?>
                                    </span>
                                </td>
                                <td>
                                    <!-- Toggle habilitar / deshabilitar -->
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="csrf_token"    value="<?php echo generarTokenCSRF(); ?>">
                                        <input type="hidden" name="toggle"        value="1">
                                        <input type="hidden" name="dni"           value="<?php echo (int)$u['DNI']; ?>">
                                        <input type="hidden" name="estado_actual" value="<?php echo (int)$u['estado']; ?>">
                                        <button type="submit"
                                                class="btn btn-sm <?php echo ((int)$u['estado'] === 0) ? 'btn-outline-warning' : 'btn-success'; ?>">
                                            <?php echo ((int)$u['estado'] === 0) ? '<i class="bi bi-pause-circle"></i> Deshabilitar' : '<i class="bi bi-play-circle"></i> Habilitar'; ?>
                                        </button>
                                    </form>
                                    <!-- Dar de baja (desvincular) -->
                                    <form method="POST" class="d-inline ms-1"
                                          onsubmit="return confirm('¿Desea desvincular este usuario de la estación?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo generarTokenCSRF(); ?>">
                                        <input type="hidden" name="baja"       value="1">
                                        <input type="hidden" name="dni"        value="<?php echo (int)$u['DNI']; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                            <i class="bi bi-person-x"></i> Desvincular
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="p-4 text-center text-muted">
                    <i class="bi bi-people fs-1 d-block mb-2"></i>
                    No hay usuarios asociados a esta estación todavía.
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>
