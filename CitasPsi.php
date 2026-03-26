<?php
require_once __DIR__ . '/config.php';
if(session_status() === PHP_SESSION_NONE) session_start();

if(empty($_SESSION['user_id'])){
    header('Location: index.php');
    exit;
}

if(($_SESSION['user_role'] ?? '') !== 'estudiante'){
    header('Location: dashboard.php');
    exit;
}

$studentName = 'Estudiante';
$studentFullName = '';
$studentMatricula = '';
$studentCarrera = '';
$studentCorreo = '';
$studentTelefono = '';

$stmt = $mysqli->prepare("SELECT e.nombre, e.apellidos, e.matricula, e.carrera, u.correo, u.telefono FROM estudiantes e JOIN usuarios u ON u.id_usuario = e.id_usuario WHERE e.id_usuario = ? LIMIT 1");
$stmt->bind_param('i', $_SESSION['user_id']);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();

if(!$row){
    session_unset();
    session_destroy();
    header('Location: index.php');
    exit;
}

$studentFullName = trim(($row['nombre'] ?? '') . ' ' . ($row['apellidos'] ?? ''));
$studentName = $studentFullName !== '' ? $studentFullName : 'Estudiante';
$studentMatricula = $row['matricula'] ?? '';
$studentCarrera = $row['carrera'] ?? '';
$studentCorreo = $row['correo'] ?? '';
$studentTelefono = $row['telefono'] ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Psicologia citas</title>
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <style>
        body {
            background: linear-gradient(180deg, #F7F8FC 0%, #FFFFFF 100%);
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            padding-top: 2.5rem;
            padding-bottom: 2.5rem;
        }

        .form-card {
            background: #ffffff;
            padding: 1.75rem;
            border-radius: 14px;
            box-shadow: 0 10px 30px rgba(17,17,17,0.06);
            border: 1px solid rgba(0,0,0,0.03);
        }

        .form-control {
            border-radius: 10px;
            border: 1px solid #e6e6e6;
            padding: .65rem .75rem;
        }

        .form-label {
            font-weight: 600;
            color: #333333;
            margin-bottom: .35rem;
        }

        .actions { text-align: center; margin-top: 1.1rem; }
        .grid-info { display: grid; grid-template-columns: 1fr; gap: 12px; margin-bottom: 14px; }
        .mini-card { background: #fff; border: 1px solid #e5e9f2; border-radius: 12px; padding: 12px; }
        .mini-card h3 { font-size: 1rem; margin-bottom: 8px; }
        .mini-card ul { margin: 0; padding-left: 18px; }
        .muted { color: #6b7280; }
        .form-disabled { opacity: .6; pointer-events: none; }
        .alert-inline { border-radius: 10px; padding: 8px 10px; margin-bottom: 10px; font-size: .92rem; }
        .alert-success-soft { background: #e5f6ea; color: #1f6b3c; border: 1px solid #cdeed9; }
        .alert-warning-soft { background: #fff4db; color: #8b6112; border: 1px solid #f0d9a2; }
        .cancel-btn { margin-top: 8px; }

        .btn-primary {
            border-radius: 10px;
            padding: .6rem 1.25rem;
            box-shadow: 0 6px 18px rgba(60,184,21,0.08);
            transition: transform .12s ease, box-shadow .12s ease;
        }

        .btn-primary:active { transform: translateY(1px); }

        h1 { font-size: 1.5rem; margin-bottom: 1rem; }

        .session-line {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            font-size: .95rem;
        }

        .calendar-legend {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 10px;
            font-size: .9rem;
        }

        .timeline-box {
            border: 1px solid #e4e8f0;
            border-radius: 12px;
            background: #fbfcff;
            padding: 10px 12px;
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            overflow: visible;
            white-space: normal;
        }

        .timeline-slot {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 8px 10px;
            border-radius: 10px;
            margin-bottom: 0;
            border: 1px solid #e8ecf3;
            background: #fff;
            min-width: 180px;
            flex: 1 1 180px;
        }

        .timeline-slot:last-child { margin-bottom: 0; }

        .legend-item { display: inline-flex; align-items: center; gap: 6px; }
        .legend-dot { width: 12px; height: 12px; border-radius: 999px; display: inline-block; }
        .dot-green { background: #1f9f5f; }
        .dot-gray { background: #8d97a7; }
        .dot-red { background: #d14c4c; }
        .dot-yellow { background: #d8a227; }

        .flatpickr-day.status-green:not(.selected):not(.today) {
            background: #daf4e3;
            border-color: #bae6ca;
            color: #1c6d40;
        }

        .flatpickr-day.status-gray:not(.selected):not(.today) {
            background: #f1f2f4;
            border-color: #e2e5ea;
            color: #6b7280;
        }

        .flatpickr-day.status-red:not(.selected):not(.today) {
            background: #ffe1e1;
            border-color: #f4b2b2;
            color: #9f2323;
        }

        .flatpickr-day.status-yellow:not(.selected):not(.today) {
            background: #fff3d7;
            border-color: #efd494;
            color: #8a5a10;
        }

        @media (max-width: 575.98px) {
            .form-card { padding: 1rem; border-radius: 12px; }
            h1 { font-size: 1.25rem; }
            .session-line { display: block; }
            .session-line a { display: inline-block; margin-top: .5rem; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-8 col-lg-6">
                <div class="session-line">
                    <span>Sesion de <?php echo htmlspecialchars($studentName); ?></span>
                    <a href="dashboard.php">Menu principal</a>
                    <a href="logout.php">Cerrar sesion</a>
                </div>

                <?php if(isset($_GET['success']) && $_GET['success'] === 'cancelled'): ?>
                    <div class="alert-inline alert-success-soft">Tu cita fue cancelada correctamente.</div>
                <?php endif; ?>
                <?php if(isset($_GET['error']) && $_GET['error'] === 'late_cancel'): ?>
                    <div class="alert-inline alert-warning-soft">No puedes cancelar con menos de 24 horas de anticipacion.</div>
                <?php endif; ?>

                <div class="grid-info">
                    <section class="mini-card">
                        <h3>Proxima cita</h3>
                        <div id="nextAppointmentBox" class="muted">Cargando...</div>
                        <form id="cancelForm" action="cancel_appointment.php" method="post" class="d-none">
                            <input type="hidden" name="cita_id" id="cancelCitaId" value="">
                            <button type="submit" class="btn btn-sm btn-outline-danger cancel-btn">Cancelar cita</button>
                        </form>
                    </section>
                    <section class="mini-card">
                        <h3>Historial de citas</h3>
                        <div id="historyBox" class="muted">Cargando...</div>
                    </section>
                </div>

                <h1>Agendar cita</h1>
                <form action="submit.php" method="post" class="form-card" id="citaForm">
                    <input type="hidden" name="id_departamentos" value="2">
                    <div class="mb-3">
                        <label for="fecha">Fecha deseada</label>
                        <input type="text" id="fecha" name="fecha" class="form-control" placeholder="Selecciona una fecha" required>
                        <small id="fechaWarning" class="text-danger d-none">No hay horario asignado para ese dia.</small>
                        <div class="calendar-legend">
                            <span class="legend-item"><span class="legend-dot dot-green"></span>Disponible</span>
                            <span class="legend-item"><span class="legend-dot dot-yellow"></span>Menos de 3 lugares</span>
                            <span class="legend-item"><span class="legend-dot dot-red"></span>Lleno</span>
                            <span class="legend-item"><span class="legend-dot dot-gray"></span>Sin horario</span>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label>Horario disponible</label>
                        <div id="slotsList" class="timeline-box">Seleccione una fecha para ver horarios disponibles</div>
                    </div>
                    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
                    <script>
                        document.addEventListener('DOMContentLoaded', function(){
                            var fecha = document.getElementById('fecha');
                            var fechaWarning = document.getElementById('fechaWarning');
                            var slotsList = document.getElementById('slotsList');
                            var id_horario = document.getElementById('id_horario');
                            var id_usuario = document.getElementById('id_usuario');
                            var fecha_cita = document.getElementById('fecha_cita');
                            var form = document.getElementById('citaForm');
                            var nextAppointmentBox = document.getElementById('nextAppointmentBox');
                            var historyBox = document.getElementById('historyBox');
                            var cancelForm = document.getElementById('cancelForm');
                            var cancelCitaId = document.getElementById('cancelCitaId');
                            var calendarStatus = {};
                            var scheduleLocked = false;

                            function statusLabel(st){
                                var n = parseInt(st, 10);
                                if(n === 2) return 'Agendada';
                                if(n === 3) return 'Finalizada';
                                if(n === 4) return 'Cancelada';
                                if(n === 1) return 'Pendiente';
                                return '-';
                            }

                            function requestNotificationPermission(){
                                if(!('Notification' in window)) return;
                                if(Notification.permission === 'default'){
                                    Notification.requestPermission();
                                }
                            }

                            async function pullNotifications(){
                                try {
                                    var res = await fetch('student_notifications.php');
                                    var data = await res.json();
                                    var rows = (data && data.notifications) ? data.notifications : [];
                                    rows.forEach(function(n){
                                        if('Notification' in window && Notification.permission === 'granted'){
                                            new Notification('Actualizacion de cita', { body: n.notify_message || 'Tu cita fue actualizada.' });
                                        } else {
                                            alert(n.notify_message || 'Tu cita fue actualizada.');
                                        }
                                        fetch('student_notifications.php?ack_id=' + encodeURIComponent(n.id));
                                    });
                                } catch (e) {
                                }
                            }

                            function lockScheduleUI(locked){
                                scheduleLocked = locked;
                                if(locked){
                                    form.classList.add('form-disabled');
                                    var warning = document.createElement('div');
                                    warning.className = 'alert-inline alert-warning-soft';
                                    warning.id = 'lockBanner';
                                    warning.textContent = 'Ya tienes una cita proxima. No puedes agendar otra hasta que pase o la canceles con al menos 24 horas.';
                                    if(!document.getElementById('lockBanner')){
                                        form.parentNode.insertBefore(warning, form);
                                    }
                                } else {
                                    form.classList.remove('form-disabled');
                                    var current = document.getElementById('lockBanner');
                                    if(current){ current.remove(); }
                                }
                            }

                            async function loadStudentSummary(){
                                try {
                                    var res = await fetch('student_appointments.php');
                                    var data = await res.json();
                                    if(!data || data.error){
                                        nextAppointmentBox.textContent = 'No se pudo cargar tu informacion.';
                                        historyBox.textContent = 'No se pudo cargar el historial.';
                                        return;
                                    }

                                    if(data.next){
                                        nextAppointmentBox.innerHTML =
                                            '<strong>Fecha:</strong> ' + (data.next.fecha_cita || '-') + '<br>' +
                                            '<strong>Estatus:</strong> ' + statusLabel(data.next.estatus) + '<br>' +
                                            '<strong>Area:</strong> ' + (data.next.nombre_area || '-') + '<br>' +
                                            '<strong>Encargado:</strong> ' + (data.next.encargado || '-');
                                        cancelCitaId.value = data.next.id;
                                        if(data.canCancelUpcoming){
                                            cancelForm.classList.remove('d-none');
                                        } else {
                                            cancelForm.classList.add('d-none');
                                        }
                                    } else {
                                        nextAppointmentBox.textContent = 'No tienes citas proximas.';
                                        cancelForm.classList.add('d-none');
                                    }

                                    if(data.history && data.history.length){
                                        var html = '<ul>';
                                        data.history.forEach(function(row){
                                            html += '<li><strong>' + (row.fecha_cita || row.created_at || '-') + '</strong> - ' +
                                                    statusLabel(row.estatus) +
                                                    (row.razon_cancelacion ? ' | Motivo: ' + row.razon_cancelacion : '') +
                                                    '</li>';
                                        });
                                        html += '</ul>';
                                        historyBox.innerHTML = html;
                                    } else {
                                        historyBox.textContent = 'Sin registros en historial.';
                                    }

                                    lockScheduleUI(!!data.hasUpcoming);
                                } catch (e) {
                                    nextAppointmentBox.textContent = 'No se pudo cargar tu informacion.';
                                }
                            }

                            function formatDate(dateObj){
                                var y = dateObj.getFullYear();
                                var m = ('0' + (dateObj.getMonth() + 1)).slice(-2);
                                var d = ('0' + dateObj.getDate()).slice(-2);
                                return y + '-' + m + '-' + d;
                            }

                            function dayBlocked(dateObj){
                                var key = formatDate(dateObj);
                                var dayData = calendarStatus[key];
                                if(!dayData){
                                    return false;
                                }
                                return (dayData.status === 'gray') || (dayData.status === 'red') || ((dayData.total || 0) === 0) || ((dayData.free || 0) === 0);
                            }

                            function clearSlotSelection(){
                                id_horario.value = '';
                                id_usuario.value = '';
                                fecha_cita.value = '';
                            }

                            async function loadCalendarStatus(fp){
                                var monthStart = new Date(fp.currentYear, fp.currentMonth, 1);
                                var monthEnd = new Date(fp.currentYear, fp.currentMonth + 1, 0);
                                monthStart.setDate(monthStart.getDate() - 7);
                                monthEnd.setDate(monthEnd.getDate() + 7);
                                var start = formatDate(monthStart);
                                var end = formatDate(monthEnd);
                                try {
                                    var res = await fetch('calendar_availability.php?dept=2&start=' + encodeURIComponent(start) + '&end=' + encodeURIComponent(end));
                                    var json = await res.json();
                                    calendarStatus = (json && json.days) ? json.days : {};
                                    fp.redraw();
                                } catch (err) {
                                    calendarStatus = {};
                                }
                            }

                            var picker = flatpickr(fecha, {
                                dateFormat: 'Y-m-d',
                                minDate: 'today',
                                disable: [
                                    function(dateObj){
                                        return dayBlocked(dateObj);
                                    }
                                ],
                                locale: {
                                    firstDayOfWeek: 1
                                },
                                onReady: function(selectedDates, dateStr, fp){
                                    loadCalendarStatus(fp);
                                },
                                onMonthChange: function(selectedDates, dateStr, fp){
                                    loadCalendarStatus(fp);
                                },
                                onYearChange: function(selectedDates, dateStr, fp){
                                    loadCalendarStatus(fp);
                                },
                                onDayCreate: function(dObj, dStr, fp, dayElem){
                                    var dayKey = fp.formatDate(dayElem.dateObj, 'Y-m-d');
                                    var dayData = calendarStatus[dayKey];
                                    if(!dayData){
                                        return;
                                    }
                                    var statusClass = 'status-' + dayData.status;
                                    dayElem.classList.add(statusClass);
                                    var ocupados = Math.max(0, (dayData.total || 0) - (dayData.free || 0));
                                    dayElem.title = 'Disponibles: ' + (dayData.free || 0) + ' | Ocupados: ' + ocupados + ' | Asignados: ' + (dayData.total || 0);
                                },
                                onChange: function(selectedDates, dateStr){
                                    if(!selectedDates || selectedDates.length === 0){
                                        return;
                                    }
                                    if(dayBlocked(selectedDates[0])){
                                        this.clear();
                                        clearSlotSelection();
                                        slotsList.innerHTML = '<div class="text-muted">No hay horarios disponibles para esa fecha.</div>';
                                        fechaWarning.classList.remove('d-none');
                                        return;
                                    }
                                    fechaWarning.classList.add('d-none');
                                }
                            });

                            function renderSlots(data){
                                if(!data || !data.slots || data.slots.length===0){
                                    slotsList.innerHTML = '<div class="text-muted">No hay horarios disponibles para esa fecha.</div>';
                                    return;
                                }
                                var html = '';
                                data.slots.forEach(function(s,idx){
                                    var val = s.start + ' - ' + s.end + ' (' + s.encargado + ')';
                                    html += '<div class="timeline-slot"><label><input type="radio" name="slot" value="'+idx+'"> ' + val + '</label></div>';
                                });
                                slotsList.innerHTML = html;
                                slotsList.querySelectorAll('input[name="slot"]').forEach(function(r){
                                    r.addEventListener('change', function(){
                                        var s = data.slots[parseInt(this.value,10)];
                                        id_horario.value = s.id_horario;
                                        id_usuario.value = s.id_usuario;
                                        var dt = data.date + ' ' + s.start + ':00';
                                        fecha_cita.value = dt;
                                    });
                                });
                            }

                            fecha.addEventListener('change', function(){
                                if(scheduleLocked){
                                    this.value = '';
                                    return;
                                }
                                var d = this.value;
                                if(!d) return;

                                var selected = picker.selectedDates && picker.selectedDates.length ? picker.selectedDates[0] : null;
                                if(selected && dayBlocked(selected)){
                                    clearSlotSelection();
                                    slotsList.innerHTML = '<div class="text-muted">No hay horarios disponibles para esa fecha.</div>';
                                    fechaWarning.classList.remove('d-none');
                                    return;
                                }

                                fechaWarning.classList.add('d-none');
                                clearSlotSelection();
                                slotsList.innerHTML = 'Buscando horarios...';
                                fetch('slots.php?dept=2&date=' + encodeURIComponent(d))
                                    .then(function(r){ return r.json(); })
                                    .then(function(json){ renderSlots(json); })
                                    .catch(function(){ slotsList.innerHTML = '<div class="text-danger">Error al consultar horarios.</div>'; });
                            });

                            form.addEventListener('submit', function(e){
                                if(scheduleLocked){
                                    e.preventDefault();
                                    alert('Ya tienes una cita proxima agendada.');
                                    return false;
                                }
                                if(!fecha_cita.value){
                                    e.preventDefault();
                                    alert('Seleccione un horario disponible antes de enviar.');
                                    return false;
                                }
                            });

                            requestNotificationPermission();
                            loadStudentSummary();
                            pullNotifications();
                            setInterval(pullNotifications, 30000);
                        });
                    </script>
                    <input type="hidden" name="id_horario" id="id_horario" value="">
                    <input type="hidden" name="id_usuario" id="id_usuario" value="">
                    <input type="hidden" name="fecha_cita" id="fecha_cita" value="">
                    <div class="mb-3">
                        <label for="info" class="form-label">Informacion de la cita</label>
                        <textarea id="info" name="info" class="form-control" rows="5" maxlength="2000" placeholder="Breve descripcion de la razon de la consulta"></textarea>
                    </div>
                    <div class="actions">
                        <button type="submit" class="btn btn-primary">Enviar solicitud</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
