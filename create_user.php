<?php
require_once __DIR__ . '/config.php';

// Obtener departamentos para el select
$depRes = $mysqli->query("SELECT id_departamento,nombre_area FROM departamentos ORDER BY nombre_area");
if(!$depRes){
    echo "Error: " . htmlspecialchars($mysqli->error);
    exit;
}

if($_SERVER['REQUEST_METHOD'] === 'POST'){
    $correo = trim($_POST['correo'] ?? '');
  $telefono = trim($_POST['telefono'] ?? '');
    $matricula = trim($_POST['matricula'] ?? '');
    $password = $_POST['password'] ?? '';
    $id_departamento = $_POST['id_departamento'] ?: null;
  $rol = in_array($_POST['rol'] ?? '', ['admin','encargado','alumnos'], true) ? $_POST['rol'] : 'encargado';
  if($rol === 'alumnos'){
    $id_departamento = null;
  }

  if($correo === '' || $password === ''){
    $error = 'Correo y contraseña son obligatorios.';
    } elseif($rol === 'alumnos' && $matricula === ''){
    $error = 'La matrícula es obligatoria para usuarios con rol alumnos.';
    } else {
        // Verificar correo único
        $stmt = $mysqli->prepare("SELECT id_usuario FROM usuarios WHERE correo = ? LIMIT 1");
        $stmt->bind_param('s',$correo);
        $stmt->execute();
        $stmt->store_result();
        if($stmt->num_rows > 0){
            $error = 'Ya existe un usuario con ese correo.';
        } else {
            $mysqli->begin_transaction();
            try {
              $hash = password_hash($password, PASSWORD_DEFAULT);
              $ins = $mysqli->prepare("INSERT INTO usuarios (correo, telefono, password_hash, id_departamento, rol) VALUES (?,?,?,?,?)");
              $ins->bind_param('sssis',$correo,$telefono,$hash,$id_departamento,$rol);
              if(!$ins->execute()){
                throw new Exception('No se pudo crear el usuario.');
              }

              $newUserId = intval($mysqli->insert_id);
              if($rol === 'alumnos'){
                $mat = $mysqli->prepare("SELECT id_estudiante, id_usuario FROM estudiantes WHERE matricula = ? LIMIT 1");
                $mat->bind_param('s', $matricula);
                $mat->execute();
                $student = $mat->get_result()->fetch_assoc();
                if(!$student){
                  throw new Exception('Matrícula no encontrada en el catálogo de estudiantes.');
                }
                if(!empty($student['id_usuario'])){
                  throw new Exception('La matrícula ya está vinculada a otro usuario.');
                }
                $bind = $mysqli->prepare("UPDATE estudiantes SET id_usuario = ? WHERE id_estudiante = ? AND id_usuario IS NULL");
                $bind->bind_param('ii', $newUserId, $student['id_estudiante']);
                if(!$bind->execute() || $bind->affected_rows !== 1){
                  throw new Exception('No se pudo vincular la matrícula seleccionada.');
                }
              }

              $mysqli->commit();
              header('Location: users.php');
              exit;
            } catch (Throwable $e) {
              $mysqli->rollback();
              $error = 'Error al crear usuario: ' . $e->getMessage();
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
        <label>Correo</label>
        <input type="email" name="correo" class="form-control" required value="<?php echo htmlspecialchars($_POST['correo'] ?? ''); ?>">
      </div>
      <div class="mb-3">
        <label>Teléfono</label>
        <input type="text" name="telefono" class="form-control" maxlength="50" value="<?php echo htmlspecialchars($_POST['telefono'] ?? ''); ?>">
      </div>
      <div class="mb-3">
        <label>Contraseña</label>
        <input type="password" name="password" class="form-control" required>
      </div>
      <div class="mb-3">
        <label>Departamento</label>
        <select name="id_departamento" id="id_departamento" class="form-control">
          <option value="">-- Sin asignar --</option>
<?php while($d = $depRes->fetch_assoc()): ?>
          <option value="<?php echo htmlspecialchars($d['id_departamento']); ?>" <?php if(isset($_POST['id_departamento']) && $_POST['id_departamento']==$d['id_departamento']) echo 'selected'; ?>><?php echo htmlspecialchars($d['nombre_area']); ?></option>
<?php endwhile; ?>
        </select>
      </div>
      <div class="mb-3" id="matriculaWrap" style="display:<?php echo (($_POST['rol'] ?? '') === 'alumnos') ? 'block' : 'none'; ?>;">
        <label>Matrícula (solo alumnos)</label>
        <input type="text" name="matricula" id="matricula" class="form-control" maxlength="50" value="<?php echo htmlspecialchars($_POST['matricula'] ?? ''); ?>">
      </div>
      <div class="mb-3">
        <label>Rol</label>
        <select name="rol" id="rol" class="form-control">
          <option value="encargado" <?php if(($_POST['rol'] ?? '') === 'encargado') echo 'selected'; ?>>Encargado</option>
          <option value="admin" <?php if(($_POST['rol'] ?? '') === 'admin') echo 'selected'; ?>>Admin</option>
          <option value="alumnos" <?php if(($_POST['rol'] ?? '') === 'alumnos') echo 'selected'; ?>>Alumnos</option>
        </select>
      </div>
      <div class="mb-3 text-right">
        <button class="btn btn-secondary" type="button" onclick="location.href='users.php'">Cancelar</button>
        <button class="btn btn-primary" type="submit">Crear</button>
      </div>
    </form>
  </div>
  <script>
  (function(){
    var rol = document.getElementById('rol');
    var dep = document.getElementById('id_departamento');
    var matricula = document.getElementById('matricula');
    var wrap = document.getElementById('matriculaWrap');
    function syncRole(){
      var isAlumno = rol && rol.value === 'alumnos';
      if(wrap){ wrap.style.display = isAlumno ? 'block' : 'none'; }
      if(matricula){ matricula.required = isAlumno; matricula.disabled = !isAlumno; }
      if(dep){ dep.disabled = isAlumno; }
    }
    if(rol){ rol.addEventListener('change', syncRole); syncRole(); }
  })();
  </script>
</body>
</html>
