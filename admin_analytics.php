<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/appointment_utils.php';
header('Content-Type: application/json; charset=utf-8');
if(session_status() === PHP_SESSION_NONE) session_start();

if(empty($_SESSION['user_id']) || !in_array($_SESSION['user_role'] ?? '', ['admin','encargado'], true)){
    http_response_code(401);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

sync_finalized_citas($mysqli);

$from = trim($_GET['from'] ?? '');
$to = trim($_GET['to'] ?? '');
if($from === '' || $to === ''){
    $to = date('Y-m-d');
    $from = date('Y-m-d', strtotime('-30 days'));
}

$st = $mysqli->prepare("SELECT s.Status AS label, COUNT(c.id) AS total
                       FROM status s
                       LEFT JOIN citas c ON c.estatus = s.IdStatus
                         AND DATE(COALESCE(c.fecha_cita, c.created_at)) BETWEEN ? AND ?
                       GROUP BY s.IdStatus, s.Status
                       ORDER BY s.IdStatus");
$st->bind_param('ss', $from, $to);
$st->execute();
$byStatus = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$enc = $mysqli->prepare("SELECT COALESCE(NULLIF(u.nombre_completo, ''), u.correo) AS label, COUNT(c.id) AS total
                        FROM usuarios u
                        LEFT JOIN horarios h ON h.id_usuario = u.id_usuario
                        LEFT JOIN citas c ON c.fecha_cita IS NOT NULL
                            AND DATE(c.fecha_cita) = h.fecha
                            AND c.fecha_cita >= CONCAT(h.fecha, ' ', h.hora_inicio)
                            AND c.fecha_cita < CONCAT(h.fecha, ' ', h.hora_fin)
                            AND DATE(c.fecha_cita) BETWEEN ? AND ?
                        WHERE u.rol = 'encargado'
                        GROUP BY u.id_usuario, label
                        ORDER BY total DESC");
$enc->bind_param('ss', $from, $to);
$enc->execute();
$byEncargado = $enc->get_result()->fetch_all(MYSQLI_ASSOC);

$occ = $mysqli->prepare("SELECT h.fecha AS label,
                           SUM(CASE WHEN h.disponible = 1 THEN 1 ELSE 0 END) AS total_horarios,
                           SUM(CASE WHEN c.id IS NOT NULL THEN 1 ELSE 0 END) AS ocupados
                        FROM horarios h
                        LEFT JOIN citas c ON c.estatus = 2
                           AND c.fecha_cita >= CONCAT(h.fecha, ' ', h.hora_inicio)
                           AND c.fecha_cita < CONCAT(h.fecha, ' ', h.hora_fin)
                        WHERE h.fecha BETWEEN ? AND ?
                        GROUP BY h.fecha
                        ORDER BY h.fecha ASC");
$occ->bind_param('ss', $from, $to);
$occ->execute();
$occupancy = $occ->get_result()->fetch_all(MYSQLI_ASSOC);

$trend = $mysqli->prepare("SELECT DATE(COALESCE(fecha_cita, created_at)) AS label, COUNT(id) AS total
                          FROM citas
                          WHERE DATE(COALESCE(fecha_cita, created_at)) BETWEEN ? AND ?
                          GROUP BY DATE(COALESCE(fecha_cita, created_at))
                          ORDER BY label ASC");
$trend->bind_param('ss', $from, $to);
$trend->execute();
$timeline = $trend->get_result()->fetch_all(MYSQLI_ASSOC);

$history = $mysqli->prepare("SELECT c.id,
                                                     COALESCE(NULLIF(u.nombre_completo, ''), u.correo) AS alumno,
                                                     COALESCE((
                                                         SELECT COALESCE(NULLIF(e.nombre_completo, ''), e.correo)
                                                         FROM horarios h
                                                         JOIN usuarios e ON e.id_usuario = h.id_usuario
                                                         WHERE c.fecha_cita IS NOT NULL
                                                             AND DATE(c.fecha_cita) = h.fecha
                                                             AND c.fecha_cita >= CONCAT(h.fecha, ' ', h.hora_inicio)
                                                             AND c.fecha_cita < CONCAT(h.fecha, ' ', h.hora_fin)
                                                         LIMIT 1
                                                     ), '-') AS encargado,
                                                     COALESCE(s.Status, '-') AS estatus,
                                                     COALESCE(DATE_FORMAT(c.fecha_cita, '%Y-%m-%d %H:%i:%s'), '-') AS fecha_cita,
                                                     DATE_FORMAT(c.created_at, '%Y-%m-%d %H:%i:%s') AS created_at
                                                FROM citas c
                                                JOIN usuarios u ON u.id_usuario = c.id_usuario
                                                LEFT JOIN status s ON s.IdStatus = c.estatus
                                                WHERE DATE(COALESCE(c.fecha_cita, c.created_at)) BETWEEN ? AND ?
                                                ORDER BY COALESCE(c.fecha_cita, c.created_at) DESC
                                                LIMIT 600");
$history->bind_param('ss', $from, $to);
$history->execute();
$historyRows = $history->get_result()->fetch_all(MYSQLI_ASSOC);

echo json_encode([
    'range' => ['from' => $from, 'to' => $to],
    'byStatus' => $byStatus,
    'byEncargado' => $byEncargado,
    'occupancy' => $occupancy,
    'timeline' => $timeline,
        'history' => $historyRows,
], JSON_UNESCAPED_UNICODE);
