<?php
// perfil_estacion.php - Editar perfil de estación (con manejo de nulos y estilos)
require_once __DIR__ . '/config.php';

if (!esEstacion()) {
    redirigir('login.php');
}

$site_num = $_SESSION['site_numero'];
$site_data = obtenerEstacionPorId($site_num);
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verificarTokenCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Error de seguridad';
    } else {
        $email = trim($_POST['email']);
        $telefono = trim($_POST['telefono']);
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Email inválido';
        } else {
            $updates = [];
            $params = [];
            $types = '';
            if ($email != ($site_data['email'] ?? '')) {
                $updates[] = "{$GLOBALS['MP_SITE']['email']} = ?";
                $params[] = $email;
                $types .= 's';
            }
            if ($telefono != ($site_data['telefono'] ?? '')) {
                $updates[] = "{$GLOBALS['MP_SITE']['telefono']} = ?";
                $params[] = $telefono;
                $types .= 's';
            }
            if (!empty($new)) {
                if ($new !== $confirm) {
                    $error = 'Las nuevas contraseñas no coinciden';
                } elseif (strlen($new) < 6) {
                    $error = 'Mínimo 6 caracteres';
                } else {
                    $stmt = $GLOBALS['conn_mp']->prepare("SELECT {$GLOBALS['MP_SITE']['password']} FROM sites WHERE {$GLOBALS['MP_SITE']['site']} = ?");
                    $stmt->bind_param("i", $site_num);
                    $stmt->execute();
                    $row = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                    if (!password_verify($current, $row[$GLOBALS['MP_SITE']['password']] ?? '')) {
                        $error = 'Contraseña actual incorrecta';
                    } else {
                        $new_hash = password_hash($new, PASSWORD_DEFAULT);
                        $updates[] = "{$GLOBALS['MP_SITE']['password']} = ?";
                        $params[] = $new_hash;
                        $types .= 's';
                    }
                }
            }
            if (empty($error) && !empty($updates)) {
                $sql = "UPDATE sites SET " . implode(', ', $updates) . " WHERE {$GLOBALS['MP_SITE']['site']} = ?";
                $params[] = $site_num;
                $types .= 'i';
                $stmt = $GLOBALS['conn_mp']->prepare($sql);
                $stmt->bind_param($types, ...$params);
                if ($stmt->execute()) {
                    $password_hash = isset($new_hash) ? $new_hash : ($row[$GLOBALS['MP_SITE']['password']] ?? '');
                    sincronizarSiteConCarteles($site_num, $site_data['nombre'] ?? $site_num, $email, $telefono, $password_hash);
                    $success = 'Datos actualizados correctamente';
                    $site_data = obtenerEstacionPorId($site_num);
                } else {
                    $error = 'Error al actualizar';
                }
                $stmt->close();
            } elseif (empty($error)) {
                $success = 'No se realizaron cambios';
            }
        }
    }
}

include 'header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card bg-dark">
            <div class="card-header text-center">
                <h4><i class="bi bi-pencil-square"></i> Editar perfil de estación</h4>
            </div>
            <div class="card-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
                <?php endif; ?>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo generarTokenCSRF(); ?>">
                    <div class="mb-3">
                        <label class="form-label">Número de estación</label>
                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($site_num); ?>" disabled>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Nombre</label>
                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($site_data['nombre'] ?? $site_num); ?>" disabled>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email *</label>
                        <input type="email" name="email" class="form-control" required value="<?php echo htmlspecialchars($site_data['email'] ?? ''); ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Teléfono</label>
                        <input type="text" name="telefono" class="form-control" value="<?php echo htmlspecialchars($site_data['telefono'] ?? ''); ?>">
                    </div>
                    <hr>
                    <h5 class="text-warning">Cambiar contraseña</h5>
                    <div class="mb-3">
                        <label class="form-label">Contraseña actual</label>
                        <input type="password" name="current_password" class="form-control" autocomplete="current-password">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Nueva contraseña</label>
                        <input type="password" name="new_password" class="form-control" autocomplete="new-password">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Confirmar nueva contraseña</label>
                        <input type="password" name="confirm_password" class="form-control" autocomplete="new-password">
                    </div>
                    <button type="submit" class="btn btn-warning w-100">Guardar cambios</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php include 'footer.php'; ?>