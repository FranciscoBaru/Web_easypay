<?php
// dashboard_user_tech.php - Panel de Servicio Técnico (excluye site 9999 y muestra carteles sin registrar)
require_once 'config.php';

if (!esUsuario() || $_SESSION['user_rol'] != 5) {
    redirigir('login.php');
}

$petroleras = obtenerPetroleras();
$col_ip_service = nombreColumnaIPService();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['service_save_datarep'])) {
    $site_redirect = (int)($_POST['site'] ?? 0);
    if (isset($_POST['csrf_token']) && verificarTokenCSRF($_POST['csrf_token'], false)) {
        guardarDataRep((int)$_POST['datarep_id'], [
            'deviceId' => $_POST['deviceId'] ?? '',
            'repSSID' => $_POST['repSSID'] ?? '',
            'repPassword' => $_POST['repPassword'] ?? '',
            'repIP' => $_POST['repIP'] ?? '',
            'repSubnet' => $_POST['repSubnet'] ?? '',
        ]);
    }
    header('Location: dashboard_user_tech.php?' . http_build_query(['site' => $site_redirect, 'open_service' => '1']));
    exit;
}

if (isset($_GET['service_toggle'], $_GET['service_value'], $_GET['service_token'])) {
    $cartel_id_service = (int)$_GET['service_toggle'];
    $service_value = (int)$_GET['service_value'] === 1 ? 1 : 0;
    if ($cartel_id_service > 0 && verificarTokenCSRF($_GET['service_token'], false)) {
        actualizarIPServiceCartel($cartel_id_service, $service_value);
    }
    $redirect_params = $_GET;
    unset($redirect_params['service_toggle'], $redirect_params['service_value'], $redirect_params['service_site'], $redirect_params['service_token']);
    if (!empty($_GET['service_site'])) {
        $redirect_params['site'] = (int)$_GET['service_site'];
    }
    if ($service_value === 1) {
        header('Location: service_ap_dashboard.php?' . http_build_query([
            'cartel_id' => $cartel_id_service,
            'return' => 'dashboard_user_tech.php',
        ]));
        exit;
    } else {
        unset($redirect_params['open_service']);
    }
    header('Location: dashboard_user_tech.php?' . http_build_query($redirect_params));
    exit;
}

// Obtener todas las estaciones excluyendo site 9999
$sql_all = "SELECT s.site, s.nombre, s.domicilio, s.localidad, s.provincia, s.telefono, s.email, s.cuit, s.petrolera_id,
               s.Fecha, s.hora,
               c.id as cartel_id, c.MAC, c.IP_LAN, IFNULL(c.`$col_ip_service`, 0) as IP_Service,
               c.estado485, c.estadovox, c.precio1, c.precio2, c.precio3, c.precio4, c.precio5,
               c.idproducto1, c.idproducto2, c.idproducto3, c.idproducto4, c.idproducto5,
               CONCAT(c.fecha, ' ', c.hora) as ultima_actualizacion
        FROM sites s
        LEFT JOIN (
            SELECT site, MAX(id) as max_id FROM Cartel GROUP BY site
        ) cm ON s.site = cm.site
        LEFT JOIN Cartel c ON cm.max_id = c.id
        WHERE s.site != 9999
        ORDER BY s.site";
$stmt_all = $conn->prepare($sql_all);
$stmt_all->execute();
$all_stations = $stmt_all->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_all->close();

// Firmware desde IOT
$macs = array_filter(array_column($all_stations, 'MAC'));
$firmware_map = [];
if (!empty($macs)) {
    $conn_iot = new mysqli(IOT_DB_HOST, IOT_DB_USER, IOT_DB_PASS, IOT_DB_NAME);
    if (!$conn_iot->connect_error) {
        $placeholders = implode(',', array_fill(0, count($macs), '?'));
        $sql_fw = "SELECT MAC, firmware FROM Dispositivos WHERE MAC IN ($placeholders)";
        $stmt_fw = $conn_iot->prepare($sql_fw);
        if ($stmt_fw) {
            $types = str_repeat('s', count($macs));
            $stmt_fw->bind_param($types, ...$macs);
            $stmt_fw->execute();
            $result_fw = $stmt_fw->get_result();
            while ($row = $result_fw->fetch_assoc()) {
                $firmware_map[$row['MAC']] = $row['firmware'];
            }
            $stmt_fw->close();
        }
        $conn_iot->close();
    }
}
foreach ($all_stations as &$s) {
    $s['firmware'] = $firmware_map[$s['MAC']] ?? 'N/A';
}
unset($s);

