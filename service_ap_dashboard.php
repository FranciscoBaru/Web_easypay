<?php
require_once 'config.php';

if (!usuarioPuedeGestionarIPService()) {
    redirigir('login.php');
}

$cartel_id = (int)($_GET['cartel_id'] ?? $_POST['cartel_id'] ?? 0);
$return = $_GET['return'] ?? $_POST['return'] ?? 'dashboard_user_sop.php';
$allowed_returns = ['dashboard_user_sop.php', 'dashboard_user_tech.php'];
if (!in_array($return, $allowed_returns, true)) {
    $return = 'dashboard_user_sop.php';
}

$cartel = $cartel_id > 0 ? obtenerCartelPorId($cartel_id) : null;
if (!$cartel || empty($cartel['MAC'])) {
    redirigir($return);
}

$datarep = asegurarDataRepParaMac($cartel['MAC']);
$mensaje = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verificarTokenCSRF($_POST['csrf_token'], false)) {
        $error = 'Error de seguridad. Recargue la pagina.';
    } else {
        $resultado = guardarDataRep((int)$_POST['datarep_id'], [
            'deviceId' => $_POST['deviceId'] ?? '',
            'repSSID' => $_POST['repSSID'] ?? '',
            'repPassword' => $_POST['repPassword'] ?? '',
            'repIP' => $_POST['repIP'] ?? '',
            'repSubnet' => $_POST['repSubnet'] ?? '',
        ]);
        if (!empty($resultado['ok'])) {
            $mensaje = 'Configuracion guardada correctamente.';
            $datarep = $resultado['datarep'];

            $conn_iot = @new mysqli(IOT_DB_HOST, IOT_DB_USER, IOT_DB_PASS, IOT_DB_NAME);
            if (!$conn_iot->connect_error) {
                $stmt_iot = $conn_iot->prepare("UPDATE Dispositivos SET reset = 1 WHERE MAC = ?");
                if ($stmt_iot) {
                    $mac = normalizarMac($cartel['MAC']);
                    $stmt_iot->bind_param("s", $mac);
                    $stmt_iot->execute();
                    $stmt_iot->close();
                }
                $conn_iot->close();
            }
        } else {
            $error = $resultado['error'] ?? 'No se pudo guardar la configuracion.';
        }
    }
}

