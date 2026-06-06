<?php
// reporte_transacciones_admin.php — Reporte de transacciones para roles SOP/Técnico/Admin
// Acceso: roles 4 (Petrolera), 5 (Técnico), 9 (Soporte)
require_once __DIR__ . '/config.php';

if (!esUsuario() || !in_array((int)$_SESSION['user_rol'], [4, 5, 9])) {
    redirigir('login.php');
}

// ── Función de traducción de estado ─────────────────────────────────────────
function traducirEstadoAdmin(string $status): string {
    if ($status === 'approved') return 'Pagado MP';
    if ($status === 'PAID')     return 'Pagado AppYPF';
    return htmlspecialchars($status);
}

// ── Obtener SOLO estaciones que tienen dispositivos en IOT.Dispositivos ────────
// JOIN cruzado entre MercadoPago.sites (conn_mp) e IOT.Dispositivos (conn_iot).
// Se obtienen los sites con dispositivos desde IOT y luego se cruzan con nombres.
$sites_con_disp = [];
$res_sites_iot = $conn_iot->query(
    "SELECT DISTINCT site FROM Dispositivos WHERE site IS NOT NULL AND site != 9999 ORDER BY site"
);
if ($res_sites_iot) {
    while ($r = $res_sites_iot->fetch_assoc()) {
        $sites_con_disp[] = (int)$r['site'];
    }
}

$todas_estaciones = [];
if (!empty($sites_con_disp)) {
    $placeholders_est = implode(',', array_fill(0, count($sites_con_disp), '?'));
    $sql_est = "SELECT {$MP_SITE['site']} AS site, {$MP_SITE['nombre']} AS nombre
                FROM sites
                WHERE {$MP_SITE['site']} IN ($placeholders_est)
                ORDER BY {$MP_SITE['site']}";
    $stmt_est = $conn_mp->prepare($sql_est);
    if ($stmt_est) {
        $types_est = str_repeat('i', count($sites_con_disp));
        $stmt_est->bind_param($types_est, ...$sites_con_disp);
        $stmt_est->execute();
        $todas_estaciones = $stmt_est->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt_est->close();
    }
}

// ── Determinar si el usuario viene con un site preseleccionado ───────────────
$site_prefill = isset($_GET['site']) ? intval($_GET['site']) : 0;

// ── Leer parámetros de filtro ────────────────────────────────────────────────
// Los datos SOLO se consultan cuando se envía el formulario de filtro.
$filtrar_activo  = (isset($_POST['filtrar']) || isset($_GET['filtrar']));
$data            = [];
$error           = '';
$mensaje_info    = '';

$fecha_desde     = date('Y-m-d', strtotime('-30 days'));
$fecha_hasta     = date('Y-m-d');
$site_sel        = $site_prefill;
$pos_sel         = 'todos';

// Cajas disponibles para la estación seleccionada (se llena tras elegir site)
$cajas_estacion  = [];
$dispositivos_opciones = [];

