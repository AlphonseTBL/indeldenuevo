<?php
require_once __DIR__ . '/config.php';

if($_SERVER['REQUEST_METHOD'] !== 'POST'){
    header('Location: admin.php'); exit;
}

$id = isset($_POST['id']) ? intval($_POST['id']) : 0;
$fecha_input = isset($_POST['fecha_cita']) ? trim($_POST['fecha_cita']) : '';

if($id <= 0){ header('Location: admin.php'); exit; }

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
    // Asignar fecha y marcar como agendada (2)
    $stmt = $mysqli->prepare('UPDATE citas SET fecha_cita = ?, estatus = 2 WHERE id = ?');
    $stmt->bind_param('si', $fecha_sql, $id);
    $stmt->execute();
}

header('Location: admin.php');
exit;
