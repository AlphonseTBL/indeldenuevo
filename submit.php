<?php
require_once __DIR__ . '/config.php';

// Helper: obtener POST y limpiar
function get_post($key){
    return isset($_POST[$key]) ? trim($_POST[$key]) : '';
}

$nombre = get_post('nombre');
$apellidos = get_post('apellidos');
$correo = get_post('correo');
$telefono = get_post('telefono');
$matricula = get_post('matricula');
$info = get_post('info');

$errors = [];
if($nombre === '') $errors[] = 'El nombre es requerido.';
if($apellidos === '') $errors[] = 'Los apellidos son requeridos.';
if($correo === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)) $errors[] = 'Correo inválido.';
if($telefono === '') $errors[] = 'El teléfono es requerido.';

if(!empty($errors)){
    http_response_code(400);
    echo '<h2>Errores en el formulario</h2><ul>';
    foreach($errors as $e) echo '<li>' . htmlspecialchars($e) . '</li>';
    echo '</ul><p><a href="CitasPsi.html">Volver</a></p>';
    exit;
}

// Preparar inserción segura
$id_departamentos = isset($_POST['id_departamentos']) ? intval($_POST['id_departamentos']) : 2; // por defecto 2=Psicología

// Validar selección de horario (fecha_cita, id_usuario, id_horario)
// Si no se proporciona un horario, devolver error (ahora se requiere elegir horario disponible)
$fecha_cita = isset($_POST['fecha_cita']) ? trim($_POST['fecha_cita']) : '';
$id_usuario = isset($_POST['id_usuario']) ? intval($_POST['id_usuario']) : 0;
$id_horario = isset($_POST['id_horario']) ? intval($_POST['id_horario']) : 0;

if($fecha_cita === '' || $id_usuario <= 0 || $id_horario <= 0){
    http_response_code(400);
    echo '<h2>Horario inválido</h2><p>Seleccione un horario disponible antes de enviar la solicitud.</p><p><a href="CitasPsi.html">Volver</a></p>';
    exit;
}

// Comprobar que el horario existe y pertenece al usuario y fecha correspondiente
$stmtH = $mysqli->prepare("SELECT fecha,hora_inicio,hora_fin,id_usuario FROM horarios WHERE id_horario = ? AND disponible = 1 LIMIT 1");
$stmtH->bind_param('i',$id_horario);
$stmtH->execute();
$hRow = $stmtH->get_result()->fetch_assoc();
if(!$hRow){
    http_response_code(400);
    echo '<h2>Horario no encontrado</h2><p>Seleccione otro horario.</p><p><a href="CitasPsi.html">Volver</a></p>';
    exit;
}

// Ensure horario belongs to provided id_usuario
if(intval($hRow['id_usuario']) !== $id_usuario){
    http_response_code(400);
    echo '<h2>Horario no corresponde al encargado</h2><p>Seleccione otro horario.</p><p><a href="CitasPsi.html">Volver</a></p>';
    exit;
}

// Verify fecha_cita aligns with horario and is a one-hour slot
$slotStart = strtotime($fecha_cita);
$horarioStart = strtotime($hRow['fecha'] . ' ' . $hRow['hora_inicio']);
$horarioEnd = strtotime($hRow['fecha'] . ' ' . $hRow['hora_fin']);
if($slotStart < $horarioStart || $slotStart + 3600 > $horarioEnd){
    http_response_code(400);
    echo '<h2>Horario no válido</h2><p>La hora seleccionada no está dentro del rango disponible.</p><p><a href="CitasPsi.html">Volver</a></p>';
    exit;
}

// Comprobar solapamiento: no debe haber otra cita para ese encargado en el intervalo [slotStart, slotStart+3600)
$slotStartStr = date('Y-m-d H:i:s', $slotStart);
$slotEndStr = date('Y-m-d H:i:s', $slotStart + 3600);
$chk = $mysqli->prepare("SELECT COUNT(*) AS cnt FROM citas WHERE id_usuario = ? AND fecha_cita >= ? AND fecha_cita < ?");
$chk->bind_param('iss', $id_usuario, $slotStartStr, $slotEndStr);
$chk->execute();
$cnt = $chk->get_result()->fetch_assoc();
if(intval($cnt['cnt']) > 0){
    http_response_code(409);
    echo '<h2>Horario ocupado</h2><p>El encargado ya tiene una cita en ese horario. Por favor, seleccione otra franja.</p><p><a href="CitasPsi.html">Volver</a></p>';
    exit;
}

// Preparar inserción en la tabla `citas` incluyendo fecha_cita e id_usuario
// Estatus: 2 = Agendada
$estatus = 2;
$stmt = $mysqli->prepare("INSERT INTO citas (nombre, apellidos, correo, telefono, matricula, info, estatus, id_departamentos, fecha_cita, id_usuario) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
if(!$stmt){
    http_response_code(500);
    echo "Error en la preparación de la consulta: " . htmlspecialchars($mysqli->error);
    exit;
}
$stmt->bind_param('ssssssissi', $nombre, $apellidos, $correo, $telefono, $matricula, $info, $estatus, $id_departamentos, $slotStartStr, $id_usuario);
$ok = $stmt->execute();

if(!$ok){
    http_response_code(500);
    echo "Error al guardar la cita: " . htmlspecialchars($stmt->error);
    exit;
}

$stmt->close();

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Solicitud recibida</title>
    <link rel="stylesheet" href="style.css">
    <style> .message{max-width:720px;margin:40px auto;background:#fff;padding:18px;border-radius:8px;text-align:center;box-shadow:0 6px 18px rgba(0,0,0,0.06)} </style>
</head>
<body>
    <div class="message">
        <h2>Solicitud registrada</h2>
        <p>Gracias, su solicitud ha sido guardada correctamente.</p>
        <p><a href="CitasPsi.html">Registrar otra</a></p>
    </div>
</body>
</html>
