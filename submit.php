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

// Preparar inserción en la tabla `citas` (estructura según dump de referencia)
// Estatus por defecto: 1 = Pendiente
$estatus = 1;
$stmt = $mysqli->prepare("INSERT INTO citas (nombre, apellidos, correo, telefono, matricula, info, estatus, id_departamentos) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
if(!$stmt){
    http_response_code(500);
    echo "Error en la preparación de la consulta: " . htmlspecialchars($mysqli->error);
    exit;
}
$stmt->bind_param('ssssssii', $nombre, $apellidos, $correo, $telefono, $matricula, $info, $estatus, $id_departamentos);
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
