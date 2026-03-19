<?php
require_once __DIR__ . '/config.php';

// Autenticación: iniciar sesión y proteger acceso al panel
if(session_status() === PHP_SESSION_NONE) session_start();
if(empty($_SESSION['user_id'])){
  header('Location: login.php?return=' . urlencode($_SERVER['REQUEST_URI']));
  exit;
}

$page = isset($_GET['page']) ? $_GET['page'] : 'citas';

// Procesos relacionados con usuarios (se ejecutan cuando estamos en la sección usuarios)
if($page === 'users'){
  // Eliminar via GET action=delete&id=
  if(isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])){
    $id = intval($_GET['id']);
    if($id > 0){
      $stmt = $mysqli->prepare("SELECT rol FROM usuarios WHERE id_usuario = ? LIMIT 1");
      $stmt->bind_param('i',$id);
      $stmt->execute();
      $r = $stmt->get_result()->fetch_assoc();
      if($r){
        if($r['rol'] === 'admin'){
          $chk = $mysqli->query("SELECT COUNT(*) AS cnt FROM usuarios WHERE rol = 'admin' AND id_usuario != " . intval($id));
          $c = $chk->fetch_assoc();
          if($c['cnt'] == 0){
            header('Location: admin.php?page=users'); exit;
          }
        }
        $del = $mysqli->prepare("DELETE FROM usuarios WHERE id_usuario = ?");
        $del->bind_param('i',$id);
        $del->execute();
      }
    }
    header('Location: admin.php?page=users'); exit;
  }

  // Crear / Editar via POST
  if($_SERVER['REQUEST_METHOD'] === 'POST'){
    $form_action = $_POST['form_action'] ?? '';
    if($form_action === 'create'){
      $nombre = trim($_POST['nombre'] ?? '');
      $correo = trim($_POST['correo'] ?? '');
      $password = $_POST['password'] ?? '';
      $id_departamento = $_POST['id_departamento'] ?: null;
      $rol = ($_POST['rol'] === 'admin') ? 'admin' : 'encargado';
      if($nombre === '' || $correo === '' || $password === ''){
        $user_error = 'Nombre, correo y contraseña son obligatorios.';
      } else {
        $stmt = $mysqli->prepare("SELECT id_usuario FROM usuarios WHERE correo = ? LIMIT 1");
        $stmt->bind_param('s',$correo);
        $stmt->execute();
        $stmt->store_result();
        if($stmt->num_rows > 0){
          $user_error = 'Ya existe un usuario con ese correo.';
        } else {
          $hash = password_hash($password, PASSWORD_DEFAULT);
          $ins = $mysqli->prepare("INSERT INTO usuarios (nombre, correo, password_hash, id_departamento, rol) VALUES (?,?,?,?,?)");
          $ins->bind_param('sssis',$nombre,$correo,$hash,$id_departamento,$rol);
          if(!$ins->execute()){
            $user_error = 'Error al crear usuario.';
          }
        }
      }
    } elseif($form_action === 'edit'){
      $id_usuario = intval($_POST['id_usuario'] ?? 0);
      $nombre = trim($_POST['nombre'] ?? '');
      $correo = trim($_POST['correo'] ?? '');
      $password = $_POST['password'] ?? '';
      $id_departamento = $_POST['id_departamento'] ?: null;
      $rol = ($_POST['rol'] === 'admin') ? 'admin' : 'encargado';
      if($id_usuario <= 0 || $nombre === '' || $correo === ''){
        $user_error = 'Nombre y correo son obligatorios.';
      } else {
        $chk = $mysqli->prepare("SELECT id_usuario FROM usuarios WHERE correo = ? AND id_usuario != ? LIMIT 1");
        $chk->bind_param('si',$correo,$id_usuario);
        $chk->execute();
        $chk->store_result();
        if($chk->num_rows > 0){
          $user_error = 'El correo ya está en uso por otro usuario.';
        } else {
          if($password !== ''){
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $up = $mysqli->prepare("UPDATE usuarios SET nombre=?, correo=?, password_hash=?, id_departamento=?, rol=? WHERE id_usuario=?");
            $up->bind_param('sssisi',$nombre,$correo,$hash,$id_departamento,$rol,$id_usuario);
          } else {
            $up = $mysqli->prepare("UPDATE usuarios SET nombre=?, correo=?, id_departamento=?, rol=? WHERE id_usuario=?");
            $up->bind_param('ssisi',$nombre,$correo,$id_departamento,$rol,$id_usuario);
          }
          if(!$up->execute()){
            $user_error = 'Error al actualizar usuario.';
          }
        }
      }
    }
    if(empty($user_error)){
      header('Location: admin.php?page=users'); exit;
    }
  }

  // Obtener lista y departamentos
  $usersRes = $mysqli->query("SELECT u.id_usuario,u.nombre,u.correo,u.id_departamento,u.rol,d.nombre_area FROM usuarios u LEFT JOIN departamentos d ON u.id_departamento = d.id_departamento ORDER BY u.id_usuario DESC");
  $depRes = $mysqli->query("SELECT id_departamento,nombre_area FROM departamentos ORDER BY nombre_area");

}