// Estados EasyPay en lote
$estados_wft = obtenerEstadosWFTMultiples($macs);

// Estadísticas
$total_stations = count($all_stations);
$cartel_ok = $vox_ok = $wft_ok = 0;
foreach ($all_stations as $s) {
    $wft_estado = $estados_wft[$s['MAC']] ?? 'Error';
    if ($wft_estado == 'OK') {
        $wft_ok++;
        if ($s['estado485'] == 0) $cartel_ok++;
        if ($s['estadovox'] == 0) $vox_ok++;
    }
}
$cartel_porcentaje = $total_stations > 0 ? round(($cartel_ok / $total_stations) * 100) : 0;
$vox_porcentaje = $total_stations > 0 ? round(($vox_ok / $total_stations) * 100) : 0;
$wft_porcentaje = $total_stations > 0 ? round(($wft_ok / $total_stations) * 100) : 0;

// Filtros
$filter_petrolera = isset($_GET['petrolera']) ? intval($_GET['petrolera']) : 0;
$filter_mac = isset($_GET['mac']) ? trim($_GET['mac']) : '';
$filter_wft = $_GET['wft'] ?? '';
$filter_485 = $_GET['estado485'] ?? '';
$filter_vox = $_GET['estadovox'] ?? '';
$search = trim($_GET['search'] ?? '');

$filtered_stations = [];
foreach ($all_stations as $s) {
    if ($filter_petrolera != 0 && $s['petrolera_id'] != $filter_petrolera) continue;
    if ($filter_mac !== '' && stripos($s['MAC'], $filter_mac) === false) continue;
    $wft_estado = $estados_wft[$s['MAC']] ?? 'Error';
    $estado_texto = ($wft_estado == 'OK') ? 'ok' : 'error';
    if ($filter_wft !== '' && $filter_wft != $estado_texto) continue;
    if ($filter_485 !== '' && $filter_485 != ($s['estado485'] == 0 ? 'ok' : 'error')) continue;
    if ($filter_vox !== '' && $filter_vox != ($s['estadovox'] == 0 ? 'ok' : 'error')) continue;
    if ($search !== '') {
        $match = stripos((string)$s['site'], $search) !== false ||
                 stripos($s['nombre'], $search) !== false ||
                 stripos($s['cuit'], $search) !== false;
        if (!$match) continue;
    }
    $filtered_stations[] = $s;
}

$selected_site = isset($_GET['site']) ? intval($_GET['site']) : 0;
$selected_station = null;
$cartel_activo = null;
foreach ($filtered_stations as $s) {
    if ($s['site'] == $selected_site) {
        $selected_station = $s;
        $cartel_activo = $s;
        break;
    }
}

// Consulta para carteles sin registrar (site = 9999)
$sql_unregistered = "SELECT * FROM Cartel WHERE site = 9999 ORDER BY MAC";
$result_unreg = $conn->query($sql_unregistered);
$unregistered_carteles = $result_unreg ? $result_unreg->fetch_all(MYSQLI_ASSOC) : [];

