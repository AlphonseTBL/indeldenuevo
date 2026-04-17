<?php
require_once __DIR__ . '/config.php';

$res = $mysqli->query("SELECT u.id_usuario,u.nombre_completo,u.correo,u.telefono,u.id_departamento,u.rol,d.nombre_area FROM usuarios u LEFT JOIN departamentos d ON u.id_departamento = d.id_departamento ORDER BY u.id_usuario DESC");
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
  <link rel="stylesheet" href="css/modern.css">
  <style>
    .users-actions {
      display: flex;
      gap: 0.45rem;
      flex-wrap: wrap;
    }

    .users-actions .btn-modern {
      padding: 6px 12px;
      font-size: 0.86rem;
      min-width: auto;
    }

    .users-actions .btn-delete {
      border-color: rgba(191, 89, 89, 0.45);
      color: #8d3131;
      background: #fff1f1;
    }
  </style>
</head>
<body class="modern-shell">
  <main class="page-wrap">
    <header class="topbar">
      <div>
        <div class="kicker">Administracion</div>
        <h1 class="hero-title" style="font-size:clamp(1.5rem,2.5vw,2rem);margin-bottom:6px;">Gestion de usuarios</h1>
        <p class="hero-sub" style="margin:0;">Consulta, edita y administra cuentas del sistema.</p>
      </div>
      <div class="actions-row" style="margin-top:0;">
        <a class="btn-modern btn-soft" href="admin.php?page=users">Volver al panel</a>
        <a class="btn-modern btn-primary-modern" href="create_user.php">Crear usuario</a>
      </div>
    </header>

    <section class="panel-card">
      <h2 class="form-title">Listado actual</h2>
      <div class="table-responsive">
        <table class="table table-striped">
          <thead>
            <tr>
              <th>ID</th>
              <th>Nombre</th>
              <th>Correo</th>
              <th>Telefono</th>
              <th>Departamento</th>
              <th>Rol</th>
              <th>Acciones</th>
            </tr>
          </thead>
          <tbody>
<?php while($row = $res->fetch_assoc()): ?>
            <tr>
              <td><?php echo htmlspecialchars($row['id_usuario']); ?></td>
              <td><?php echo htmlspecialchars(trim($row['nombre_completo'] ?? '') ?: '-'); ?></td>
              <td><?php echo htmlspecialchars($row['correo']); ?></td>
              <td><?php echo htmlspecialchars($row['telefono'] ?: '-'); ?></td>
              <td><?php echo htmlspecialchars($row['nombre_area'] ?: '-'); ?></td>
              <td><?php echo htmlspecialchars($row['rol']); ?></td>
              <td>
                <div class="users-actions">
                  <a class="btn-modern btn-soft" href="edit_user.php?id=<?php echo urlencode($row['id_usuario']); ?>">Editar</a>
                  <a class="btn-modern btn-delete" href="delete_user.php?id=<?php echo urlencode($row['id_usuario']); ?>" onclick="return confirm('Eliminar este usuario?');">Eliminar</a>
                </div>
              </td>
            </tr>
<?php endwhile; ?>
          </tbody>
        </table>
      </div>
    </section>
  </main>
</body>
</html>
