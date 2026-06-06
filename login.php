<?php
// login.php — Acceso al sistema con rate limiting anti brute-force
define('EASYPAY_APP_ENTRY', true);
require_once 'config.php';

if (estaLogueado()) {
    redirigir('index.php');
}

$error = '';
$modo  = $_GET['modo'] ?? 'usuario';
$bloqueo_activo = false;
$bloqueo_wait   = 0;

// ── Verificar si la IP ya está bloqueada antes de procesar el form ──
$estado_rl = verificarBloqueLogin();
if ($estado_rl['blocked']) {
    $bloqueo_activo = true;
    $bloqueo_wait   = $estado_rl['wait'];
    $error = "Demasiados intentos fallidos. Espere {$bloqueo_wait} segundos antes de intentar nuevamente.";
    logSecurityEvent('LOGIN_BLOCKED_DISPLAY', "modo={$modo}");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$bloqueo_activo) {

    if (!isset($_POST['csrf_token']) || !verificarTokenCSRF($_POST['csrf_token'])) {
        $error = 'Error de seguridad. Por favor, recargue la página.';
        logSecurityEvent('CSRF_FAIL', 'login.php');

    } else {
        $modo = in_array($_POST['modo'] ?? '', ['usuario', 'estacion']) ? $_POST['modo'] : 'usuario';

        if ($modo === 'usuario') {
            $identificador = trim($_POST['identificador'] ?? '');
            $password      = $_POST['password'] ?? '';

            if (empty($identificador) || empty($password)) {
                $error = 'Complete todos los campos.';
            } elseif (autenticarUsuario($identificador, $password)) {
                resetearIntentosFallidos();
                logSecurityEvent('LOGIN_OK', "modo=usuario");
                redirigirSegunRol();
            } else {
                $rl = registrarIntentoFallido();
                if (isset($_SESSION['login_error'])) {
                    $error = $_SESSION['login_error'];
                    unset($_SESSION['login_error']);
                } else {
                    $error = 'Identificador o contraseña incorrectos.';
                }
                if ($rl['blocked']) {
                    $bloqueo_activo = true;
                    $bloqueo_wait   = $rl['wait'];
                    $error = "Demasiados intentos fallidos. Espere {$bloqueo_wait} segundos.";
                }
                logSecurityEvent('LOGIN_FAIL', "modo=usuario intentos={$rl['attempts']}");
            }

        } elseif ($modo === 'estacion') {
            $site     = intval($_POST['site'] ?? 0);
            $password = $_POST['password'] ?? '';

            if ($site <= 0 || empty($password)) {
                $error = 'Complete todos los campos.';
            } elseif (autenticarEstacion($site, $password)) {
                resetearIntentosFallidos();
                logSecurityEvent('LOGIN_OK', "modo=estacion site={$site}");
                redirigir('dashboard_site.php');
            } else {
                $rl = registrarIntentoFallido();
                $error = 'Número de estación o contraseña incorrectos.';
                if ($rl['blocked']) {
                    $bloqueo_activo = true;
                    $bloqueo_wait   = $rl['wait'];
                    $error = "Demasiados intentos fallidos. Espere {$bloqueo_wait} segundos.";
                }
                logSecurityEvent('LOGIN_FAIL', "modo=estacion site={$site} intentos={$rl['attempts']}");
            }
        }
    }
}
?>
<?php include 'header.php'; ?>
<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5 col-xl-4">
        <div class="card login-card">
            <div class="card-header text-center">
                <h4><i class="bi bi-box-arrow-in-right"></i> Acceso al Sistema</h4>
            </div>
            <div class="card-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <?php echo htmlspecialchars($error); ?>
                        <?php if ($bloqueo_activo && $bloqueo_wait > 0): ?>
                            <div class="mt-2">
                                <small id="countdown_msg">Reintento disponible en <span id="countdown"><?php echo $bloqueo_wait; ?></span>s</small>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if (!$bloqueo_activo): ?>
                <ul class="nav nav-tabs login-tabs" id="loginTab" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link <?php echo $modo==='usuario'?'active':''; ?>"
                                id="usuario-tab" data-bs-toggle="tab" data-bs-target="#usuario"
                                type="button" role="tab">Usuario</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link <?php echo $modo==='estacion'?'active':''; ?>"
                                id="estacion-tab" data-bs-toggle="tab" data-bs-target="#estacion"
                                type="button" role="tab">Estación</button>
                    </li>
                </ul>
                <div class="tab-content mt-3">
                    <!-- Tab Usuario -->
                    <div class="tab-pane fade <?php echo $modo==='usuario'?'show active':''; ?>" id="usuario" role="tabpanel">
                        <form method="POST" autocomplete="off">
                            <input type="hidden" name="modo" value="usuario">
                            <input type="hidden" name="csrf_token" value="<?php echo generarTokenCSRF(); ?>">
                            <div class="mb-3">
                                <label class="form-label">Usuario / Email / DNI</label>
                                <input type="text" name="identificador" id="identificador"
                                       class="form-control" required autocomplete="off" value="">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Contraseña</label>
                                <input type="password" name="password" id="password_u"
                                       class="form-control" required autocomplete="new-password">
                            </div>
                            <button type="submit" class="btn btn-warning w-100">
                                <i class="bi bi-box-arrow-in-right"></i> Ingresar como Usuario
                            </button>
                            <div class="text-center mt-3">
                                <a href="forgot_password_user.php">¿Olvidaste tu contraseña?</a>
                            </div>
                        </form>
                    </div>
                    <!-- Tab Estación -->
                    <div class="tab-pane fade <?php echo $modo==='estacion'?'show active':''; ?>" id="estacion" role="tabpanel">
                        <form method="POST" autocomplete="off">
                            <input type="hidden" name="modo" value="estacion">
                            <input type="hidden" name="csrf_token" value="<?php echo generarTokenCSRF(); ?>">
                            <div class="mb-3">
                                <label class="form-label">Número de Estación</label>
                                <input type="number" name="site" id="site"
                                       class="form-control" required autocomplete="off" value="">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Contraseña</label>
                                <input type="password" name="password" id="password_e"
                                       class="form-control" required autocomplete="new-password">
                            </div>
                            <button type="submit" class="btn btn-warning w-100">
                                <i class="bi bi-building"></i> Ingresar como Estación
                            </button>
                            <div class="text-center mt-3">
                                <a href="forgot_password.php">¿Olvidaste tu contraseña?</a>
                            </div>
                        </form>
                    </div>
                </div>
                <?php else: ?>
                    <!-- Formulario bloqueado -->
                    <div class="text-center py-3">
                        <i class="bi bi-shield-lock-fill" style="font-size:3rem;color:#ffc107;"></i>
                        <p class="mt-2 text-muted">El formulario se desbloqueará automáticamente.</p>
                        <a href="login.php" class="btn btn-outline-warning mt-2">Recargar página</a>
                    </div>
                <?php endif; ?>
            </div>
            <div class="card-footer text-center">
                <a href="register_user.php">Registrar nuevo usuario</a> |
                <a href="register_device.php">Registrar dispositivo</a>
            </div>
        </div>
    </div>
</div>

<?php if ($bloqueo_activo && $bloqueo_wait > 0): ?>
<script>
(function() {
    var seconds = <?php echo (int)$bloqueo_wait; ?>;
    var el = document.getElementById('countdown');
    if (!el) return;
    var timer = setInterval(function() {
        seconds--;
        if (seconds <= 0) {
            clearInterval(timer);
            window.location.reload();
        } else {
            el.textContent = seconds;
        }
    }, 1000);
})();
</script>
<?php endif; ?>

<?php include 'footer.php'; ?>