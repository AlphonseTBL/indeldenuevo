<?php
require_once __DIR__ . '/config.php';
if(session_status() === PHP_SESSION_NONE) session_start();

if(empty($_SESSION['user_id'])){
  redirect_to_external_login();
}

$role = $_SESSION['user_role'] ?? '';
$userLabel = $_SESSION['user_name'] ?? 'Usuario';

$studentData = null;
if($role === 'alumnos'){
  $stmt = $mysqli->prepare("SELECT nombre_completo, matricula FROM usuarios WHERE id_usuario = ? LIMIT 1");
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $studentData = $stmt->get_result()->fetch_assoc();
    if($studentData){
    $fullName = trim($studentData['nombre_completo'] ?? '');
        if($fullName !== ''){
            $userLabel = $fullName;
        }
    }
}

function role_title($role){
    if($role === 'admin') return 'Administrador';
    if($role === 'encargado') return 'Encargado';
    if($role === 'alumnos') return 'Alumno';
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
    .appt-card { border-radius: 14px; padding: 12px; border: 1px solid rgba(155, 112, 89, 0.28); background: rgba(255, 255, 255, 0.88); }
    .appt-card.alert-yellow { border-color: #e3b265; background: #fff1dc; }
    .appt-list { margin: 8px 0 0 0; padding-left: 18px; max-height: 240px; overflow: auto; }
    .appt-list li { margin-bottom: 6px; }
    .news-list { display: grid; gap: 10px; }
    .news-item { border: 1px solid rgba(155, 112, 89, 0.24); border-radius: 12px; background: rgba(255, 255, 255, 0.92); padding: 10px; cursor: pointer; transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease; }
    .news-item:hover { transform: translateY(-1px); border-color: rgba(220, 122, 84, 0.48); box-shadow: 0 8px 18px rgba(163, 87, 52, 0.1); }
    .news-item.new { border-color: rgba(220, 122, 84, 0.48); box-shadow: 0 8px 20px rgba(163, 87, 52, 0.12); }
    .news-head { display: flex; justify-content: space-between; gap: 10px; align-items: center; margin-bottom: 6px; }
    .news-title { font-weight: 700; color: #55382f; }
    .news-date { font-size: 12px; color: #7a6a61; white-space: nowrap; }
    .news-badge { display: inline-flex; align-items: center; justify-content: center; padding: 2px 8px; border-radius: 999px; background: #ffe2d2; color: #8a432b; font-size: 11px; font-weight: 700; margin-left: 8px; }
    .news-preview { color: #5f4b45; font-size: 14px; }
    .news-image { margin-top: 6px; width: 100%; max-height: 180px; object-fit: cover; border-radius: 10px; border: 1px solid rgba(160, 121, 97, 0.28); }
    .news-modal-backdrop { display: none; position: fixed; inset: 0; z-index: 9999; background: rgba(45, 28, 20, .48); align-items: center; justify-content: center; padding: 16px; }
    .news-modal-card { width: min(760px, 96vw); max-height: calc(100vh - 32px); overflow: auto; border-radius: 14px; border: 1px solid rgba(155, 112, 89, 0.28); background: rgba(255, 252, 249, 0.98); box-shadow: 0 16px 40px rgba(35, 22, 15, 0.22); padding: 14px; }
    .news-modal-meta { color: #7a6a61; font-size: 13px; margin-bottom: 8px; }
    .news-modal-title { margin: 0 0 4px 0; color: #55382f; font-weight: 700; font-size: 1.25rem; }
    .news-modal-content { color: #4f3f39; white-space: pre-wrap; }
    .news-modal-image { margin-top: 10px; width: 100%; max-height: 360px; object-fit: contain; border-radius: 10px; border: 1px solid rgba(160, 121, 97, 0.28); background: #fff; }
    .news-modal-actions { margin-top: 12px; display: flex; justify-content: flex-end; }
    .student-card-action .btn-modern {
      width: auto;
      min-width: 132px;
      padding: 8px 14px;
      font-size: 0.9rem;
      line-height: 1.2;
      align-self: flex-start;
    }
    .admin-card-action .btn-modern {
      width: auto;
      min-width: 132px;
      padding: 8px 14px;
      font-size: 0.9rem;
      line-height: 1.2;
      align-self: flex-start;
    }
    .staff-card-action .btn-modern {
      width: auto;
      min-width: 132px;
      padding: 8px 14px;
      font-size: 0.9rem;
      line-height: 1.2;
      align-self: flex-start;
    }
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
        <?php if($role === 'alumnos'): ?>
          <article class="role-card" style="grid-column:1/-1;">
            <h4>Resumen de citas</h4>
            <div id="studentNextBox" class="appt-card">Cargando proxima cita...</div>
            <div id="studentHistoryBox" style="margin-top:10px;">Cargando historial...</div>
          </article>
          <article class="role-card student-card-action">
            <h4>Agendar cita</h4>
            <p>Selecciona fecha, franja disponible y envia tu solicitud.</p>
            <a class="btn-modern btn-primary-modern" href="CitasPsi.php">Ir a citas</a>
          </article>
          <article class="role-card student-card-action">
            <h4>Mi perfil academico</h4>
            <p>Matrícula: <?php echo htmlspecialchars($studentData['matricula'] ?? '-'); ?></p>
            <a class="btn-modern btn-soft" href="student_profile.php">Ver datos</a>
          </article>
          <article class="role-card" style="grid-column:1/-1;">
            <h4>Noticias y avisos</h4>
            <p class="text-muted" style="margin-bottom:8px;">Publicaciones recientes del personal del servicio.</p>
            <div id="studentNewsBox" class="news-list">Cargando avisos...</div>
          </article>
        <?php elseif($role === 'encargado'): ?>
          <article class="role-card staff-card-action">
            <h4>Gestionar horarios</h4>
            <p>Configura y actualiza tus bloques de disponibilidad.</p>
            <a class="btn-modern btn-primary-modern" href="admin.php?page=horarios">Abrir horarios</a>
          </article>
          <article class="role-card staff-card-action">
            <h4>Consultar citas</h4>
            <p>Revisa citas activas y su informacion asociada.</p>
            <a class="btn-modern btn-soft" href="admin.php?page=citas">Ver citas</a>
          </article>
        <?php elseif($role === 'admin'): ?>
          <article class="role-card admin-card-action">
            <h4>Gestion de usuarios</h4>
            <p>Administra cuentas, roles y departamentos.</p>
            <a class="btn-modern btn-primary-modern" href="admin.php?page=users">Ir a usuarios</a>
          </article>
          <article class="role-card admin-card-action">
            <h4>Gestion de horarios</h4>
            <p>Supervisa disponibilidad de encargados.</p>
            <a class="btn-modern btn-soft" href="admin.php?page=horarios">Ir a horarios</a>
          </article>
          <article class="role-card admin-card-action">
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

    <?php if($role === 'alumnos'): ?>
    <div id="newsModal" class="news-modal-backdrop" aria-hidden="true">
      <div class="news-modal-card" role="dialog" aria-modal="true" aria-labelledby="newsModalTitle">
        <h3 id="newsModalTitle" class="news-modal-title">Aviso</h3>
        <div id="newsModalMeta" class="news-modal-meta"></div>
        <div id="newsModalContent" class="news-modal-content"></div>
        <img id="newsModalImage" class="news-modal-image" alt="Imagen del aviso" style="display:none;">
        <div class="news-modal-actions">
          <button id="newsModalClose" type="button" class="btn-modern btn-soft">Cerrar</button>
        </div>
      </div>
    </div>
    <?php endif; ?>
  </main>
  <?php if($role === 'alumnos'): ?>
  <script>
  (function(){
    var nextBox = document.getElementById('studentNextBox');
    var historyBox = document.getElementById('studentHistoryBox');
    var newsBox = document.getElementById('studentNewsBox');
    var newsModal = document.getElementById('newsModal');
    var newsModalTitle = document.getElementById('newsModalTitle');
    var newsModalMeta = document.getElementById('newsModalMeta');
    var newsModalContent = document.getElementById('newsModalContent');
    var newsModalImage = document.getElementById('newsModalImage');
    var newsModalClose = document.getElementById('newsModalClose');
    var currentNewsPosts = [];
    if(!nextBox || !historyBox){ return; }

    function esc(v){
      return String(v == null ? '' : v)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
    }

    function formatDateTime(value){
      if(!value){ return '-'; }
      var d = new Date(String(value).replace(' ', 'T'));
      if(Number.isNaN(d.getTime())){ return String(value); }
      var y = d.getFullYear();
      var m = String(d.getMonth() + 1).padStart(2, '0');
      var day = String(d.getDate()).padStart(2, '0');
      var hh = String(d.getHours()).padStart(2, '0');
      var mm = String(d.getMinutes()).padStart(2, '0');
      return y + '-' + m + '-' + day + ' ' + hh + ':' + mm;
    }

    function previewText(value, maxLen){
      var t = String(value || '').trim();
      if(t.length <= maxLen){
        return t;
      }
      return t.slice(0, maxLen - 1) + '...';
    }

    function openNewsModal(post){
      if(!post || !newsModal || !newsModalTitle || !newsModalMeta || !newsModalContent || !newsModalImage){
        return;
      }
      newsModalTitle.textContent = String(post.titulo || 'Aviso');
      newsModalMeta.textContent = 'Publicado: ' + formatDateTime(post.fecha_publicacion);
      newsModalContent.textContent = String(post.contenido || '');
      if(post.imagen_path){
        newsModalImage.src = String(post.imagen_path);
        newsModalImage.style.display = 'block';
      } else {
        newsModalImage.removeAttribute('src');
        newsModalImage.style.display = 'none';
      }
      newsModal.style.display = 'flex';
      newsModal.setAttribute('aria-hidden', 'false');
    }

    function closeNewsModal(){
      if(!newsModal){
        return;
      }
      newsModal.style.display = 'none';
      newsModal.setAttribute('aria-hidden', 'true');
    }

    function renderStudentNews(posts){
      if(!newsBox){ return; }
      currentNewsPosts = Array.isArray(posts) ? posts : [];
      if(!Array.isArray(posts) || posts.length === 0){
        newsBox.innerHTML = '<div class="text-muted">No hay avisos publicados por el momento.</div>';
        return;
      }

      newsBox.innerHTML = posts.map(function(p, index){
        var isSeen = parseInt(p.visto || 0, 10) === 1;
        var imageHtml = '';
        if(p.imagen_path){
          imageHtml = '<img class="news-image" src="' + esc(p.imagen_path) + '" alt="Imagen del aviso">';
        }
        return '<article class="news-item ' + (isSeen ? '' : 'new') + '" data-news-index="' + index + '" role="button" tabindex="0">' +
          '<div class="news-head">' +
            '<div class="news-title">' + esc(p.titulo || 'Aviso') + (isSeen ? '' : '<span class="news-badge">Nuevo</span>') + '</div>' +
            '<div class="news-date">' + esc(formatDateTime(p.fecha_publicacion)) + '</div>' +
          '</div>' +
          '<div class="news-preview">' + esc(previewText(p.contenido || '', 180)) + '</div>' +
          imageHtml +
        '</article>';
      }).join('');
    }

    function notifyNewPosts(posts){
      var unseen = (posts || []).filter(function(p){ return parseInt(p.visto || 0, 10) !== 1; });
      if(unseen.length === 0 || !('Notification' in window)){
        return;
      }
      if(Notification.permission === 'default'){
        Notification.requestPermission();
      }
      if(Notification.permission !== 'granted'){
        return;
      }
      unseen.slice(0, 3).forEach(function(p){
        var key = 'news_notified_' + String(p.id_aviso || '0');
        if(localStorage.getItem(key) === '1'){
          return;
        }
        new Notification('Nuevo aviso', {
          body: String(p.titulo || 'Hay una nueva publicacion para ti')
        });
        localStorage.setItem(key, '1');
      });
    }

    async function markNewsAsSeen(ids){
      if(!Array.isArray(ids) || ids.length === 0){
        return;
      }
      try {
        await fetch('student_news.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ seen_ids: ids })
        });
      } catch (e) {
        // Ignorar error para no bloquear el dashboard
      }
    }

    async function loadStudentNews(){
      if(!newsBox){ return; }
      try {
        var res = await fetch('student_news.php');
        var data = await res.json();
        if(data && data.migration_required){
          newsBox.innerHTML = '<div class="text-muted">El modulo de avisos estara disponible cuando se aplique la migracion de base de datos.</div>';
          return;
        }
        if(!data || data.error){
          newsBox.innerHTML = '<div class="text-muted">No se pudieron cargar los avisos.</div>';
          return;
        }
        var posts = Array.isArray(data.posts) ? data.posts : [];
        renderStudentNews(posts);
        notifyNewPosts(posts);

        var unseenIds = posts
          .filter(function(p){ return parseInt(p.visto || 0, 10) !== 1; })
          .map(function(p){ return parseInt(p.id_aviso || 0, 10); })
          .filter(function(n){ return n > 0; });
        if(unseenIds.length > 0){
          markNewsAsSeen(unseenIds);
        }
      } catch (e) {
        newsBox.innerHTML = '<div class="text-muted">No se pudieron cargar los avisos.</div>';
      }
    }

    if(newsBox){
      newsBox.addEventListener('click', function(ev){
        var card = ev.target.closest('.news-item[data-news-index]');
        if(!card){
          return;
        }
        var idx = parseInt(card.getAttribute('data-news-index') || '-1', 10);
        if(idx >= 0 && idx < currentNewsPosts.length){
          openNewsModal(currentNewsPosts[idx]);
        }
      });

      newsBox.addEventListener('keydown', function(ev){
        var card = ev.target.closest('.news-item[data-news-index]');
        if(!card){
          return;
        }
        if(ev.key === 'Enter' || ev.key === ' '){
          ev.preventDefault();
          var idx = parseInt(card.getAttribute('data-news-index') || '-1', 10);
          if(idx >= 0 && idx < currentNewsPosts.length){
            openNewsModal(currentNewsPosts[idx]);
          }
        }
      });
    }

    if(newsModalClose){
      newsModalClose.addEventListener('click', closeNewsModal);
    }
    if(newsModal){
      newsModal.addEventListener('click', function(ev){
        if(ev.target === newsModal){
          closeNewsModal();
        }
      });
    }
    window.addEventListener('keydown', function(ev){
      if(ev.key === 'Escape' && newsModal && newsModal.style.display === 'flex'){
        closeNewsModal();
      }
    });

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

    loadStudentNews();
    setInterval(loadStudentNews, 30000);
  })();
  </script>
  <?php endif; ?>
</body>
</html>
