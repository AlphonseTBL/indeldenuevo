<?php
require_once __DIR__ . '/config.php';
if(session_status() === PHP_SESSION_NONE) session_start();
// Si ya está autenticado, redirigir al panel
if(!empty($_SESSION['user_id'])){
    header('Location: admin.php'); exit;
}

$error = '';
$return = $_GET['return'] ?? $_POST['return'] ?? 'admin.php';
if($_SERVER['REQUEST_METHOD'] === 'POST'){
    $correo = trim($_POST['correo'] ?? '');
    $password = $_POST['password'] ?? '';
    if($correo === '' || $password === ''){
        $error = 'Correo y contraseña son obligatorios.';
    } else {
        $stmt = $mysqli->prepare("SELECT id_usuario,nombre,password_hash,rol FROM usuarios WHERE correo = ? LIMIT 1");
        $stmt->bind_param('s',$correo);
        $stmt->execute();
        $res = $stmt->get_result();
        $user = $res->fetch_assoc();
        if($user && password_verify($password, $user['password_hash'])){
            // Autenticación correcta
            $_SESSION['user_id'] = $user['id_usuario'];
            $_SESSION['user_name'] = $user['nombre'];
            $_SESSION['user_role'] = $user['rol'];
            // Redirigir a destino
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
  <title>Login - Panel Admin</title>
  <link rel="stylesheet" href="css/bootstrap.min.css">
  <link rel="stylesheet" href="css/style.css">
</head>
<body>
  <div class="container" style="max-width:420px;padding-top:60px">
    <h3>Acceso al Panel</h3>
    <?php if($error): ?>
      <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>
    <form method="post">
      <input type="hidden" name="return" value="<?php echo htmlspecialchars($return); ?>">
      <div class="mb-3">
        <label>Correo</label>
        <input type="email" name="correo" class="form-control" required value="<?php echo htmlspecialchars($_POST['correo'] ?? ''); ?>">
      </div>
      <div class="mb-3">
        <label>Contraseña</label>
        <input type="password" name="password" class="form-control" required>
      </div>
      <div class="mb-3 text-right">
        <button type="submit" class="btn btn-primary">Entrar</button>
      </div>
    </form>
  </div>
</body>
</html>
