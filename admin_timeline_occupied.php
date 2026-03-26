<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/appointment_utils.php';
header('Content-Type: application/json; charset=utf-8');

sync_finalized_citas($mysqli);

$kind = trim($_GET['kind'] ?? '');
$date = trim($_GET['date'] ?? '');

if($kind === '' || $date === ''){
    http_response_code(400);
    echo json_encode(['error' => 'Parametros faltantes']);
    exit;
}

$dt = DateTime::createFromFormat('Y-m-d', $date);
if(!$dt || $dt->format('Y-m-d') !== $date){
    http_response_code(400);
    echo json_encode(['error' => 'Fecha invalida']);
    exit;
}

if($kind === 'cita'){
    $excludeId = isset($_GET['exclude_id']) ? intval($_GET['exclude_id']) : 0;

    $sql = "SELECT fecha_cita FROM citas WHERE estatus = 2 AND DATE(fecha_cita) = ?";
    if($excludeId > 0){
        $sql .= " AND id != ?";
    }

    $stmt = $mysqli->prepare($sql);
    if($excludeId > 0){
        $stmt->bind_param('si', $date, $excludeId);
    } else {
        $stmt->bind_param('s', $date);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    $occupied = [];
    while($row = $res->fetch_assoc()){
        $ts = strtotime((string)$row['fecha_cita']);
        if($ts === false){
            continue;
        }
        $h = intval(date('H', $ts));
        $m = intval(date('i', $ts));
        $m = ($m < 30) ? 0 : 30;
        $occupied[] = sprintf('%02d:%02d', $h, $m);
    }

    $occupied = array_values(array_unique($occupied));
    sort($occupied);
    echo json_encode(['occupiedTimes' => $occupied]);
    exit;
}

if($kind === 'horario'){
    $idUsuario = isset($_GET['id_usuario']) ? intval($_GET['id_usuario']) : 0;
    if($idUsuario <= 0){
        http_response_code(400);
        echo json_encode(['error' => 'id_usuario invalido']);
        exit;
    }

    $stmt = $mysqli->prepare("SELECT hora_inicio, hora_fin FROM horarios WHERE id_usuario = ? AND fecha = ?");
    $stmt->bind_param('is', $idUsuario, $date);
    $stmt->execute();
    $res = $stmt->get_result();

    $occupied = [];
    $dayStart = strtotime($date . ' 00:00:00');
    $dayEnd = strtotime($date . ' 23:59:59');

    while($row = $res->fetch_assoc()){
        $rangeStart = strtotime($date . ' ' . $row['hora_inicio']);
        $rangeEnd = strtotime($date . ' ' . $row['hora_fin']);
        if($rangeStart === false || $rangeEnd === false || $rangeEnd <= $rangeStart){
            continue;
        }

        for($t = $dayStart; $t <= $dayEnd; $t += 1800){
            $slotStart = $t;
            $slotEnd = $t + 3600;
            if($slotStart < $rangeEnd && $slotEnd > $rangeStart){
                $occupied[] = date('H:i', $slotStart);
            }
        }
    }

    $occupied = array_values(array_unique($occupied));
    sort($occupied);
    echo json_encode(['occupiedTimes' => $occupied]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'kind invalido']);
