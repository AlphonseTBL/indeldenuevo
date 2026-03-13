<?php
require_once __DIR__ . '/config.php';

$res = $mysqli->query("SELECT id, nombre, apellidos, correo, telefono, matricula, info, fecha_cita, created_at FROM citas ORDER BY created_at DESC");
if(!$res){
    echo "Error al obtener citas: " . htmlspecialchars($mysqli->error);
    exit;
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Administrador de Citas</title>
  <link rel="stylesheet" href="css/bootstrap.min.css">
  <link rel="stylesheet" href="css/style.css">
  <style>.table{width:100%;border-collapse:collapse}.table th,.table td{padding:8px;border:1px solid #e6eef8;text-align:left;font-size:14px}.actions a{margin-right:8px}</style>
</head>
<body>
  <div class="container">
    <h1>Panel administrador - Citas</h1>
    <p>Desde aquí puedes asignar fecha y hora a una cita o eliminarla.</p>
    <table class="table">
      <thead>
        <tr>
          <th>ID</th>
          <th>Nombre</th>
          <th>Correo</th>
          <th>Teléfono</th>
          <th>Matrícula</th>
          <th>Información</th>
          <th>Fecha cita</th>
          <th>Creada</th>
          <th>Acciones</th>
        </tr>
      </thead>
      <tbody>
<?php while($row = $res->fetch_assoc()): ?>
        <tr>
          <td><?php echo htmlspecialchars($row['id']); ?></td>
          <td><?php echo htmlspecialchars($row['nombre'] . ' ' . $row['apellidos']); ?></td>
          <td><?php echo htmlspecialchars($row['correo']); ?></td>
          <td><?php echo htmlspecialchars($row['telefono']); ?></td>
          <td><?php echo htmlspecialchars($row['matricula']); ?></td>
          <td><?php echo nl2br(htmlspecialchars($row['info'])); ?></td>
          <td><?php echo $row['fecha_cita'] ? htmlspecialchars($row['fecha_cita']) : '-'; ?></td>
          <td><?php echo htmlspecialchars($row['created_at']); ?></td>
          <td class="actions">
            <a href="edit.php?id=<?php echo urlencode($row['id']); ?>">Asignar fecha</a>
            <a href="delete.php?id=<?php echo urlencode($row['id']); ?>" onclick="return confirm('Eliminar esta cita?');">Eliminar</a>
          </td>
        </tr>
<?php endwhile; ?>
      </tbody>
    </table>
    <p><a href="CitasPsi.html">Volver al formulario público</a></p>
  </div>
</body>
</html>
