<?php
if(session_status() === PHP_SESSION_NONE) session_start();
if(!empty($_SESSION['user_id'])){
    header('Location: dashboard.php');
    exit;
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Portal de Citas</title>
  <link rel="stylesheet" href="css/modern.css">
</head>
<body class="modern-shell">
  <main class="page-wrap" style="display:flex;justify-content:center;align-items:center;min-height:86vh;">
    <section class="hero-card" style="max-width:760px;width:100%;">
      <div class="kicker">Portal Universitario</div>
      <h1 class="hero-title">Bienvenido al sistema de citas</h1>
      <p class="hero-sub">Para continuar, inicia sesion. Si eres estudiante y aun no tienes cuenta, registrate con tu matricula institucional.</p>
      <div class="actions-row" style="margin-top:22px;">
        <a class="btn-modern btn-primary-modern" href="login.php">Iniciar sesion</a>
        <a class="btn-modern btn-soft" href="register.php">Registrarme</a>
      </div>
    </section>
  </main>
</body>
</html>