$back_url = $return . '?' . http_build_query(['site' => (int)$cartel['site'], 'open_service' => '1']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configuración AP de servicio</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        :root {
            --bg: #0b1017;
            --panel: #151b23;
            --panel-2: #0d1219;
            --line: #303a46;
            --text: #eaf2ff;
            --muted: #7d8998;
            --blue: #2f80ed;
            --yellow: #ff9f1a;
            --red: #ff4545;
            --green: #19c37d;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            background: var(--bg);
            color: var(--text);
            font-family: "Segoe UI", Arial, sans-serif;
            padding: 22px;
        }
        .wrap { max-width: 520px; margin: 0 auto; }
        .card {
            background: var(--panel);
            border: 1px solid var(--line);
            border-radius: 10px;
            padding: 18px;
            margin-bottom: 14px;
        }
        .section-title {
            color: #58a6ff;
            text-transform: uppercase;
            letter-spacing: 1.6px;
            font-size: 11px;
            font-weight: 800;
            margin-bottom: 14px;
        }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .field.full { grid-column: 1 / -1; }
        label { display: block; color: #b9c3d1; font-size: 12px; margin-bottom: 7px; }
        input, select {
            width: 100%;
            background: #090e15;
            color: #fff;
            border: 1px solid #3b4654;
            border-radius: 7px;
            padding: 10px 12px;
            outline: none;
        }
        input:focus, select:focus { border-color: var(--blue); }
        .password-wrap {
            position: relative;
        }
        .password-wrap input {
            padding-right: 46px;
        }
        .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            border: 0;
            background: transparent;
            color: #9fb0c4;
            cursor: pointer;
            font-size: 18px;
            line-height: 1;
        }
        .toggle-password:hover {
            color: #58a6ff;
        }
        .hint { color: var(--muted); font-size: 11px; margin-top: 6px; }
        .warn { color: #ff8c00; font-size: 12px; }
        .btn {
            width: 100%;
            border: 0;
            border-radius: 8px;
            padding: 12px;
            color: white;
            background: var(--blue);
            font-weight: 800;
            cursor: pointer;
            text-align: center;
            text-decoration: none;
            display: inline-block;
        }
        .btn.secondary { background: #222b35; color: #58a6ff; border: 1px solid #3b4654; }
        .btn.danger { background: #222b35; color: var(--red); border: 1px solid #3b4654; }
        .btn-row { display: grid; gap: 12px; }
        .alert {
            border-radius: 8px;
            padding: 10px 12px;
            margin-bottom: 14px;
            font-weight: 700;
        }
        .alert.ok { background: #0f3f2a; color: #6dffb5; }
        .alert.err { background: #451b1b; color: #ff9b9b; }
        @media (max-width: 560px) {
            body { padding: 14px; }
            .grid, .form-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <div class="wrap">
        <?php if ($mensaje): ?><div class="alert ok"><?php echo htmlspecialchars($mensaje); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert err"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

        <section class="card">
            <div class="section-title">| Configuración del AP de servicio</div>
            <form method="POST" class="form-grid">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generarTokenCSRF()); ?>">
                <input type="hidden" name="cartel_id" value="<?php echo (int)$cartel_id; ?>">
                <input type="hidden" name="datarep_id" value="<?php echo (int)$datarep['Id']; ?>">
                <input type="hidden" name="return" value="<?php echo htmlspecialchars($return); ?>">

                <div class="field">
                    <label>SSID del Repetidor</label>
                    <input type="text" name="repSSID" maxlength="20" value="<?php echo htmlspecialchars($datarep['repSSID'] ?? 'Service'); ?>">
                </div>
                <div class="field">
                    <label>Contraseña (min 8 chars)</label>
                    <div class="password-wrap">
                        <input type="password" id="repPassword" name="repPassword" maxlength="20" value="<?php echo htmlspecialchars($datarep['repPassword'] ?? 'Sopservice26'); ?>">
                        <button class="toggle-password" type="button" id="togglePassword" aria-label="Mostrar contraseña">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                    <div class="hint">Vacío = red abierta</div>
                </div>
                <div class="field full">
                    <label>IP del AP Repetidor <span class="warn">⚠ Subred diferente al router</span></label>
                    <input type="text" name="repIP" maxlength="18" value="<?php echo htmlspecialchars($datarep['repIP'] ?? '192.10.10.1'); ?>">
                    <div class="hint">Ej: si router es 192.168.1.x usar 10.0.99.1 o 192.168.99.1</div>
                </div>
                <div class="field">
                    <label>Canal WiFi</label>
                    <select name="repChannel" disabled>
                        <option>Auto (recomendado)</option>
                    </select>
                </div>
                <div class="field">
                    <label>Max Clientes</label>
                    <input type="number" value="8" disabled>
                </div>
                <div class="field full">
                    <label>ID del Dispositivo</label>
                    <input type="text" name="deviceId" maxlength="15" value="<?php echo htmlspecialchars($datarep['deviceId'] ?? 'ER-001'); ?>">
                </div>
                <div class="field full">
                    <label>Máscara de subred</label>
                    <input type="text" name="repSubnet" maxlength="20" value="<?php echo htmlspecialchars($datarep['repSubnet'] ?? '255.255.255.0'); ?>">
                </div>
                <div class="field full">
                    <button class="btn" type="submit">💾 Guardar Configuración</button>
                </div>
            </form>
        </section>

        <a class="btn secondary" href="<?php echo htmlspecialchars($back_url); ?>">Volver</a>
    </div>
    <script>
        document.getElementById('togglePassword').addEventListener('click', function () {
            const input = document.getElementById('repPassword');
            const icon = this.querySelector('i');
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
            this.setAttribute('aria-label', show ? 'Ocultar contraseña' : 'Mostrar contraseña');
        });
    </script>
</body>
</html>
