<?php
require_once __DIR__ . '/config.php';
if(session_status() === PHP_SESSION_NONE) session_start();

if(empty($_SESSION['user_id'])){
    header('Location: index.php');
    exit;
}

$role = $_SESSION['user_role'] ?? '';
$userLabel = $_SESSION['user_name'] ?? 'Usuario';

$studentData = null;
if($role === 'estudiante'){
    $stmt = $mysqli->prepare("SELECT nombre, apellidos, matricula, carrera FROM estudiantes WHERE id_usuario = ? LIMIT 1");
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $studentData = $stmt->get_result()->fetch_assoc();
    if($studentData){
        $fullName = trim(($studentData['nombre'] ?? '') . ' ' . ($studentData['apellidos'] ?? ''));
        if($fullName !== ''){
            $userLabel = $fullName;
        }
    }
}

function role_title($role){
    if($role === 'admin') return 'Administrador';
    if($role === 'encargado') return 'Encargado';
    if($role === 'estudiante') return 'Estudiante';
    return 'Usuario';
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Menu principal</title>
  <link rel="stylesheet" href="css/modern.css">
  <style>
    .appt-card { border-radius: 14px; padding: 12px; border: 1px solid #d6e9dc; background: #f4fbf6; }
    .appt-card.alert-yellow { border-color: #f0d9a2; background: #fff8e8; }
    .appt-list { margin: 8px 0 0 0; padding-left: 18px; max-height: 240px; overflow: auto; }
    .appt-list li { margin-bottom: 6px; }
  </style>
</head>
<body class="modern-shell">
  <main class="page-wrap">
    <header class="topbar">
      <div>
        <div class="kicker">Menu principal</div>
        <h1 class="hero-title" style="font-size:clamp(1.6rem,2.7vw,2.2rem);margin-bottom:6px;">Bienvenido, <?php echo htmlspecialchars($userLabel); ?></h1>
        <p class="hero-sub" style="margin:0;">Rol activo: <?php echo htmlspecialchars(role_title($role)); ?></p>
      </div>
      <div class="actions-row" style="margin-top:0;">
        <a class="btn-modern btn-soft" href="logout.php">Cerrar sesion</a>
      </div>
    </header>

    <?php if(isset($_GET['success']) && $_GET['success'] === 'cita_agendada'): ?>
      <div class="alert-modern alert-ok">Tu cita fue agendada correctamente.</div>
    <?php endif; ?>

    <section class="panel-card">
      <h2 class="form-title">Acciones disponibles</h2>
      <div class="role-grid">
        <?php if($role === 'estudiante'): ?>
          <article class="role-card" style="grid-column:1/-1;">
            <h4>Resumen de citas</h4>
            <div id="studentNextBox" class="appt-card">Cargando proxima cita...</div>
            <div id="studentHistoryBox" style="margin-top:10px;">Cargando historial...</div>
          </article>
          <article class="role-card">
            <h4>Agendar cita</h4>
            <p>Selecciona fecha, franja disponible y envia tu solicitud.</p>
            <a class="btn-modern btn-primary-modern" href="CitasPsi.php">Ir a citas</a>
          </article>
          <article class="role-card">
            <h4>Mi perfil academico</h4>
            <p>Matrícula: <?php echo htmlspecialchars($studentData['matricula'] ?? '-'); ?><br>Carrera: <?php echo htmlspecialchars($studentData['carrera'] ?? '-'); ?></p>
            <a class="btn-modern btn-soft" href="student_profile.php">Ver datos</a>
          </article>
        <?php elseif($role === 'encargado'): ?>
          <article class="role-card">
            <h4>Gestionar horarios</h4>
            <p>Configura y actualiza tus bloques de disponibilidad.</p>
            <a class="btn-modern btn-primary-modern" href="admin.php?page=horarios">Abrir horarios</a>
          </article>
          <article class="role-card">
            <h4>Consultar citas</h4>
            <p>Revisa citas activas y su informacion asociada.</p>
            <a class="btn-modern btn-soft" href="admin.php?page=citas">Ver citas</a>
          </article>
        <?php elseif($role === 'admin'): ?>
          <article class="role-card">
            <h4>Gestion de usuarios</h4>
            <p>Administra cuentas, roles y departamentos.</p>
            <a class="btn-modern btn-primary-modern" href="admin.php?page=users">Ir a usuarios</a>
          </article>
          <article class="role-card">
            <h4>Gestion de horarios</h4>
            <p>Supervisa disponibilidad de encargados.</p>
            <a class="btn-modern btn-soft" href="admin.php?page=horarios">Ir a horarios</a>
          </article>
          <article class="role-card">
            <h4>Panel de citas</h4>
            <p>Monitorea solicitudes, estatus y agenda global.</p>
            <a class="btn-modern btn-secondary-modern" href="admin.php?page=citas">Abrir panel</a>
          </article>
        <?php else: ?>
          <article class="role-card">
            <h4>Rol no reconocido</h4>
            <p>Tu usuario no tiene permisos definidos. Contacta al administrador.</p>
          </article>
        <?php endif; ?>
      </div>
    </section>
  </main>
  <?php if($role === 'estudiante'): ?>
  <script>
  (function(){
    var nextBox = document.getElementById('studentNextBox');
    var historyBox = document.getElementById('studentHistoryBox');
    if(!nextBox || !historyBox){ return; }

    function statusLabel(st){
      var n = parseInt(st, 10);
      if(n === 2) return 'Agendada';
      if(n === 3) return 'Finalizada';
      if(n === 4) return 'Cancelada';
      return 'Pendiente';
    }

    function maybeNotify48h(next){
      if(!next || !next.id || !next.fecha_cita){ return; }
      var citaTs = Date.parse(String(next.fecha_cita).replace(' ', 'T'));
      if(Number.isNaN(citaTs)){ return; }
      var remainingHours = (citaTs - Date.now()) / 3600000;
      if(remainingHours <= 48 && remainingHours > 0){
        var key = 'notif48h_' + String(next.id);
        if(localStorage.getItem(key) === '1'){ return; }
        if('Notification' in window && Notification.permission === 'default'){
          Notification.requestPermission();
        }
        if('Notification' in window && Notification.permission === 'granted'){
          new Notification('Recordatorio de cita', {
            body: 'Tu cita entra en margen de 48 horas. Fecha: ' + next.fecha_cita
          });
        } else {
          alert('Tu cita entra en margen de 48 horas. Fecha: ' + next.fecha_cita);
        }
        localStorage.setItem(key, '1');
      }
    }

    fetch('student_appointments.php')
      .then(function(r){ return r.json(); })
      .then(function(data){
        if(!data || data.error){
          nextBox.textContent = 'No se pudo cargar tu proxima cita.';
          historyBox.textContent = 'No se pudo cargar tu historial.';
          return;
        }
        if(data.next){
          var citaTs = Date.parse(String(data.next.fecha_cita || '').replace(' ', 'T'));
          var remainingHours = Number.isNaN(citaTs) ? null : ((citaTs - Date.now()) / 3600000);
          var yellow = (remainingHours !== null && remainingHours > 0 && remainingHours <= 48);
          nextBox.classList.toggle('alert-yellow', !!yellow);
          nextBox.innerHTML = '<strong>Proxima cita:</strong> ' + (data.next.fecha_cita || '-') +
            ' (' + statusLabel(data.next.estatus) + ')' +
            '<br><strong>Estado visual:</strong> ' + (yellow ? 'Amarillo (menos de 48h)' : 'Verde (agendada)');
          maybeNotify48h(data.next);
        } else {
          nextBox.classList.remove('alert-yellow');
          nextBox.textContent = 'No tienes una cita proxima agendada.';
        }

        if(data.history && data.history.length){
          var recent = data.history.map(function(x){
            return '<li>' + (x.fecha_cita || x.created_at || '-') + ' - ' + statusLabel(x.estatus) + '</li>';
          });
          historyBox.innerHTML = '<strong>Historial de citas:</strong><ul class="appt-list">' + recent.join('') + '</ul>';
        } else {
          historyBox.textContent = 'Sin historial de citas.';
        }
      })
      .catch(function(){
        nextBox.textContent = 'No se pudo cargar tu proxima cita.';
      });
  })();
  </script>
  <?php endif; ?>
</body>
</html>