if ($filtrar_activo) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $fecha_desde = $_POST['fecha_desde'] ?? $fecha_desde;
        $fecha_hasta = $_POST['fecha_hasta'] ?? $fecha_hasta;
        $site_sel    = intval($_POST['site_sel'] ?? 0);
        $pos_sel     = $_POST['pos'] ?? 'todos';
    } else {
        $fecha_desde = $_GET['fecha_desde'] ?? $fecha_desde;
        $fecha_hasta = $_GET['fecha_hasta'] ?? $fecha_hasta;
        $site_sel    = intval($_GET['site_sel'] ?? $site_prefill);
        $pos_sel     = $_GET['pos'] ?? 'todos';
    }

    // Validaciones básicas
    if ($site_sel <= 0) {
        $error = 'Debe seleccionar una estación.';
    } elseif ($fecha_hasta < $fecha_desde) {
        $error = "La fecha 'hasta' no puede ser menor que la fecha 'desde'.";
    } else {
        // Obtener cajas reales del site seleccionado
        $stmt_cajas = $conn_mp->prepare(
            "SELECT DISTINCT pos FROM qrs WHERE site = ? AND pos BETWEEN 71 AND 80 ORDER BY pos"
        );
        $stmt_cajas->bind_param("i", $site_sel);
        $stmt_cajas->execute();
        $res_cajas = $stmt_cajas->get_result();
        while ($row = $res_cajas->fetch_assoc()) {
            $cajas_estacion[] = $row['pos'];
        }
        $stmt_cajas->close();

        // Construir opciones de dispositivo
        foreach ($cajas_estacion as $pos) {
            $nombre_disp = '';
            $stmt_dev = $conn_iot->prepare(
                "SELECT Dispositivo FROM Dispositivos WHERE site = ? AND pos_1 = ? LIMIT 1"
            );
            if ($stmt_dev) {
                $stmt_dev->bind_param("ii", $site_sel, $pos);
                $stmt_dev->execute();
                $dev = $stmt_dev->get_result()->fetch_assoc();
                if ($dev) $nombre_disp = $dev['Dispositivo'];
                $stmt_dev->close();
            }
            $dispositivos_opciones[$pos] = ($nombre_disp ?: "Caja $pos") . " (Caja $pos)";
        }
        $dispositivos_opciones['todos'] = 'Todos los dispositivos';

        // Validar pos seleccionado
        if ($pos_sel !== 'todos' && !in_array($pos_sel, $cajas_estacion)) {
            if (!empty($cajas_estacion)) {
                $error = "La caja seleccionada no es válida para esta estación.";
            } else {
                $error = "Esta estación no tiene cajas registradas (pos 71-80).";
            }
        }

        if (empty($error)) {
            // ── Construir consulta ───────────────────────────────────────────
            $sql = "SELECT ot.idTransaccion, ot.idPago, ot.fecha, ot.hora, ot.importe, ot.status,
                           COALESCE(SUM(dt.cantidad), 0) AS cantidad_total,
                           GROUP_CONCAT(DISTINCT dt.producto SEPARATOR ', ') AS productos
                    FROM orden_tienda ot
                    LEFT JOIN detalle_tienda dt ON ot.idTransaccion = dt.idOrden
                    WHERE ot.site = ? AND ot.fecha BETWEEN ? AND ?
                    AND ot.status IN ('approved', 'PAID')";
            $params = [$site_sel, $fecha_desde, $fecha_hasta];
            $types  = "iss";

            if ($pos_sel !== 'todos') {
                $sql    .= " AND ot.pos = ?";
                $params[] = (string)$pos_sel;
                $types  .= "s";
            } else {
                if (!empty($cajas_estacion)) {
                    $placeholders = implode(',', array_fill(0, count($cajas_estacion), '?'));
                    $sql         .= " AND ot.pos IN ($placeholders)";
                    foreach ($cajas_estacion as $c) {
                        $params[] = (string)$c;
                        $types   .= "s";
                    }
                } else {
                    $sql .= " AND 1=0"; // sin cajas → sin resultados
                }
            }

            $sql .= " GROUP BY ot.idTransaccion, ot.idPago, ot.fecha, ot.hora, ot.importe, ot.status
                      ORDER BY ot.fecha ASC, ot.hora ASC";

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

            if (empty($data) && empty($error)) {
                $mensaje_info = "No se encontraron transacciones para los filtros seleccionados.";
            }
        }
    }
}

// ── Nombre estación seleccionada (para encabezado de reporte) ────────────────
$nombre_estacion_sel = '';
foreach ($todas_estaciones as $e) {
    if ((int)$e['site'] === $site_sel) {
        $nombre_estacion_sel = $e['nombre'];
        break;
    }
}
$nombre_disp_filtro = ($pos_sel !== 'todos')
    ? ($dispositivos_opciones[$pos_sel] ?? "Caja $pos_sel")
    : 'Todos los dispositivos';

// ── Exportar CSV ─────────────────────────────────────────────────────────────
if (isset($_GET['export_csv']) && !empty($data)) {
    $filename = "transacciones_site{$site_sel}_" . date('Ymd') . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Estación', 'ID Transacción', 'ID Pago', 'Fecha', 'Hora', 'Producto(s)', 'Cantidad Total', 'Importe Total', 'Estado']);
    foreach ($data as $row) {
        fputcsv($output, [
            $site_sel,
            $row['idTransaccion'],
            $row['idPago'],
            $row['fecha'],
            $row['hora'],
            $row['productos'],
            number_format($row['cantidad_total'], 2, ',', '.'),
            number_format($row['importe'],        2, ',', '.'),
            traducirEstadoAdmin($row['status'])
        ]);
    }
    fclose($output);
    exit;
}

