<?php
// dashboard_site.php - Panel de la estación (sin botones de impresión/exportación)
require_once __DIR__ . '/config.php';

if (!esEstacion()) {
    redirigir('login.php');
}

$site_num = $_SESSION['site_numero'];
$mensaje = '';
$error = '';

// Obtener el nombre real de la estación desde MercadoPago.sites
$nombre_estacion = '';
$sql = "SELECT nombreEstacion FROM sites WHERE site = ?";
$stmt = $conn_mp->prepare($sql);
if ($stmt) {
    $stmt->bind_param("i", $site_num);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $nombre_estacion = $row['nombreEstacion'];
    }
    $stmt->close();
}
if (empty($nombre_estacion)) {
    $nombre_estacion = "APIES $site_num";
}

// Mapeo de tipo a nombre de dispositivo (incluye Cartel Stilux para edición)
$tipos_dispositivo = [
    1 => 'Aspiradora',
    2 => 'Dispenser agua caliente',
    3 => 'Acceso sanitarios',
    4 => 'Poste Inflado',
    5 => 'Cartel de precios'
];

// Obtener las cajas disponibles para este site desde MercadoPago.qrs
$cajas_disponibles = [0];
$sql_cajas = "SELECT pos FROM qrs WHERE site = ? AND pos BETWEEN 71 AND 80 ORDER BY pos";
$stmt_cajas = $conn_mp->prepare($sql_cajas);
if ($stmt_cajas) {
    $stmt_cajas->bind_param("i", $site_num);
    $stmt_cajas->execute();
    $result_cajas = $stmt_cajas->get_result();
    while ($row = $result_cajas->fetch_assoc()) {
        $cajas_disponibles[] = (int)$row['pos'];
    }
    $stmt_cajas->close();
}

// Verificar si existen dispositivos de tipo 3 (Acceso sanitarios) para mostrar el botón RFID
$tiene_acceso_sanitario = false;
$stmt_tipo3 = $conn_iot->prepare("SELECT COUNT(*) as total FROM Dispositivos WHERE site = ? AND Tipo = 3");
if ($stmt_tipo3) {
    $stmt_tipo3->bind_param("i", $site_num);
    $stmt_tipo3->execute();
    $res_tipo3 = $stmt_tipo3->get_result()->fetch_assoc();
    $tiene_acceso_sanitario = ($res_tipo3['total'] > 0);
    $stmt_tipo3->close();
}

// Procesar actualización de dispositivo
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'edit_device') {
    if (!verificarTokenCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Error de seguridad';
    } else {
        $id = intval($_POST['id']);
        $tipo = intval($_POST['tipo']);
        $descripcion = trim($_POST['descripcion']);
        $caja = trim($_POST['caja']);
        $tiempo = intval($_POST['tiempo']);
        $monto = floatval($_POST['monto']);
        $codigo_producto = intval($_POST['codigo_producto']);
        $nombre_producto = trim($_POST['nombre_producto']);

        $dispositivo_nombre = $tipos_dispositivo[$tipo] ?? 'Dispositivo';

        if ($tiempo < 1 || $tiempo > 69) {
            $error = 'El tiempo debe estar entre 1 y 69 minutos';
        } elseif ($caja != '0' && !in_array((int)$caja, $cajas_disponibles)) {
            $error = 'La caja seleccionada no es válida para esta estación';
        } elseif ($codigo_producto < 1 || $codigo_producto > 99999) {
            $error = 'El código de producto debe estar entre 1 y 99999';
        } elseif (strlen($nombre_producto) > 35) {
            $error = 'El nombre del producto no puede superar los 35 caracteres';
        } else {
            $sql_upd = "UPDATE Dispositivos SET 
                            Tipo = ?, Dispositivo = ?, Descripcion = ?, pos_1 = ?, 
                            Tiempo = ?, PreUni = ?, IdProducto = ?, Producto = ?
                        WHERE id = ? AND site = ?";
            $stmt_upd = $conn_iot->prepare($sql_upd);
            if ($stmt_upd) {
                $stmt_upd->bind_param("issssdisss", 
                    $tipo, $dispositivo_nombre, $descripcion, $caja, $tiempo, $monto, $codigo_producto, $nombre_producto, $id, $site_num);
                if ($stmt_upd->execute()) {
                    $mensaje = "Dispositivo actualizado correctamente";
                } else {
                    $error = "Error al actualizar: " . $stmt_upd->error;
                }
                $stmt_upd->close();
            } else {
                $error = "Error en la preparación de la consulta";
            }
        }
    }
    header("Location: dashboard_site.php?mensaje=" . urlencode($mensaje) . "&error=" . urlencode($error));
    exit;
}

