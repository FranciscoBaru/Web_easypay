<?php
// verify_device.php — Verifica token de registro de dispositivo
require_once 'config.php';
$token = $_GET['token'] ?? '';
$mac   = $_GET['mac']   ?? '';
if (!$token || !$mac) die('Enlace inválido.');

// Buscar token verificando que NO haya expirado
$stmt = $conn_clientes->prepare(
    "SELECT email FROM pendientes_registro WHERE token = ? AND MAC = ? AND expira > NOW()"
);
$stmt->bind_param("ss", $token, $mac);
$stmt->execute();
$pendiente = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pendiente) {
    // Limpiar token expirado si existe
    $del = $conn_clientes->prepare("DELETE FROM pendientes_registro WHERE token = ? AND expira <= NOW()");
    if ($del) { $del->bind_param("s", $token); $del->execute(); $del->close(); }
    die('El enlace ha expirado o es inválido. Por favor, solicite un nuevo registro.');
}

header("Location: complete_device_registration.php?mac=" . urlencode($mac));
exit;
?>