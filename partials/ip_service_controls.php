<?php
/**
 * partials/ip_service_controls.php
 *
 * Requiere: $cartel_id, $cartel_mac, $site_id, $ip_service.
 */
$svc_on = (int)($ip_service ?? 0) === 1;
$service_params = [
    'service_toggle' => (int)$cartel_id,
    'service_value' => $svc_on ? 0 : 1,
    'service_site' => (int)$site_id,
    'service_token' => generarTokenCSRF(),
    'site' => (int)$site_id,
];
$service_url = 'dashboard_user_tech.php?' . http_build_query($service_params);
$config_url = 'service_ap_dashboard.php?' . http_build_query([
    'cartel_id' => (int)$cartel_id,
    'return' => basename($_SERVER['SCRIPT_NAME'] ?? 'dashboard_user_tech.php'),
]);
?>
<div class="ip-service-controls mt-3">
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <span class="badge <?php echo $svc_on ? 'bg-success' : 'bg-secondary'; ?>">
            Service <?php echo $svc_on ? 'ON' : 'OFF'; ?>
        </span>
        <a href="<?php echo htmlspecialchars($service_url); ?>"
           class="btn btn-sm <?php echo $svc_on ? 'btn-outline-danger' : 'btn-outline-success'; ?> btn-service-table"
           data-cartel-id="<?php echo (int)$cartel_id; ?>"
           data-mac="<?php echo htmlspecialchars((string)$cartel_mac, ENT_QUOTES); ?>"
           data-site="<?php echo (int)$site_id; ?>"
           data-active="<?php echo $svc_on ? '1' : '0'; ?>">
            <?php echo $svc_on ? 'Desactivar servicio' : 'Activar servicio'; ?>
        </a>
        <a href="<?php echo htmlspecialchars($config_url); ?>" class="btn btn-sm btn-outline-info">
            Configurar AP
        </a>
    </div>
</div>
