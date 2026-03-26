<?php
require_once __DIR__ . '/config.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if($id <= 0){ header('Location: admin.php'); exit; }

$stmt = $mysqli->prepare('SELECT c.id, c.fecha_cita, e.nombre, e.apellidos FROM citas c LEFT JOIN estudiantes e ON e.id_usuario = c.id_usuario WHERE c.id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();
$res = $stmt->get_result();
$row = $res->fetch_assoc();
if(!$row){ header('Location: admin.php'); exit; }

// Preparar valor para input datetime-local
$fecha_val = '';
if(!empty($row['fecha_cita'])){
    $dt = new DateTime($row['fecha_cita']);
    $fecha_val = $dt->format('Y-m-d\TH:i');
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Asignar fecha - Cita #<?php echo htmlspecialchars($row['id']); ?></title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <div class="container">
    <h1>Asignar fecha/hora para <?php echo htmlspecialchars(trim(($row['nombre'] ?? '') . ' ' . ($row['apellidos'] ?? '')) ?: 'Estudiante'); ?></h1>
    <form method="post" action="update.php" class="form-card">
      <input type="hidden" name="id" value="<?php echo htmlspecialchars($row['id']); ?>">
      <div class="row">
        <label>Fecha y hora (dejar vacío para quitar asignación)</label>
        <input type="datetime-local" name="fecha_cita" value="<?php echo $fecha_val; ?>">
      </div>
      <div class="actions">
        <button type="submit">Guardar</button>
        <a href="admin.php" style="margin-left:8px;">Cancelar</a>
      </div>
    </form>
  </div>
</body>
</html>
