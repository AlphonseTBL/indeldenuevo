<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/appointment_utils.php';

if(session_status() === PHP_SESSION_NONE) session_start();

if($_SERVER['REQUEST_METHOD'] !== 'POST'){
    header('Location: admin.php'); exit;
}

if(empty($_SESSION['user_id']) || !in_array($_SESSION['user_role'] ?? '', ['admin','encargado'], true)){
    header('Location: dashboard.php');
    exit;
}

sync_finalized_citas($mysqli);

$id = isset($_POST['id']) ? intval($_POST['id']) : 0;
$fecha_input = isset($_POST['fecha_cita']) ? trim($_POST['fecha_cita']) : '';
$justificacion = trim($_POST['justificacion'] ?? '');

if($id <= 0){ header('Location: admin.php'); exit; }

$currentUserId = intval($_SESSION['user_id']);
$oldStmt = $mysqli->prepare('SELECT fecha_cita, estatus FROM citas WHERE id = ? LIMIT 1');
$oldStmt->bind_param('i', $id);
$oldStmt->execute();
$oldRow = $oldStmt->get_result()->fetch_assoc();
if(!$oldRow){
    header('Location: admin.php?page=citas&error=not_found');
    exit;
}
$oldFecha = $oldRow['fecha_cita'] ?? null;

if($fecha_input === ''){
    // Quitar asignación: set NULL y volver a pendiente (1)
    $stmt = $mysqli->prepare('UPDATE citas SET fecha_cita = NULL, estatus = 1 WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
} else {
    // Convertir formato datetime-local (YYYY-MM-DDTHH:MM) a DATETIME
    try {
        $dt = new DateTime($fecha_input);
        $fecha_sql = $dt->format('Y-m-d H:i:s');
    } catch (Exception $e) {
        $fecha_sql = null;
    }
    if($fecha_sql === null){ header('Location: edit.php?id=' . $id); exit; }
    // Evitar asignar dos citas al mismo horario exacto
    $chk = $mysqli->prepare('SELECT COUNT(*) AS cnt FROM citas WHERE id != ? AND estatus = 2 AND fecha_cita = ?');
    $chk->bind_param('is', $id, $fecha_sql);
    $chk->execute();
    $cnt = $chk->get_result()->fetch_assoc();
    if(intval($cnt['cnt'] ?? 0) > 0){
        header('Location: admin.php?page=citas&error=slot_taken');
        exit;
    }

    $isReprogramming = !empty($oldFecha) && ($oldFecha !== $fecha_sql);
    if($isReprogramming && $justificacion === ''){
        header('Location: admin.php?page=citas&error=missing_justificacion');
        exit;
    }

    // Asignar fecha y marcar como agendada (2)
    if($isReprogramming){
        $notifyMessage = format_student_notification_message('reagendada', $justificacion, $fecha_sql);
        $stmt = $mysqli->prepare("UPDATE citas
                                 SET fecha_cita = ?,
                                     estatus = 2,
                                     reprogramada_en = NOW(),
                                     reprogramada_por = ?,
                                     justificacion_reprogramacion = ?,
                                     notify_event = 'reagendada',
                                     notify_message = ?,
                                     notify_created_at = NOW(),
                                     notify_seen_at = NULL
                                 WHERE id = ?");
        $stmt->bind_param('sissi', $fecha_sql, $currentUserId, $justificacion, $notifyMessage, $id);
    } else {
        $stmt = $mysqli->prepare('UPDATE citas SET fecha_cita = ?, estatus = 2 WHERE id = ?');
        $stmt->bind_param('si', $fecha_sql, $id);
    }
    $stmt->execute();
}

header('Location: admin.php');
exit;
