<?php
// reporte_transacciones.php - Reporte de transacciones con estados personalizados
require_once __DIR__ . '/config.php';

if (!esEstacion()) {
    redirigir('login.php');
}

$site_num = $_SESSION['site_numero'];
$error = '';
$data = [];
$debug = false; // Cambiar a true para ver consulta SQL (solo desarrollo)

// Función para traducir estado
function traducirEstado($status) {
    if ($status === 'approved') return 'Pagado MP';
    if ($status === 'PAID') return 'Pagado AppYPF';
    return $status;
}

// Obtener las cajas REALES para este site (desde la tabla qrs, pos entre 71 y 80)
$cajas_reales = [];
$sql_cajas = "SELECT DISTINCT pos FROM qrs WHERE site = ? AND pos BETWEEN 71 AND 80 ORDER BY pos";
$stmt_cajas = $conn_mp->prepare($sql_cajas);
if ($stmt_cajas) {
    $stmt_cajas->bind_param("i", $site_num);
    $stmt_cajas->execute();
    $result_cajas = $stmt_cajas->get_result();
    while ($row = $result_cajas->fetch_assoc()) {
        $cajas_reales[] = $row['pos'];
    }
    $stmt_cajas->close();
}

// Opciones para el selector: solo las cajas reales
$dispositivos_opciones = [];
foreach ($cajas_reales as $pos) {
    $nombre_dispositivo = '';
    $stmt_dev = $conn_iot->prepare("SELECT Dispositivo FROM Dispositivos WHERE site = ? AND pos_1 = ? LIMIT 1");
    if ($stmt_dev) {
        $stmt_dev->bind_param("ii", $site_num, $pos);
        $stmt_dev->execute();
        $dev = $stmt_dev->get_result()->fetch_assoc();
        if ($dev) $nombre_dispositivo = $dev['Dispositivo'];
        $stmt_dev->close();
    }
    $dispositivos_opciones[$pos] = ($nombre_dispositivo ? $nombre_dispositivo : "Caja $pos") . " (Caja $pos)";
}
$dispositivos_opciones['todos'] = 'Todos los dispositivos';

// Leer parámetros (POST o GET)
$fecha_desde = date('Y-m-d', strtotime('-30 days'));
$fecha_hasta = date('Y-m-d');
$pos_seleccionado = 'todos';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['filtrar'])) {
    $fecha_desde = $_POST['fecha_desde'] ?? date('Y-m-d', strtotime('-30 days'));
    $fecha_hasta = $_POST['fecha_hasta'] ?? date('Y-m-d');
    $pos_seleccionado = $_POST['pos'] ?? 'todos';
} elseif (isset($_GET['filtrar'])) {
    $fecha_desde = $_GET['fecha_desde'] ?? date('Y-m-d', strtotime('-30 days'));
    $fecha_hasta = $_GET['fecha_hasta'] ?? date('Y-m-d');
    $pos_seleccionado = $_GET['pos'] ?? 'todos';
}

// Validar fechas
if ($fecha_hasta < $fecha_desde) {
    $error = "La fecha 'hasta' no puede ser menor que la fecha 'desde'.";
}

// Construir consulta base
$sql = "SELECT ot.idTransaccion, ot.idPago, ot.fecha, ot.hora, ot.importe, ot.status,
               COALESCE(SUM(dt.cantidad), 0) as cantidad_total,
               GROUP_CONCAT(DISTINCT dt.producto SEPARATOR ', ') as productos
        FROM orden_tienda ot
        LEFT JOIN detalle_tienda dt ON ot.idTransaccion = dt.idOrden
        WHERE ot.site = ? AND ot.fecha BETWEEN ? AND ?
        AND ot.status IN ('approved', 'PAID')";
$params = [$site_num, $fecha_desde, $fecha_hasta];
$types = "iss";

// Aplicar filtro por POS
if ($pos_seleccionado != 'todos') {
    if (in_array($pos_seleccionado, $cajas_reales)) {
        $sql .= " AND ot.pos = ?";
        $params[] = (string)$pos_seleccionado;
        $types .= "s";
    } else {
        $error = "La caja seleccionada no es válida para esta estación.";
        $sql .= " AND 1=0";
    }
} else {
    if (!empty($cajas_reales)) {
        $placeholders = implode(',', array_fill(0, count($cajas_reales), '?'));
        $sql .= " AND ot.pos IN ($placeholders)";
        foreach ($cajas_reales as $c) {
            $params[] = (string)$c;
            $types .= "s";
        }
    } else {
        $sql .= " AND 1=0";
    }
}
$sql .= " GROUP BY ot.idTransaccion, ot.idPago, ot.fecha, ot.hora, ot.importe, ot.status
          ORDER BY ot.fecha ASC, ot.hora ASC";

