<?php
// forgot_password.php - Recuperación para estaciones
require_once 'config.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!isset($_POST['csrf_token']) || !verificarTokenCSRF($_POST['csrf_token'])) {
        $error = 'Error de seguridad. Por favor, recargue la página.';
    } else {
        $email = trim($_POST['email']);
        if (empty($email)) {
            $error = 'Por favor, ingrese su email.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Email inválido.';
        } else {
            // Buscar estación en MercadoPago (misma BD que valida el login)
            $col_email = $MP_SITE['email'] ?? null;
            if (!$col_email) {
                $error = 'Esta estación no tiene email registrado en el sistema. Contacte al administrador.';
            } else {
                $sql = "SELECT {$MP_SITE['site']} AS site, {$MP_SITE['nombre']} AS nombre
                        FROM sites WHERE {$col_email} = ?";
                $stmt = $conn_mp->prepare($sql);
                $stmt->bind_param('s', $email);
                $stmt->execute();
                $station = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($station) {
                    if (enviarEmailRecuperacionEstacion($email, (int)$station['site'])) {
                        $success = 'Se ha enviado un enlace de recuperación a su correo electrónico.';
                    } else {
                        $error = 'No se pudo enviar el correo. Intente más tarde.';
                    }
                } else {
                    $success = 'Si el email está registrado, recibirá un enlace de recuperación.';
                }
            }
        }
    }
}
?>
<?php include 'header.php'; ?>
<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header text-center">
                <h4><i class="bi bi-envelope-paper"></i> Recuperar contraseña (Estación)</h4>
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
                        <label class="form-label">Email registrado *</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Enviar enlace</button>
                </form>
                <div class="text-center mt-3">
                    <a href="login.php">Volver al inicio de sesión</a>
                </div>
            </div>
        </div>
    </div>
</div>
<?php include 'footer.php'; ?>