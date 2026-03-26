<?php
require_once __DIR__ . '/config.php';
if(session_status() === PHP_SESSION_NONE) session_start();

if(!empty($_SESSION['user_id'])){
  header('Location: dashboard.php');
    exit;
}

$error = '';
$success = '';

if($_SERVER['REQUEST_METHOD'] === 'POST'){
    $matricula = trim($_POST['matricula'] ?? '');
    $correo = trim($_POST['correo'] ?? '');
    $telefono = trim($_POST['telefono'] ?? '');
    $password = $_POST['password'] ?? '';
    $password2 = $_POST['password2'] ?? '';

    if($matricula === '' || $correo === '' || $telefono === '' || $password === '' || $password2 === ''){
        $error = 'Todos los campos son obligatorios.';
    } elseif(!filter_var($correo, FILTER_VALIDATE_EMAIL)){
        $error = 'El correo no es valido.';
    } elseif($password !== $password2){
        $error = 'Las contrasenas no coinciden.';
    } elseif(strlen($password) < 8){
        $error = 'La contrasena debe tener al menos 8 caracteres.';
    } else {
        $stmtStudent = $mysqli->prepare("SELECT id_estudiante, id_usuario FROM estudiantes WHERE matricula = ? LIMIT 1");
        $stmtStudent->bind_param('s', $matricula);
        $stmtStudent->execute();
        $student = $stmtStudent->get_result()->fetch_assoc();

        if(!$student){
            $error = 'Matricula no encontrada. Contacte al administrador para precargar su registro.';
        } elseif(!empty($student['id_usuario'])){
            $error = 'Esta matricula ya esta vinculada a una cuenta.';
        } else {
            $stmtCorreo = $mysqli->prepare("SELECT id_usuario FROM usuarios WHERE correo = ? LIMIT 1");
            $stmtCorreo->bind_param('s', $correo);
            $stmtCorreo->execute();
            $existsCorreo = $stmtCorreo->get_result()->fetch_assoc();
            if($existsCorreo){
                $error = 'Ya existe una cuenta con ese correo.';
            } else {
                $mysqli->begin_transaction();
                try {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $ins = $mysqli->prepare("INSERT INTO usuarios (correo, telefono, password_hash, id_departamento, rol) VALUES (?, ?, ?, NULL, 'estudiante')");
                    $ins->bind_param('sss', $correo, $telefono, $hash);
                    if(!$ins->execute()){
                        throw new Exception('No se pudo crear el usuario.');
                    }

                    $newUserId = $mysqli->insert_id;
                    $up = $mysqli->prepare("UPDATE estudiantes SET id_usuario = ? WHERE id_estudiante = ? AND id_usuario IS NULL");
                    $up->bind_param('ii', $newUserId, $student['id_estudiante']);
                    if(!$up->execute() || $up->affected_rows !== 1){
                        throw new Exception('No se pudo vincular la matricula.');
                    }

                    $mysqli->commit();
                    $success = 'Cuenta creada correctamente. Ya puedes iniciar sesion.';
                } catch (Throwable $e) {
                    $mysqli->rollback();
                    $error = 'Error al crear la cuenta: ' . $e->getMessage();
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
  <title>Registro de estudiante</title>
  <link rel="stylesheet" href="css/modern.css">
</head>
<body class="modern-shell">
  <main class="page-wrap auth-grid">
    <section class="hero-card">
      <div class="kicker">Registro</div>
      <h1 class="hero-title">Crea tu cuenta de estudiante</h1>
      <p class="hero-sub">Para registrarte, tu matricula debe estar precargada en el catalogo de estudiantes.</p>
      <div class="actions-row" style="margin-top:20px;">
        <a class="btn-modern btn-soft" href="index.php">Volver al inicio</a>
        <a class="btn-modern btn-secondary-modern" href="login.php">Ya tengo cuenta</a>
      </div>
    </section>

    <section class="panel-card">
      <h2 class="form-title">Completa tus datos</h2>

      <?php if($error): ?>
        <div class="alert-modern alert-error"><?php echo htmlspecialchars($error); ?></div>
      <?php endif; ?>
      <?php if($success): ?>
        <div class="alert-modern alert-ok"><?php echo htmlspecialchars($success); ?></div>
      <?php endif; ?>

      <form method="post" novalidate>
        <div class="modern-field">
          <label>Matricula</label>
          <input type="text" name="matricula" required maxlength="50" value="<?php echo htmlspecialchars($_POST['matricula'] ?? ''); ?>">
        </div>
        <div class="modern-field">
          <label>Correo</label>
          <input type="email" name="correo" required maxlength="100" value="<?php echo htmlspecialchars($_POST['correo'] ?? ''); ?>">
        </div>
        <div class="modern-field">
          <label>Telefono</label>
          <input type="text" name="telefono" required maxlength="50" value="<?php echo htmlspecialchars($_POST['telefono'] ?? ''); ?>">
        </div>
        <div class="modern-field">
          <label>Contrasena</label>
          <input type="password" name="password" required>
        </div>
        <div class="modern-field">
          <label>Confirmar contrasena</label>
          <input type="password" name="password2" required>
        </div>
        <div class="actions-row">
          <button type="submit" class="btn-modern btn-primary-modern">Crear cuenta</button>
          <a class="btn-modern btn-soft" href="login.php">Iniciar sesion</a>
        </div>
      </form>
    </section>
  </main>
</body>
</html>