// Obtener TODOS los dispositivos de la estación (para la tabla)
$todos_dispositivos = obtenerDispositivosPorSite($site_num);
$dispositivos_tabla = $todos_dispositivos;

// Para el resumen: excluimos Tipo = 5 (Cartel Stilux)
$dispositivos_actividad = array_filter($todos_dispositivos, function($d) {
    return !isset($d['Tipo']) || $d['Tipo'] != 5;
});
$dispositivos_actividad = array_values($dispositivos_actividad);

// Resumen de actividad (últimos 30 días) - solo para dispositivos no cartel
$fecha_desde = date('Y-m-d', strtotime('-30 days'));
$fecha_hasta = date('Y-m-d');
$resumen_dispositivos = [];

foreach ($dispositivos_actividad as $d) {
    $pos = $d['pos_1'];
    if ($pos == '0' || empty($pos)) {
        $resumen_dispositivos[] = [
            'nombre' => $d['Dispositivo'],
            'pos' => '0',
            'transacciones' => 0,
            'monto' => 0
        ];
    } else {
        $sql_stats = "SELECT 
                            COUNT(*) as total_transacciones,
                            SUM(importe) as total_monto
                      FROM orden_tienda 
                      WHERE site = ? AND pos = ? 
                        AND fecha BETWEEN ? AND ?
                        AND status IN ('approved', 'PAID')";
        $stmt_stats = $conn_mp->prepare($sql_stats);
        if ($stmt_stats) {
            $stmt_stats->bind_param("isss", $site_num, $pos, $fecha_desde, $fecha_hasta);
            $stmt_stats->execute();
            $stats = $stmt_stats->get_result()->fetch_assoc();
            $stmt_stats->close();
            $resumen_dispositivos[] = [
                'nombre' => $d['Dispositivo'],
                'pos' => $pos,
                'transacciones' => $stats['total_transacciones'] ?? 0,
                'monto' => $stats['total_monto'] ?? 0
            ];
        } else {
            $resumen_dispositivos[] = [
                'nombre' => $d['Dispositivo'],
                'pos' => $pos,
                'transacciones' => 0,
                'monto' => 0
            ];
        }
    }
}

include 'header.php';
?>
<style>
    main.container { max-width: 100% !important; padding-left: 5% !important; padding-right: 5% !important; }
    .custom-container {
        max-width: 100% !important;
        margin: 0 auto !important;
        padding: 0 15px !important;
    }
    .table-dark {
        background-color: #1e1e1e;
        color: #fff;
        width: 100%;
    }
    .table-dark th {
        background-color: #121212;
        color: #ffc107;
        border-bottom: 2px solid #ffc107;
        text-align: center;
        padding: 12px;
    }
    .table-dark td {
        border-top: 1px solid #444;
        vertical-align: middle;
        padding: 10px;
    }
    .btn-outline-warning, .btn-warning {
        background-color: #ffc107;
        border-color: #ffc107;
        color: #212529;
        font-weight: 600;
    }
    .btn-outline-warning:hover, .btn-warning:hover {
        background-color: #e6ac00;
        border-color: #e6ac00;
        color: #212529;
    }
    h2, h3 {
        color: #ffc107;
    }
    .alert-info {
        background-color: #1e1e1e;
        border-color: #ffc107;
        color: #ffc107;
    }
    .text-start {
        text-align: left !important;
    }
    .text-end {
        text-align: right !important;
    }
    .modal-content {
        background-color: #1e1e1e;
        color: #fff;
    }
    .modal-header {
        border-bottom-color: #ffc107;
        background-color: #121212;
        color: #ffc107;
    }
    .btn-close {
        filter: invert(1);
    }
    .form-control, .form-select {
        background-color: #2d2d2d;
        border: 1px solid #444;
        color: #fff;
    }
    .form-control:focus, .form-select:focus {
        border-color: #ffc107;
        box-shadow: 0 0 0 0.2rem rgba(255,193,7,0.25);
    }
    .resumen-card {
        background-color: #1e1e1e;
        border-radius: 12px;
        padding: 15px;
        margin-bottom: 15px;
        text-align: center;
        transition: transform 0.2s;
        border: 1px solid #444;
    }
    .resumen-card:hover {
        transform: translateY(-5px);
        border-color: #ffc107;
    }
    .resumen-card h5 {
        color: #ffc107;
        font-size: 1rem;
        margin-bottom: 10px;
    }
    .resumen-card .caja-num {
        font-size: 0.85rem;
        color: #aaa;
    }
    .resumen-card .transacciones {
        font-size: 1.8rem;
        font-weight: bold;
        color: #fff;
    }
    .resumen-card .monto {
        font-size: 1.2rem;
        font-weight: bold;
        color: #ffc107;
    }
    .resumen-card .small-label {
        font-size: 0.7rem;
        color: #aaa;
    }
    @media print {
        .no-print, .btn, .navbar, footer, .modal, .alert {
            display: none !important;
        }
        body, .custom-container, .table-dark, .resumen-card {
            background-color: white !important;
            color: black !important;
        }
        .table-dark th {
            background-color: #ddd !important;
            color: black !important;
        }
        .resumen-card {
            border: 1px solid #ccc;
            page-break-inside: avoid;
        }
    }
