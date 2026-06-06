<?php
// get_cajas_site.php — Devuelve las cajas (pos 71-80) de un site en JSON
// Usado por reporte_transacciones_admin.php via fetch()
require_once __DIR__ . '/config.php';

header('Content-Type: application/json');

if (!esUsuario() || !in_array((int)$_SESSION['user_rol'], [4, 5, 9])) {
    echo json_encode([]);
    exit;
}

$site = isset($_GET['site']) ? intval($_GET['site']) : 0;
if ($site <= 0) {
    echo json_encode([]);
    exit;
}

$cajas = [];
$stmt = $conn_mp->prepare(
    "SELECT DISTINCT pos FROM qrs WHERE site = ? AND pos BETWEEN 71 AND 80 ORDER BY pos"
);
$stmt->bind_param("i", $site);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $pos = $row['pos'];
    // Buscar nombre del dispositivo en IOT
    $nombre = "Caja $pos";
    $stmt2 = $conn_iot->prepare(
        "SELECT Dispositivo FROM Dispositivos WHERE site = ? AND pos_1 = ? LIMIT 1"
    );
    if ($stmt2) {
        $stmt2->bind_param("ii", $site, $pos);
        $stmt2->execute();
        $dev = $stmt2->get_result()->fetch_assoc();
        if ($dev && $dev['Dispositivo']) {
            $nombre = $dev['Dispositivo'] . " (Caja $pos)";
        }
        $stmt2->close();
    }
    $cajas[] = ['pos' => $pos, 'label' => $nombre];
}
$stmt->close();

echo json_encode($cajas);
