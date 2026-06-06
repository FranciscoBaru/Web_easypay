<?php
// complete_device_registration.php — Completa registro de dispositivo tras verificación
require_once 'config.php';
$mac = $_GET['mac'] ?? '';
if (!$mac) redirigir('register_device.php');

// Verificar que la solicitud exista y NO haya expirado
$stmt = $conn_clientes->prepare("SELECT email FROM pendientes_registro WHERE MAC = ? AND expira > NOW()");
$stmt->bind_param("s", $mac);
$stmt->execute();
$pendiente = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$pendiente) die('No hay solicitud activa o el enlace ha expirado. Solicite un nuevo registro.');
$stmt = $conn_mp->prepare("SELECT {$MP_SITE['site']} as site, {$MP_SITE['nombre']} as nombre FROM sites WHERE {$MP_SITE['email']} = ?");
$stmt->bind_param("s", $pendiente['email']);
$stmt->execute();
$site = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$site) die('No se encontró la estación asociada.');
if (asignarDispositivo($mac, $site['site'])) {
    $del = $conn_clientes->prepare("DELETE FROM pendientes_registro WHERE MAC = ?");
    $del->bind_param("s", $mac);
    $del->execute();
    $del->close();
    $success = "Dispositivo registrado exitosamente en la estación {$site['site']} - {$site['nombre']}.";
} else $error = "Error al asignar dispositivo.";
include 'header.php';
?>
<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card bg-dark">
            <div class="card-header text-center"><h4>Registro de dispositivo</h4></div>
            <div class="card-body">
                <?php if (isset($error)): ?><div class="alert alert-danger"><?php echo $error; ?></div><?php endif; ?>
                <?php if (isset($success)): ?><div class="alert alert-success"><?php echo $success; ?></div><?php endif; ?>
                <div class="text-center"><a href="login.php" class="btn btn-primary">Ir al inicio</a></div>
            </div>
        </div>
    </div>
</div>
<?php include 'footer.php'; ?>