<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/appointment_utils.php';
if(session_status() === PHP_SESSION_NONE) session_start();

if($_SERVER['REQUEST_METHOD'] !== 'POST'){
    header('Location: admin.php?page=citas');
    exit;
}

if(empty($_SESSION['user_id']) || !in_array($_SESSION['user_role'] ?? '', ['admin','encargado'], true)){
    header('Location: dashboard.php');
    exit;
}

$id = intval($_POST['id'] ?? 0);
$reason = trim($_POST['justificacion'] ?? '');
if($id <= 0 || $reason === ''){
    header('Location: admin.php?page=citas&error=missing_reason');
    exit;
}

sync_finalized_citas($mysqli);

$staffId = intval($_SESSION['user_id']);
$message = format_student_notification_message('cancelada', $reason, null);
$stmt = $mysqli->prepare("UPDATE citas
                        SET estatus = 4,
                            cancelada_en = NOW(),
                            cancelada_por = ?,
                            razon_cancelacion = ?,
                            notify_event = 'cancelada',
                            notify_message = ?,
                            notify_created_at = NOW(),
                            notify_seen_at = NULL
                        WHERE id = ? AND estatus IN (1,2)");
$stmt->bind_param('issi', $staffId, $reason, $message, $id);
$stmt->execute();

header('Location: admin.php?page=citas');
exit;
