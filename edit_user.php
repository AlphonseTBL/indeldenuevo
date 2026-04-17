<?php
require_once __DIR__ . '/config.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if($id <= 0){ header('Location: users.php'); exit; }

// Obtener datos del usuario
$stmt = $mysqli->prepare("SELECT id_usuario,nombre_completo,correo,telefono,id_departamento,rol,matricula FROM usuarios WHERE id_usuario = ? LIMIT 1");
$stmt->bind_param('i',$id);
$stmt->execute();
$res = $stmt->get_result();
$user = $res->fetch_assoc();
if(!$user){ header('Location: users.php'); exit; }

$depRes = $mysqli->query("SELECT id_departamento,nombre_area FROM departamentos ORDER BY nombre_area");

if($_SERVER['REQUEST_METHOD'] === 'POST'){
    $nombre_completo = trim($_POST['nombre_completo'] ?? '');
    $correo = trim($_POST['correo'] ?? '');
  $telefono = trim($_POST['telefono'] ?? '');
    $matricula = trim($_POST['matricula'] ?? '');
    $password = $_POST['password'] ?? '';
    $id_departamento = $_POST['id_departamento'] ?: null;
  $rol = in_array($_POST['rol'] ?? '', ['admin','encargado','alumnos'], true) ? $_POST['rol'] : 'encargado';
  if($rol === 'alumnos'){
    $id_departamento = null;
  }

  if($nombre_completo === '' || $correo === ''){
    $error = 'Nombre completo y correo son obligatorios.';
    } elseif($rol === 'alumnos' && $matricula === ''){
    $error = 'La matrícula es obligatoria para usuarios con rol alumnos.';
    } else {
        if($rol !== 'alumnos'){
          $matricula = null;
        }

        // Verificar si correo pertenece a otro usuario
        $chk = $mysqli->prepare("SELECT id_usuario FROM usuarios WHERE correo = ? AND id_usuario != ? LIMIT 1");
        $chk->bind_param('si',$correo,$id);
        $chk->execute();
        $chk->store_result();
        if($chk->num_rows > 0){
            $error = 'El correo ya está en uso por otro usuario.';
        } else {
            if($rol === 'alumnos'){
              $chkMat = $mysqli->prepare("SELECT id_usuario FROM usuarios WHERE matricula = ? AND id_usuario != ? LIMIT 1");
              $chkMat->bind_param('si', $matricula, $id);
              $chkMat->execute();
              $chkMat->store_result();
              if($chkMat->num_rows > 0){
                $error = 'La matrícula ya está vinculada a otro usuario.';
              }
            }

            if(empty($error)){
              $mysqli->begin_transaction();
              try {

                if($password !== ''){
                  $hash = password_hash($password, PASSWORD_DEFAULT);
                  $up = $mysqli->prepare("UPDATE usuarios SET nombre_completo=?, matricula=?, correo=?, telefono=?, password_hash=?, id_departamento=?, rol=? WHERE id_usuario=?");
                  $up->bind_param('sssssisi',$nombre_completo,$matricula,$correo,$telefono,$hash,$id_departamento,$rol,$id);
                } else {
                  $up = $mysqli->prepare("UPDATE usuarios SET nombre_completo=?, matricula=?, correo=?, telefono=?, id_departamento=?, rol=? WHERE id_usuario=?");
                  $up->bind_param('ssssisi',$nombre_completo,$matricula,$correo,$telefono,$id_departamento,$rol,$id);
                }
                if(!$up->execute()){
                  throw new Exception('No se pudo actualizar el usuario.');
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
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Editar usuario</title>
  <link rel="stylesheet" href="css/bootstrap.min.css">
  <link rel="stylesheet" href="css/modern.css">
</head>
<body class="modern-shell">
  <main class="page-wrap">
    <header class="topbar">
      <div>
        <div class="kicker">Administracion</div>
        <h1 class="hero-title" style="font-size:clamp(1.5rem,2.5vw,2rem);margin-bottom:6px;">Editar usuario</h1>
        <p class="hero-sub" style="margin:0;">Actualiza informacion de cuenta y permisos.</p>
      </div>
      <div class="actions-row" style="margin-top:0;">
        <a class="btn-modern btn-soft" href="users.php">Volver a usuarios</a>
      </div>
    </header>

    <section class="panel-card" style="max-width:780px;">
      <?php if(!empty($error)): ?><div class="alert-modern alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
      <form method="post">
        <div class="modern-field">
          <label>Nombre completo</label>
          <input type="text" name="nombre_completo" maxlength="180" required value="<?php echo htmlspecialchars($_POST['nombre_completo'] ?? ($user['nombre_completo'] ?? '')); ?>">
        </div>
        <div class="modern-field">
          <label>Correo</label>
          <input type="email" name="correo" required value="<?php echo htmlspecialchars($_POST['correo'] ?? $user['correo']); ?>">
        </div>
        <div class="modern-field">
          <label>Telefono</label>
          <input type="text" name="telefono" maxlength="50" value="<?php echo htmlspecialchars($_POST['telefono'] ?? $user['telefono']); ?>">
        </div>
        <div class="modern-field">
          <label>Nueva contrasena (dejar vacio para mantener la actual)</label>
          <input type="password" name="password">
        </div>
        <div class="modern-field">
          <label>Departamento</label>
          <select name="id_departamento" id="id_departamento">
            <option value="">-- Sin asignar --</option>
<?php while($d = $depRes->fetch_assoc()): ?>
            <option value="<?php echo htmlspecialchars($d['id_departamento']); ?>" <?php $sel = isset($_POST['id_departamento']) ? $_POST['id_departamento'] : $user['id_departamento']; if($sel==$d['id_departamento']) echo 'selected'; ?>><?php echo htmlspecialchars($d['nombre_area']); ?></option>
<?php endwhile; ?>
          </select>
        </div>
        <div class="modern-field" id="matriculaWrap" style="display:<?php echo ((($_POST['rol'] ?? $user['rol']) === 'alumnos')) ? 'block' : 'none'; ?>;">
          <label>Matricula (solo alumnos)</label>
          <input type="text" name="matricula" id="matricula" maxlength="50" value="<?php echo htmlspecialchars($_POST['matricula'] ?? ($user['matricula'] ?? '')); ?>">
        </div>
        <div class="modern-field">
          <label>Rol</label>
          <select name="rol" id="rol">
            <option value="encargado" <?php $r = $_POST['rol'] ?? $user['rol']; if($r==='encargado') echo 'selected'; ?>>Encargado</option>
            <option value="admin" <?php if($r==='admin') echo 'selected'; ?>>Admin</option>
            <option value="alumnos" <?php if($r==='alumnos') echo 'selected'; ?>>Alumnos</option>
          </select>
        </div>
        <div class="actions-row">
          <button class="btn-modern btn-soft" type="button" onclick="location.href='users.php'">Cancelar</button>
          <button class="btn-modern btn-primary-modern" type="submit">Guardar</button>
        </div>
      </form>
    </section>
  </main>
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
