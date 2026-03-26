<?php
require_once __DIR__ . '/config.php';

$res = $mysqli->query("SELECT u.id_usuario,u.correo,u.telefono,u.id_departamento,u.rol,d.nombre_area,e.nombre,e.apellidos FROM usuarios u LEFT JOIN departamentos d ON u.id_departamento = d.id_departamento LEFT JOIN estudiantes e ON e.id_usuario = u.id_usuario ORDER BY u.id_usuario DESC");
if(!$res){
    echo "Error al obtener usuarios: " . htmlspecialchars($mysqli->error);
    exit;
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Usuarios - Panel Admin</title>
  <link rel="stylesheet" href="css/bootstrap.min.css">
  <link rel="stylesheet" href="css/style.css">
</head>
<body>
  <div class="container" style="padding-top:20px">
    <h3>Gestión de Usuarios</h3>
    <p><a href="admin.php">Volver al panel</a> - <a href="create_user.php" class="btn btn-sm btn-primary">Crear usuario</a></p>
    <div class="table-responsive">
      <table class="table table-striped">
        <thead>
          <tr>
            <th>ID</th>
            <th>Nombre</th>
            <th>Correo</th>
            <th>Teléfono</th>
            <th>Departamento</th>
            <th>Rol</th>
            <th>Acciones</th>
          </tr>
        </thead>
        <tbody>
<?php while($row = $res->fetch_assoc()): ?>
          <tr>
            <td><?php echo htmlspecialchars($row['id_usuario']); ?></td>
            <td><?php echo htmlspecialchars(trim(($row['nombre'] ?? '') . ' ' . ($row['apellidos'] ?? '')) ?: '-'); ?></td>
            <td><?php echo htmlspecialchars($row['correo']); ?></td>
            <td><?php echo htmlspecialchars($row['telefono'] ?: '-'); ?></td>
            <td><?php echo htmlspecialchars($row['nombre_area'] ?: '-'); ?></td>
            <td><?php echo htmlspecialchars($row['rol']); ?></td>
            <td>
              <a href="edit_user.php?id=<?php echo urlencode($row['id_usuario']); ?>">Editar</a> |
              <a href="delete_user.php?id=<?php echo urlencode($row['id_usuario']); ?>" onclick="return confirm('Eliminar este usuario?');">Eliminar</a>
            </td>
          </tr>
<?php endwhile; ?>
        </tbody>
      </table>
    </div>
  </div>
</body>
</html>
