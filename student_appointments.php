<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/appointment_utils.php';
header('Content-Type: application/json; charset=utf-8');
if(session_status() === PHP_SESSION_NONE) session_start();

if(empty($_SESSION['user_id']) || (($_SESSION['user_role'] ?? '') !== 'estudiante')){
    http_response_code(401);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

$studentId = intval($_SESSION['user_id']);
sync_finalized_citas($mysqli);

$nextStmt = $mysqli->prepare(
    "SELECT c.id, c.fecha_cita, c.info, c.estatus, c.id_departamentos, d.nombre_area,
            (
              SELECT COALESCE(sp2.nombre_completo, u2.correo)
              FROM horarios h2
              JOIN usuarios u2 ON u2.id_usuario = h2.id_usuario
              LEFT JOIN staff_perfiles sp2 ON sp2.id_usuario = u2.id_usuario
              WHERE u2.id_departamento = c.id_departamentos
                AND h2.fecha = DATE(c.fecha_cita)
                AND c.fecha_cita >= CONCAT(h2.fecha, ' ', h2.hora_inicio)
                AND c.fecha_cita < CONCAT(h2.fecha, ' ', h2.hora_fin)
              ORDER BY h2.id_horario ASC
              LIMIT 1
            ) AS encargado
     FROM citas c
     LEFT JOIN departamentos d ON d.id_departamento = c.id_departamentos
     WHERE c.id_usuario = ?
       AND c.estatus = 2
       AND c.fecha_cita IS NOT NULL
       AND c.fecha_cita >= NOW()
     ORDER BY c.fecha_cita ASC
     LIMIT 1"
);
$nextStmt->bind_param('i', $studentId);
$nextStmt->execute();
$next = $nextStmt->get_result()->fetch_assoc();

$historyStmt = $mysqli->prepare(
    "SELECT c.id, c.fecha_cita, c.info, c.estatus, c.created_at, d.nombre_area,
            c.cancelada_en, c.razon_cancelacion, c.justificacion_reprogramacion
     FROM citas c
     LEFT JOIN departamentos d ON d.id_departamento = c.id_departamentos
     WHERE c.id_usuario = ?
       AND (
            c.estatus IN (3,4)
            OR (c.fecha_cita IS NOT NULL AND c.fecha_cita < NOW())
       )
     ORDER BY COALESCE(c.fecha_cita, c.created_at) DESC
     LIMIT 30"
);
$historyStmt->bind_param('i', $studentId);
$historyStmt->execute();
$history = $historyStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$canCancel = false;
if($next && !empty($next['fecha_cita'])){
    $canCancel = (strtotime($next['fecha_cita']) - time()) >= 86400;
}

$response = [
    'next' => $next,
    'history' => $history,
    'hasUpcoming' => !empty($next),
    'canCancelUpcoming' => $canCancel,
];

echo json_encode($response, JSON_UNESCAPED_UNICODE);