// ── Modo impresión ───────────────────────────────────────────────────────────
$is_print = (isset($_GET['print']) && $_GET['print'] == 1);
if (!$is_print) include 'header.php';
?>
<style>
    .report-container { max-width: 100%; padding: 0 5%; }
    .filter-card {
        background-color: #1e1e1e;
        border-radius: 12px;
        padding: 20px;
        margin-bottom: 20px;
        border: 1px solid #444;
    }
    .report-header {
        background-color: #1a1a1a;
        border-left: 4px solid #ffc107;
        padding: 12px 16px;
        border-radius: 6px;
        margin-bottom: 16px;
        font-size: .9rem;
        color: #ccc;
    }
    .report-header p { margin-bottom: 4px; }
    .report-header strong { color: #ffc107; }
    h2 { color: #ffc107; }
    .form-control, .form-select {
        background-color: #2d2d2d;
        border: 1px solid #444;
        color: #fff;
    }
    .form-control:focus, .form-select:focus {
        border-color: #ffc107;
        box-shadow: 0 0 0 .2rem rgba(255,193,7,.25);
    }
    @media print {
        .no-print, .navbar, footer, .filter-card, .alert { display: none !important; }
        body, .report-container { background: #fff !important; color: #000 !important; }
        table { font-size: 0.65rem; }
    }
</style>

<?php if (!$is_print): ?>
<div class="report-container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="bi bi-file-text"></i> Reporte de Transacciones</h2>
        <div class="no-print d-flex gap-2 flex-wrap justify-content-end">
            <?php if ($filtrar_activo && !empty($data)): ?>
                <button onclick="abrirImpresionAdmin()" class="btn btn-outline-warning">
                    <i class="bi bi-printer"></i> Imprimir
                </button>
                <a href="?export_csv=1&filtrar=1&site_sel=<?php echo $site_sel; ?>&fecha_desde=<?php echo urlencode($fecha_desde); ?>&fecha_hasta=<?php echo urlencode($fecha_hasta); ?>&pos=<?php echo urlencode($pos_sel); ?>"
                   class="btn btn-outline-warning">
                    <i class="bi bi-file-excel"></i> Exportar CSV
                </a>
            <?php endif; ?>
            <a href="<?php echo isset($_SERVER['HTTP_REFERER']) ? htmlspecialchars($_SERVER['HTTP_REFERER']) : 'dashboard_sop.php'; ?>"
               class="btn btn-outline-warning">
                <i class="bi bi-arrow-left"></i> Volver
            </a>
        </div>
    </div>

    <!-- ── Formulario de filtros ── -->
    <div class="filter-card">
        <form method="POST" id="formFiltros" class="row g-3 align-items-end">
            <!-- Estación: buscador + combo -->
            <div class="col-md-3">
                <label class="form-label text-white">
                    Estación <span class="text-danger">*</span>
                    <small class="text-muted ms-1">(<?php echo count($todas_estaciones); ?> con dispositivos)</small>
                </label>
                <!-- Input de búsqueda live -->
                <input type="text" id="buscar_estacion" class="form-control mb-1"
                       placeholder="🔍 Buscar por N° o nombre..."
                       autocomplete="off"
                       oninput="filtrarEstaciones(this.value)">
                <!-- Combo nativo -->
                <select name="site_sel" id="site_sel" class="form-select" required
                        onchange="actualizarCajas(this.value); sincronizarBuscador(this)">
                    <option value="">— Seleccione estación —</option>
                    <?php foreach ($todas_estaciones as $e): ?>
                        <option value="<?php echo (int)$e['site']; ?>"
                                data-nombre="<?php echo htmlspecialchars(strtolower($e['nombre'])); ?>"
                            <?php echo ((int)$e['site'] === $site_sel) ? 'selected' : ''; ?>>
                            <?php echo (int)$e['site']; ?> — <?php echo htmlspecialchars($e['nombre']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <!-- Fecha desde -->
            <div class="col-md-2">
                <label class="form-label text-white">Fecha desde</label>
                <input type="date" name="fecha_desde" class="form-control"
                       value="<?php echo $fecha_desde; ?>" required>
            </div>
            <!-- Fecha hasta -->
            <div class="col-md-2">
                <label class="form-label text-white">Fecha hasta</label>
                <input type="date" name="fecha_hasta" class="form-control"
                       value="<?php echo $fecha_hasta; ?>" required>
            </div>
            <!-- Dispositivo/Caja -->
            <div class="col-md-3">
                <label class="form-label text-white">Dispositivo (Caja)</label>
                <select name="pos" id="pos_select" class="form-select">
                    <?php if ($filtrar_activo && !empty($dispositivos_opciones)): ?>
                        <?php foreach ($dispositivos_opciones as $pos => $nombre): ?>
                            <option value="<?php echo $pos; ?>"
                                <?php echo ($pos_sel == $pos) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($nombre); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <option value="todos">Todos los dispositivos</option>
                    <?php endif; ?>
                </select>
            </div>
            <!-- Botón -->
            <div class="col-md-2">
                <button type="submit" name="filtrar" class="btn btn-warning w-100">
                    <i class="bi bi-funnel"></i> Filtrar
                </button>
            </div>
        </form>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger"><i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>
    <?php if ($mensaje_info): ?>
        <div class="alert alert-info"><?php echo htmlspecialchars($mensaje_info); ?></div>
    <?php endif; ?>

    <?php if (!$filtrar_activo): ?>
        <div class="text-center py-5 text-muted">
            <i class="bi bi-funnel fs-1 d-block mb-3" style="color:#ffc107;opacity:.5;"></i>
            <p class="fs-5">Seleccione una estación y el rango de fechas, luego haga clic en <strong class="text-warning">Filtrar</strong> para generar el reporte.</p>
        </div>
    <?php elseif (!empty($data)): ?>
        <!-- ── Encabezado del reporte ── -->
        <div class="report-header">
            <p><strong>Estación:</strong> <?php echo $site_sel; ?> — <?php echo htmlspecialchars($nombre_estacion_sel); ?></p>
            <p><strong>Período:</strong> <?php echo date('d/m/Y', strtotime($fecha_desde)); ?> al <?php echo date('d/m/Y', strtotime($fecha_hasta)); ?></p>
            <p><strong>Dispositivo:</strong> <?php echo htmlspecialchars($nombre_disp_filtro); ?></p>
            <p><strong>Generado:</strong> <?php echo date('d/m/Y H:i:s'); ?></p>
        </div>
        <!-- ── Tabla ── -->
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
                        <td><?php echo traducirEstadoAdmin($row['status']); ?></td>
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
    <?php endif; ?>
</div>

<script>
// ── Filtrar opciones del select de estación por texto ────────────────────────
function filtrarEstaciones(texto) {
    const term  = texto.trim().toLowerCase();
    const sel   = document.getElementById('site_sel');
    const opts  = sel.querySelectorAll('option');
    let primerVisible = null;

    opts.forEach(opt => {
        if (!opt.value) { opt.style.display = ''; return; } // placeholder
        const siteTxt  = opt.value.toLowerCase();
        const nombreTxt = (opt.getAttribute('data-nombre') || '').toLowerCase();
        const coincide  = !term || siteTxt.includes(term) || nombreTxt.includes(term);
        opt.style.display = coincide ? '' : 'none';
        if (coincide && primerVisible === null && opt.value) primerVisible = opt;
    });

    // Si la opción seleccionada actual quedó oculta, limpiar selección
    const seleccionada = sel.options[sel.selectedIndex];
    if (seleccionada && seleccionada.style.display === 'none') {
        sel.value = '';
        actualizarCajas('');
    }
    // Resaltar con borde amarillo mientras hay texto de búsqueda
    document.getElementById('buscar_estacion').style.borderColor = term ? '#ffc107' : '#444';
}

// Al elegir manualmente en el combo, sincroniza el buscador con el nombre elegido
function sincronizarBuscador(selEl) {
    const opt    = selEl.options[selEl.selectedIndex];
    const input  = document.getElementById('buscar_estacion');
    if (opt && opt.value) {
        // Limpiar buscador para que todos vuelvan a ser visibles al próxima apertura
        input.value = '';
        filtrarEstaciones('');
    }
}

// ── Actualizar opciones de caja via AJAX al cambiar de estación ──────────────
function actualizarCajas(siteVal) {
    const sel = document.getElementById('pos_select');
    sel.innerHTML = '<option value="todos">Todos los dispositivos</option>';
    if (!siteVal) return;
    fetch(`get_cajas_site.php?site=${encodeURIComponent(siteVal)}`)
        .then(r => r.json())
        .then(cajas => {
            cajas.forEach(c => {
                const opt = document.createElement('option');
                opt.value = c.pos;
                opt.textContent = c.label;
                sel.appendChild(opt);
            });
        })
        .catch(() => {});
}

function abrirImpresionAdmin() {
    const fd = new FormData(document.getElementById('formFiltros'));
    const params = new URLSearchParams(fd);
    params.append('print', '1');
    const url = `reporte_transacciones_admin.php?filtrar=1&${params.toString()}`;
    const win = window.open(url, '_blank');
    win.onload = function() { win.print(); };
}

// Inicializar: si hay una estación preseleccionada al cargar, poblar cajas
document.addEventListener('DOMContentLoaded', () => {
    const sel = document.getElementById('site_sel');
    if (sel && sel.value) actualizarCajas(sel.value);
});
</script>

<?php include 'footer.php'; ?>

<?php else: /* ── MODO IMPRESIÓN ── */ ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte Transacciones — Estación <?php echo $site_sel; ?></title>
    <style>
        body { font-family: Arial, sans-serif; font-size: .75rem; margin: 10px; color: #000; }
        h2  { font-size: 1rem; margin-bottom: 4px; }
        p   { margin: 2px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th  { background-color: #ddd; border: 1px solid #999; padding: 4px; text-align: center; }
        td  { border: 1px solid #ccc; padding: 3px 5px; text-align: center; }
        td.text-start { text-align: left; }
        tfoot tr { background-color: #ffc107; font-weight: bold; }
    </style>
</head>
<body>
    <h2>Reporte de Transacciones — Estación <?php echo $site_sel; ?> <?php echo htmlspecialchars($nombre_estacion_sel); ?></h2>
    <p><strong>Período:</strong> <?php echo date('d/m/Y', strtotime($fecha_desde)); ?> al <?php echo date('d/m/Y', strtotime($fecha_hasta)); ?></p>
    <p><strong>Dispositivo:</strong> <?php echo htmlspecialchars($nombre_disp_filtro); ?></p>
    <p><strong>Generado:</strong> <?php echo date('d/m/Y H:i:s'); ?></p>

    <?php if (!empty($data)): ?>
    <table>
        <thead>
            <tr>
                <th>ID Transacción</th><th>ID Pago</th><th>Fecha</th><th>Hora</th>
                <th>Producto(s)</th><th>Cantidad Total</th><th>Importe Total</th><th>Estado</th>
            </tr>
        </thead>
        <tbody>
            <?php $total_general = 0; foreach ($data as $row): $total_general += $row['importe']; ?>
            <tr>
                <td><?php echo $row['idTransaccion']; ?></td>
                <td><?php echo $row['idPago']; ?></td>
                <td><?php echo date('d/m/Y', strtotime($row['fecha'])); ?></td>
                <td><?php echo $row['hora']; ?></td>
                <td class="text-start"><?php echo htmlspecialchars($row['productos']); ?></td>
                <td><?php echo number_format($row['cantidad_total'], 2, ',', '.'); ?></td>
                <td>$ <?php echo number_format($row['importe'], 2, ',', '.'); ?></td>
                <td><?php echo traducirEstadoAdmin($row['status']); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="6" style="text-align:right;">TOTAL GENERAL:</td>
                <td colspan="2">$ <?php echo number_format($total_general, 2, ',', '.'); ?></td>
            </tr>
        </tfoot>
    </table>
    <?php else: ?>
        <p>No se encontraron transacciones para los filtros seleccionados.</p>
    <?php endif; ?>

    <script>window.onload = function(){ window.print(); };</script>
</body>
</html>
<?php endif; ?>
