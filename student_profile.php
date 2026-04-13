<?php
require_once __DIR__ . '/config.php';
if(session_status() === PHP_SESSION_NONE) session_start();

if(empty($_SESSION['user_id'])){
  redirect_to_external_login();
}
if(($_SESSION['user_role'] ?? '') !== 'alumnos'){
    header('Location: dashboard.php');
    exit;
}

$userId = intval($_SESSION['user_id']);
$error = '';
$success = '';

if($_SERVER['REQUEST_METHOD'] === 'POST'){
  $nombre_completo = trim($_POST['nombre_completo'] ?? '');
    $correo = trim($_POST['correo'] ?? '');
    $telefono = trim($_POST['telefono'] ?? '');
    $password = $_POST['password'] ?? '';
    $password2 = $_POST['password2'] ?? '';

  if($nombre_completo === ''){
    $error = 'Ingresa tu nombre completo.';
  } elseif($correo === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)){
        $error = 'Ingresa un correo valido.';
    } elseif($password !== '' && strlen($password) < 8){
        $error = 'La contrasena debe tener al menos 8 caracteres.';
    } elseif($password !== $password2){
        $error = 'Las contrasenas no coinciden.';
    } else {
        $chk = $mysqli->prepare('SELECT id_usuario FROM usuarios WHERE correo = ? AND id_usuario != ? LIMIT 1');
        $chk->bind_param('si', $correo, $userId);
        $chk->execute();
        $dup = $chk->get_result()->fetch_assoc();
        if($dup){
            $error = 'Ese correo ya esta en uso por otro usuario.';
        } else {
            if($password !== ''){
                $hash = password_hash($password, PASSWORD_DEFAULT);
              $up = $mysqli->prepare('UPDATE usuarios SET nombre_completo = ?, correo = ?, telefono = ?, password_hash = ? WHERE id_usuario = ?');
              $up->bind_param('ssssi', $nombre_completo, $correo, $telefono, $hash, $userId);
            } else {
              $up = $mysqli->prepare('UPDATE usuarios SET nombre_completo = ?, correo = ?, telefono = ? WHERE id_usuario = ?');
              $up->bind_param('sssi', $nombre_completo, $correo, $telefono, $userId);
            }
            if($up->execute()){
              $_SESSION['user_name'] = $nombre_completo;
                $success = 'Datos actualizados correctamente.';
            } else {
                $error = 'No fue posible actualizar tus datos.';
            }
        }
    }
}

$stmt = $mysqli->prepare("SELECT matricula, nombre_completo, correo, telefono
                         FROM usuarios
                         WHERE id_usuario = ? AND rol = 'alumnos'
                         LIMIT 1");
$stmt->bind_param('i', $userId);
$stmt->execute();
$data = $stmt->get_result()->fetch_assoc();
if(!$data){
    header('Location: dashboard.php');
    exit;
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Mi perfil</title>
  <link rel="stylesheet" href="css/modern.css">
</head>
<body class="modern-shell">
  <main class="page-wrap">
    <header class="topbar">
      <div>
        <div class="kicker">Perfil de estudiante</div>
        <h1 class="hero-title" style="font-size:clamp(1.5rem,2.5vw,2rem);margin-bottom:6px;">Mis datos</h1>
        <p class="hero-sub" style="margin:0;">Consulta tus datos personales y actualiza tu cuenta.</p>
      </div>
      <div class="actions-row" style="margin-top:0;">
        <a class="btn-modern btn-soft" href="dashboard.php">Volver al dashboard</a>
      </div>
    </header>

    <section class="panel-card" style="max-width:780px;">
      <?php if($error): ?>
        <div class="alert-modern alert-error"><?php echo htmlspecialchars($error); ?></div>
      <?php endif; ?>
      <?php if($success): ?>
        <div class="alert-modern alert-ok"><?php echo htmlspecialchars($success); ?></div>
      <?php endif; ?>

      <div class="role-grid" style="margin-bottom:14px;">
        <article class="role-card">
          <h4>Datos academicos</h4>
          <p><strong>Matricula:</strong> <?php echo htmlspecialchars($data['matricula'] ?? '-'); ?><br>
             <strong>Nombre:</strong> <?php echo htmlspecialchars(trim($data['nombre_completo'] ?? '') ?: '-'); ?></p>
        </article>
      </div>

      <form method="post">
        <div class="modern-field">
          <label>Nombre completo</label>
          <input type="text" name="nombre_completo" required maxlength="180" value="<?php echo htmlspecialchars($_POST['nombre_completo'] ?? ($data['nombre_completo'] ?? '')); ?>">
        </div>
        <div class="modern-field">
          <label>Correo</label>
          <input type="email" name="correo" required value="<?php echo htmlspecialchars($_POST['correo'] ?? ($data['correo'] ?? '')); ?>">
        </div>
        <div class="modern-field">
          <label>Telefono</label>
          <input type="text" name="telefono" maxlength="50" value="<?php echo htmlspecialchars($_POST['telefono'] ?? ($data['telefono'] ?? '')); ?>">
        </div>
        <div class="modern-field">
          <label>Nueva contrasena (opcional)</label>
          <input type="password" name="password" placeholder="Minimo 8 caracteres">
        </div>
        <div class="modern-field">
          <label>Confirmar nueva contrasena</label>
          <input type="password" name="password2" placeholder="Repite la contrasena nueva">
        </div>
        <div class="actions-row">
          <button type="submit" class="btn-modern btn-primary-modern">Guardar cambios</button>
          <a class="btn-modern btn-soft" href="dashboard.php">Cancelar</a>
        </div>
      </form>
    </section>
  </main>
</body>
</html>
