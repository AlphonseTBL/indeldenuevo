<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/appointment_utils.php';
if(session_status() === PHP_SESSION_NONE) session_start();

if(empty($_SESSION['user_id']) || (($_SESSION['user_role'] ?? '') !== 'estudiante')){
    header('Location: index.php');
    exit;
}

// Helper: obtener POST y limpiar
function get_post($key){
    return isset($_POST[$key]) ? trim($_POST[$key]) : '';
}

$info = get_post('info');

// Preparar inserción segura
$id_departamentos = isset($_POST['id_departamentos']) ? intval($_POST['id_departamentos']) : 2; // por defecto 2=Psicología
$studentUserId = intval($_SESSION['user_id']);

sync_finalized_citas($mysqli);

if(student_has_upcoming_cita($mysqli, $studentUserId)){
    http_response_code(409);
    echo '<h2>No disponible</h2><p>Ya tienes una cita próxima agendada. Debes esperar a que pase o cancelarla con al menos 24 horas.</p><p><a href="CitasPsi.php">Volver</a></p>';
    exit;
}

// Validar selección de horario (fecha_cita, id_usuario, id_horario)
// Si no se proporciona un horario, devolver error (ahora se requiere elegir horario disponible)
$fecha_cita = isset($_POST['fecha_cita']) ? trim($_POST['fecha_cita']) : '';
$id_usuario = isset($_POST['id_usuario']) ? intval($_POST['id_usuario']) : 0;
$id_horario = isset($_POST['id_horario']) ? intval($_POST['id_horario']) : 0;

if($fecha_cita === '' || $id_usuario <= 0 || $id_horario <= 0){
    http_response_code(400);
    echo '<h2>Horario inválido</h2><p>Seleccione un horario disponible antes de enviar la solicitud.</p><p><a href="CitasPsi.php">Volver</a></p>';
    exit;
}

// Comprobar que el horario existe y pertenece al usuario y fecha correspondiente
$stmtH = $mysqli->prepare("SELECT fecha,hora_inicio,hora_fin,id_usuario FROM horarios WHERE id_horario = ? AND disponible = 1 LIMIT 1");
$stmtH->bind_param('i',$id_horario);
$stmtH->execute();
$hRow = $stmtH->get_result()->fetch_assoc();
if(!$hRow){
    http_response_code(400);
    echo '<h2>Horario no encontrado</h2><p>Seleccione otro horario.</p><p><a href="CitasPsi.php">Volver</a></p>';
    exit;
}

// Ensure horario belongs to provided id_usuario
if(intval($hRow['id_usuario']) !== $id_usuario){
    http_response_code(400);
    echo '<h2>Horario no corresponde al encargado</h2><p>Seleccione otro horario.</p><p><a href="CitasPsi.php">Volver</a></p>';
    exit;
}

// Verify fecha_cita aligns with horario and is a one-hour slot
$slotStart = strtotime($fecha_cita);
$horarioStart = strtotime($hRow['fecha'] . ' ' . $hRow['hora_inicio']);
$horarioEnd = strtotime($hRow['fecha'] . ' ' . $hRow['hora_fin']);
if($slotStart < $horarioStart || $slotStart + 3600 > $horarioEnd){
    http_response_code(400);
    echo '<h2>Horario no válido</h2><p>La hora seleccionada no está dentro del rango disponible.</p><p><a href="CitasPsi.php">Volver</a></p>';
    exit;
}

// Comprobar solapamiento: no debe haber otra cita para ese encargado en el intervalo [slotStart, slotStart+3600)
$slotStartStr = date('Y-m-d H:i:s', $slotStart);
$slotEndStr = date('Y-m-d H:i:s', $slotStart + 3600);
$chk = $mysqli->prepare("SELECT COUNT(*) AS cnt FROM citas WHERE estatus = 2 AND fecha_cita >= ? AND fecha_cita < ?");
$chk->bind_param('ss', $slotStartStr, $slotEndStr);
$chk->execute();
$cnt = $chk->get_result()->fetch_assoc();
if(intval($cnt['cnt']) > 0){
    http_response_code(409);
    echo '<h2>Horario ocupado</h2><p>El encargado ya tiene una cita en ese horario. Por favor, seleccione otra franja.</p><p><a href="CitasPsi.php">Volver</a></p>';
    exit;
}

// Verificar que el usuario autenticado realmente sea estudiante vinculado
$stmtStudent = $mysqli->prepare("SELECT id_estudiante FROM estudiantes WHERE id_usuario = ? LIMIT 1");
$stmtStudent->bind_param('i', $studentUserId);
$stmtStudent->execute();
$studentRow = $stmtStudent->get_result()->fetch_assoc();
if(!$studentRow){
    http_response_code(403);
    echo '<h2>No autorizado</h2><p>Solo estudiantes con cuenta vinculada pueden crear citas.</p><p><a href="CitasPsi.php">Volver</a></p>';
    exit;
}

// Preparar inserción en la tabla `citas` incluyendo fecha_cita e id_usuario
// Estatus: 2 = Agendada
$estatus = 2;
$stmt = $mysqli->prepare("INSERT INTO citas (id_usuario, info, estatus, id_departamentos, fecha_cita) VALUES (?, ?, ?, ?, ?)");
if(!$stmt){
    http_response_code(500);
    echo "Error en la preparación de la consulta: " . htmlspecialchars($mysqli->error);
    exit;
}
$stmt->bind_param('isiis', $studentUserId, $info, $estatus, $id_departamentos, $slotStartStr);
$ok = $stmt->execute();

if(!$ok){
    http_response_code(500);
    echo "Error al guardar la cita: " . htmlspecialchars($stmt->error);
    exit;
}

$stmt->close();

header('Location: dashboard.php?success=cita_agendada');
exit;
