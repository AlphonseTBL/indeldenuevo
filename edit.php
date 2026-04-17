<?php
require_once __DIR__ . '/config.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if($id <= 0){ header('Location: admin.php'); exit; }

$stmt = $mysqli->prepare('SELECT c.id, c.fecha_cita, u.nombre_completo FROM citas c LEFT JOIN usuarios u ON u.id_usuario = c.id_usuario WHERE c.id = ?');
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
  <link rel="stylesheet" href="css/modern.css">
</head>
<body class="modern-shell">
  <main class="page-wrap">
    <header class="topbar">
      <div>
        <div class="kicker">Administracion</div>
        <h1 class="hero-title" style="font-size:clamp(1.5rem,2.5vw,2rem);margin-bottom:6px;">Asignar fecha de cita</h1>
        <p class="hero-sub" style="margin:0;">Estudiante: <?php echo htmlspecialchars(trim($row['nombre_completo'] ?? '') ?: 'Estudiante'); ?></p>
      </div>
      <div class="actions-row" style="margin-top:0;">
        <a class="btn-modern btn-soft" href="admin.php?page=citas">Volver</a>
      </div>
    </header>

    <section class="panel-card" style="max-width:760px;">
      <form method="post" action="update.php">
        <input type="hidden" name="id" value="<?php echo htmlspecialchars($row['id']); ?>">
        <div class="modern-field">
          <label>Fecha y hora (dejar vacio para quitar asignacion)</label>
          <input type="datetime-local" name="fecha_cita" value="<?php echo $fecha_val; ?>">
        </div>
        <div class="actions-row">
          <button type="submit" class="btn-modern btn-primary-modern">Guardar</button>
          <a class="btn-modern btn-soft" href="admin.php?page=citas">Cancelar</a>
        </div>
      </form>
    </section>
  </main>
</body>
</html>
