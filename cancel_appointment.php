<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/appointment_utils.php';
if(session_status() === PHP_SESSION_NONE) session_start();

if($_SERVER['REQUEST_METHOD'] !== 'POST'){
    header('Location: CitasPsi.php');
    exit;
}

if(empty($_SESSION['user_id']) || (($_SESSION['user_role'] ?? '') !== 'estudiante')){
    http_response_code(401);
    echo 'No autorizado';
    exit;
}

$studentId = intval($_SESSION['user_id']);
$citaId = intval($_POST['cita_id'] ?? 0);
if($citaId <= 0){
    header('Location: CitasPsi.php?error=invalid_cancel');
    exit;
}

sync_finalized_citas($mysqli);

$stmt = $mysqli->prepare("SELECT id, fecha_cita, estatus FROM citas WHERE id = ? AND id_usuario = ? LIMIT 1");
$stmt->bind_param('ii', $citaId, $studentId);
$stmt->execute();
$cita = $stmt->get_result()->fetch_assoc();
if(!$cita){
    header('Location: CitasPsi.php?error=not_found');
    exit;
}

if(intval($cita['estatus']) !== 2 || empty($cita['fecha_cita'])){
    header('Location: CitasPsi.php?error=not_active');
    exit;
}

$secondsLeft = strtotime($cita['fecha_cita']) - time();
if($secondsLeft < 86400){
    header('Location: CitasPsi.php?error=late_cancel');
    exit;
}

$reason = 'Cancelada por estudiante con al menos 24 horas';
$up = $mysqli->prepare("UPDATE citas
                        SET estatus = 4,
                            cancelada_en = NOW(),
                            cancelada_por = ?,
                            razon_cancelacion = ?,
                            notify_event = NULL,
                            notify_message = NULL,
                            notify_created_at = NULL,
                            notify_seen_at = NULL
                        WHERE id = ? AND id_usuario = ?");
$up->bind_param('isii', $studentId, $reason, $citaId, $studentId);
$up->execute();

header('Location: CitasPsi.php?success=cancelled');
exit;
