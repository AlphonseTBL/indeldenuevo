<?php
require_once __DIR__ . '/config.php';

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
      <span class="navbar-text">usuario</span>
    </div>
  </nav>

  <div class="container-fluid" style="padding-top:70px">
    <div class="row">
      <div class="col-md-2 d-none d-md-block">
        <div class="list-group">
          <a href="#" class="list-group-item list-group-item-action">Dashboard</a>
          <a href="#" class="list-group-item list-group-item-action active">Citas</a>
          <a href="#" class="list-group-item list-group-item-action">Usuarios</a>
          <a href="#" class="list-group-item list-group-item-action">Ajustes</a>
        </div>
      </div>
      <div class="col-12 col-md-10">
        <div class="card">
          <div class="card-body">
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
          </div>
        </div>
      </div>
    </div>
  </div>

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