</style>

<div class="custom-container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="bi bi-building"></i> Empresa <?php echo $site_num; ?> - <?php echo htmlspecialchars($nombre_estacion); ?></h2>
        <div class="no-print">
            <a href="reporte_transacciones.php" class="btn btn-outline-warning me-2"><i class="bi bi-file-text"></i> Reporte de transacciones</a>
            <?php if ($tiene_acceso_sanitario): ?>
                <a href="rfid.php" class="btn btn-outline-warning me-2"><i class="bi bi-tag"></i> Pulseras JPV</a>
            <?php endif; ?>
            <a href="usuario_eess.php" class="btn btn-outline-warning me-2"><i class="bi bi-people"></i> Gestión de Usuarios</a>
            <a href="perfil_estacion.php" class="btn btn-outline-warning me-2"><i class="bi bi-person-circle"></i> Mi Perfil</a>
            <a href="logout.php" class="btn btn-outline-warning"><i class="bi bi-box-arrow-right"></i> Salir</a>
        </div>
    </div>

    <?php if ($mensaje): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($mensaje); ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <h3 class="mb-3"><i class="bi bi-bar-chart-steps"></i> Actividad últimos 30 días</h3>
    <div class="row">
        <?php if (empty($resumen_dispositivos)): ?>
            <div class="col-12">
                <div class="alert alert-info">No hay dispositivos (excepto carteles) en esta estación.</div>
            </div>
        <?php else: ?>
            <?php foreach ($resumen_dispositivos as $rd): ?>
                <div class="col-md-3 col-sm-6 mb-3">
                    <div class="resumen-card">
                        <h5><?php echo htmlspecialchars($rd['nombre']); ?></h5>
                        <div class="caja-num">
                            <?php echo ($rd['pos'] == '0') ? 'Sin caja' : 'Caja: ' . htmlspecialchars($rd['pos']); ?>
                        </div>
                        <div class="transacciones"><?php echo number_format($rd['transacciones'], 0, ',', '.'); ?></div>
                        <div class="small-label">Transacciones</div>
                        <div class="monto">$ <?php echo number_format($rd['monto'], 0, ',', '.'); ?></div>
                        <div class="small-label">Monto total</div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <h3 class="mb-3 mt-4"><i class="bi bi-hdd-stack"></i> Listado de dispositivos</h3>
    <?php if (empty($dispositivos_tabla)): ?>
        <div class="alert alert-info">No hay dispositivos asociados a esta estación.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-dark table-hover">
                <thead>
                    <tr class="text-center">
                        <th>Dispositivo</th>
                        <th>Detalle</th>
                        <th>Caja</th>
                        <th>Tiempo (min)</th>
                        <th>Monto</th>
                        <th>Código Producto</th>
                        <th>Producto</th>
                        <th>Nro Serie</th>
                        <th>MAC</th>
                        <th>IP LAN</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($dispositivos_tabla as $d): ?>
                        <?php $tipo_actual = $d['Tipo'] ?? 1; ?>
                        <tr>
                            <td class="text-start"><?php echo htmlspecialchars($d['Dispositivo']); ?></td>
                            <td class="text-start"><?php echo htmlspecialchars($d['Descripcion']); ?></td>
                            <td class="text-center"><?php echo htmlspecialchars($d['pos_1']); ?></td>
                            <td class="text-center"><?php echo $d['Tiempo']; ?></td>
                            <td class="text-end">$ <?php echo number_format($d['PreUni'], 0, ',', '.'); ?></td>
                            <td class="text-center"><?php echo htmlspecialchars($d['IdProducto']); ?></td>
                            <td class="text-start"><?php echo htmlspecialchars($d['Producto']); ?></td>
                            <td class="text-center"><?php echo htmlspecialchars($d['Serial']); ?></td>
                            <td class="text-center"><code><?php echo htmlspecialchars($d['MAC']); ?></code></td>
                            <td class="text-center"><?php echo htmlspecialchars($d['IP_LAN'] ?: 'No asignada'); ?></td>
                            <td class="text-center">
                                <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#editModal"
                                    data-id="<?php echo $d['id']; ?>"
                                    data-tipo="<?php echo $tipo_actual; ?>"
                                    data-descripcion="<?php echo htmlspecialchars($d['Descripcion']); ?>"
                                    data-caja="<?php echo htmlspecialchars($d['pos_1']); ?>"
                                    data-tiempo="<?php echo $d['Tiempo']; ?>"
                                    data-monto="<?php echo $d['PreUni']; ?>"
                                    data-codigo_producto="<?php echo $d['IdProducto']; ?>"
                                    data-nombre_producto="<?php echo htmlspecialchars($d['Producto']); ?>">
                                    <i class="bi bi-pencil-square"></i> Editar
                                </button>
                             </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Modal de edición de dispositivo -->
