<?php
require_once __DIR__ . '/config.php';

// Obtener departamentos para el select
$depRes = $mysqli->query("SELECT id_departamento,nombre_area FROM departamentos ORDER BY nombre_area");
if(!$depRes){
    echo "Error: " . htmlspecialchars($mysqli->error);
    exit;
}

if($_SERVER['REQUEST_METHOD'] === 'POST'){
    $nombre = trim($_POST['nombre'] ?? '');
    $correo = trim($_POST['correo'] ?? '');
    $password = $_POST['password'] ?? '';
    $id_departamento = $_POST['id_departamento'] ?: null;
    $rol = ($_POST['rol'] === 'admin') ? 'admin' : 'encargado';

    if($nombre === '' || $correo === '' || $password === ''){
        $error = 'Nombre, correo y contraseña son obligatorios.';
    } else {
        // Verificar correo único
        $stmt = $mysqli->prepare("SELECT id_usuario FROM usuarios WHERE correo = ? LIMIT 1");
        $stmt->bind_param('s',$correo);
        $stmt->execute();
        $stmt->store_result();
        if($stmt->num_rows > 0){
            $error = 'Ya existe un usuario con ese correo.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ins = $mysqli->prepare("INSERT INTO usuarios (nombre, correo, password_hash, id_departamento, rol) VALUES (?,?,?,?,?)");
            $ins->bind_param('sssis',$nombre,$correo,$hash,$id_departamento,$rol);
            if($ins->execute()){
                header('Location: users.php');
                exit;
            } else {
                $error = 'Error al crear usuario: ' . $mysqli->error;
            }
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Crear usuario</title>
  <link rel="stylesheet" href="css/bootstrap.min.css">
  <link rel="stylesheet" href="css/style.css">
</head>
<body>
  <div class="container" style="padding-top:20px;max-width:720px">
    <h3>Crear usuario</h3>
    <p><a href="users.php">Volver a usuarios</a></p>
    <?php if(!empty($error)): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <form method="post">
      <div class="mb-3">
        <label>Nombre</label>
        <input type="text" name="nombre" class="form-control" required value="<?php echo htmlspecialchars($_POST['nombre'] ?? ''); ?>">
      </div>
      <div class="mb-3">
        <label>Correo</label>
        <input type="email" name="correo" class="form-control" required value="<?php echo htmlspecialchars($_POST['correo'] ?? ''); ?>">
      </div>
      <div class="mb-3">
        <label>Contraseña</label>
        <input type="password" name="password" class="form-control" required>
      </div>
      <div class="mb-3">
        <label>Departamento</label>
        <select name="id_departamento" class="form-control">
          <option value="">-- Sin asignar --</option>
<?php while($d = $depRes->fetch_assoc()): ?>
          <option value="<?php echo htmlspecialchars($d['id_departamento']); ?>" <?php if(isset($_POST['id_departamento']) && $_POST['id_departamento']==$d['id_departamento']) echo 'selected'; ?>><?php echo htmlspecialchars($d['nombre_area']); ?></option>
<?php endwhile; ?>
        </select>
      </div>
      <div class="mb-3">
        <label>Rol</label>
        <select name="rol" class="form-control">
          <option value="encargado">Encargado</option>
          <option value="admin">Admin</option>
        </select>
      </div>
      <div class="mb-3 text-right">
        <button class="btn btn-secondary" type="button" onclick="location.href='users.php'">Cancelar</button>
        <button class="btn btn-primary" type="submit">Crear</button>
      </div>
    </form>
  </div>
</body>
</html>
