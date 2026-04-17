<?php
require_once __DIR__ . '/config.php';
if(session_status() === PHP_SESSION_NONE) session_start();

if(empty($_SESSION['user_id'])){
    redirect_to_external_login();
}

if(($_SESSION['user_role'] ?? '') !== 'alumnos'){
    header('Location: dashboard.php');
    exit;
}

$studentName = 'Estudiante';
$studentFullName = '';
$studentMatricula = '';
$studentCorreo = '';
$studentTelefono = '';

$stmt = $mysqli->prepare("SELECT nombre_completo, matricula, correo, telefono FROM usuarios WHERE id_usuario = ? AND rol = 'alumnos' LIMIT 1");
$stmt->bind_param('i', $_SESSION['user_id']);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();

if(!$row){
    session_unset();
    session_destroy();
    redirect_to_external_login();
}

$studentFullName = trim($row['nombre_completo'] ?? '');
$studentName = $studentFullName !== '' ? $studentFullName : 'Estudiante';
$studentMatricula = $row['matricula'] ?? '';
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
    <link rel="stylesheet" href="css/modern.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <style>
        body {
            padding: 1.4rem 0 2.8rem;
            background:
                radial-gradient(1000px 540px at -10% -15%, rgba(235, 151, 101, 0.42) 0%, rgba(235, 151, 101, 0) 66%),
                radial-gradient(900px 520px at 110% -5%, rgba(243, 205, 127, 0.35) 0%, rgba(243, 205, 127, 0) 68%),
                linear-gradient(165deg, #fff4e8 0%, #ffe9d4 52%, #fff7ef 100%);
        }

        .page-shell {
            width: min(1220px, 94vw);
            margin: 0 auto;
        }

        .portal-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            flex-wrap: wrap;
            margin-bottom: 1rem;
            padding: 0.95rem 1rem;
            border: 1px solid rgba(173, 109, 75, 0.28);
            border-radius: 18px;
            background: rgba(255, 255, 255, 0.78);
            box-shadow: 0 18px 36px rgba(88, 48, 31, 0.1);
            backdrop-filter: blur(9px);
        }

        .portal-chip {
            display: inline-block;
            padding: 0.3rem 0.75rem;
            border-radius: 999px;
            background: linear-gradient(135deg, #d9724b 0%, #e8aa65 100%);
            color: #fff;
            font-size: 0.74rem;
            letter-spacing: 0.09em;
            text-transform: uppercase;
            font-weight: 800;
            margin-bottom: 0.42rem;
        }

        .portal-title {
            margin: 0;
            font-size: clamp(1.45rem, 2.7vw, 2.1rem);
            line-height: 1.15;
            color: #382625;
        }

        .portal-sub {
            margin: 0.3rem 0 0;
            color: #694f46;
            font-size: 0.96rem;
        }

        .portal-links {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            flex-wrap: wrap;
        }

        .portal-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            color: #8d4f37;
            border: 1px solid rgba(154, 102, 76, 0.3);
            border-radius: 999px;
            padding: 0.44rem 0.92rem;
            background: rgba(255, 255, 255, 0.75);
            text-decoration: none;
            transition: transform 0.18s ease, box-shadow 0.18s ease, background-color 0.18s ease;
        }

        .portal-link:hover {
            color: #fff;
            background: linear-gradient(135deg, #dc7a54 0%, #e8ad6c 100%);
            box-shadow: 0 10px 20px rgba(162, 84, 46, 0.24);
            transform: translateY(-1px);
        }

        .hero-strip {
            display: grid;
            grid-template-columns: 1.25fr 0.75fr;
            gap: 0.9rem;
            margin-bottom: 0.9rem;
        }

        .hero-main,
        .hero-side {
            border: 1px solid rgba(164, 109, 80, 0.24);
            border-radius: 20px;
            background: rgba(255, 255, 255, 0.78);
            backdrop-filter: blur(8px);
            box-shadow: 0 16px 30px rgba(84, 49, 35, 0.12);
            padding: 1rem 1.1rem;
        }

        .hero-main h1 {
            margin: 0;
            font-size: clamp(1.4rem, 2.4vw, 1.95rem);
            color: #3a2724;
        }

        .hero-main p {
            margin: 0.46rem 0 0;
            color: #6f564c;
            font-size: 0.96rem;
            max-width: 64ch;
        }

        .hero-side .student-tag {
            margin: 0;
            color: #7f4f38;
            font-weight: 800;
            font-size: 0.95rem;
        }

        .hero-side .student-name {
            margin: 0.2rem 0 0;
            color: #2f2321;
            font-size: 1.1rem;
            font-weight: 700;
        }

        .alert-inline {
            margin-bottom: 0.8rem;
            border-radius: 12px;
            font-weight: 700;
        }

        .layout-grid {
            display: grid;
            grid-template-columns: 0.86fr 1.14fr;
            gap: 0.95rem;
        }

        .left-column,
        .right-column {
            display: grid;
            gap: 0.85rem;
            align-content: start;
        }

        .summary-card {
            border: 1px solid rgba(164, 111, 84, 0.25);
            border-radius: 18px;
            background: rgba(255, 255, 255, 0.82);
            box-shadow: 0 14px 30px rgba(87, 49, 33, 0.11);
            padding: 0.92rem 1rem;
        }

        .summary-card h3 {
            margin: 0 0 0.58rem;
            font-size: 1.05rem;
            color: #452f29;
        }

        .summary-card p,
        .summary-card ul,
        .summary-card div {
            margin-bottom: 0;
        }

        .legend-card {
            border: 1px dashed rgba(164, 111, 84, 0.34);
            border-radius: 16px;
            background: rgba(255, 248, 239, 0.92);
            padding: 0.8rem 0.86rem;
        }

        .legend-title {
            margin: 0 0 0.5rem;
            color: #63463d;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.06em;
        }

        .calendar-legend {
            display: grid;
            gap: 0.44rem;
            margin: 0;
        }

        .legend-item {
            display: inline-flex;
            align-items: center;
            gap: 0.42rem;
            color: #6c5850;
            font-size: 0.86rem;
            font-weight: 600;
        }

        .legend-dot {
            width: 11px;
            height: 11px;
            border-radius: 999px;
            display: inline-block;
        }

        .dot-green { background: #58a374; }
        .dot-gray { background: #9f9b97; }
        .dot-red { background: #cc6262; }
        .dot-yellow { background: #d7a04f; }

        .booking-panel {
            border: 1px solid rgba(164, 111, 84, 0.24);
            border-radius: 22px;
            background: rgba(255, 255, 255, 0.83);
            box-shadow: 0 18px 34px rgba(84, 49, 35, 0.12);
            backdrop-filter: blur(8px);
            padding: 1rem;
        }

        .booking-head {
            margin-bottom: 0.7rem;
        }

        .booking-head h2 {
            margin: 0;
            font-size: clamp(1.12rem, 2vw, 1.4rem);
            color: #3e2a26;
        }

        .booking-head p {
            margin: 0.36rem 0 0;
            color: #705950;
            font-size: 0.9rem;
        }

        .date-layout {
            display: grid;
            grid-template-columns: 1fr;
            gap: 0.82rem;
        }

        .date-field-wrap label,
        .slots-wrap label {
            font-weight: 800;
            color: #5c4339;
            margin-bottom: 0.38rem;
            display: inline-block;
        }

        .sr-date-input {
            position: absolute;
            width: 1px;
            height: 1px;
            opacity: 0;
            pointer-events: none;
        }

        .calendar-panel {
            border: 1px solid rgba(169, 115, 86, 0.28);
            border-radius: 18px;
            background: linear-gradient(180deg, rgba(255, 249, 243, 0.97) 0%, rgba(255, 241, 226, 0.98) 100%);
            padding: 0.55rem;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.88);
        }

        .flatpickr-calendar.inline {
            width: 100%;
            max-width: none;
            border: 0;
            border-radius: 14px;
            box-shadow: none;
            background: transparent;
        }

        .flatpickr-rContainer,
        .flatpickr-days,
        .dayContainer {
            width: 100%;
            min-width: 100%;
            max-width: none;
        }

        .flatpickr-day {
            border-radius: 11px;
            height: 42px;
            line-height: 42px;
            margin: 2px 0;
            max-width: calc(100% / 7);
            font-weight: 700;
            color: #5b3f34;
            border-color: rgba(171, 129, 105, 0.22);
        }

        .flatpickr-day.prevMonthDay,
        .flatpickr-day.nextMonthDay {
            color: #bcaba0;
            opacity: 0.82;
        }

        .flatpickr-day.flatpickr-disabled,
        .flatpickr-day.flatpickr-disabled:hover {
            color: #c1b1a6;
            opacity: 0.68;
        }

        .flatpickr-day.weekend-locked:not(.selected):not(.today) {
            background: #f7f5f2;
            border-color: #ebe3dc;
            color: #b9ada2;
        }

        .flatpickr-day.weekend-locked.flatpickr-disabled {
            opacity: 1;
            cursor: not-allowed;
        }

        .flatpickr-weekday {
            color: #74493a;
            font-weight: 700;
            font-size: 0.82rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .flatpickr-current-month {
            font-size: 1.06rem;
            color: #5b352a;
            font-weight: 800;
        }

        .flatpickr-months .flatpickr-prev-month,
        .flatpickr-months .flatpickr-next-month {
            top: 5px;
        }

        .flatpickr-day.today {
            border-color: #d57e57;
            color: #9d5638;
        }

        .flatpickr-day.selected,
        .flatpickr-day.startRange,
        .flatpickr-day.endRange {
            background: linear-gradient(135deg, #dc7a54 0%, #e8ad6c 100%);
            border-color: transparent;
            color: #fff;
            box-shadow: 0 10px 18px rgba(162, 84, 46, 0.24);
        }

        .flatpickr-day.status-green:not(.selected):not(.today) {
            background: #dff3e6;
            border-color: #b6deca;
            color: #2f6d45;
        }

        .flatpickr-day.status-yellow:not(.selected):not(.today) {
            background: #fff3df;
            border-color: #f0d5a9;
            color: #80571f;
        }

        .flatpickr-day.status-red:not(.selected):not(.today) {
            background: #ffe9e9;
            border-color: #efc4c4;
            color: #9c3d3d;
        }

        .flatpickr-day.status-gray:not(.selected):not(.today) {
            background: #faf7f3;
            border-color: #efe5dc;
            color: #b5a59a;
        }

        .timeline-box {
            min-height: 84px;
            border: 1px solid rgba(170, 136, 114, 0.45);
            border-radius: 14px;
            background: rgba(255, 254, 252, 0.92);
            padding: 0.72rem;
            display: grid;
            gap: 0.5rem;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.86);
        }

        .timeline-slot {
            border: 1px solid rgba(172, 136, 112, 0.38);
            border-radius: 11px;
            background: #fff;
            padding: 0.5rem 0.58rem;
        }

        .timeline-slot label {
            width: 100%;
            margin: 0;
            font-weight: 700;
            color: #5d4943;
            cursor: pointer;
        }

        .timeline-slot input[type="radio"] {
            margin-right: 0.45rem;
            accent-color: #dc7a54;
        }

        .timeline-slot:has(input:checked) {
            background: linear-gradient(135deg, rgba(236, 157, 119, 0.24) 0%, rgba(248, 211, 152, 0.28) 100%);
            border-color: #db8b64;
        }

        #fechaWarning {
            margin-top: 0.4rem;
            display: inline-block;
            font-size: 0.86rem;
            color: #9d3030;
            font-weight: 700;
        }

        .form-disabled {
            opacity: 0.6;
            pointer-events: none;
            filter: grayscale(0.16);
        }

        .cancel-btn {
            margin-top: 0.58rem;
        }

        .actions {
            margin-top: 0.85rem;
            display: flex;
            justify-content: flex-end;
            gap: 0.6rem;
            flex-wrap: wrap;
        }

        .actions .btn {
            min-width: 220px;
        }

        @media (max-width: 1090px) {
            .layout-grid {
                grid-template-columns: 1fr;
            }

            .hero-strip {
                grid-template-columns: 1fr;
            }

            .left-column {
                grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
            }
        }

        @media (max-width: 720px) {
            body {
                padding-top: 0.88rem;
                padding-bottom: 1.6rem;
            }

            .page-shell {
                width: min(1220px, 95vw);
            }

            .portal-links,
            .portal-link,
            .actions .btn {
                width: 100%;
            }

            .portal-link {
                justify-content: center;
            }

            .flatpickr-day {
                height: 38px;
                line-height: 38px;
            }
        }
    </style>
</head>
<body class="modern-shell">
    <div class="page-shell">
        <header class="portal-top">
            <div>
                <span class="portal-chip">Agenda Psicologica</span>
                <h1 class="portal-title">Espacio de citas y acompanamiento</h1>
                <p class="portal-sub">Organiza tu consulta con una vista mensual completa y seleccion guiada por disponibilidad.</p>
            </div>
            <div class="portal-links">
                <a class="portal-link" href="dashboard.php">Menu principal</a>
                <a class="portal-link" href="logout.php">Cerrar sesion</a>
            </div>
        </header>

        <section class="hero-strip">
            <article class="hero-main">
                <h1>Programa tu siguiente sesion</h1>
                <p>Explora el calendario mensual completo, visualiza disponibilidad por color y elige el horario que mejor se adapte a tu ritmo academico.</p>
            </article>
            <article class="hero-side">
                <p class="student-tag">Sesion activa</p>
                <p class="student-name"><?php echo htmlspecialchars($studentName); ?></p>
            </article>
        </section>

        <?php if(isset($_GET['success']) && $_GET['success'] === 'cancelled'): ?>
            <div class="alert-inline alert-success-soft">Tu cita fue cancelada correctamente.</div>
        <?php endif; ?>
        <?php if(isset($_GET['error']) && $_GET['error'] === 'late_cancel'): ?>
            <div class="alert-inline alert-warning-soft">No puedes cancelar con menos de 24 horas de anticipacion.</div>
        <?php endif; ?>

        <div class="layout-grid">
            <aside class="left-column">
                <section class="summary-card">
                    <h3>Proxima cita</h3>
                    <div id="nextAppointmentBox" class="muted">Cargando...</div>
                    <form id="cancelForm" action="cancel_appointment.php" method="post" class="d-none">
                        <input type="hidden" name="cita_id" id="cancelCitaId" value="">
                        <button type="submit" class="btn btn-sm btn-outline-danger cancel-btn">Cancelar cita</button>
                    </form>
                </section>

                <section class="summary-card">
                    <h3>Historial reciente</h3>
                    <div id="historyBox" class="muted">Cargando...</div>
                </section>

                <section class="legend-card">
                    <p class="legend-title">Estado del calendario</p>
                    <div class="calendar-legend">
                        <span class="legend-item"><span class="legend-dot dot-green"></span>Disponible</span>
                        <span class="legend-item"><span class="legend-dot dot-yellow"></span>Menos de 3 lugares</span>
                        <span class="legend-item"><span class="legend-dot dot-red"></span>Lleno</span>
                        <span class="legend-item"><span class="legend-dot dot-gray"></span>Sin horario</span>
                    </div>
                </section>
            </aside>

            <section class="right-column">
                <form action="submit.php" method="post" class="booking-panel" id="citaForm">
                    <input type="hidden" name="id_departamentos" value="2">
                    <div class="booking-head">
                        <h2>Agendar cita</h2>
                        <p>Selecciona una fecha en el mes y luego el bloque horario disponible.</p>
                    </div>

                    <div class="date-layout">
                        <div class="date-field-wrap mb-2">
                            <label for="fecha">Calendario mensual</label>
                            <input type="text" id="fecha" name="fecha" class="form-control sr-date-input" placeholder="Selecciona una fecha" required>
                            <div id="calendarPanel" class="calendar-panel"></div>
                            <small id="fechaWarning" class="text-danger d-none">No hay horario asignado para ese dia.</small>
                        </div>

                        <div class="slots-wrap mb-3">
                            <label>Horario disponible</label>
                            <div id="slotsList" class="timeline-box">Seleccione una fecha para ver horarios disponibles</div>
                        </div>
                    </div>

                    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
                    <script>
                        document.addEventListener('DOMContentLoaded', function(){
                            var fecha = document.getElementById('fecha');
                            var calendarPanel = document.getElementById('calendarPanel');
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
                                if(isWeekendDate(dateObj)){
                                    return true;
                                }
                                var key = formatDate(dateObj);
                                var dayData = calendarStatus[key];
                                if(!dayData){
                                    return false;
                                }
                                return (dayData.status === 'gray') || (dayData.status === 'red') || ((dayData.total || 0) === 0) || ((dayData.free || 0) === 0);
                            }

                            function isWeekendDate(dateObj){
                                var d = dateObj.getDay();
                                return d === 0 || d === 6;
                            }

                            function clearSlotSelection(){
                                id_horario.value = '';
                                id_usuario.value = '';
                                fecha_cita.value = '';
                            }

                            function trimCalendarExternalWeeks(fp){
                                if(!fp || !fp.daysContainer){
                                    return;
                                }
                                var month = fp.currentMonth;
                                var year = fp.currentYear;
                                var dayContainers = fp.daysContainer.querySelectorAll('.dayContainer');
                                dayContainers.forEach(function(container){
                                    var days = Array.prototype.slice.call(container.querySelectorAll('.flatpickr-day'));
                                    for(var i = 0; i < days.length; i += 7){
                                        var week = days.slice(i, i + 7);
                                        var hasCurrentMonthDay = week.some(function(day){
                                            if(!day || !day.dateObj){ return false; }
                                            return day.dateObj.getMonth() === month && day.dateObj.getFullYear() === year;
                                        });
                                        week.forEach(function(day){
                                            day.style.display = hasCurrentMonthDay ? '' : 'none';
                                        });
                                    }
                                });
                            }

                            function scheduleTrimExternalWeeks(fp){
                                window.requestAnimationFrame(function(){ trimCalendarExternalWeeks(fp); });
                            }

                            function handleDateSelection(d){
                                if(scheduleLocked){
                                    fecha.value = '';
                                    return;
                                }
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
                                    scheduleTrimExternalWeeks(fp);
                                } catch (err) {
                                    calendarStatus = {};
                                    fp.redraw();
                                    scheduleTrimExternalWeeks(fp);
                                }
                            }

                            var picker = flatpickr(fecha, {
                                dateFormat: 'Y-m-d',
                                minDate: 'today',
                                inline: true,
                                appendTo: calendarPanel,
                                monthSelectorType: 'static',
                                showMonths: 1,
                                disableMobile: true,
                                disable: [
                                    function(dateObj){
                                        return isWeekendDate(dateObj) || dayBlocked(dateObj);
                                    }
                                ],
                                locale: {
                                    firstDayOfWeek: 1,
                                    weekdays: {
                                        shorthand: ['Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sa'],
                                        longhand: ['Domingo', 'Lunes', 'Martes', 'Miercoles', 'Jueves', 'Viernes', 'Sabado']
                                    },
                                    months: {
                                        shorthand: ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'],
                                        longhand: ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre']
                                    }
                                },
                                onReady: function(selectedDates, dateStr, fp){
                                    loadCalendarStatus(fp);
                                    scheduleTrimExternalWeeks(fp);
                                },
                                onMonthChange: function(selectedDates, dateStr, fp){
                                    loadCalendarStatus(fp);
                                    scheduleTrimExternalWeeks(fp);
                                },
                                onYearChange: function(selectedDates, dateStr, fp){
                                    loadCalendarStatus(fp);
                                    scheduleTrimExternalWeeks(fp);
                                },
                                onDayCreate: function(dObj, dStr, fp, dayElem){
                                    if(isWeekendDate(dayElem.dateObj)){
                                        dayElem.classList.add('weekend-locked');
                                        dayElem.title = 'Fin de semana bloqueado';
                                        return;
                                    }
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
                                    handleDateSelection(dateStr);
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
                                handleDateSelection(this.value);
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
            </section>
        </div>
    </div>
</body>
</html>
