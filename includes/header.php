<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars(defined('PAGE_TITLE') ? PAGE_TITLE : APP_NAME); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="<?php echo rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\'); ?>/css/style.css">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid px-4">
            <a class="navbar-brand" href="index.php">
                <i class="bi bi-credit-card"></i> <?php echo htmlspecialchars(APP_NAME); ?>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav"
                    aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <?php if (estaLogueado()): ?>
                        <?php if (esUsuario()): ?>
                            <li class="nav-item">
                                <a class="nav-link" href="dashboard_user.php">
                                    <i class="bi bi-person-circle"></i>
                                    <?php echo htmlspecialchars($_SESSION['user_nombre']); ?>
                                </a>
                            </li>
                            <?php if ((int)$_SESSION['user_rol'] === 1): ?>
                                <li class="nav-item">
                                    <a class="nav-link" href="user_stations.php">
                                        <i class="bi bi-building"></i> Mis Estaciones
                                    </a>
                                </li>
                            <?php elseif (in_array((int)$_SESSION['user_rol'], [4,5,9])): ?>
                                <li class="nav-item">
                                    <a class="nav-link" href="dashboard_sop.php">
                                        <i class="bi bi-hdd-stack"></i> Dispositivos
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link" href="dashboard_user_sop.php">
                                        <i class="bi bi-building-gear"></i> Estaciones
                                    </a>
                                </li>
                            <?php endif; ?>
                        <?php elseif (esEstacion()): ?>
                            <li class="nav-item">
                                <a class="nav-link" href="dashboard_site.php">
                                    <i class="bi bi-building"></i>
                                    Estación <?php echo htmlspecialchars($_SESSION['site_numero'] . ' — ' . $_SESSION['site_nombre']); ?>
                                </a>
                            </li>
                        <?php endif; ?>
                        <li class="nav-item">
                            <a class="nav-link text-warning" href="logout.php">
                                <i class="bi bi-box-arrow-right"></i> Salir
                            </a>
                        </li>
                    <?php else: ?>
                        <li class="nav-item">
                            <a class="nav-link" href="login.php"><i class="bi bi-box-arrow-in-right"></i> Ingresar</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="register_user.php"><i class="bi bi-person-plus"></i> Registrarse</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>
    <main class="container-fluid px-4 my-4">
