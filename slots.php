<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/appointment_utils.php';
header('Content-Type: application/json; charset=utf-8');

sync_finalized_citas($mysqli);

// params: dept (id_departamentos), date (YYYY-MM-DD)
$dept = isset($_GET['dept']) ? intval($_GET['dept']) : null;
$date = $_GET['date'] ?? null;

if(!$dept || !$date){
    echo json_encode(['error'=>'Parámetros faltantes (dept, date)']);
    exit;
}

// Find horarios for users in this department and given date
$sql = "SELECT h.id_horario,h.id_usuario,h.fecha,h.hora_inicio,h.hora_fin,COALESCE(sp.nombre_completo, u.correo) as encargado
        FROM horarios h
        JOIN usuarios u ON h.id_usuario = u.id_usuario
    LEFT JOIN staff_perfiles sp ON sp.id_usuario = u.id_usuario
        WHERE h.fecha = ? AND u.id_departamento = ? AND h.disponible = 1";
$stmt = $mysqli->prepare($sql);
$stmt->bind_param('si',$date,$dept);
$stmt->execute();
$res = $stmt->get_result();
$slots = [];

while($h = $res->fetch_assoc()){
    $start = strtotime($h['hora_inicio']);
    $end = strtotime($h['hora_fin']);
    // generate 1-hour slots where start +1h <= end
    for($t = $start; $t + 3600 <= $end; $t += 3600){
        $slot_start = date('H:i:s',$t);
        $slot_end = date('H:i:s',$t + 3600);
        // check overlap: any cita for this user where fecha_cita between slot_start and slot_end-1
        $slot_dt_start = $date . ' ' . substr($slot_start,0,5) . ':00';
        $slot_dt_end = date('Y-m-d H:i:s', strtotime($slot_dt_start) + 3600 - 1);
        $chk = $mysqli->prepare("SELECT COUNT(*) AS cnt FROM citas WHERE estatus = 2 AND fecha_cita BETWEEN ? AND ?");
        $chk->bind_param('ss',$slot_dt_start,$slot_dt_end);
        $chk->execute();
        $c = $chk->get_result()->fetch_assoc();
        if(intval($c['cnt']) === 0){
            $slots[] = [
                'id_horario' => $h['id_horario'],
                'id_usuario' => $h['id_usuario'],
                'encargado' => $h['encargado'],
                'start' => substr($slot_start,0,5),
                'end' => substr($slot_end,0,5)
            ];
        }
    }
}

echo json_encode(['date'=>$date,'slots'=>$slots]);

?>