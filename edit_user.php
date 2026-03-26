<?php
require_once __DIR__ . '/config.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if($id <= 0){ header('Location: users.php'); exit; }

// Obtener datos del usuario
$stmt = $mysqli->prepare("SELECT id_usuario,correo,telefono,id_departamento,rol FROM usuarios WHERE id_usuario = ? LIMIT 1");
$stmt->bind_param('i',$id);
$stmt->execute();
$res = $stmt->get_result();
$user = $res->fetch_assoc();
if(!$user){ header('Location: users.php'); exit; }

$depRes = $mysqli->query("SELECT id_departamento,nombre_area FROM departamentos ORDER BY nombre_area");

if($_SERVER['REQUEST_METHOD'] === 'POST'){
    $correo = trim($_POST['correo'] ?? '');
  $telefono = trim($_POST['telefono'] ?? '');
    $password = $_POST['password'] ?? '';
    $id_departamento = $_POST['id_departamento'] ?: null;
  $rol = in_array($_POST['rol'] ?? '', ['admin','encargado'], true) ? $_POST['rol'] : 'encargado';

  if($correo === ''){
    $error = 'Correo obligatorio.';
    } else {
        // Verificar si correo pertenece a otro usuario
        $chk = $mysqli->prepare("SELECT id_usuario FROM usuarios WHERE correo = ? AND id_usuario != ? LIMIT 1");
        $chk->bind_param('si',$correo,$id);
        $chk->execute();
        $chk->store_result();
        if($chk->num_rows > 0){
            $error = 'El correo ya está en uso por otro usuario.';
        } else {
            if($password !== ''){
                $hash = password_hash($password, PASSWORD_DEFAULT);
            $up = $mysqli->prepare("UPDATE usuarios SET correo=?, telefono=?, password_hash=?, id_departamento=?, rol=? WHERE id_usuario=?");
            $up->bind_param('sssisi',$correo,$telefono,$hash,$id_departamento,$rol,$id);
            } else {
            $up = $mysqli->prepare("UPDATE usuarios SET correo=?, telefono=?, id_departamento=?, rol=? WHERE id_usuario=?");
            $up->bind_param('ssisi',$correo,$telefono,$id_departamento,$rol,$id);
            }
            if($up->execute()){
                header('Location: users.php'); exit;
            } else {
                $error = 'Error al actualizar: ' . $mysqli->error;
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
  <title>Editar usuario</title>
  <link rel="stylesheet" href="css/bootstrap.min.css">
  <link rel="stylesheet" href="css/style.css">
</head>
<body>
  <div class="container" style="padding-top:20px;max-width:720px">
    <h3>Editar usuario</h3>
    <p><a href="users.php">Volver a usuarios</a></p>
    <?php if(!empty($error)): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <form method="post">
      <div class="mb-3">
        <label>Correo</label>
        <input type="email" name="correo" class="form-control" required value="<?php echo htmlspecialchars($_POST['correo'] ?? $user['correo']); ?>">
      </div>
      <div class="mb-3">
        <label>Teléfono</label>
        <input type="text" name="telefono" class="form-control" maxlength="50" value="<?php echo htmlspecialchars($_POST['telefono'] ?? $user['telefono']); ?>">
      </div>
      <div class="mb-3">
        <label>Nueva contraseña (dejar vacío para mantener la actual)</label>
        <input type="password" name="password" class="form-control">
      </div>
      <div class="mb-3">
        <label>Departamento</label>
        <select name="id_departamento" class="form-control">
          <option value="">-- Sin asignar --</option>
<?php while($d = $depRes->fetch_assoc()): ?>
          <option value="<?php echo htmlspecialchars($d['id_departamento']); ?>" <?php $sel = isset($_POST['id_departamento']) ? $_POST['id_departamento'] : $user['id_departamento']; if($sel==$d['id_departamento']) echo 'selected'; ?>><?php echo htmlspecialchars($d['nombre_area']); ?></option>
<?php endwhile; ?>
        </select>
      </div>
      <div class="mb-3">
        <label>Rol</label>
        <select name="rol" class="form-control">
          <option value="encargado" <?php $r = $_POST['rol'] ?? $user['rol']; if($r==='encargado') echo 'selected'; ?>>Encargado</option>
          <option value="admin" <?php if($r==='admin') echo 'selected'; ?>>Admin</option>
        </select>
      </div>
      <div class="mb-3 text-right">
        <button class="btn btn-secondary" type="button" onclick="location.href='users.php'">Cancelar</button>
        <button class="btn btn-primary" type="submit">Guardar</button>
      </div>
    </form>
  </div>
</body>
</html>
