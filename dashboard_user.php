<?php
// dashboard_user.php - Perfil de usuario (rol 1)
require_once 'config.php';

if (!esUsuario() || $_SESSION['user_rol'] != 1) {
    redirigir('login.php');
}

$user_id = $_SESSION['user_id'];
$error = '';
$success = '';
$error_pass = '';
$success_pass = '';

// Obtener datos del usuario
$sql = "SELECT Nombre, Usuario, email, DNI, telefono, provincia, rol FROM Usuarios WHERE id = ?";
$stmt = $conn_clientes->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) die('Usuario no encontrado.');

$provincias = obtenerProvincias(); // función en functions.php

// Actualizar perfil
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['actualizar_perfil'])) {
    if (!verificarTokenCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Error de seguridad';
    } else {
        $nombre = trim($_POST['nombre']);
        $usuario = trim($_POST['usuario']);
        $email = trim($_POST['email']);
        $dni = trim($_POST['dni']);
        $telefono = trim($_POST['telefono']);
        $provincia = trim($_POST['provincia']);

        if (empty($nombre) || empty($usuario) || empty($email) || empty($dni) || empty($telefono)) {
            $error = 'Todos los campos son obligatorios';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Email inválido';
        } else {
            // Verificar unicidad
            $check = $conn_clientes->prepare("SELECT id FROM Usuarios WHERE (Usuario = ? OR email = ? OR DNI = ?) AND id != ?");
            $check->bind_param("sssi", $usuario, $email, $dni, $user_id);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                $error = 'Ya existe otro usuario con ese Usuario, Email o DNI';
            } else {
                $update = $conn_clientes->prepare("UPDATE Usuarios SET Nombre=?, Usuario=?, email=?, DNI=?, telefono=?, provincia=? WHERE id=?");
                $update->bind_param("ssssssi", $nombre, $usuario, $email, $dni, $telefono, $provincia, $user_id);
                if ($update->execute()) {
                    $_SESSION['user_nombre'] = $nombre;
                    $_SESSION['user_usuario'] = $usuario;
                    $success = 'Perfil actualizado';
                    $user = array_merge($user, ['Nombre'=>$nombre, 'Usuario'=>$usuario, 'email'=>$email, 'DNI'=>$dni, 'telefono'=>$telefono, 'provincia'=>$provincia]);
                } else {
                    $error = 'Error al actualizar';
                }
                $update->close();
            }
            $check->close();
        }
    }
}

// Cambiar contraseña
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['cambiar_password'])) {
    if (!verificarTokenCSRF($_POST['csrf_token'] ?? '')) {
        $error_pass = 'Error de seguridad';
    } else {
        $current = $_POST['current_password'];
        $new = $_POST['new_password'];
        $confirm = $_POST['confirm_password'];
        if (empty($current) || empty($new) || empty($confirm)) {
            $error_pass = 'Complete todos los campos';
        } elseif ($new !== $confirm) {
            $error_pass = 'Las nuevas contraseñas no coinciden';
        } elseif (strlen($new) < 6) {
            $error_pass = 'La contraseña debe tener al menos 6 caracteres';
        } else {
            $stmt = $conn_clientes->prepare("SELECT Password FROM Usuarios WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (password_verify($current, $row['Password'])) {
                $hash = password_hash($new, PASSWORD_DEFAULT);
                $upd = $conn_clientes->prepare("UPDATE Usuarios SET Password = ? WHERE id = ?");
                $upd->bind_param("si", $hash, $user_id);
                if ($upd->execute()) {
                    $success_pass = 'Contraseña actualizada';
                } else {
                    $error_pass = 'Error al actualizar';
                }
                $upd->close();
            } else {
                $error_pass = 'Contraseña actual incorrecta';
            }
        }
    }
}

include 'header.php';
?>
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Mi Perfil</h2>
        <div>
            <a href="user_stations.php" class="btn btn-outline-warning me-2"><i class="bi bi-building"></i> Mis Estaciones</a>
            <a href="logout.php" class="btn btn-outline-warning">Salir</a>
        </div>
    </div>
    <div class="card bg-dark">
        <div class="card-header">Editar información</div>
        <div class="card-body">
            <?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
            <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generarTokenCSRF(); ?>">
                <input type="hidden" name="actualizar_perfil" value="1">
                <div class="row">
                    <div class="col-md-6 mb-3"><label>Nombre completo</label><input type="text" name="nombre" class="form-control" value="<?php echo htmlspecialchars($user['Nombre']); ?>" required></div>
                    <div class="col-md-6 mb-3"><label>Usuario</label><input type="text" name="usuario" class="form-control" value="<?php echo htmlspecialchars($user['Usuario']); ?>" required></div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3"><label>Email</label><input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($user['email']); ?>" required></div>
                    <div class="col-md-6 mb-3"><label>DNI</label><input type="text" name="dni" class="form-control" value="<?php echo htmlspecialchars($user['DNI']); ?>" required></div>
                </div>
                <div class="mb-3"><label>Teléfono</label><input type="text" name="telefono" class="form-control" value="<?php echo htmlspecialchars($user['telefono']); ?>" required></div>
                <div class="mb-3"><label>Provincia</label>
                    <select name="provincia" class="form-select" required>
                        <option value="">Seleccione</option>
                        <?php foreach ($provincias as $p): ?>
                            <option value="<?php echo htmlspecialchars($p['nombre']); ?>" <?php echo ($user['provincia'] == $p['nombre']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($p['nombre']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-warning">Actualizar perfil</button>
            </form>
        </div>
    </div>
    <div class="card bg-dark mt-4">
        <div class="card-header">Cambiar contraseña</div>
        <div class="card-body">
            <?php if ($error_pass): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error_pass); ?></div><?php endif; ?>
            <?php if ($success_pass): ?><div class="alert alert-success"><?php echo htmlspecialchars($success_pass); ?></div><?php endif; ?>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generarTokenCSRF(); ?>">
                <input type="hidden" name="cambiar_password" value="1">
                <div class="mb-3"><label>Contraseña actual</label><input type="password" name="current_password" class="form-control" required></div>
                <div class="mb-3"><label>Nueva contraseña</label><input type="password" name="new_password" class="form-control" required></div>
                <div class="mb-3"><label>Confirmar nueva contraseña</label><input type="password" name="confirm_password" class="form-control" required></div>
                <button type="submit" class="btn btn-warning">Cambiar contraseña</button>
            </form>
        </div>
    </div>
</div>
<?php include 'footer.php'; ?>