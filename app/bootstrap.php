<?php
/**
 * app/bootstrap.php
 *
 * Bootstrap interno de la aplicación. Mantiene las URLs públicas actuales en
 * la raíz, pero concentra constantes de ruta y la carga del stack legacy.
 */

define('EASYPAY_ROOT', dirname(__DIR__));
define('EASYPAY_APP_PATH', __DIR__);
define('EASYPAY_INCLUDES_PATH', EASYPAY_ROOT . '/includes');
define('EASYPAY_PARTIALS_PATH', EASYPAY_ROOT . '/partials');
define('EASYPAY_PUBLIC_PATH', EASYPAY_ROOT);

foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP'] as $_ep_hdr) {
    if (!array_key_exists($_ep_hdr, $_SERVER)) {
        $_SERVER[$_ep_hdr] = '';
    }
}
unset($_ep_hdr);

require_once EASYPAY_INCLUDES_PATH . '/config.php';
