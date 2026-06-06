<?php
// api_ip_service.php — IP_Service (Cartel) y configuración AP (DataRep)
require_once 'config.php';

ini_set('display_errors', 0);
error_reporting(0);

header('Content-Type: application/json; charset=utf-8');

if (!usuarioPuedeGestionarIPService()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'No autorizado']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
    exit;
}

$csrf = $_POST['csrf_token'] ?? '';
if (!verificarTokenCSRF($csrf, false)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Token CSRF inválido', 'csrf_token' => generarTokenCSRF()]);
    exit;
}

$action = $_POST['action'] ?? '';

try {
    switch ($action) {
        case 'toggle_ip_service':
            $cartel_id = (int)($_POST['cartel_id'] ?? 0);
            $valor = (int)($_POST['valor'] ?? 0);
            if ($cartel_id <= 0) {
                echo json_encode(['ok' => false, 'error' => 'Cartel inválido']);
                exit;
            }
            $result = actualizarIPServiceCartel($cartel_id, $valor);
            $result['csrf_token'] = generarTokenCSRF();
            echo json_encode($result);
            break;

        case 'get_ap_config':
            $mac = normalizarMac($_POST['mac'] ?? '');
            $cartel_id = (int)($_POST['cartel_id'] ?? 0);
            if ($mac === '' && $cartel_id > 0) {
                $cartel = obtenerCartelPorId($cartel_id);
                $mac = normalizarMac($cartel['MAC'] ?? '');
            }
            if ($mac === '') {
                echo json_encode(['ok' => false, 'error' => 'MAC no disponible']);
                exit;
            }
            $datarep = obtenerDataRepPorMac($mac);
            if (!$datarep) {
                $datarep = asegurarDataRepParaMac($mac);
            }
            echo json_encode(['ok' => true, 'datarep' => $datarep, 'mac' => $mac, 'csrf_token' => generarTokenCSRF()]);
            break;

        case 'save_ap_config':
            $id = (int)($_POST['datarep_id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['ok' => false, 'error' => 'Registro DataRep inválido']);
                exit;
            }
            $result = guardarDataRep($id, [
                'deviceId' => $_POST['deviceId'] ?? '',
                'repSSID' => $_POST['repSSID'] ?? '',
                'repPassword' => $_POST['repPassword'] ?? '',
                'repIP' => $_POST['repIP'] ?? '',
                'repSubnet' => $_POST['repSubnet'] ?? '',
            ]);
            $result['csrf_token'] = generarTokenCSRF();
            echo json_encode($result);
            break;

        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Acción no válida']);
    }
} catch (Exception $e) {
    http_response_code(500);
    error_log('api_ip_service: ' . $e->getMessage());
    echo json_encode(['ok' => false, 'error' => 'Error interno: ' . $e->getMessage(), 'csrf_token' => generarTokenCSRF()]);
}