// Sección horarios: encargados gestionan sus disponibilidades
if($page === 'horarios'){
  $user_id = intval($_SESSION['user_id']);
  $user_role = $_SESSION['user_role'] ?? '';

  // Eliminar horario via GET
  if(isset($_GET['action']) && $_GET['action'] === 'delete_horario' && isset($_GET['id'])){
    $hid = intval($_GET['id']);
    if($hid > 0){
      // Verificar pertenencia si es encargado
      $stmt = $mysqli->prepare("SELECT id_usuario FROM horarios WHERE id_horario = ? LIMIT 1");
      $stmt->bind_param('i',$hid);
      $stmt->execute();
      $rr = $stmt->get_result()->fetch_assoc();
      if($rr){
        if($user_role === 'encargado' && intval($rr['id_usuario']) !== $user_id){
          header('Location: admin.php?page=horarios'); exit;
        }
        $del = $mysqli->prepare("DELETE FROM horarios WHERE id_horario = ?");
        $del->bind_param('i',$hid);
        $del->execute();
      }
    }
    header('Location: admin.php?page=horarios'); exit;
  }

  // Crear/editar via POST
  if($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['form_action']) ) ){
    $fa = $_POST['form_action'];
    $fecha = $_POST['fecha'] ?? '';
    $hora_inicio = $_POST['hora_inicio'] ?? '';
    $hora_fin = $_POST['hora_fin'] ?? '';
    $enc = ($_POST['id_usuario'] ?? null);
    if($user_role === 'encargado') $enc = $user_id; // force owner

    if($fa === 'create_horario'){
      if(!$fecha || !$hora_inicio || !$hora_fin){ $hor_error = 'Fecha, hora inicio y hora fin son obligatorios.'; }
      elseif(strtotime($hora_inicio) >= strtotime($hora_fin)){ $hor_error = 'La hora inicio debe ser anterior a la hora fin.'; }
      else {
        $ins = $mysqli->prepare("INSERT INTO horarios (id_usuario,fecha,hora_inicio,hora_fin,disponible) VALUES (?,?,?,?,1)");
        $ins->bind_param('isss',$enc,$fecha,$hora_inicio,$hora_fin);
        if(!$ins->execute()) $hor_error = 'Error al crear horario.';
      }
    } elseif($fa === 'edit_horario'){
      $hid = intval($_POST['id_horario'] ?? 0);
      if($hid <= 0 || !$fecha || !$hora_inicio || !$hora_fin){ $hor_error = 'Datos inválidos.'; }
      else {
        // verificar pertenencia
        $stmt = $mysqli->prepare("SELECT id_usuario FROM horarios WHERE id_horario = ? LIMIT 1");
        $stmt->bind_param('i',$hid);
        $stmt->execute();
        $orig = $stmt->get_result()->fetch_assoc();
        if(!$orig){ $hor_error = 'Horario no encontrado.'; }
        elseif($user_role === 'encargado' && intval($orig['id_usuario']) !== $user_id){ $hor_error = 'No autorizado.'; }
        else {
          $up = $mysqli->prepare("UPDATE horarios SET fecha=?, hora_inicio=?, hora_fin=? WHERE id_horario = ?");
          $up->bind_param('sssi',$fecha,$hora_inicio,$hora_fin,$hid);
          if(!$up->execute()) $hor_error = 'Error al actualizar horario.';
        }
      }
    }
    if(empty($hor_error)){
      header('Location: admin.php?page=horarios'); exit;
    }
  }

  // Obtener encargados (si admin) y horarios visibles
  if($_SESSION['user_role'] === 'admin'){
    $encRes = $mysqli->query("SELECT id_usuario,nombre FROM usuarios WHERE rol = 'encargado' ORDER BY nombre");
    $horRes = $mysqli->query("SELECT h.*, u.nombre AS encargado FROM horarios h LEFT JOIN usuarios u ON h.id_usuario = u.id_usuario ORDER BY fecha DESC, hora_inicio ASC");
  } else {
    $encRes = null;
    $horRes = $mysqli->prepare("SELECT h.*, u.nombre AS encargado FROM horarios h LEFT JOIN usuarios u ON h.id_usuario = u.id_usuario WHERE h.id_usuario = ? ORDER BY fecha DESC, hora_inicio ASC");
    $horRes->bind_param('i',$user_id);
    $horRes->execute();
    $horRes = $horRes->get_result();
  }


}