if ($debug) {
    echo "<pre style='background:#eee;color:#000;padding:10px;'>";
    echo "SQL: $sql\nParams: "; print_r($params);
    echo "\nTypes: $types\n</pre>";
}

if (empty($error)) {
    $stmt = $conn_mp->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
        $stmt->close();
    } else {
        $error = "Error en la consulta: " . $conn_mp->error;
    }
}

$nombre_dispositivo_filtro = ($pos_seleccionado != 'todos') ? ($dispositivos_opciones[$pos_seleccionado] ?? "Caja $pos_seleccionado") : 'Todos los dispositivos';

// Exportar a CSV (con estado traducido)
if (isset($_GET['export_csv']) && !empty($data)) {
    $filename = "transacciones_site_{$site_num}_" . date('Ymd') . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['ID Transacción', 'ID Pago', 'Fecha', 'Hora', 'Producto(s)', 'Cantidad Total', 'Importe Total', 'Estado']);
    foreach ($data as $row) {
        fputcsv($output, [
            $row['idTransaccion'],
            $row['idPago'],
            $row['fecha'],
            $row['hora'],
            $row['productos'],
            number_format($row['cantidad_total'], 2, ',', '.'),
            number_format($row['importe'], 2, ',', '.'),
            traducirEstado($row['status'])
        ]);
    }
    fclose($output);
    exit;
}