<div class="modal fade" id="editModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generarTokenCSRF(); ?>">
                <input type="hidden" name="action" value="edit_device">
                <input type="hidden" name="id" id="edit_id">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-pencil-square"></i> Editar dispositivo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Tipo de dispositivo</label>
                            <select name="tipo" id="edit_tipo" class="form-select" required>
                                <option value="1">Aspiradora</option>
                                <option value="2">Dispenser agua caliente</option>
                                <option value="3">Acceso sanitarios</option>
                                <option value="4">Poste Inflado</option>
                                <option value="5">Cartel de precios</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Detalle (descripción)</label>
                            <input type="text" name="descripcion" id="edit_descripcion" class="form-control" required>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Código de producto (1-99999)</label>
                            <input type="number" name="codigo_producto" id="edit_codigo_producto" class="form-control" min="1" max="99999" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Nombre del producto (max 35)</label>
                            <input type="text" name="nombre_producto" id="edit_nombre_producto" class="form-control" maxlength="35" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Caja</label>
                            <select name="caja" id="edit_caja" class="form-select">
                                <option value="0">Sin caja</option>
                                <?php foreach ($cajas_disponibles as $c): ?>
                                    <?php if ($c != 0): ?>
                                        <option value="<?php echo $c; ?>">Caja <?php echo $c; ?></option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Tiempo (minutos) - entre 1 y 69</label>
                            <input type="number" name="tiempo" id="edit_tiempo" class="form-control" min="1" max="69" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Monto ($)</label>
                            <input type="number" step="0.01" name="monto" id="edit_monto" class="form-control" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-warning">Guardar cambios</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    const editModal = document.getElementById('editModal');
    editModal.addEventListener('show.bs.modal', function(event) {
        const button = event.relatedTarget;
        document.getElementById('edit_id').value = button.getAttribute('data-id');
        document.getElementById('edit_tipo').value = button.getAttribute('data-tipo');
        document.getElementById('edit_descripcion').value = button.getAttribute('data-descripcion');
        document.getElementById('edit_caja').value = button.getAttribute('data-caja');
        document.getElementById('edit_tiempo').value = button.getAttribute('data-tiempo');
        document.getElementById('edit_monto').value = button.getAttribute('data-monto');
        document.getElementById('edit_codigo_producto').value = button.getAttribute('data-codigo_producto');
        document.getElementById('edit_nombre_producto').value = button.getAttribute('data-nombre_producto');
    });
</script>

<?php include 'footer.php'; ?>