// Consulta de citas (se mantiene para la sección principal)
$res = $mysqli->query("SELECT id, nombre, apellidos, correo, telefono, matricula, info, fecha_cita, estatus, created_at FROM citas ORDER BY created_at DESC");
if(!$res){
  echo "Error al obtener citas: " . htmlspecialchars($mysqli->error);
  exit;
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Administrador de Citas</title>
  <link rel="stylesheet" href="css/bootstrap.min.css">
  <link rel="stylesheet" href="css/style.css">
  <style>.table{width:100%;border-collapse:collapse}.table th,.table td{padding:8px;border:1px solid #e6eef8;text-align:left;font-size:14px}.actions a{margin-right:8px}</style>
</head>
<body>
  <nav class="navbar navbar-dark bg-dark fixed-top">
    <div class="container-fluid">
      <a class="navbar-brand" href="#">Panel Admin</a>
      <span class="navbar-text"><?php echo htmlspecialchars($_SESSION['user_name'] ?? 'usuario'); ?> &nbsp; <a href="logout.php" class="text-light">(Cerrar sesión)</a></span>
    </div>
  </nav>

  <div class="container-fluid" style="padding-top:70px">
    <div class="row">
      <div class="col-md-2 d-none d-md-block">
          <div class="list-group">
          <a href="#" class="list-group-item list-group-item-action">Dashboard</a>
          <a href="admin.php?page=citas" class="list-group-item list-group-item-action <?php echo ($page==='citas') ? 'active' : ''; ?>">Citas</a>
          <a href="admin.php?page=users" class="list-group-item list-group-item-action <?php echo ($page==='users') ? 'active' : ''; ?>">Usuarios</a>
          <a href="admin.php?page=horarios" class="list-group-item list-group-item-action <?php echo ($page==='horarios') ? 'active' : ''; ?>">Horarios</a>
          <a href="#" class="list-group-item list-group-item-action">Ajustes</a>
        </div>
      </div>
      <div class="col-12 col-md-10">
        <div class="card">
          <div class="card-body">
<?php if($page === 'users'): ?>
            <h4 class="card-title">Panel administrador - Usuarios</h4>
            <p class="card-text text-muted">Desde aquí puedes crear, editar o eliminar usuarios.</p>
            <p>
              <a href="admin.php?page=citas">Volver a Citas</a>
              <button id="openCreateUser" class="btn btn-sm btn-primary" style="margin-left:12px;">Crear usuario</button>
            </p>
            <?php if(!empty($user_error)): ?><div class="alert alert-danger"><?php echo htmlspecialchars($user_error); ?></div><?php endif; ?>
            <div class="table-responsive">
              <table class="table table-striped">
                <thead>
                  <tr>
                    <th>ID</th>
                    <th>Nombre</th>
                    <th>Correo</th>
                    <th>Departamento</th>
                    <th>Rol</th>
                    <th>Acciones</th>
                  </tr>
                </thead>
                <tbody>
<?php while($u = $usersRes->fetch_assoc()): ?>
                  <tr>
                    <td><?php echo htmlspecialchars($u['id_usuario']); ?></td>
                    <td><?php echo htmlspecialchars($u['nombre']); ?></td>
                    <td><?php echo htmlspecialchars($u['correo']); ?></td>
                    <td><?php echo htmlspecialchars($u['nombre_area'] ?: '-'); ?></td>
                    <td><?php echo htmlspecialchars($u['rol']); ?></td>
                    <td>
                      <button class="btn btn-link btn-sm editUser" data-id="<?php echo $u['id_usuario']; ?>" data-nombre="<?php echo htmlspecialchars($u['nombre'], ENT_QUOTES); ?>" data-correo="<?php echo htmlspecialchars($u['correo'], ENT_QUOTES); ?>" data-dep="<?php echo htmlspecialchars($u['id_departamento']); ?>" data-rol="<?php echo htmlspecialchars($u['rol']); ?>">Editar</button>
                      |
                      <a href="admin.php?page=users&action=delete&id=<?php echo urlencode($u['id_usuario']); ?>" onclick="return confirm('Eliminar este usuario?');">Eliminar</a>
                    </td>
                  </tr>
<?php endwhile; ?>
                </tbody>
              </table>
            </div>

            <!-- Modal usuario (crear/editar) -->
            <div id="userModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);align-items:center;justify-content:center;z-index:9999;">
              <div style="background:#fff;padding:20px;border-radius:10px;max-width:600px;width:100%;box-shadow:0 12px 40px rgba(0,0,0,0.2);">
                <h5 id="userModalTitle">Crear usuario</h5>
                <form id="userForm" method="post" action="admin.php?page=users">
                  <input type="hidden" name="form_action" id="form_action" value="create">
                  <input type="hidden" name="id_usuario" id="id_usuario" value="">
                  <div class="mb-3">
                    <label>Nombre</label>
                    <input type="text" name="nombre" id="u_nombre" class="form-control" required>
                  </div>
                  <div class="mb-3">
                    <label>Correo</label>
                    <input type="email" name="correo" id="u_correo" class="form-control" required>
                  </div>
                  <div class="mb-3">
                    <label>Contraseña <small id="pwHelp">(obligatoria al crear)</small></label>
                    <input type="password" name="password" id="u_password" class="form-control">
                  </div>
                  <div class="mb-3">
                    <label>Departamento</label>
                    <select name="id_departamento" id="u_dep" class="form-control">
                      <option value="">-- Sin asignar --</option>
<?php if($depRes): while($d = $depRes->fetch_assoc()): ?>
                      <option value="<?php echo htmlspecialchars($d['id_departamento']); ?>"><?php echo htmlspecialchars($d['nombre_area']); ?></option>
<?php endwhile; endif; ?>
                    </select>
                  </div>
                  <div class="mb-3">
                    <label>Rol</label>
                    <select name="rol" id="u_rol" class="form-control">
                      <option value="encargado">Encargado</option>
                      <option value="admin">Admin</option>
                    </select>
                  </div>
                  <div class="text-right">
                    <button type="button" id="cancelUserModal" class="btn btn-secondary">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar</button>
                  </div>
                </form>
              </div>
            </div>

            <script>
            (function(){
              var modal = document.getElementById('userModal');
              var openBtn = document.getElementById('openCreateUser');
              var cancelBtn = document.getElementById('cancelUserModal');
              var formAction = document.getElementById('form_action');
              var idField = document.getElementById('id_usuario');
              var nombre = document.getElementById('u_nombre');
              var correo = document.getElementById('u_correo');
              var password = document.getElementById('u_password');
              var dep = document.getElementById('u_dep');
              var rol = document.getElementById('u_rol');
              var title = document.getElementById('userModalTitle');

              function openCreate(){
                title.textContent = 'Crear usuario';
                formAction.value = 'create';
                idField.value = '';
                nombre.value = '';
                correo.value = '';
                password.value = '';
                dep.value = '';
                rol.value = 'encargado';
                document.getElementById('pwHelp').style.display = 'inline';
                modal.style.display = 'flex';
              }

              function openEdit(data){
                title.textContent = 'Editar usuario';
                formAction.value = 'edit';
                idField.value = data.id;
                nombre.value = data.nombre || '';
                correo.value = data.correo || '';
                password.value = '';
                dep.value = data.dep || '';
                rol.value = data.rol || 'encargado';
                document.getElementById('pwHelp').style.display = 'none';
                modal.style.display = 'flex';
              }

              openBtn.addEventListener('click', function(){ openCreate(); });
              cancelBtn.addEventListener('click', function(){ modal.style.display = 'none'; });
              document.querySelectorAll('.editUser').forEach(function(el){
                el.addEventListener('click', function(){
                  var data = {
                    id: el.getAttribute('data-id'),
                    nombre: el.getAttribute('data-nombre'),
                    correo: el.getAttribute('data-correo'),
                    dep: el.getAttribute('data-dep'),
                    rol: el.getAttribute('data-rol')
                  };
                  openEdit(data);
                });
              });
              modal.addEventListener('click', function(e){ if(e.target === modal) modal.style.display='none'; });
            })();
            </script>

<?php else: ?>
            <h4 class="card-title">Panel administrador - Citas</h4>
            <p class="card-text text-muted">Desde aquí puedes asignar fecha y hora a una cita o eliminarla.</p>
            <div class="table-responsive">
              <table class="table table-striped">
                <thead>
                  <tr>
                    <th>ID</th>
                    <th>Nombre</th>
                    <th>Correo</th>
                    <th>Teléfono</th>
                    <th>Matrícula</th>
                    <th>Información</th>
                    <th>Estatus</th>
                    <th>Fecha cita</th>
                    <th>Creada</th>
                    <th>Acciones</th>
                  </tr>
                </thead>
                <tbody>
<?php while($row = $res->fetch_assoc()): ?>
                  <tr>
                    <td><?php echo htmlspecialchars($row['id']); ?></td>
                    <td><?php echo htmlspecialchars($row['nombre'] . ' ' . $row['apellidos']); ?></td>
                    <td><?php echo htmlspecialchars($row['correo']); ?></td>
                    <td><?php echo htmlspecialchars($row['telefono']); ?></td>
                    <td><?php echo htmlspecialchars($row['matricula']); ?></td>
                    <td><?php echo nl2br(htmlspecialchars($row['info'])); ?></td>
                    <?php
                      $st = isset($row['estatus']) ? intval($row['estatus']) : 0;
                      if($st === 1){ $label = 'Pendiente'; $badge = 'badge bg-warning text-dark'; }
                      elseif($st === 2){ $label = 'Agendada'; $badge = 'badge bg-success'; }
                      elseif($st === 3){ $label = 'Finalizada'; $badge = 'badge bg-primary'; }
                      else { $label = '-'; $badge = 'badge bg-secondary'; }
                    ?>
                    <td><span class="<?php echo $badge; ?>"><?php echo htmlspecialchars($label); ?></span></td>
                    <td><?php echo $row['fecha_cita'] ? htmlspecialchars($row['fecha_cita']) : '-'; ?></td>
                    <td><?php echo htmlspecialchars($row['created_at']); ?></td>
                    <td class="actions">
                      <a href="#" class="open-modal" data-id="<?php echo htmlspecialchars($row['id']); ?>" data-fecha="<?php echo htmlspecialchars($row['fecha_cita']); ?>">Asignar fecha</a>
                      <a href="delete.php?id=<?php echo urlencode($row['id']); ?>" onclick="return confirm('Eliminar esta cita?');">Eliminar</a>
                    </td>
                  </tr>
<?php endwhile; ?>
                </tbody>
              </table>
            </div>
            <p class="mt-3"><a href="CitasPsi.html">Volver al formulario público</a></p>
<?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>

  <?php if($page === 'horarios'): ?>
  <div class="container-fluid" style="padding-top:14px">
    <div class="row">
      <div class="col-12">
        <div class="card">
          <div class="card-body">
            <h4 class="card-title">Horarios</h4>
            <p class="card-text text-muted">Administre sus franjas horarias disponibles.</p>
            <?php if(!empty($hor_error)): ?><div class="alert alert-danger"><?php echo htmlspecialchars($hor_error); ?></div><?php endif; ?>
            <p>
              <button id="openCreateSlot" class="btn btn-sm btn-primary">Crear horario</button>
            </p>
            <div class="table-responsive">
              <table class="table table-striped">
                <thead>
                  <tr><th>ID</th><th>Encargado</th><th>Fecha</th><th>Inicio</th><th>Fin</th><th>Acciones</th></tr>
                </thead>
                <tbody>
<?php if($horRes): while($h = $horRes->fetch_assoc()): ?>
                  <tr>
                    <td><?php echo htmlspecialchars($h['id_horario']); ?></td>
                    <td><?php echo htmlspecialchars($h['encargado'] ?? ($_SESSION['user_name'])); ?></td>
                    <td><?php echo htmlspecialchars($h['fecha']); ?></td>
                    <td><?php echo htmlspecialchars($h['hora_inicio']); ?></td>
                    <td><?php echo htmlspecialchars($h['hora_fin']); ?></td>
                    <td>
                      <button class="btn btn-link btn-sm editSlot" data-id="<?php echo $h['id_horario']; ?>" data-fecha="<?php echo $h['fecha']; ?>" data-inicio="<?php echo $h['hora_inicio']; ?>" data-fin="<?php echo $h['hora_fin']; ?>">Editar</button>
                      |
                      <a href="admin.php?page=horarios&action=delete_horario&id=<?php echo $h['id_horario']; ?>" onclick="return confirm('Eliminar este horario?');">Eliminar</a>
                    </td>
                  </tr>
<?php endwhile; endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Modal crear/editar horario -->
  <div id="slotModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);align-items:center;justify-content:center;z-index:9999;">
    <div style="background:#fff;padding:20px;border-radius:10px;max-width:480px;width:100%;box-shadow:0 12px 40px rgba(0,0,0,0.2);">
      <h5 id="slotTitle">Crear horario</h5>
      <form id="slotForm" method="post" action="admin.php?page=horarios">
        <input type="hidden" name="form_action" id="slot_action" value="create_horario">
        <input type="hidden" name="id_horario" id="slot_id" value="">
        <?php if(isset($encRes) && $encRes): ?>
        <div class="mb-3">
          <label>Encargado</label>
          <select name="id_usuario" class="form-control">
            <?php while($e = $encRes->fetch_assoc()): ?>
            <option value="<?php echo $e['id_usuario']; ?>"><?php echo htmlspecialchars($e['nombre']); ?></option>
            <?php endwhile; ?>
          </select>
        </div>
        <?php endif; ?>
        <div class="mb-3"><label>Fecha</label><input type="date" name="fecha" id="slot_fecha" class="form-control" required></div>
        <div class="mb-3"><label>Hora inicio</label><input type="time" name="hora_inicio" id="slot_inicio" class="form-control" required></div>
        <div class="mb-3"><label>Hora fin</label><input type="time" name="hora_fin" id="slot_fin" class="form-control" required></div>
        <div class="text-right"><button type="button" id="cancelSlot" class="btn btn-secondary">Cancelar</button> <button type="submit" class="btn btn-primary">Guardar</button></div>
      </form>
    </div>
  </div>

  <script>
  (function(){
    var modal = document.getElementById('slotModal');
    var openBtn = document.getElementById('openCreateSlot');
    var cancelBtn = document.getElementById('cancelSlot');
    var action = document.getElementById('slot_action');
    var sid = document.getElementById('slot_id');
    var fecha = document.getElementById('slot_fecha');
    var inicio = document.getElementById('slot_inicio');
    var fin = document.getElementById('slot_fin');
    var title = document.getElementById('slotTitle');
    openBtn.addEventListener('click', function(){ title.textContent = 'Crear horario'; action.value='create_horario'; sid.value=''; fecha.value=''; inicio.value='09:00'; fin.value='10:00'; modal.style.display='flex'; });
    cancelBtn.addEventListener('click', function(){ modal.style.display='none'; });
    document.querySelectorAll('.editSlot').forEach(function(el){ el.addEventListener('click', function(){ title.textContent='Editar horario'; action.value='edit_horario'; sid.value=el.getAttribute('data-id'); fecha.value=el.getAttribute('data-fecha'); inicio.value=el.getAttribute('data-inicio'); fin.value=el.getAttribute('data-fin'); modal.style.display='flex'; }); });
    modal.addEventListener('click', function(e){ if(e.target === modal) modal.style.display='none'; });
  })();
  </script>
  <?php endif; ?>

  <!-- Modal overlay para asignar fecha (estilos inline, reutiliza bootstrap botones) -->
  <div id="dateModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);align-items:center;justify-content:center;z-index:9999;">
    <div style="background:#fff;padding:20px;border-radius:10px;max-width:480px;width:100%;box-shadow:0 12px 40px rgba(0,0,0,0.2);">
      <h5 class="mb-3">Asignar fecha/hora</h5>
      <form id="modalForm" method="post" action="update.php">
        <input type="hidden" name="id" id="modal_id" value="">
        <input type="hidden" name="fecha_cita" id="modal_fecha_cita" value="">
        <div class="form-row d-flex" style="gap:8px;flex-wrap:wrap;margin-bottom:10px;">
          <div style="flex:1 1 40%;min-width:120px;">
            <label>Fecha</label>
            <input type="date" id="modal_date" class="form-control">
          </div>
          <div style="flex:1 1 30%;min-width:110px;">
            <label>Hora</label>
            <select id="modal_hour" class="form-control">
              <?php for($h=0;$h<24;$h++): $hh = str_pad($h,2,'0',STR_PAD_LEFT); ?>
              <option value="<?php echo $hh; ?>"><?php echo $hh; ?></option>
              <?php endfor; ?>
            </select>
          </div>
          <div style="flex:1 1 20%;min-width:90px;">
            <label>Minutos</label>
            <select id="modal_minute" class="form-control">
              <option value="00">00</option>
              <option value="15">15</option>
              <option value="30">30</option>
              <option value="45">45</option>
            </select>
          </div>
        </div>
        <div class="text-right">
          <button type="button" id="removeDate" class="btn btn-light">Quitar fecha</button>
          <button type="button" id="cancelModal" class="btn btn-secondary">Cancelar</button>
          <button type="submit" class="btn btn-primary">Guardar</button>
        </div>
      </form>
    </div>
  </div>

  <script>
  (function(){
    var modal = document.getElementById('dateModal');
    var modalId = document.getElementById('modal_id');
    var modalDate = document.getElementById('modal_date');
    var modalHour = document.getElementById('modal_hour');
    var modalMinute = document.getElementById('modal_minute');
    var modalHidden = document.getElementById('modal_fecha_cita');

    function openModal(id, fecha){
      modal.style.display = 'flex';
      modalId.value = id;
      if(fecha){
        var d = new Date(fecha);
        if(!isNaN(d.getTime())){
          var yyyy = d.getFullYear();
          var mm = ('0'+(d.getMonth()+1)).slice(-2);
          var dd = ('0'+d.getDate()).slice(-2);
          var hh = ('0'+d.getHours()).slice(-2);
          var mi = ('0'+d.getMinutes()).slice(-2);
          modalDate.value = yyyy + '-' + mm + '-' + dd;
          modalHour.value = hh;
          var allowed = ['00','15','30','45'];
          if(allowed.indexOf(mi) === -1){
            var m = Math.floor(parseInt(mi,10)/15)*15;
            mi = ('0'+m).slice(-2);
          }
          modalMinute.value = mi;
        } else {
          modalDate.value = '';
          modalHour.value = '09';
          modalMinute.value = '00';
        }
      } else {
        modalDate.value = '';
        modalHour.value = '09';
        modalMinute.value = '00';
      }
    }

    function closeModal(){ modal.style.display = 'none'; }

    document.querySelectorAll('.open-modal').forEach(function(el){
      el.addEventListener('click', function(e){
        e.preventDefault();
        var id = el.getAttribute('data-id');
        var fecha = el.getAttribute('data-fecha');
        openModal(id, fecha);
      });
    });

    document.getElementById('cancelModal').addEventListener('click', function(){ closeModal(); });

    document.getElementById('removeDate').addEventListener('click', function(){
      modalHidden.value = '';
      document.getElementById('modalForm').submit();
    });

    document.getElementById('modalForm').addEventListener('submit', function(e){
      var d = modalDate.value;
      if(!d){ modalHidden.value = ''; return; }
      var hh = modalHour.value || '09';
      var mi = modalMinute.value || '00';
      modalHidden.value = d + 'T' + hh + ':' + mi;
    });

    modal.addEventListener('click', function(e){ if(e.target === modal) closeModal(); });
  })();
  </script>
</body>
</html>
