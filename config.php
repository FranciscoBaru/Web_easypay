<?php
/**
 * config.php — Punto de entrada de configuración (wrapper de raíz)
 *
 * Define EASYPAY_APP_ENTRY para que includes/config.php
 * sepa que la carga viene desde un punto de entrada legítimo.
 */
define('EASYPAY_APP_ENTRY', true);

require_once __DIR__ . '/app/bootstrap.php';