<?php
// logout.php — Cierre de sesión seguro
session_start();

// 1. Limpiar datos de sesión
$_SESSION = [];

// 2. Eliminar la cookie de sesión del navegador
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(), '', time() - 42000,
        $params['path'], $params['domain'],
        $params['secure'], $params['httponly']
    );
}

// 3. Destruir la sesión en el servidor
session_destroy();

header('Location: login.php');
exit;