$is_print = isset($_GET['print']) && $_GET['print'] == 1;
if (!$is_print) include 'header.php';
?>
<?php if (!$is_print): ?>
<div class="report-container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="bi bi-file-text"></i> Reporte de transacciones</h2>
        <div class="no-print action-buttons">
            <button onclick="abrirImpresionNuevaPestana()" class="btn btn-outline-warning me-2"><i class="bi bi-printer"></i> Imprimir en nueva pestaña</button>
            <?php if (!empty($data)): ?>
                <a href="?export_csv=1&fecha_desde=<?php echo urlencode($fecha_desde); ?>&fecha_hasta=<?php echo urlencode($fecha_hasta); ?>&pos=<?php echo urlencode($pos_seleccionado); ?>&filtrar=1" class="btn btn-outline-warning me-2"><i class="bi bi-file-excel"></i> Exportar a CSV</a>
            <?php endif; ?>
            <a href="dashboard_site.php" class="btn btn-outline-warning"><i class="bi bi-arrow-left"></i> Volver</a>
        </div>
    </div>

    <div class="filter-card no-print">
        <form method="POST" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Fecha desde</label>
                <input type="date" name="fecha_desde" class="form-control" value="<?php echo $fecha_desde; ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Fecha hasta</label>
                <input type="date" name="fecha_hasta" class="form-control" value="<?php echo $fecha_hasta; ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Dispositivo (Caja)</label>
                <select name="pos" class="form-select">
                    <?php foreach ($dispositivos_opciones as $pos => $nombre): ?>
                        <option value="<?php echo $pos; ?>" <?php echo ($pos_seleccionado == $pos) ? 'selected' : ''; ?>><?php echo htmlspecialchars($nombre); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <button type="submit" name="filtrar" class="btn btn-warning w-100"><i class="bi bi-funnel"></i> Filtrar</button>
            </div>
        </form>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if (!empty($data)): ?>
        <div class="report-header">
            <p><strong>Estación:</strong> <?php echo $site_num; ?> - <?php echo htmlspecialchars($nombre_estacion ?? ''); ?></p>
            <p><strong>Período:</strong> <?php echo date('d/m/Y', strtotime($fecha_desde)); ?> al <?php echo date('d/m/Y', strtotime($fecha_hasta)); ?></p>
            <p><strong>Dispositivo:</strong> <?php echo htmlspecialchars($nombre_dispositivo_filtro); ?></p>
            <p><strong>Fecha de reporte:</strong> <?php echo date('d/m/Y H:i:s'); ?></p>
        </div>
        <div class="table-responsive">
            <table class="table table-dark table-hover">
                <thead>
                    <tr class="text-center">
                        <th>ID Transacción</th>
                        <th>ID Pago</th>
                        <th>Fecha</th>
                        <th>Hora</th>
                        <th>Producto(s)</th>
                        <th>Cantidad Total</th>
                        <th>Importe Total</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $total_general = 0; foreach ($data as $row): $total_general += $row['importe']; ?>
                        <tr class="text-center">
                            <td><?php echo $row['idTransaccion']; ?></td>
                            <td><?php echo $row['idPago']; ?></td>
                            <td><?php echo date('d/m/Y', strtotime($row['fecha'])); ?></td>
                            <td><?php echo $row['hora']; ?></td>
                            <td class="text-start"><?php echo htmlspecialchars($row['productos']); ?></td>
                            <td><?php echo number_format($row['cantidad_total'], 2, ',', '.'); ?></td>
                            <td>$ <?php echo number_format($row['importe'], 2, ',', '.'); ?></td>
                            <td><?php echo traducirEstado($row['status']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="bg-warning text-dark fw-bold">
                        <td colspan="6" class="text-end">TOTAL GENERAL:</td>
                        <td colspan="2" class="text-start">$ <?php echo number_format($total_general, 2, ',', '.'); ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    <?php elseif ($_SERVER['REQUEST_METHOD'] == 'POST' || isset($_GET['filtrar'])): ?>
        <div class="alert alert-info">No se encontraron transacciones para los filtros seleccionados.</div>
    <?php endif; ?>
</div>

<script>
    function abrirImpresionNuevaPestana() {
        const fechaDesde = document.querySelector('input[name="fecha_desde"]').value;
        const fechaHasta = document.querySelector('input[name="fecha_hasta"]').value;
        const pos = document.querySelector('select[name="pos"]').value;
        const url = `?print=1&filtrar=1&fecha_desde=${encodeURIComponent(fechaDesde)}&fecha_hasta=${encodeURIComponent(fechaHasta)}&pos=${encodeURIComponent(pos)}`;
        const ventana = window.open(url, '_blank');
        ventana.onload = function() { ventana.print(); };
    }
</script>

<?php include 'footer.php'; ?>
<?php else: /* MODO IMPRESIÓN */ ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de transacciones - Estación <?php echo htmlspecialchars((string)$site_num); ?></title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 0.75rem; margin: 10px; color: #000; background: #fff; }
        h2 { font-size: 1rem; margin: 0 0 6px; }
        p { margin: 2px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; table-layout: fixed; }
        th { background-color: #ddd; border: 1px solid #999; padding: 4px; text-align: center; }
        td { border: 1px solid #ccc; padding: 3px 5px; text-align: center; vertical-align: top; word-break: break-word; }
        td.text-start { text-align: left; }
        tfoot tr { background-color: #ffc107; font-weight: bold; }
        .col-id { width: 17%; }
        .col-pago { width: 12%; }
        .col-fecha { width: 9%; }
        .col-hora { width: 8%; }
        .col-productos { width: 26%; }
        .col-cantidad { width: 9%; }
        .col-importe { width: 10%; }
        .col-estado { width: 9%; }
    </style>
</head>
<body>
    <h2>Reporte de transacciones - Estación <?php echo htmlspecialchars((string)$site_num); ?> <?php echo htmlspecialchars($nombre_estacion ?? ''); ?></h2>
    <p><strong>Período:</strong> <?php echo date('d/m/Y', strtotime($fecha_desde)); ?> al <?php echo date('d/m/Y', strtotime($fecha_hasta)); ?></p>
    <p><strong>Dispositivo:</strong> <?php echo htmlspecialchars($nombre_dispositivo_filtro); ?></p>
    <p><strong>Fecha de reporte:</strong> <?php echo date('d/m/Y H:i:s'); ?></p>

    <?php if (!empty($data)): ?>
        <table>
            <thead>
                <tr>
                    <th class="col-id">ID Transacción</th>
                    <th class="col-pago">ID Pago</th>
                    <th class="col-fecha">Fecha</th>
                    <th class="col-hora">Hora</th>
                    <th class="col-productos">Producto(s)</th>
                    <th class="col-cantidad">Cantidad Total</th>
                    <th class="col-importe">Importe Total</th>
                    <th class="col-estado">Estado</th>
                </tr>
            </thead>
            <tbody>
                <?php $total_general = 0; foreach ($data as $row): $total_general += $row['importe']; ?>
                    <tr>
                        <td><?php echo htmlspecialchars((string)$row['idTransaccion']); ?></td>
                        <td><?php echo htmlspecialchars((string)$row['idPago']); ?></td>
                        <td><?php echo date('d/m/Y', strtotime($row['fecha'])); ?></td>
                        <td><?php echo htmlspecialchars((string)$row['hora']); ?></td>
                        <td class="text-start"><?php echo htmlspecialchars($row['productos']); ?></td>
                        <td><?php echo number_format($row['cantidad_total'], 2, ',', '.'); ?></td>
                        <td>$ <?php echo number_format($row['importe'], 2, ',', '.'); ?></td>
                        <td><?php echo htmlspecialchars(traducirEstado($row['status'])); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="6" style="text-align: right;">TOTAL GENERAL:</td>
                    <td colspan="2" style="text-align: left;">$ <?php echo number_format($total_general, 2, ',', '.'); ?></td>
                </tr>
            </tfoot>
        </table>
    <?php else: ?>
        <p>No se encontraron transacciones para los filtros seleccionados.</p>
    <?php endif; ?>

    <script>window.onload = function() { window.print(); };</script>
</body>
</html>
<?php endif; ?>