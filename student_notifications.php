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

$ackId = intval($_POST['ack_id'] ?? $_GET['ack_id'] ?? 0);
if($ackId > 0){
    $ack = $mysqli->prepare("UPDATE citas
                             SET notify_seen_at = NOW()
                             WHERE id = ?
                               AND id_usuario = ?
                               AND notify_event IS NOT NULL");
    $ack->bind_param('ii', $ackId, $studentId);
    $ack->execute();
    echo json_encode(['ok' => true]);
    exit;
}

$stmt = $mysqli->prepare("SELECT id, notify_event, notify_message, notify_created_at
                         FROM citas
                         WHERE id_usuario = ?
                           AND notify_event IS NOT NULL
                           AND notify_seen_at IS NULL
                         ORDER BY notify_created_at DESC
                         LIMIT 5");
$stmt->bind_param('i', $studentId);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

echo json_encode(['notifications' => $rows], JSON_UNESCAPED_UNICODE);