$query_params = array_filter(['petrolera'=>$filter_petrolera, 'mac'=>$filter_mac, 'wft'=>$filter_wft, 'estado485'=>$filter_485, 'estadovox'=>$filter_vox, 'search'=>$search, 'site'=>$selected_site]);
$refresh_url = '?' . http_build_query($query_params);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="refresh" content="30; url=<?php echo $refresh_url; ?>">
    <title><?php echo APP_NAME; ?> - Técnico</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/ip_service_ap.css">
    <style>
        body { background-color: #121212; color: #fff; }
        main.container { max-width: 100% !important; padding-left: 5% !important; padding-right: 5% !important; }
        .dashboard-container { width: 100% !important; margin: 0 !important; padding: 0 !important;}
        .stations-table { background-color: #1e1e1e; border-radius: 12px; overflow-x: auto; width: 100%; white-space: nowrap; }
        .stations-table th, .stations-table td { white-space: nowrap; padding: 12px 16px; vertical-align: middle; }
        .stations-table th { background-color: #121212; color: #ffc107; border-bottom: 2px solid #ffc107; }
        .stations-table tr { cursor: pointer; transition: background-color 0.2s; }
        .stations-table tr:hover { background-color: #2a2a2a; }
        .stations-table tr.active { background-color: #2a2a2a; border-left: 3px solid #ffc107; }
        .text-ok { color: #28a745 !important; font-weight: 600; }
        .text-error { color: #dc3545 !important; font-weight: 600; }
        .filter-card { background-color: #1e1e1e; border-radius: 12px; padding: 20px; margin-bottom: 20px; }
        .metric-circle { flex: 1; min-width: 140px; text-align: center; background-color: #1e1e1e; border-radius: 12px; padding: 20px 15px; margin: 5px; }
        .circle { position: relative; width: 120px; height: 120px; margin: 0 auto 15px; background-color: #2a2a2a; border-radius: 50%; display: flex; align-items: center; justify-content: center; }
        .circle-value { font-size: 1.8rem; font-weight: bold; color: #ffc107; }
        .circle-svg { position: absolute; width: 100%; height: 100%; transform: rotate(-90deg); }
        .circle-bg { stroke: #444; stroke-width: 6; fill: none; }
        .circle-fill { stroke: #ffc107; stroke-width: 6; fill: none; stroke-linecap: round; transition: stroke-dashoffset 0.8s ease; }
        .price-list { background-color: #1e1e1e; border-radius: 12px; overflow: hidden; }
        .price-item { display: flex; justify-content: space-between; padding: 12px 20px; border-bottom: 1px solid #444; }
        .product-name { color: #ffc107; font-weight: 600; }
        .product-price { font-family: monospace; font-weight: 700; }
        .card.h-100 { height: 100% !important; }
    </style>
</head>
<body data-api-service="<?php echo htmlspecialchars(appAsset('api_ip_service.php')); ?>">
    <?php include 'header.php'; ?>
    <div class="dashboard-container">
        <?php include __DIR__ . '/partials/service_global.php'; ?>
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-tools me-2"></i> Panel de Servicio Técnico</h2>
            <div>
                <button type="button" class="btn btn-outline-info me-2" data-bs-toggle="modal" data-bs-target="#unregisteredModal">
                    <i class="bi bi-tv me-2"></i> Carteles sin registrar (<?php echo count($unregistered_carteles); ?>)
                </button>
                <a href="logout.php" class="btn btn-outline-warning"><i class="bi bi-box-arrow-right me-2"></i> Salir</a>
            </div>
        </div>

        <!-- Métricas -->
        <div class="d-flex flex-wrap gap-3 mb-4">
            <div class="metric-circle"><div class="circle"><span class="circle-value"><?php echo $total_stations; ?></span><svg class="circle-svg" viewBox="0 0 120 120"><circle class="circle-bg" cx="60" cy="60" r="56"></circle><circle class="circle-fill" cx="60" cy="60" r="56" stroke-dashoffset="0"></circle></svg></div><div class="metric-label">Total estaciones</div></div>
            <div class="metric-circle"><div class="circle"><span class="circle-value"><?php echo $cartel_porcentaje; ?>%</span><svg class="circle-svg" viewBox="0 0 120 120"><circle class="circle-bg" cx="60" cy="60" r="56"></circle><circle class="circle-fill" cx="60" cy="60" r="56" stroke-dashoffset="<?php echo (100 - $cartel_porcentaje) * 351.858 / 100; ?>"></circle></svg></div><div class="metric-label">Estado Cartel OK</div><div class="metric-sub"><?php echo $cartel_ok; ?> / <?php echo $total_stations; ?></div></div>
            <div class="metric-circle"><div class="circle"><span class="circle-value"><?php echo $vox_porcentaje; ?>%</span><svg class="circle-svg" viewBox="0 0 120 120"><circle class="circle-bg" cx="60" cy="60" r="56"></circle><circle class="circle-fill" cx="60" cy="60" r="56" stroke-dashoffset="<?php echo (100 - $vox_porcentaje) * 351.858 / 100; ?>"></circle></svg></div><div class="metric-label">Estado VOX OK</div><div class="metric-sub"><?php echo $vox_ok; ?> / <?php echo $total_stations; ?></div></div>
            <div class="metric-circle"><div class="circle"><span class="circle-value"><?php echo $wft_porcentaje; ?>%</span><svg class="circle-svg" viewBox="0 0 120 120"><circle class="circle-bg" cx="60" cy="60" r="56"></circle><circle class="circle-fill" cx="60" cy="60" r="56" stroke-dashoffset="<?php echo (100 - $wft_porcentaje) * 351.858 / 100; ?>"></circle></svg></div><div class="metric-label">Estado EasyPay OK</div><div class="metric-sub"><?php echo $wft_ok; ?> / <?php echo $total_stations; ?></div></div>
        </div>

        <!-- Filtros -->
        <div class="filter-card">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-2"><label>Petrolera</label><select name="petrolera" class="form-select"><option value="0">Todas</option><?php foreach ($petroleras as $p): ?><option value="<?php echo $p['id']; ?>" <?php echo ($filter_petrolera == $p['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($p['nombre']); ?></option><?php endforeach; ?></select></div>
                <div class="col-md-2"><label>MAC</label><input type="text" name="mac" class="form-control" value="<?php echo htmlspecialchars($filter_mac); ?>" placeholder="Ej: 44:1D:64"></div>
                <div class="col-md-2"><label>Estado EasyPay</label><select name="wft" class="form-select"><option value="">Todos</option><option value="ok" <?php echo $filter_wft=='ok'?'selected':''; ?>>OK</option><option value="error" <?php echo $filter_wft=='error'?'selected':''; ?>>Error</option></select></div>
                <div class="col-md-2"><label>Estado Cartel</label><select name="estado485" class="form-select"><option value="">Todos</option><option value="ok" <?php echo $filter_485=='ok'?'selected':''; ?>>OK</option><option value="error" <?php echo $filter_485=='error'?'selected':''; ?>>Error</option></select></div>
                <div class="col-md-2"><label>Estado VOX</label><select name="estadovox" class="form-select"><option value="">Todos</option><option value="ok" <?php echo $filter_vox=='ok'?'selected':''; ?>>OK</option><option value="error" <?php echo $filter_vox=='error'?'selected':''; ?>>Error</option></select></div>
                <div class="col-md-2"><label>Buscar</label><input type="text" name="search" class="form-control" value="<?php echo htmlspecialchars($search); ?>" placeholder="Site, Nombre, CUIT"></div>
                <div class="col-md-12 text-end mt-3"><button type="submit" class="btn btn-warning"><i class="bi bi-funnel"></i> Filtrar</button> <a href="dashboard_user_tech.php" class="btn btn-secondary"><i class="bi bi-eraser"></i> Limpiar</a></div>
            </form>
        </div>

        <!-- Detalle estación seleccionada -->
        <?php if ($selected_station && $cartel_activo): 
            $wft_estado = $estados_wft[$selected_station['MAC']] ?? 'Error';
            $telefono_clean = preg_replace('/[^0-9]/', '', $selected_station['telefono']);
            $whatsapp_url = !empty($telefono_clean) ? "https://wa.me/$telefono_clean" : '#';
        ?>
            <div class="row mb-4">
                <div class="col-md-6 d-flex">
                    <div class="card bg-dark w-100 h-100">
                        <div class="card-header text-warning">
                            <h5 class="mb-0"><i class="bi bi-calculator"></i> Precios actuales</h5>
                        </div>
                        <div class="price-list">
                            <?php 
                            $productos_mostrados = 0;
                            for ($i = 1; $i <= 5; $i++):
                                $idproducto = $cartel_activo['idproducto'.$i] ?? null;
                                if (empty($idproducto)) continue;
                                $nombre_producto = obtenerNombreProducto($selected_station['petrolera_id'], $idproducto);
                                if (empty($nombre_producto) || $nombre_producto == 'Producto sin nombre') continue;
                                $precio = $cartel_activo['precio'.$i] ?? 0;
                                $productos_mostrados++;
                            ?>
                            <div class="price-item">
                                <span class="product-name"><?php echo htmlspecialchars($nombre_producto); ?></span>
                                <span class="product-price">$ <?php echo formatearPrecio($precio); ?></span>
                            </div>
                            <?php endfor; ?>
                            <?php if ($productos_mostrados == 0): ?>
                                <div class="price-item text-center text-muted">
                                    <span>No hay productos configurados para este cartel</span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 d-flex">
                    <div class="card bg-dark w-100 h-100">
                        <div class="card-header text-warning">
                            <h5 class="mb-0"><i class="bi bi-building"></i> Estación <?php echo $selected_station['site']; ?> - <?php echo htmlspecialchars($selected_station['nombre']); ?></h5>
                        </div>
                        <div class="card-body">
                            <p><strong>Domicilio:</strong> <?php echo htmlspecialchars($selected_station['domicilio']); ?></p>
                            <p><strong>Localidad:</strong> <?php echo htmlspecialchars($selected_station['localidad']); ?> - <strong>Provincia:</strong> <?php echo htmlspecialchars($selected_station['provincia']); ?></p>
                            <p><strong>Teléfono:</strong> <?php if (!empty($telefono_clean)): ?><a href="<?php echo $whatsapp_url; ?>" target="_blank" class="text-success"><i class="bi bi-whatsapp"></i> <?php echo htmlspecialchars($selected_station['telefono']); ?></a><?php else: ?><?php echo htmlspecialchars($selected_station['telefono']); ?><?php endif; ?></p>
                            <p><strong>Email:</strong> <a href="mailto:<?php echo htmlspecialchars($selected_station['email']); ?>" class="text-warning"><?php echo htmlspecialchars($selected_station['email']); ?></a></p>
                            <p><strong>CUIT:</strong> <?php echo htmlspecialchars($selected_station['cuit']); ?></p>
                            <hr>
                            <p><strong>MAC:</strong> <?php echo htmlspecialchars($selected_station['MAC']); ?></p>
                            <p><strong>IP LAN:</strong> <?php echo htmlspecialchars($selected_station['IP_LAN'] ?: 'No asignada'); ?></p>
                            <p><strong>Firmware:</strong> <?php echo htmlspecialchars($selected_station['firmware']); ?></p>
                            <p><strong>Estado Cartel:</strong> <?php echo ($wft_estado == 'Error' || $selected_station['estado485'] == 1) ? '<span class="text-error">Error</span>' : '<span class="text-ok">OK</span>'; ?></p>
                            <p><strong>Estado VOX:</strong> <?php echo ($wft_estado == 'Error' || $selected_station['estadovox'] == 1) ? '<span class="text-error">Error</span>' : '<span class="text-ok">OK</span>'; ?></p>
                            <p><strong>Estado EasyPay:</strong> <?php echo ($wft_estado == 'OK') ? '<span class="text-ok">OK</span>' : '<span class="text-error">Error</span>'; ?></p>
                            <p><strong>Última actualización:</strong> <?php echo formatearFechaHora($selected_station['Fecha'], $selected_station['hora']); ?></p>
                            <?php if (!empty($cartel_activo['cartel_id']) && !empty($selected_station['MAC'])):
                                $cartel_id = (int)$cartel_activo['cartel_id'];
                                $cartel_mac = $selected_station['MAC'];
                                $site_id = (int)$selected_station['site'];
                                $ip_service = (int)($cartel_activo['IP_Service'] ?? 0);
                                include __DIR__ . '/partials/ip_service_controls.php';
                            endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Tabla de estaciones -->
        <div class="table-responsive">
            <table class="table stations-table">
                <thead><tr class="text-center"><th>APIES</th><th>Nombre</th><th>Dirección</th><th>Provincia</th><th>MAC</th><th>IP LAN</th><th>Service</th><th>Firmware</th><th>Estado Cartel</th><th>Estado VOX</th><th>Estado EasyPay</th><th>Últ. actualización</th></tr></thead>
                <tbody>
                    <?php foreach ($filtered_stations as $s): 
                        $wft_estado = $estados_wft[$s['MAC']] ?? 'Error';
                        $click_params = array_filter(['site'=>$s['site'], 'petrolera'=>$filter_petrolera, 'mac'=>$filter_mac, 'wft'=>$filter_wft, 'estado485'=>$filter_485, 'estadovox'=>$filter_vox, 'search'=>$search]);
                        $click_url = '?' . http_build_query($click_params);
                    ?>
                    <tr class="text-center <?php echo ($selected_site == $s['site']) ? 'active' : ''; ?>" onclick="window.location.href='<?php echo $click_url; ?>'">
                        <td><?php echo $s['site']; ?></td>
                        <td><?php echo htmlspecialchars($s['nombre']); ?></td>
                        <td><?php echo htmlspecialchars($s['domicilio']); ?></td>
                        <td><?php echo htmlspecialchars($s['provincia']); ?></td>
                        <td><code><?php echo htmlspecialchars($s['MAC']); ?></code></td>
                        <td><?php echo htmlspecialchars($s['IP_LAN'] ?: 'No asignada'); ?></td>
                        <td class="ip-service-cell" onclick="event.stopPropagation();">
                            <?php if (!empty($s['cartel_id']) && !empty($s['MAC'])):
                                $svc_on = (int)($s['IP_Service'] ?? 0) === 1;
                                $service_params = array_merge($click_params, [
                                    'service_toggle' => (int)$s['cartel_id'],
                                    'service_value' => $svc_on ? 0 : 1,
                                    'service_site' => (int)$s['site'],
                                    'service_token' => generarTokenCSRF(),
                                ]);
                                $service_url = '?' . http_build_query($service_params);
                            ?>
                                <a href="<?php echo htmlspecialchars($service_url); ?>"
                                    class="btn btn-sm btn-service-table <?php echo $svc_on ? 'bg-success' : 'bg-secondary'; ?>"
                                    data-cartel-id="<?php echo (int)$s['cartel_id']; ?>"
                                    data-mac="<?php echo htmlspecialchars($s['MAC'], ENT_QUOTES); ?>"
                                    data-site="<?php echo (int)$s['site']; ?>"
                                    data-active="<?php echo $svc_on ? '1' : '0'; ?>">
                                    <?php echo $svc_on ? 'ON' : 'OFF'; ?>
                                </a>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($s['firmware']); ?></td>
                        <td><?php echo ($wft_estado == 'Error' || $s['estado485'] == 1) ? '<span class="text-error">Error</span>' : '<span class="text-ok">OK</span>'; ?></td>
                        <td><?php echo ($wft_estado == 'Error' || $s['estadovox'] == 1) ? '<span class="text-error">Error</span>' : '<span class="text-ok">OK</span>'; ?></td>
                        <td><?php echo ($wft_estado == 'OK') ? '<span class="text-ok">OK</span>' : '<span class="text-error">Error</span>'; ?></td>
                        <td><?php echo formatearFechaHora($s['Fecha'], $s['hora']); ?></td>
                    </tr>
                    <?php if (isset($_GET['open_service']) && $_GET['open_service'] === '1' && $selected_site == $s['site'] && !empty($s['MAC'])):
                        $cartel_mac = $s['MAC'];
                        $site_id = (int)$s['site'];
                        $datarep = obtenerDataRepPorMac($cartel_mac);
                        if (!$datarep) {
                            $datarep = asegurarDataRepParaMac($cartel_mac);
                        }
                    ?>
                    <tr>
                        <td colspan="12">
                            <?php include __DIR__ . '/partials/service_ap_form.php'; ?>
                        </td>
                    </tr>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal de carteles sin registrar -->
    <div class="modal fade" id="unregisteredModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-tv"></i> Carteles sin registrar (site = 9999)</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <?php if (empty($unregistered_carteles)): ?>
                        <div class="alert alert-info">No hay carteles sin registrar.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-dark">
                                <thead>
                                    <tr class="text-center">
                                        <th>MAC</th>
                                        <th>IP LAN</th>
                                        <th>Estado 485</th>
                                        <th>Estado VOX</th>
                                        <th>Últ. actualización</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($unregistered_carteles as $cartel): 
                                        $wft_estado = obtenerEstadoWFT($cartel['MAC']);
                                    ?>
                                    <tr class="text-center">
                                        <td><code><?php echo htmlspecialchars($cartel['MAC']); ?></code></td>
                                        <td><?php echo htmlspecialchars($cartel['IP_LAN'] ?: 'No asignada'); ?></td>
                                        <td><?php echo ($wft_estado == 'Error' || $cartel['estado485'] == 1) ? '<span class="text-error">Error</span>' : '<span class="text-ok">OK</span>'; ?></td>
                                        <td><?php echo ($wft_estado == 'Error' || $cartel['estadovox'] == 1) ? '<span class="text-error">Error</span>' : '<span class="text-ok">OK</span>'; ?></td>
                                        <td><?php echo formatearFechaHora($cartel['fecha'], $cartel['hora']); ?></td>
                                        <td>
                                            <a href="complete_site_registration.php?mac=<?php echo urlencode($cartel['MAC']); ?>" class="btn btn-sm btn-primary">
                                                <i class="bi bi-pencil-square"></i> Completar registro
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <?php include 'footer.php'; ?>
    <script src="<?php echo htmlspecialchars(appAsset('js/ip_service_ap.js')); ?>"></script>
</body>
</html>
