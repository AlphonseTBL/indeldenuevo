<?php
require_once __DIR__ . '/config.php';
if(session_status() === PHP_SESSION_NONE) session_start();

$isLocalRequest = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
if(!$isLocalRequest){
    http_response_code(403);
    echo 'Dev bypass solo permitido desde localhost.';
    exit;
}

$allowedRoles = ['admin', 'encargado', 'alumnos'];
$allowedTargets = ['dashboard.php', 'admin.php', 'CitasPsi.php', 'student_profile.php'];
$error = '';

if(isset($_GET['clear'])){
    $_SESSION = [];
    if(ini_get('session.use_cookies')){
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    header('Location: index.php');
    exit;
}

if(isset($_GET['as']) || isset($_GET['user_id'])){
    $role = trim((string)($_GET['as'] ?? 'admin'));
    $target = trim((string)($_GET['go'] ?? 'dashboard.php'));
    $userId = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;

    if(!in_array($target, $allowedTargets, true)){
        $target = 'dashboard.php';
    }

    $user = null;

    if($userId > 0){
        $stmt = $mysqli->prepare('SELECT id_usuario, nombre_completo, rol FROM usuarios WHERE id_usuario = ? LIMIT 1');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
    } else {
        if(!in_array($role, $allowedRoles, true)){
            $role = 'admin';
        }
        $stmt = $mysqli->prepare('SELECT id_usuario, nombre_completo, rol FROM usuarios WHERE rol = ? ORDER BY id_usuario ASC LIMIT 1');
        $stmt->bind_param('s', $role);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
    }

    if(!$user){
        $error = 'No se encontro un usuario para el bypass.';
    } else {
        session_regenerate_id(true);
        $_SESSION['user_id'] = intval($user['id_usuario']);
        $_SESSION['user_role'] = (string)$user['rol'];
        $_SESSION['user_name'] = trim((string)($user['nombre_completo'] ?? 'Usuario')) ?: 'Usuario';
        header('Location: ' . $target);
        exit;
    }
}

$users = [];
$res = $mysqli->query('SELECT id_usuario, nombre_completo, rol FROM usuarios ORDER BY id_usuario ASC LIMIT 15');
if($res){
    while($row = $res->fetch_assoc()){
        $users[] = $row;
    }
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Dev Bypass</title>
  <link rel="stylesheet" href="css/modern.css">
  <style>
    .dev-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 0.55rem;
      margin-bottom: 0.9rem;
    }

    .dev-actions .btn-modern {
      min-width: 182px;
    }

    .btn-staff {
      background: linear-gradient(135deg, #ce7f5a 0%, #db9a71 100%);
      color: #fff;
    }

    .btn-student {
      background: linear-gradient(135deg, #de8a48 0%, #e8b46f 100%);
      color: #fff;
    }

    .btn-clear {
      border-color: rgba(191, 89, 89, 0.5);
      color: #8d3131;
      background: #fff1f1;
    }

    .helper-note {
      margin-bottom: 0.9rem;
      color: #6d5f59;
    }

    .code-pill {
      display: inline-block;
      padding: 0.2rem 0.5rem;
      border-radius: 8px;
      background: rgba(255, 241, 227, 0.95);
      border: 1px solid rgba(176, 130, 103, 0.35);
      color: #704e40;
      font-size: 0.9rem;
      font-family: Consolas, 'Courier New', monospace;
    }

    .quick-link {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-width: 98px;
      padding: 0.36rem 0.72rem;
      border-radius: 10px;
      border: 1px solid rgba(159, 120, 98, 0.34);
      color: #694d43;
      font-weight: 700;
      text-decoration: none;
      background: rgba(255, 255, 255, 0.86);
    }

    .quick-link:hover {
      color: #fff;
      background: linear-gradient(135deg, #dc7a54 0%, #e8ad6c 100%);
      border-color: transparent;
    }
  </style>
</head>
<body class="modern-shell">
  <main class="page-wrap">
    <header class="topbar">
      <div>
        <div class="kicker">Herramienta de desarrollo</div>
        <h1 class="hero-title" style="font-size:clamp(1.5rem,2.6vw,2rem);margin-bottom:6px;">Bypass temporal de sesion</h1>
        <p class="hero-sub" style="margin:0;">Solo localhost. Elimina este archivo al terminar pruebas.</p>
      </div>
      <div class="actions-row" style="margin-top:0;">
        <a class="btn-modern btn-soft" href="index.php">Ir a login</a>
      </div>
    </header>

    <section class="panel-card">
      <?php if($error !== ''): ?>
        <div class="alert-modern alert-error"><?php echo htmlspecialchars($error); ?></div>
      <?php endif; ?>

      <div class="dev-actions">
        <a class="btn-modern btn-primary-modern" href="dev_bypass.php?as=admin&go=dashboard.php">Entrar como admin</a>
        <a class="btn-modern btn-staff" href="dev_bypass.php?as=encargado&go=admin.php">Entrar como encargado</a>
        <a class="btn-modern btn-student" href="dev_bypass.php?as=alumnos&go=CitasPsi.php">Entrar como alumno</a>
        <a class="btn-modern btn-clear" href="dev_bypass.php?clear=1">Cerrar sesion temporal</a>
      </div>

      <p class="helper-note">Tambien puedes entrar con un usuario especifico: <span class="code-pill">dev_bypass.php?user_id=2&go=dashboard.php</span></p>

      <div class="table-responsive">
        <table class="table table-striped">
          <thead>
            <tr>
              <th>ID</th>
              <th>Nombre</th>
              <th>Rol</th>
              <th>Accion</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach($users as $u): ?>
            <tr>
              <td><?php echo htmlspecialchars((string)$u['id_usuario']); ?></td>
              <td><?php echo htmlspecialchars((string)$u['nombre_completo']); ?></td>
              <td><?php echo htmlspecialchars((string)$u['rol']); ?></td>
              <td><a class="quick-link" href="dev_bypass.php?user_id=<?php echo urlencode((string)$u['id_usuario']); ?>&go=dashboard.php">Entrar</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  </main>
</body>
</html>
