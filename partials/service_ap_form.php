<?php
/**
 * partials/service_ap_form.php
 *
 * Requiere: $datarep, $cartel_mac, $site_id.
 */
$datarep = is_array($datarep ?? null) ? $datarep : [];
?>
<form method="POST" class="service-ap-form">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generarTokenCSRF()); ?>">
    <input type="hidden" name="service_save_datarep" value="1">
    <input type="hidden" name="site" value="<?php echo (int)($site_id ?? 0); ?>">
    <input type="hidden" name="datarep_id" value="<?php echo (int)($datarep['Id'] ?? 0); ?>">

    <div class="row g-3 align-items-end">
        <div class="col-md-2">
            <label class="form-label">MAC</label>
            <input class="form-control" value="<?php echo htmlspecialchars((string)($cartel_mac ?? '')); ?>" disabled>
        </div>
        <div class="col-md-2">
            <label class="form-label">Device ID</label>
            <input class="form-control" name="deviceId" maxlength="15" value="<?php echo htmlspecialchars((string)($datarep['deviceId'] ?? 'ER-001')); ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label">SSID</label>
            <input class="form-control" name="repSSID" maxlength="20" value="<?php echo htmlspecialchars((string)($datarep['repSSID'] ?? 'Service')); ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label">Password</label>
            <input class="form-control" name="repPassword" maxlength="20" value="<?php echo htmlspecialchars((string)($datarep['repPassword'] ?? 'Sopservice26')); ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label">IP AP</label>
            <input class="form-control" name="repIP" maxlength="18" value="<?php echo htmlspecialchars((string)($datarep['repIP'] ?? '192.10.10.1')); ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label">Subred</label>
            <input class="form-control" name="repSubnet" maxlength="20" value="<?php echo htmlspecialchars((string)($datarep['repSubnet'] ?? '255.255.255.0')); ?>">
        </div>
        <div class="col-12 text-end">
            <button class="btn btn-warning btn-sm" type="submit">Guardar configuracion AP</button>
        </div>
    </div>
</form>
