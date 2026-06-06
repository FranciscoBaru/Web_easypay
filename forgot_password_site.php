<?php
require_once 'config.php';
if (estaLogueado()) redirigir('index.php');
$error = '';
$success = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!isset($_POST['csrf_token']) || !verificarTokenCSRF($_POST['csrf_token'])) {
        $error = 'Error de seguridad';
    } else {
        $mac = strtoupper(trim($_POST['mac']));
        $email = trim($_POST['email']);
        if (!preg_match('/^([0-9A-F]{2}[:-]){5}([0-9A-F]{2})$/i', $mac)) {
            $error = 'Formato de MAC inválido';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Email inválido';
        } else {
            // Verificar que el site exista en MercadoPago.sites con ese email
            $stmt = $conn_mp->prepare("SELECT site FROM sites WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $site = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$site) {
                $error = 'No hay ninguna estación registrada con ese email.';
            } elseif (!existeMAC($mac)) {
                $error = 'La MAC no existe en la base de datos de dispositivos.';
            } else {
                // Verificar si ya está registrado
                $check = $conn_iot->prepare("SELECT id FROM Dispositivos WHERE MAC = ? AND site IS NOT NULL");
                $check->bind_param("s", $mac);
                $check->execute();
                if ($check->get_result()->num_rows > 0) {
                    $error = 'Este dispositivo ya está registrado en otra estación.';
                } else {
                    // Crear solicitud en pendientes_registro (tabla en CLIENTES)
                    $token = generarTokenVerificacion();
                    $expira = date('Y-m-d H:i:s', strtotime('+24 hours'));
                    $stmt = $conn_clientes->prepare("INSERT INTO pendientes_registro (MAC, email, token, expira) VALUES (?, ?, ?, ?)");
                    $stmt->bind_param("ssss", $mac, $email, $token, $expira);
                    if ($stmt->execute()) {
                        if (enviarEmailVerificacionDispositivo($email, $token, $mac)) {
                            $success = 'Se ha enviado un enlace de verificación a su correo.';
                        } else {
                            $error = 'Error al enviar correo.';
                        }
                    } else {
                        $error = 'Error al registrar solicitud.';
                    }
                    $stmt->close();
                }
                $check->close();
            }
        }
    }
}
include 'header.php';
?>
<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card bg-dark">
            <div class="card-header text-center"><h4>Registrar Dispositivo</h4></div>
            <div class="card-body">
                <?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
                <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo generarTokenCSRF(); ?>">
                    <div class="mb-3"><label>Dirección MAC *</label><input type="text" name="mac" class="form-control" placeholder="44:1D:64:CC:DC:AC" required value=""></div>
                    <div class="mb-3"><label>Correo electrónico (asociado a la estación) *</label><input type="email" name="email" class="form-control" required value=""></div>
                    <button type="submit" class="btn btn-primary w-100">Solicitar registro</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php include 'footer.php'; ?>