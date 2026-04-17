<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/appointment_utils.php';
header('Content-Type: application/json; charset=utf-8');

sync_finalized_citas($mysqli);

$dept = isset($_GET['dept']) ? intval($_GET['dept']) : 0;
$start = trim($_GET['start'] ?? '');
$end = trim($_GET['end'] ?? '');

if($dept <= 0 || $start === '' || $end === ''){
    http_response_code(400);
    echo json_encode(['error' => 'Parametros invalidos']);
    exit;
}

$startDate = DateTime::createFromFormat('Y-m-d', $start);
$endDate = DateTime::createFromFormat('Y-m-d', $end);
if(!$startDate || !$endDate){
    http_response_code(400);
    echo json_encode(['error' => 'Formato de fecha invalido']);
    exit;
}

if($startDate > $endDate){
    [$startDate, $endDate] = [$endDate, $startDate];
}

$maxRangeDays = 120;
$diffDays = (int)$startDate->diff($endDate)->format('%a');
if($diffDays > $maxRangeDays){
    $endDate = (clone $startDate)->modify('+' . $maxRangeDays . ' days');
}

$startStr = $startDate->format('Y-m-d');
$endStr = $endDate->format('Y-m-d');

$dayStats = [];
$daySlotSets = [];
$iter = clone $startDate;
while($iter <= $endDate){
    $key = $iter->format('Y-m-d');
    $dayStats[$key] = ['total' => 0, 'free' => 0, 'status' => 'gray'];
    $daySlotSets[$key] = [];
    $iter->modify('+1 day');
}

$sqlHorarios = "SELECT h.id_usuario, h.fecha, h.hora_inicio, h.hora_fin
               FROM horarios h
               JOIN usuarios u ON u.id_usuario = h.id_usuario
               WHERE u.id_departamento = ?
                 AND h.disponible = 1
                 AND h.fecha BETWEEN ? AND ?";
$stmtH = $mysqli->prepare($sqlHorarios);
$stmtH->bind_param('iss', $dept, $startStr, $endStr);
$stmtH->execute();
$horarios = $stmtH->get_result()->fetch_all(MYSQLI_ASSOC);

$occupiedByDay = [];
$sqlCitas = "SELECT c.fecha_cita
                         FROM citas c
                         WHERE c.id_departamentos = ?
                             AND c.estatus = 2
               AND c.fecha_cita IS NOT NULL
               AND c.fecha_cita >= ?
               AND c.fecha_cita < DATE_ADD(?, INTERVAL 1 DAY)";
$startDateTime = $startStr . ' 00:00:00';
$endDateTime = $endStr . ' 23:59:59';
$stmtC = $mysqli->prepare($sqlCitas);
$stmtC->bind_param('iss', $dept, $startDateTime, $endDateTime);
$stmtC->execute();
$resC = $stmtC->get_result();
while($c = $resC->fetch_assoc()){
    $ts = strtotime((string)$c['fecha_cita']);
    if($ts === false){
        continue;
    }
    $day = date('Y-m-d', $ts);
    if(!isset($occupiedByDay[$day])){
        $occupiedByDay[$day] = [];
    }
    $occupiedByDay[$day][] = $ts;
}

foreach($horarios as $h){
    $dateKey = $h['fecha'];
    if(!isset($dayStats[$dateKey])){
        continue;
    }

    $startTs = strtotime($h['fecha'] . ' ' . $h['hora_inicio']);
    $endTs = strtotime($h['fecha'] . ' ' . $h['hora_fin']);
    if($startTs === false || $endTs === false || $endTs <= $startTs){
        continue;
    }

    for($t = $startTs; $t + 3600 <= $endTs; $t += 3600){
        $slotStart = date('Y-m-d H:i:s', $t);
        $daySlotSets[$dateKey][$slotStart] = true;
    }
}

foreach($dayStats as $day => $_stats){
    $slotStarts = array_keys($daySlotSets[$day]);
    $dayStats[$day]['total'] = count($slotStarts);
    if($dayStats[$day]['total'] === 0){
        $dayStats[$day]['status'] = 'gray';
        continue;
    }

    $occupiedTs = $occupiedByDay[$day] ?? [];
    $free = 0;
    foreach($slotStarts as $slotStartStr){
        $slotStartTs = strtotime($slotStartStr);
        if($slotStartTs === false){
            continue;
        }
        $slotEndTs = $slotStartTs + 3600;
        $isOccupied = false;
        foreach($occupiedTs as $occTs){
            if($occTs >= $slotStartTs && $occTs < $slotEndTs){
                $isOccupied = true;
                break;
            }
        }
        if(!$isOccupied){
            $free++;
        }
    }
    $dayStats[$day]['free'] = $free;
}

foreach($dayStats as $day => $stats){
    if($stats['total'] === 0){
        $dayStats[$day]['status'] = 'gray';
    } elseif($stats['free'] === 0){
        $dayStats[$day]['status'] = 'red';
    } elseif($stats['free'] <= 2){
        $dayStats[$day]['status'] = 'yellow';
    } else {
        $dayStats[$day]['status'] = 'green';
    }
}

echo json_encode(['days' => $dayStats], JSON_UNESCAPED_UNICODE);
