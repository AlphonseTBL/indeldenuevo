<?php
require_once __DIR__ . '/config.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if($id <= 0){ header('Location: users.php'); exit; }

// Obtener datos del usuario
$stmt = $mysqli->prepare("SELECT u.id_usuario,u.correo,u.telefono,u.id_departamento,u.rol,e.matricula FROM usuarios u LEFT JOIN estudiantes e ON e.id_usuario = u.id_usuario WHERE u.id_usuario = ? LIMIT 1");
$stmt->bind_param('i',$id);
$stmt->execute();
$res = $stmt->get_result();
$user = $res->fetch_assoc();
if(!$user){ header('Location: users.php'); exit; }

$depRes = $mysqli->query("SELECT id_departamento,nombre_area FROM departamentos ORDER BY nombre_area");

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

  if($correo === ''){
    $error = 'Correo obligatorio.';
    } elseif($rol === 'alumnos' && $matricula === ''){
    $error = 'La matrícula es obligatoria para usuarios con rol alumnos.';
    } else {
        // Verificar si correo pertenece a otro usuario
        $chk = $mysqli->prepare("SELECT id_usuario FROM usuarios WHERE correo = ? AND id_usuario != ? LIMIT 1");
        $chk->bind_param('si',$correo,$id);
        $chk->execute();
        $chk->store_result();
        if($chk->num_rows > 0){
            $error = 'El correo ya está en uso por otro usuario.';
        } else {
            $mysqli->begin_transaction();
            try {
              $currentStudentStmt = $mysqli->prepare("SELECT id_estudiante, matricula FROM estudiantes WHERE id_usuario = ? LIMIT 1");
              $currentStudentStmt->bind_param('i', $id);
              $currentStudentStmt->execute();
              $currentStudent = $currentStudentStmt->get_result()->fetch_assoc();

              if($rol === 'alumnos'){
                $mat = $mysqli->prepare("SELECT id_estudiante, id_usuario FROM estudiantes WHERE matricula = ? LIMIT 1");
                $mat->bind_param('s', $matricula);
                $mat->execute();
                $targetStudent = $mat->get_result()->fetch_assoc();
                if(!$targetStudent){
                  throw new Exception('Matrícula no encontrada en el catálogo de estudiantes.');
                }
                if(!empty($targetStudent['id_usuario']) && intval($targetStudent['id_usuario']) !== $id){
                  throw new Exception('La matrícula ya está vinculada a otro usuario.');
                }
              }

              if($password !== ''){
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $up = $mysqli->prepare("UPDATE usuarios SET correo=?, telefono=?, password_hash=?, id_departamento=?, rol=? WHERE id_usuario=?");
                $up->bind_param('sssisi',$correo,$telefono,$hash,$id_departamento,$rol,$id);
              } else {
                $up = $mysqli->prepare("UPDATE usuarios SET correo=?, telefono=?, id_departamento=?, rol=? WHERE id_usuario=?");
                $up->bind_param('ssisi',$correo,$telefono,$id_departamento,$rol,$id);
              }
              if(!$up->execute()){
                throw new Exception('No se pudo actualizar el usuario.');
              }

              if($rol === 'alumnos'){
                if($currentStudent && ($currentStudent['matricula'] ?? '') !== $matricula){
                  $unlinkOld = $mysqli->prepare("UPDATE estudiantes SET id_usuario = NULL WHERE id_usuario = ?");
                  $unlinkOld->bind_param('i', $id);
                  $unlinkOld->execute();
                }
                $bindStudent = $mysqli->prepare("UPDATE estudiantes SET id_usuario = ? WHERE matricula = ? AND (id_usuario IS NULL OR id_usuario = ?)");
                $bindStudent->bind_param('isi', $id, $matricula, $id);
                if(!$bindStudent->execute()){
                  throw new Exception('No se pudo vincular la matrícula seleccionada.');
                }
              } else {
                $unlinkStudent = $mysqli->prepare("UPDATE estudiantes SET id_usuario = NULL WHERE id_usuario = ?");
                $unlinkStudent->bind_param('i', $id);
                $unlinkStudent->execute();
              }

              $mysqli->commit();
              header('Location: users.php'); exit;
            } catch (Throwable $e) {
              $mysqli->rollback();
              $error = 'Error al actualizar: ' . $e->getMessage();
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
        <select name="id_departamento" id="id_departamento" class="form-control">
          <option value="">-- Sin asignar --</option>
<?php while($d = $depRes->fetch_assoc()): ?>
          <option value="<?php echo htmlspecialchars($d['id_departamento']); ?>" <?php $sel = isset($_POST['id_departamento']) ? $_POST['id_departamento'] : $user['id_departamento']; if($sel==$d['id_departamento']) echo 'selected'; ?>><?php echo htmlspecialchars($d['nombre_area']); ?></option>
<?php endwhile; ?>
        </select>
      </div>
      <div class="mb-3" id="matriculaWrap" style="display:<?php echo ((($_POST['rol'] ?? $user['rol']) === 'alumnos')) ? 'block' : 'none'; ?>;">
        <label>Matrícula (solo alumnos)</label>
        <input type="text" name="matricula" id="matricula" class="form-control" maxlength="50" value="<?php echo htmlspecialchars($_POST['matricula'] ?? ($user['matricula'] ?? '')); ?>">
      </div>
      <div class="mb-3">
        <label>Rol</label>
        <select name="rol" id="rol" class="form-control">
          <option value="encargado" <?php $r = $_POST['rol'] ?? $user['rol']; if($r==='encargado') echo 'selected'; ?>>Encargado</option>
          <option value="admin" <?php if($r==='admin') echo 'selected'; ?>>Admin</option>
          <option value="alumnos" <?php if($r==='alumnos') echo 'selected'; ?>>Alumnos</option>
        </select>
      </div>
      <div class="mb-3 text-right">
        <button class="btn btn-secondary" type="button" onclick="location.href='users.php'">Cancelar</button>
        <button class="btn btn-primary" type="submit">Guardar</button>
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
