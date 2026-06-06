<?php
require_once 'config.php';
if (!esUsuario() || $_SESSION['user_rol'] != 1) redirigir('login.php');
$user_dni = $_SESSION['user_dni'];

// Relaciones en CLIENTES; sites en MercadoPago (cada conexión usa su propio usuario)
$mis_sites = [];
$sql_rel = "SELECT apies FROM Relaciones WHERE DNI = ? AND estado = 0 ORDER BY apies";
$stmt = $conn_clientes->prepare($sql_rel);
if ($stmt) {
    $stmt->bind_param("s", $user_dni);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $mis_sites[] = $row['apies'];
    }
    $stmt->close();
}

$stations = [];
if (!empty($mis_sites)) {
    $col_site     = $MP_SITE['site'];
    $col_nombre   = $MP_SITE['nombre'];
    $col_email    = $MP_SITE['email'];
    $col_telefono = $MP_SITE['telefono'];
    $select = ["{$col_site} AS apies", "{$col_nombre} AS nombre"];
    if ($col_email)    $select[] = "{$col_email} AS email";
    if ($col_telefono) $select[] = "{$col_telefono} AS telefono";
    $placeholders = implode(',', array_fill(0, count($mis_sites), '?'));
    $sql_sites = "SELECT " . implode(', ', $select) . " FROM sites WHERE {$col_site} IN ({$placeholders}) ORDER BY {$col_site}";
    $stmt = $conn_mp->prepare($sql_sites);
    if ($stmt) {
        $types = str_repeat('i', count($mis_sites));
        $stmt->bind_param($types, ...$mis_sites);
        $stmt->execute();
        $stations = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
}
include 'header.php';
?>
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="bi bi-building"></i> Mis Estaciones</h2>
        <a href="dashboard_user_dispositivos.php" class="btn btn-outline-warning">
            <i class="bi bi-hdd-stack"></i> Mis Dispositivos
        </a>
    </div>
    <?php if (empty($stations)): ?>
        <div class="alert alert-info">No tiene estaciones asociadas.</div>
    <?php else: ?>
        <table class="table table-dark">
            <thead><tr><th>N° Estación</th><th>Nombre</th><th>Email</th><th>Teléfono</th></tr></thead>
            <tbody>
                <?php foreach ($stations as $s): ?>
                <tr>
                    <td><?php echo htmlspecialchars($s['apies']); ?></td>
                    <td><?php echo htmlspecialchars($s['nombre']); ?></td>
                    <td><?php echo htmlspecialchars($s['email'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($s['telefono'] ?? ''); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
<?php include 'footer.php'; ?>