<?php
require_once __DIR__ . '/config.php';
if(session_status() === PHP_SESSION_NONE) session_start();
// Si ya está autenticado, redirigir al panel
if(!empty($_SESSION['user_id'])){
  if(($_SESSION['user_role'] ?? '') === 'admin'){
    header('Location: admin.php');
  } else {
    header('Location: dashboard.php');
  }
  exit;
}

$error = '';
$return = $_GET['return'] ?? $_POST['return'] ?? '';
if($_SERVER['REQUEST_METHOD'] === 'POST'){
    $correo = trim($_POST['correo'] ?? '');
    $password = $_POST['password'] ?? '';
    if($correo === '' || $password === ''){
        $error = 'Correo y contraseña son obligatorios.';
    } else {
        $stmt = $mysqli->prepare("SELECT id_usuario,correo,password_hash,rol FROM usuarios WHERE correo = ? LIMIT 1");
        $stmt->bind_param('s',$correo);
        $stmt->execute();
        $res = $stmt->get_result();
        $user = $res->fetch_assoc();
        if($user && password_verify($password, $user['password_hash'])){
            // Autenticación correcta
            $_SESSION['user_id'] = $user['id_usuario'];
            $_SESSION['user_name'] = $user['correo'];
            $_SESSION['user_role'] = $user['rol'];
            // Redirigir a destino
            if($return === ''){
              $return = ($user['rol'] === 'admin') ? 'admin.php' : 'dashboard.php';
            }
            header('Location: ' . $return);
            exit;
        } else {
            $error = 'Credenciales inválidas.';
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Iniciar sesion</title>
  <link rel="stylesheet" href="css/modern.css">
</head>
<body class="modern-shell">
  <main class="page-wrap auth-grid">
    <section class="hero-card">
      <div class="kicker">Acceso seguro</div>
      <h1 class="hero-title">Inicia sesion para entrar al menu principal</h1>
      <p class="hero-sub">Tu panel se adapta automaticamente segun tu rol: estudiante, encargado o administrador.</p>
      <div class="actions-row" style="margin-top:20px;">
        <a class="btn-modern btn-soft" href="index.php">Volver al inicio</a>
        <a class="btn-modern btn-secondary-modern" href="register.php">Crear cuenta</a>
      </div>
    </section>

    <section class="panel-card">
      <h2 class="form-title">Iniciar sesion</h2>
      <?php if($error): ?>
        <div class="alert-modern alert-error"><?php echo htmlspecialchars($error); ?></div>
      <?php endif; ?>

      <form method="post">
        <input type="hidden" name="return" value="<?php echo htmlspecialchars($return); ?>">
        <div class="modern-field">
          <label>Correo</label>
          <input type="email" name="correo" required value="<?php echo htmlspecialchars($_POST['correo'] ?? ''); ?>">
        </div>
        <div class="modern-field">
          <label>Contrasena</label>
          <input type="password" name="password" required>
        </div>
        <div class="actions-row">
          <button type="submit" class="btn-modern btn-primary-modern">Entrar</button>
          <a class="btn-modern btn-soft" href="register.php">No tengo cuenta</a>
        </div>
      </form>
    </section>
  </main>
</body>
</html>
