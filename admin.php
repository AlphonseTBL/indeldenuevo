<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/appointment_utils.php';

// Autenticación: iniciar sesión y proteger acceso al panel
if(session_status() === PHP_SESSION_NONE) session_start();
if(empty($_SESSION['user_id'])){
  header('Location: index.php');
  exit;
}
if(($_SESSION['user_role'] ?? '') === 'alumnos'){
  header('Location: dashboard.php');
  exit;
}

sync_finalized_citas($mysqli);

$page = isset($_GET['page']) ? $_GET['page'] : 'dashboard';
$currentUserId = intval($_SESSION['user_id']);
$currentUserLabel = $_SESSION['user_name'] ?? 'usuario';
$currentUserRole = $_SESSION['user_role'] ?? '';

if($currentUserRole === 'encargado'){
  $allowedPages = ['dashboard', 'citas', 'horarios'];
  if(!in_array($page, $allowedPages, true)){
    $page = 'citas';
  }
}

$whoStmt = $mysqli->prepare("SELECT COALESCE(sp.nombre_completo, u.correo) AS etiqueta FROM usuarios u LEFT JOIN staff_perfiles sp ON sp.id_usuario = u.id_usuario WHERE u.id_usuario = ? LIMIT 1");
$whoStmt->bind_param('i', $currentUserId);
$whoStmt->execute();
$whoRow = $whoStmt->get_result()->fetch_assoc();
if($whoRow && !empty($whoRow['etiqueta'])){
  $currentUserLabel = $whoRow['etiqueta'];
}

// Sección estudiantes: catálogo y alta masiva
if($page === 'students'){
  if(isset($_GET['action']) && $_GET['action'] === 'delete_student' && isset($_GET['id'])){
    $studentId = intval($_GET['id']);
    if($studentId > 0){
      $del = $mysqli->prepare("DELETE FROM estudiantes WHERE id_estudiante = ? AND id_usuario IS NULL");
      $del->bind_param('i', $studentId);
      $del->execute();
    }
    header('Location: admin.php?page=students');
    exit;
  }

  if($_SERVER['REQUEST_METHOD'] === 'POST'){
    $student_form_action = $_POST['form_action'] ?? '';

    if($student_form_action === 'create_student_single'){
      $matricula = trim($_POST['matricula'] ?? '');
      $nombre = trim($_POST['nombre'] ?? '');
      $apellidos = trim($_POST['apellidos'] ?? '');
      $carrera = trim($_POST['carrera'] ?? '');

      if($matricula === '' || $nombre === '' || $apellidos === '' || $carrera === ''){
        $student_error = 'Completa todos los campos para alta individual.';
      } else {
        $insOne = $mysqli->prepare("INSERT INTO estudiantes (matricula, nombre, apellidos, carrera) VALUES (?, ?, ?, ?)");
        $insOne->bind_param('ssss', $matricula, $nombre, $apellidos, $carrera);
        if($insOne->execute()){
          $student_ok = 'Estudiante agregado correctamente.';
        } elseif(intval($insOne->errno) === 1062){
          $student_error = 'La matrícula ya existe. Verifica el dato e intenta de nuevo.';
        } else {
          $student_error = 'No se pudo guardar el estudiante. Inténtalo de nuevo.';
        }
      }
    } elseif($student_form_action === 'create_students_bulk'){
      $bulk = trim($_POST['bulk_students'] ?? '');
      $lines = preg_split('/\r\n|\r|\n/', $bulk);
      $created = 0;
      $skipped = 0;

      if(!is_array($lines) || count($lines) === 0){
        $student_error = 'Ingresa al menos una fila de estudiante.';
      } else {
        $ins = $mysqli->prepare("INSERT INTO estudiantes (matricula, nombre, apellidos, carrera) VALUES (?, ?, ?, ?)");
        foreach($lines as $line){
          $line = trim((string)$line);
          if($line === ''){
            continue;
          }
          $parts = array_map('trim', explode(',', $line));
          if(count($parts) < 4){
            $skipped++;
            continue;
          }
          [$matricula, $nombre, $apellidos, $carrera] = [$parts[0], $parts[1], $parts[2], $parts[3]];
          if($matricula === '' || $nombre === '' || $apellidos === '' || $carrera === ''){
            $skipped++;
            continue;
          }
          $ins->bind_param('ssss', $matricula, $nombre, $apellidos, $carrera);
          if($ins->execute()){
            $created++;
          } else {
            $skipped++;
          }
        }
        if($created > 0){
          $student_ok = "Se agregaron $created estudiante(s). Omitidos: $skipped.";
        } elseif(empty($student_error)){
          $student_error = 'No se agregaron estudiantes. Verifica formato y matrículas duplicadas.';
        }
      }
    }
  }

  $studentsRes = $mysqli->query("SELECT e.id_estudiante, e.matricula, e.nombre, e.apellidos, e.carrera, e.id_usuario, u.correo
                                 FROM estudiantes e
                                 LEFT JOIN usuarios u ON u.id_usuario = e.id_usuario
                                 ORDER BY e.id_estudiante DESC");
}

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
      $correo = trim($_POST['correo'] ?? '');
      $telefono = trim($_POST['telefono'] ?? '');
      $nombre_staff = trim($_POST['nombre_staff'] ?? '');
      $matricula = trim($_POST['matricula'] ?? '');
      $password = $_POST['password'] ?? '';
      $id_departamento = (isset($_POST['id_departamento']) && $_POST['id_departamento'] !== '') ? intval($_POST['id_departamento']) : null;
      $rol = in_array($_POST['rol'] ?? '', ['admin','encargado','alumnos'], true) ? $_POST['rol'] : 'encargado';
      if($rol === 'alumnos'){
        $id_departamento = null;
      }
      if($correo === '' || $password === ''){
        $user_error = 'Correo y contraseña son obligatorios.';
      } elseif($rol === 'alumnos' && $matricula === ''){
        $user_error = 'La matrícula es obligatoria para usuarios con rol alumnos.';
      } else {
        $stmt = $mysqli->prepare("SELECT id_usuario FROM usuarios WHERE correo = ? LIMIT 1");
        $stmt->bind_param('s',$correo);
        $stmt->execute();
        $stmt->store_result();
        if($stmt->num_rows > 0){
          $user_error = 'Ya existe un usuario con ese correo.';
        } else {
          $mysqli->begin_transaction();
          try {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ins = $mysqli->prepare("INSERT INTO usuarios (correo, telefono, password_hash, id_departamento, rol) VALUES (?,?,?,?,?)");
            $ins->bind_param('sssis',$correo,$telefono,$hash,$id_departamento,$rol);
            if(!$ins->execute()){
              throw new Exception('No se pudo crear el usuario.');
            }

            $newUserId = intval($mysqli->insert_id);
            if($rol === 'alumnos'){
              $mat = $mysqli->prepare("SELECT id_estudiante, id_usuario FROM estudiantes WHERE matricula = ? LIMIT 1");
              $mat->bind_param('s', $matricula);
              $mat->execute();
              $student = $mat->get_result()->fetch_assoc();
              if(!$student){
                throw new Exception('Matrícula no encontrada en el catálogo de estudiantes.');
              }
              if(!empty($student['id_usuario'])){
                throw new Exception('La matrícula ya está vinculada a otro usuario.');
              }
              $bindStudent = $mysqli->prepare("UPDATE estudiantes SET id_usuario = ? WHERE id_estudiante = ? AND id_usuario IS NULL");
              $bindStudent->bind_param('ii', $newUserId, $student['id_estudiante']);
              if(!$bindStudent->execute() || $bindStudent->affected_rows !== 1){
                throw new Exception('No se pudo vincular el usuario con la matrícula seleccionada.');
              }
            } elseif($nombre_staff !== ''){
              $sp = $mysqli->prepare("INSERT INTO staff_perfiles (id_usuario, nombre_completo) VALUES (?, ?)");
              $sp->bind_param('is', $newUserId, $nombre_staff);
              if(!$sp->execute()){
                throw new Exception('No se pudo guardar el nombre de staff.');
              }
            }

            $mysqli->commit();
          } catch (Throwable $e) {
            $mysqli->rollback();
            $user_error = 'Error al crear usuario: ' . $e->getMessage();
          }
        }
      }
    } elseif($form_action === 'edit'){
      $id_usuario = intval($_POST['id_usuario'] ?? 0);
      $correo = trim($_POST['correo'] ?? '');
      $telefono = trim($_POST['telefono'] ?? '');
      $nombre_staff = trim($_POST['nombre_staff'] ?? '');
      $matricula = trim($_POST['matricula'] ?? '');
      $password = $_POST['password'] ?? '';
      $id_departamento = (isset($_POST['id_departamento']) && $_POST['id_departamento'] !== '') ? intval($_POST['id_departamento']) : null;
      $rol = in_array($_POST['rol'] ?? '', ['admin','encargado','alumnos'], true) ? $_POST['rol'] : 'encargado';
      if($rol === 'alumnos'){
        $id_departamento = null;
      }
      if($id_usuario <= 0 || $correo === ''){
        $user_error = 'Correo obligatorio.';
      } elseif($rol === 'alumnos' && $matricula === ''){
        $user_error = 'La matrícula es obligatoria para usuarios con rol alumnos.';
      } else {
        $chk = $mysqli->prepare("SELECT id_usuario FROM usuarios WHERE correo = ? AND id_usuario != ? LIMIT 1");
        $chk->bind_param('si',$correo,$id_usuario);
        $chk->execute();
        $chk->store_result();
        if($chk->num_rows > 0){
          $user_error = 'El correo ya está en uso por otro usuario.';
        } else {
          $mysqli->begin_transaction();
          try {
            $currentStudentStmt = $mysqli->prepare("SELECT id_estudiante, matricula FROM estudiantes WHERE id_usuario = ? LIMIT 1");
            $currentStudentStmt->bind_param('i', $id_usuario);
            $currentStudentStmt->execute();
            $currentStudent = $currentStudentStmt->get_result()->fetch_assoc();

            if($rol === 'alumnos'){
              $mat = $mysqli->prepare("SELECT id_estudiante, id_usuario FROM estudiantes WHERE matricula = ? LIMIT 1");
              $mat->bind_param('s', $matricula);
              $mat->execute();
              $targetStudent = $mat->get_result()->fetch_assoc();
              if(!$targetStudent){
                throw new Exception('Matrícula no encontrada en el catálogo de estudiantes.');
              }
              if(!empty($targetStudent['id_usuario']) && intval($targetStudent['id_usuario']) !== $id_usuario){
                throw new Exception('La matrícula ya está vinculada a otro usuario.');
              }
            }

            if($password !== ''){
              $hash = password_hash($password, PASSWORD_DEFAULT);
              $up = $mysqli->prepare("UPDATE usuarios SET correo=?, telefono=?, password_hash=?, id_departamento=?, rol=? WHERE id_usuario=?");
              $up->bind_param('sssisi',$correo,$telefono,$hash,$id_departamento,$rol,$id_usuario);
            } else {
              $up = $mysqli->prepare("UPDATE usuarios SET correo=?, telefono=?, id_departamento=?, rol=? WHERE id_usuario=?");
              $up->bind_param('ssisi',$correo,$telefono,$id_departamento,$rol,$id_usuario);
            }
            if(!$up->execute()){
              throw new Exception('No se pudo actualizar el usuario.');
            }

            if($rol === 'alumnos'){
              $delName = $mysqli->prepare("DELETE FROM staff_perfiles WHERE id_usuario = ?");
              $delName->bind_param('i', $id_usuario);
              $delName->execute();

              if($currentStudent && ($currentStudent['matricula'] ?? '') !== $matricula){
                $unlinkOld = $mysqli->prepare("UPDATE estudiantes SET id_usuario = NULL WHERE id_usuario = ?");
                $unlinkOld->bind_param('i', $id_usuario);
                $unlinkOld->execute();
              }

              $bindStudent = $mysqli->prepare("UPDATE estudiantes SET id_usuario = ? WHERE matricula = ? AND (id_usuario IS NULL OR id_usuario = ?)");
              $bindStudent->bind_param('isi', $id_usuario, $matricula, $id_usuario);
              if(!$bindStudent->execute()){
                throw new Exception('No se pudo vincular el usuario con la matrícula seleccionada.');
              }
            } else {
              $unlinkStudent = $mysqli->prepare("UPDATE estudiantes SET id_usuario = NULL WHERE id_usuario = ?");
              $unlinkStudent->bind_param('i', $id_usuario);
              $unlinkStudent->execute();

              if($nombre_staff === ''){
                $delName = $mysqli->prepare("DELETE FROM staff_perfiles WHERE id_usuario = ?");
                $delName->bind_param('i', $id_usuario);
                $delName->execute();
              } else {
                $upName = $mysqli->prepare("INSERT INTO staff_perfiles (id_usuario, nombre_completo) VALUES (?, ?) ON DUPLICATE KEY UPDATE nombre_completo = VALUES(nombre_completo)");
                $upName->bind_param('is', $id_usuario, $nombre_staff);
                if(!$upName->execute()){
                  throw new Exception('No se pudo guardar el nombre de staff.');
                }
              }
            }

            $mysqli->commit();
          } catch (Throwable $e) {
            $mysqli->rollback();
            $user_error = 'Error al actualizar usuario: ' . $e->getMessage();
          }
        }
      }
    }
    if(empty($user_error)){
      header('Location: admin.php?page=users'); exit;
    }
  }

  // Obtener lista y departamentos
  $usersRes = $mysqli->query("SELECT u.id_usuario,u.correo,u.telefono,u.id_departamento,u.rol,d.nombre_area,e.nombre AS est_nombre,e.apellidos AS est_apellidos,e.matricula,sp.nombre_completo AS staff_nombre FROM usuarios u LEFT JOIN departamentos d ON u.id_departamento = d.id_departamento LEFT JOIN estudiantes e ON e.id_usuario = u.id_usuario LEFT JOIN staff_perfiles sp ON sp.id_usuario = u.id_usuario ORDER BY u.id_usuario DESC");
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
      $selectedHours = $_POST['selected_hours'] ?? [];
      if($user_role === 'admin' && is_array($selectedHours) && count($selectedHours) > 0){
        if(!$fecha || !$enc){
          $hor_error = 'Fecha y encargado son obligatorios.';
        } else {
          $ins = $mysqli->prepare("INSERT INTO horarios (id_usuario,fecha,hora_inicio,hora_fin,disponible) VALUES (?,?,?,?,1)");
          $created = 0;
          $normalized = [];
          foreach($selectedHours as $hour){
            $hour = trim((string)$hour);
            if(!preg_match('/^([01]\\d|2[0-3]):(00|30)$/', $hour)){
              continue;
            }
            $normalized[] = $hour;
          }
          $normalized = array_values(array_unique($normalized));
          usort($normalized, function($a, $b){ return strcmp($a, $b); });

          $acceptedStart = [];
          foreach($normalized as $hour){
            $startTs = strtotime($fecha . ' ' . $hour . ':00');
            if($startTs === false){
              continue;
            }
            $overlap = false;
            foreach($acceptedStart as $prev){
              if(abs($startTs - $prev) < 3600){
                $overlap = true;
                break;
              }
            }
            if($overlap){
              continue;
            }
            $horaIni = date('H:i:s', $startTs);
            $horaFin = date('H:i:s', $startTs + 3600);
            $ins->bind_param('isss', $enc, $fecha, $horaIni, $horaFin);
            if($ins->execute()){
              $created++;
              $acceptedStart[] = $startTs;
            }
          }
          if($created === 0){
            $hor_error = 'No se pudieron crear horarios con la selección realizada.';
          }
        }
      } else {
        if(!$fecha || !$hora_inicio || !$hora_fin){ $hor_error = 'Fecha, hora inicio y hora fin son obligatorios.'; }
        elseif(strtotime($hora_inicio) >= strtotime($hora_fin)){ $hor_error = 'La hora inicio debe ser anterior a la hora fin.'; }
        else {
          $ins = $mysqli->prepare("INSERT INTO horarios (id_usuario,fecha,hora_inicio,hora_fin,disponible) VALUES (?,?,?,?,1)");
          $ins->bind_param('isss',$enc,$fecha,$hora_inicio,$hora_fin);
          if(!$ins->execute()) $hor_error = 'Error al crear horario.';
        }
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
    $encRes = $mysqli->query("SELECT u.id_usuario, COALESCE(sp.nombre_completo, u.correo) AS encargado_label FROM usuarios u LEFT JOIN staff_perfiles sp ON sp.id_usuario = u.id_usuario WHERE u.rol = 'encargado' ORDER BY encargado_label");
    $horRes = $mysqli->query("SELECT h.*, COALESCE(sp.nombre_completo, u.correo) AS encargado FROM horarios h LEFT JOIN usuarios u ON h.id_usuario = u.id_usuario LEFT JOIN staff_perfiles sp ON sp.id_usuario = u.id_usuario ORDER BY fecha DESC, hora_inicio ASC");
  } else {
    $encRes = null;
    $horRes = $mysqli->prepare("SELECT h.*, COALESCE(sp.nombre_completo, u.correo) AS encargado FROM horarios h LEFT JOIN usuarios u ON h.id_usuario = u.id_usuario LEFT JOIN staff_perfiles sp ON sp.id_usuario = u.id_usuario WHERE h.id_usuario = ? ORDER BY fecha DESC, hora_inicio ASC");
    $horRes->bind_param('i',$user_id);
    $horRes->execute();
    $horRes = $horRes->get_result();
  }

  $horRows = [];
  if($horRes){
    while($tmp = $horRes->fetch_assoc()){
      $horRows[] = $tmp;
    }
  }

  $timeSlots = [];
  for($h=7; $h<=20; $h++){
    $timeSlots[] = str_pad((string)$h, 2, '0', STR_PAD_LEFT) . ':00';
  }

  $slotMap = [];
  foreach($horRows as $hrow){
    $date = (string)$hrow['fecha'];
    if(!isset($slotMap[$date])){
      $slotMap[$date] = [];
    }
    foreach($timeSlots as $hourKey){
      if(!isset($slotMap[$date][$hourKey])){
        $slotMap[$date][$hourKey] = [
          'occupied' => false,
          'items' => [],
          'state' => 'vacio',
        ];
      }
    }

    $start = strtotime($date . ' ' . $hrow['hora_inicio']);
    $end = strtotime($date . ' ' . $hrow['hora_fin']);
    if($start === false || $end === false || $end <= $start){
      continue;
    }

    foreach($timeSlots as $hourKey){
      $slotStart = strtotime($date . ' ' . $hourKey . ':00');
      $slotEnd = $slotStart + 3600;
      if($slotStart < $end && $slotEnd > $start){
        $slotMap[$date][$hourKey]['items'][] = [
          'id_horario' => intval($hrow['id_horario']),
          'encargado' => (string)($hrow['encargado'] ?? 'Encargado'),
          'hora_inicio' => (string)$hrow['hora_inicio'],
          'hora_fin' => (string)$hrow['hora_fin'],
          'disponible' => intval($hrow['disponible']) === 1,
        ];
      }
    }
  }

  $dates = array_keys($slotMap);
  if(!empty($dates)){
    $placeholders = implode(',', array_fill(0, count($dates), '?'));
    $types = str_repeat('s', count($dates));
    $sqlOcc = "SELECT fecha_cita FROM citas WHERE estatus = 2 AND DATE(fecha_cita) IN ($placeholders)";
    $occStmt = $mysqli->prepare($sqlOcc);
    $occStmt->bind_param($types, ...$dates);
    $occStmt->execute();
    $occRows = $occStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    foreach($occRows as $orow){
      $ts = strtotime((string)$orow['fecha_cita']);
      if($ts === false){
        continue;
      }
      $d = date('Y-m-d', $ts);
      $k = date('H', $ts) . ':00';
      if(isset($slotMap[$d][$k])){
        $slotMap[$d][$k]['occupied'] = true;
      }
    }
  }

  foreach($slotMap as $d => $line){
    foreach($line as $k => $cell){
      if(!empty($cell['occupied'])){
        $slotMap[$d][$k]['state'] = 'ocupada';
      } elseif(!empty($cell['items'])){
        $hasDisponible = false;
        foreach($cell['items'] as $item){
          if(!empty($item['disponible'])){
            $hasDisponible = true;
            break;
          }
        }
        $slotMap[$d][$k]['state'] = $hasDisponible ? 'disponible' : 'asignada';
      } else {
        $slotMap[$d][$k]['state'] = 'vacio';
      }
    }
  }


}

// Consulta de citas (se mantiene para la sección principal)
if($currentUserRole === 'encargado'){
  $sqlCitasEncargado = "SELECT c.id,c.info,c.fecha_cita,c.estatus,c.created_at,u.correo,u.telefono,e.nombre,e.apellidos,e.matricula
                       FROM citas c
                       JOIN usuarios u ON c.id_usuario = u.id_usuario
                       LEFT JOIN estudiantes e ON e.id_usuario = c.id_usuario
                       WHERE c.estatus = 2
                         AND c.fecha_cita IS NOT NULL
                         AND EXISTS (
                           SELECT 1
                           FROM horarios h
                           WHERE h.id_usuario = ?
                             AND h.fecha = DATE(c.fecha_cita)
                             AND c.fecha_cita >= CONCAT(h.fecha, ' ', h.hora_inicio)
                             AND c.fecha_cita < CONCAT(h.fecha, ' ', h.hora_fin)
                         )
                       ORDER BY c.fecha_cita DESC";
  $resStmt = $mysqli->prepare($sqlCitasEncargado);
  $resStmt->bind_param('i', $currentUserId);
  $resStmt->execute();
  $res = $resStmt->get_result();
} else {
  $res = $mysqli->query("SELECT c.id,c.info,c.fecha_cita,c.estatus,c.created_at,u.correo,u.telefono,e.nombre,e.apellidos,e.matricula FROM citas c JOIN usuarios u ON c.id_usuario = u.id_usuario LEFT JOIN estudiantes e ON e.id_usuario = c.id_usuario ORDER BY c.created_at DESC");
}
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
  <link rel="stylesheet" href="css/modern.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
  <style>
    .admin-shell{padding-top:78px;padding-bottom:28px}
    .admin-sidebar .list-group-item{border-radius:12px;margin-bottom:8px;border:1px solid rgba(21,34,56,.12);font-weight:600}
    .admin-sidebar .list-group-item.active{background:linear-gradient(135deg,#0f7c59 0%,#14a06f 100%);border-color:#0f7c59}
    .admin-card{background:rgba(255,255,255,.9);border:1px solid rgba(21,34,56,.12);border-radius:20px;box-shadow:0 18px 50px rgba(16,42,36,.1)}
    .admin-card .card-body{padding:1.25rem}
    .table{width:100%;border-collapse:collapse}
    .table th,.table td{padding:9px;border:1px solid #e6eef8;text-align:left;font-size:14px}
    .actions a{margin-right:8px}
    .admin-nav{background:rgba(17,25,38,.9)!important;backdrop-filter:blur(10px)}
    .timeline-picker-box{border:1px solid #e4e8f0;border-radius:12px;background:#fbfcff;padding:10px;display:flex;gap:8px;flex-wrap:wrap;overflow:visible}
    .timeline-hour-item{display:inline-flex;align-items:center;padding:8px 10px;border:1px solid #e8ecf3;border-radius:10px;background:#fff;margin-bottom:0;min-width:84px;justify-content:center}
    .timeline-hour-item input{margin-right:6px}
    .timeline-hour-item.disabled{background:#f1f3f7;border-color:#dce2ea;color:#8a93a5}
    .timeline-hour-item.occupied{background:#ffe3e3;border-color:#f3b7b7;color:#9f2a2a}
    .timeline-mini-view{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px}
    .timeline-mini-view .mini-btn{border:1px solid #cfd8e4;background:#fff;border-radius:999px;padding:4px 10px;font-size:12px;font-weight:600;cursor:pointer}
    .timeline-mini-view .mini-btn.active{background:#0f7c59;color:#fff;border-color:#0f7c59}
    .school-wrap{overflow:auto;border:1px solid #e2e8f3;border-radius:12px;background:#fff}
    .school-table{border-collapse:collapse;min-width:1100px;width:100%}
    .school-table th,.school-table td{border:1px solid #e2e8f3;padding:6px 8px;font-size:12px;text-align:center}
    .school-table th.sticky-col,.school-table td.sticky-col{position:sticky;left:0;background:#fff;z-index:1;text-align:left;font-weight:600}
    .school-table th.sticky-head{position:sticky;top:0;background:#fff;z-index:2}
    .slot-disponible{background:#e6f7ee}
    .slot-ocupada{background:#fde7e7}
    .slot-asignada{background:#fff6df}
    .slot-vacio{background:#f8fafc;color:#97a0af}
    .slot-cell{vertical-align:middle;min-width:82px}
    .slot-btn{border:0;border-radius:8px;padding:6px 8px;font-size:11px;font-weight:700;width:100%;cursor:pointer}
    .slot-btn.disponible{background:#c8f0da;color:#135839}
    .slot-btn.ocupada{background:#f6c8c8;color:#7f1f1f}
    .slot-btn.asignada{background:#ffe9b8;color:#7a5b13}
    .slot-btn.vacio{background:#eef2f7;color:#8792a5}
  </style>
</head>
<body class="modern-shell">
  <nav class="navbar navbar-dark fixed-top admin-nav">
    <div class="container-fluid">
      <a class="navbar-brand" href="#">Panel Admin</a>
      <span class="navbar-text"><?php echo htmlspecialchars($currentUserLabel); ?> &nbsp; <a href="logout.php" class="text-light">Cerrar sesion</a></span>
    </div>
  </nav>

  <div class="container-fluid admin-shell">
    <div class="row">
      <div class="col-md-2 d-none d-md-block admin-sidebar">
          <div class="list-group">
          <a href="admin.php?page=dashboard" class="list-group-item list-group-item-action <?php echo ($page==='dashboard') ? 'active' : ''; ?>">Graficas</a>
          <a href="admin.php?page=citas" class="list-group-item list-group-item-action <?php echo ($page==='citas') ? 'active' : ''; ?>">Citas</a>
          <?php if($currentUserRole === 'admin'): ?>
          <a href="admin.php?page=users" class="list-group-item list-group-item-action <?php echo ($page==='users') ? 'active' : ''; ?>">Usuarios</a>
          <a href="admin.php?page=students" class="list-group-item list-group-item-action <?php echo ($page==='students') ? 'active' : ''; ?>">Estudiantes</a>
          <?php endif; ?>
          <a href="admin.php?page=horarios" class="list-group-item list-group-item-action <?php echo ($page==='horarios') ? 'active' : ''; ?>">Horarios</a>
        </div>
      </div>
      <div class="col-12 col-md-10">
        <div class="card admin-card">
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
                    <th>Teléfono</th>
                    <th>Departamento</th>
                    <th>Matrícula</th>
                    <th>Rol</th>
                    <th>Acciones</th>
                  </tr>
                </thead>
                <tbody>
<?php while($u = $usersRes->fetch_assoc()): ?>
                  <tr>
                    <td><?php echo htmlspecialchars($u['id_usuario']); ?></td>
                    <td>
                      <?php
                        $displayName = '-';
                        if(($u['rol'] ?? '') === 'alumnos'){
                          $displayName = trim(($u['est_nombre'] ?? '') . ' ' . ($u['est_apellidos'] ?? '')) ?: '-';
                        } else {
                          $displayName = trim($u['staff_nombre'] ?? '') ?: '-';
                        }
                        echo htmlspecialchars($displayName);
                      ?>
                    </td>
                    <td><?php echo htmlspecialchars($u['correo']); ?></td>
                    <td><?php echo htmlspecialchars($u['telefono'] ?: '-'); ?></td>
                    <td><?php echo htmlspecialchars($u['nombre_area'] ?: '-'); ?></td>
                    <td><?php echo htmlspecialchars((($u['rol'] ?? '') === 'alumnos') ? ($u['matricula'] ?: '-') : '-'); ?></td>
                    <td><?php echo htmlspecialchars($u['rol']); ?></td>
                    <td>
                      <button class="btn btn-link btn-sm editUser" data-id="<?php echo $u['id_usuario']; ?>" data-correo="<?php echo htmlspecialchars($u['correo'], ENT_QUOTES); ?>" data-telefono="<?php echo htmlspecialchars($u['telefono'] ?? '', ENT_QUOTES); ?>" data-nombrestaff="<?php echo htmlspecialchars($u['staff_nombre'] ?? '', ENT_QUOTES); ?>" data-dep="<?php echo htmlspecialchars($u['id_departamento']); ?>" data-rol="<?php echo htmlspecialchars($u['rol']); ?>" data-matricula="<?php echo htmlspecialchars($u['matricula'] ?? '', ENT_QUOTES); ?>">Editar</button>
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
                    <label>Correo</label>
                    <input type="email" name="correo" id="u_correo" class="form-control" required>
                  </div>
                  <div class="mb-3">
                    <label>Teléfono</label>
                    <input type="text" name="telefono" id="u_telefono" class="form-control" maxlength="50">
                  </div>
                  <div class="mb-3" id="u_staff_wrap">
                    <label>Nombre staff (encargado/admin)</label>
                    <input type="text" name="nombre_staff" id="u_nombre_staff" class="form-control" maxlength="180" placeholder="Ej. Dra. Maria Lopez">
                  </div>
                  <div class="mb-3" id="u_matricula_wrap" style="display:none;">
                    <label>Matrícula (solo alumnos)</label>
                    <input type="text" name="matricula" id="u_matricula" class="form-control" maxlength="50" placeholder="Ej. A001">
                    <small class="text-muted">La matrícula debe existir en el catálogo de estudiantes y no estar vinculada.</small>
                  </div>
                  <div class="mb-3">
                    <label>Contraseña <small id="pwHelp">(obligatoria al crear)</small></label>
                    <input type="password" name="password" id="u_password" class="form-control">
                  </div>
                  <div class="mb-3" id="u_dep_wrap">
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
                      <option value="alumnos">Alumnos</option>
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
              var correo = document.getElementById('u_correo');
              var telefono = document.getElementById('u_telefono');
              var nombreStaff = document.getElementById('u_nombre_staff');
              var staffWrap = document.getElementById('u_staff_wrap');
              var matricula = document.getElementById('u_matricula');
              var matriculaWrap = document.getElementById('u_matricula_wrap');
              var password = document.getElementById('u_password');
              var dep = document.getElementById('u_dep');
              var depWrap = document.getElementById('u_dep_wrap');
              var rol = document.getElementById('u_rol');
              var title = document.getElementById('userModalTitle');

              function syncRoleFields(){
                var isAlumno = (rol.value === 'alumnos');
                if(matriculaWrap){ matriculaWrap.style.display = isAlumno ? 'block' : 'none'; }
                if(staffWrap){ staffWrap.style.display = isAlumno ? 'none' : 'block'; }
                if(depWrap){ depWrap.style.display = isAlumno ? 'none' : 'block'; }
                if(matricula){
                  matricula.required = isAlumno;
                  matricula.disabled = !isAlumno;
                }
                if(nombreStaff){ nombreStaff.disabled = isAlumno; }
                if(dep){ dep.disabled = isAlumno; }
              }

              function openCreate(){
                title.textContent = 'Crear usuario';
                formAction.value = 'create';
                idField.value = '';
                correo.value = '';
                telefono.value = '';
                nombreStaff.value = '';
                matricula.value = '';
                password.value = '';
                dep.value = '';
                rol.value = 'encargado';
                document.getElementById('pwHelp').style.display = 'inline';
                syncRoleFields();
                modal.style.display = 'flex';
              }

              function openEdit(data){
                title.textContent = 'Editar usuario';
                formAction.value = 'edit';
                idField.value = data.id;
                correo.value = data.correo || '';
                telefono.value = data.telefono || '';
                nombreStaff.value = data.nombrestaff || '';
                matricula.value = data.matricula || '';
                password.value = '';
                dep.value = data.dep || '';
                rol.value = data.rol || 'encargado';
                document.getElementById('pwHelp').style.display = 'none';
                syncRoleFields();
                modal.style.display = 'flex';
              }

              openBtn.addEventListener('click', function(){ openCreate(); });
              cancelBtn.addEventListener('click', function(){ modal.style.display = 'none'; });
              rol.addEventListener('change', syncRoleFields);
              document.querySelectorAll('.editUser').forEach(function(el){
                el.addEventListener('click', function(){
                  var data = {
                    id: el.getAttribute('data-id'),
                    correo: el.getAttribute('data-correo'),
                    telefono: el.getAttribute('data-telefono'),
                    nombrestaff: el.getAttribute('data-nombrestaff'),
                    dep: el.getAttribute('data-dep'),
                    rol: el.getAttribute('data-rol'),
                    matricula: el.getAttribute('data-matricula')
                  };
                  openEdit(data);
                });
              });
              modal.addEventListener('click', function(e){ if(e.target === modal) modal.style.display='none'; });
            })();
            </script>

<?php elseif($page === 'students'): ?>
            <h4 class="card-title">Catálogo de estudiantes</h4>
            <p class="card-text text-muted">Alta individual o masiva. Formato por línea: matricula,nombre,apellidos,carrera</p>
            <?php if(!empty($student_error)): ?><div class="alert alert-danger"><?php echo htmlspecialchars($student_error); ?></div><?php endif; ?>
            <?php if(!empty($student_ok)): ?><div class="alert alert-success"><?php echo htmlspecialchars($student_ok); ?></div><?php endif; ?>
            <div class="row g-3 mb-3">
              <div class="col-12 col-lg-5">
                <div class="card h-100">
                  <div class="card-body">
                    <h5 class="card-title mb-3">Alta individual</h5>
                    <form method="post" action="admin.php?page=students">
                      <input type="hidden" name="form_action" value="create_student_single">
                      <div class="mb-2">
                        <label>Matrícula</label>
                        <input type="text" name="matricula" class="form-control" maxlength="50" required value="<?php echo htmlspecialchars((($_POST['form_action'] ?? '') === 'create_student_single') ? ($_POST['matricula'] ?? '') : ''); ?>">
                      </div>
                      <div class="mb-2">
                        <label>Nombre</label>
                        <input type="text" name="nombre" class="form-control" maxlength="100" required value="<?php echo htmlspecialchars((($_POST['form_action'] ?? '') === 'create_student_single') ? ($_POST['nombre'] ?? '') : ''); ?>">
                      </div>
                      <div class="mb-2">
                        <label>Apellidos</label>
                        <input type="text" name="apellidos" class="form-control" maxlength="150" required value="<?php echo htmlspecialchars((($_POST['form_action'] ?? '') === 'create_student_single') ? ($_POST['apellidos'] ?? '') : ''); ?>">
                      </div>
                      <div class="mb-2">
                        <label>Carrera</label>
                        <input type="text" name="carrera" class="form-control" maxlength="150" required value="<?php echo htmlspecialchars((($_POST['form_action'] ?? '') === 'create_student_single') ? ($_POST['carrera'] ?? '') : ''); ?>">
                      </div>
                      <button type="submit" class="btn btn-primary btn-sm mt-2">Guardar estudiante</button>
                    </form>
                  </div>
                </div>
              </div>
              <div class="col-12 col-lg-7">
                <div class="card h-100">
                  <div class="card-body">
                    <h5 class="card-title mb-3">Alta masiva</h5>
                    <form method="post" action="admin.php?page=students">
                      <input type="hidden" name="form_action" value="create_students_bulk">
                      <label>Agregar varios estudiantes</label>
                      <textarea name="bulk_students" class="form-control" rows="8" placeholder="A001,Juan,Perez,Psicologia&#10;A002,Maria,Lopez,Medicina"><?php echo htmlspecialchars((($_POST['form_action'] ?? '') === 'create_students_bulk') ? ($_POST['bulk_students'] ?? '') : ''); ?></textarea>
                      <button type="submit" class="btn btn-primary btn-sm mt-2">Guardar estudiantes</button>
                    </form>
                  </div>
                </div>
              </div>
            </div>
            <div class="table-responsive">
              <table class="table table-striped">
                <thead>
                  <tr><th>ID</th><th>Matrícula</th><th>Nombre</th><th>Carrera</th><th>Cuenta vinculada</th><th>Acciones</th></tr>
                </thead>
                <tbody>
                <?php if(!empty($studentsRes)): while($s = $studentsRes->fetch_assoc()): ?>
                  <tr>
                    <td><?php echo htmlspecialchars($s['id_estudiante']); ?></td>
                    <td><?php echo htmlspecialchars($s['matricula']); ?></td>
                    <td><?php echo htmlspecialchars(trim(($s['nombre'] ?? '') . ' ' . ($s['apellidos'] ?? ''))); ?></td>
                    <td><?php echo htmlspecialchars($s['carrera']); ?></td>
                    <td><?php echo htmlspecialchars($s['correo'] ?? 'Sin vincular'); ?></td>
                    <td>
                      <?php if(empty($s['id_usuario'])): ?>
                        <a href="admin.php?page=students&action=delete_student&id=<?php echo urlencode($s['id_estudiante']); ?>" onclick="return confirm('Eliminar estudiante no vinculado?');">Eliminar</a>
                      <?php else: ?>
                        <span class="text-muted">Vinculado</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endwhile; endif; ?>
                </tbody>
              </table>
            </div>

<?php elseif($page === 'dashboard'): ?>
            <h4 class="card-title">Dashboard de graficas</h4>
            <p class="card-text text-muted">Resumen de citas, ocupacion y carga por encargado.</p>
            <div class="row g-3 mb-3">
              <div class="col-12 col-md-4"><label>Desde</label><input type="date" id="analyticsFrom" class="form-control"></div>
              <div class="col-12 col-md-4"><label>Hasta</label><input type="date" id="analyticsTo" class="form-control"></div>
              <div class="col-12 col-md-4 d-flex align-items-end"><button id="loadAnalytics" class="btn btn-primary w-100">Actualizar graficas</button></div>
            </div>
            <div class="row g-3">
              <div class="col-12 col-lg-6"><div class="mini-card"><h5>Citas por estatus</h5><canvas id="chartStatus"></canvas></div></div>
              <div class="col-12 col-lg-6"><div class="mini-card"><h5>Citas por encargado</h5><canvas id="chartEncargado"></canvas></div></div>
              <div class="col-12 col-lg-6"><div class="mini-card"><h5>Ocupacion de horarios por dia</h5><canvas id="chartOccupancy"></canvas></div></div>
              <div class="col-12 col-lg-6"><div class="mini-card"><h5>Tendencia de citas</h5><canvas id="chartTrend"></canvas></div></div>
            </div>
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
                    <td><?php echo htmlspecialchars(trim(($row['nombre'] ?? '') . ' ' . ($row['apellidos'] ?? '')) ?: '-'); ?></td>
                    <td><?php echo htmlspecialchars($row['correo']); ?></td>
                    <td><?php echo htmlspecialchars($row['telefono']); ?></td>
                    <td><?php echo htmlspecialchars($row['matricula']); ?></td>
                    <td><?php echo nl2br(htmlspecialchars($row['info'])); ?></td>
                    <?php
                      $st = isset($row['estatus']) ? intval($row['estatus']) : 0;
                      if($st === 1){ $label = 'Pendiente'; $badge = 'badge bg-warning text-dark'; }
                      elseif($st === 2){ $label = 'Agendada'; $badge = 'badge bg-success'; }
                      elseif($st === 3){ $label = 'Finalizada'; $badge = 'badge bg-primary'; }
                      elseif($st === 4){ $label = 'Cancelada'; $badge = 'badge bg-danger'; }
                      else { $label = '-'; $badge = 'badge bg-secondary'; }
                    ?>
                    <td><span class="<?php echo $badge; ?>"><?php echo htmlspecialchars($label); ?></span></td>
                    <td><?php echo $row['fecha_cita'] ? htmlspecialchars($row['fecha_cita']) : '-'; ?></td>
                    <td><?php echo htmlspecialchars($row['created_at']); ?></td>
                    <td class="actions">
                      <a href="#" class="open-modal" data-id="<?php echo htmlspecialchars($row['id']); ?>" data-fecha="<?php echo htmlspecialchars($row['fecha_cita']); ?>">Asignar fecha</a>
                      <a href="#" class="open-cancel-modal" data-id="<?php echo htmlspecialchars($row['id']); ?>">Cancelar con motivo</a>
                      <a href="delete.php?id=<?php echo urlencode($row['id']); ?>" onclick="return confirm('Eliminar esta cita?');">Eliminar</a>
                    </td>
                  </tr>
<?php endwhile; ?>
                </tbody>
              </table>
            </div>
            <p class="mt-3"><a href="CitasPsi.php">Volver al formulario</a></p>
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
        <div class="card admin-card">
          <div class="card-body">
            <h4 class="card-title">Horarios</h4>
            <p class="card-text text-muted">Administre sus franjas horarias disponibles.</p>
            <?php if(!empty($hor_error)): ?><div class="alert alert-danger"><?php echo htmlspecialchars($hor_error); ?></div><?php endif; ?>
            <p>
              <button id="openCreateSlot" class="btn btn-sm btn-primary">Crear horario</button>
            </p>
            <p class="text-muted mt-4">Hora en vertical, fecha en horizontal. Colores: verde disponible, rojo ocupada, amarillo asignada, gris sin horario.</p>
            <div class="school-wrap">
              <table class="school-table">
                <thead>
                  <tr>
                    <th class="sticky-col sticky-head">Hora</th>
                    <?php foreach(array_keys($slotMap) as $dateHead): ?>
                    <th class="sticky-head"><?php echo htmlspecialchars($dateHead); ?></th>
                    <?php endforeach; ?>
                  </tr>
                </thead>
                <tbody>
                <?php if(!empty($slotMap)): foreach($timeSlots as $slotTime): ?>
                  <tr>
                    <td class="sticky-col"><?php echo htmlspecialchars($slotTime); ?></td>
                    <?php foreach($slotMap as $date => $line):
                      $cell = $line[$slotTime] ?? ['state' => 'vacio', 'items' => [], 'occupied' => false];
                      $state = $cell['state'] ?? 'vacio';
                      $payload = htmlspecialchars(json_encode($cell, JSON_UNESCAPED_UNICODE), ENT_QUOTES);
                    ?>
                    <td class="slot-cell slot-<?php echo htmlspecialchars($state); ?>">
                      <button type="button"
                              class="slot-btn <?php echo htmlspecialchars($state); ?> open-slot-detail"
                              data-date="<?php echo htmlspecialchars($date); ?>"
                              data-time="<?php echo htmlspecialchars($slotTime); ?>"
                              data-state="<?php echo htmlspecialchars($state); ?>"
                              data-cell="<?php echo $payload; ?>">
                        <?php echo htmlspecialchars(strtoupper(substr($state, 0, 1))); ?>
                      </button>
                    </td>
                    <?php endforeach; ?>
                  </tr>
                <?php endforeach; else: ?>
                  <tr><td class="sticky-col">Sin datos</td><td colspan="30">No hay horarios cargados.</td></tr>
                <?php endif; ?>
                </tbody>
              </table>
            </div>

            <div id="slotDetailModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);align-items:center;justify-content:center;z-index:9999;">
              <div style="background:#fff;padding:18px;border-radius:10px;max-width:520px;width:100%;box-shadow:0 12px 40px rgba(0,0,0,0.2);">
                <h5 id="slotDetailTitle">Detalle de horario</h5>
                <div id="slotDetailBody" class="mb-3"></div>
                <div class="text-right">
                  <button type="button" id="slotDetailClose" class="btn btn-secondary">Cerrar</button>
                </div>
              </div>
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
          <select name="id_usuario" id="slot_encargado" class="form-control">
            <?php while($e = $encRes->fetch_assoc()): ?>
            <option value="<?php echo $e['id_usuario']; ?>"><?php echo htmlspecialchars($e['encargado_label']); ?></option>
            <?php endwhile; ?>
          </select>
        </div>
        <?php endif; ?>
        <div class="mb-3"><label>Fecha</label><input type="text" name="fecha" id="slot_fecha" class="form-control" placeholder="Selecciona fecha" required></div>
        <?php if(isset($encRes) && $encRes): ?>
        <div class="mb-3" id="slotTimelineWrap">
          <label>Horas disponibles (selección múltiple)</label>
          <div class="timeline-mini-view" id="slotMiniView">
            <button type="button" class="mini-btn active" data-filter="all">Todo</button>
            <button type="button" class="mini-btn" data-filter="morning">Mañana</button>
            <button type="button" class="mini-btn" data-filter="afternoon">Tarde</button>
            <button type="button" class="mini-btn" data-filter="evening">Noche</button>
          </div>
          <div class="timeline-picker-box" id="slotTimelineBox">
            <?php for($h=7;$h<=20;$h++):
              $hh = str_pad((string)$h,2,'0',STR_PAD_LEFT);
              $val = $hh . ':00';
              $hInt = intval($h);
              if($hInt < 12){ $grp = 'morning'; }
              elseif($hInt < 18){ $grp = 'afternoon'; }
              else { $grp = 'evening'; }
            ?>
            <label class="timeline-hour-item" data-time="<?php echo $val; ?>" data-group="<?php echo $grp; ?>"><input type="checkbox" name="selected_hours[]" value="<?php echo $val; ?>"><?php echo $val; ?></label>
            <?php endfor; ?>
          </div>
          <small class="text-muted">Puedes elegir horas no continuas. Cada selección crea un bloque de 1 hora.</small>
        </div>
        <?php endif; ?>
        <div class="mb-3" id="slotStartWrap"><label>Hora inicio</label><input type="time" name="hora_inicio" id="slot_inicio" class="form-control" required></div>
        <div class="mb-3" id="slotEndWrap"><label>Hora fin</label><input type="time" name="hora_fin" id="slot_fin" class="form-control" required></div>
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
    var timelineWrap = document.getElementById('slotTimelineWrap');
    var startWrap = document.getElementById('slotStartWrap');
    var endWrap = document.getElementById('slotEndWrap');
    var slotTimelineBox = document.getElementById('slotTimelineBox');
    var slotMiniView = document.getElementById('slotMiniView');
    var slotEncargado = document.getElementById('slot_encargado');
    var occupiedSlotTimes = new Set();
    var detailModal = document.getElementById('slotDetailModal');
    var detailTitle = document.getElementById('slotDetailTitle');
    var detailBody = document.getElementById('slotDetailBody');
    var detailClose = document.getElementById('slotDetailClose');

    function toMinutes(hhmm){
      var p = hhmm.split(':');
      return parseInt(p[0],10) * 60 + parseInt(p[1],10);
    }

    function refreshDisabledHalfHours(){
      if(!slotTimelineBox) return;
      var allRows = Array.from(slotTimelineBox.querySelectorAll('.timeline-hour-item'));
      allRows.forEach(function(row){ row.classList.remove('disabled'); row.classList.remove('occupied'); var cb = row.querySelector('input[type="checkbox"]'); if(cb){ cb.disabled = false; } });

      allRows.forEach(function(row){
        var cb = row.querySelector('input[type="checkbox"]');
        if(!cb) return;
        var time = row.getAttribute('data-time');
        if(occupiedSlotTimes.has(time) && !cb.checked){
          cb.disabled = true;
          row.classList.add('occupied');
        }
      });

      var selected = allRows
        .map(function(row){
          var cb = row.querySelector('input[type="checkbox"]');
          return cb && cb.checked ? row.getAttribute('data-time') : null;
        })
        .filter(Boolean)
        .map(toMinutes);

      allRows.forEach(function(row){
        var cb = row.querySelector('input[type="checkbox"]');
        if(!cb || cb.checked || row.classList.contains('occupied')) return;
        var cur = toMinutes(row.getAttribute('data-time'));
        var conflict = selected.some(function(sel){ return Math.abs(sel - cur) < 60; });
        if(conflict){
          cb.disabled = true;
          row.classList.add('disabled');
        }
      });
    }

    async function fetchOccupiedForSchedule(){
      if(!slotTimelineBox || !fecha || !fecha.value || !slotEncargado || !slotEncargado.value){
        occupiedSlotTimes = new Set();
        refreshDisabledHalfHours();
        return;
      }
      try {
        var url = 'admin_timeline_occupied.php?kind=horario&date=' + encodeURIComponent(fecha.value) + '&id_usuario=' + encodeURIComponent(slotEncargado.value);
        var res = await fetch(url);
        var data = await res.json();
        var occ = (data && data.occupiedTimes) ? data.occupiedTimes : [];
        occupiedSlotTimes = new Set(occ.map(function(t){ return String(t).slice(0,2) + ':00'; }));
      } catch (e) {
        occupiedSlotTimes = new Set();
      }
      refreshDisabledHalfHours();
    }

    function openSlotDetail(btn){
      if(!detailModal || !detailTitle || !detailBody){ return; }
      var date = btn.getAttribute('data-date') || '-';
      var time = btn.getAttribute('data-time') || '-';
      var state = btn.getAttribute('data-state') || 'vacio';
      var raw = btn.getAttribute('data-cell') || '{}';
      var cell;
      try { cell = JSON.parse(raw); } catch (e) { cell = {}; }
      var items = Array.isArray(cell.items) ? cell.items : [];
      detailTitle.textContent = 'Horario ' + date + ' ' + time;
      var html = '<p><strong>Estado:</strong> ' + state + '</p>';
      if(items.length === 0){
        html += '<p class="text-muted">No hay horario definido para esta hora.</p>';
      } else {
        html += '<ul>';
        items.forEach(function(it){
          html += '<li>' + (it.encargado || 'Encargado') + ' (' + (it.hora_inicio || '-') + ' - ' + (it.hora_fin || '-') + ')';
          if(state !== 'ocupada' && it.id_horario){
            html += ' <a href="admin.php?page=horarios&action=delete_horario&id=' + encodeURIComponent(it.id_horario) + '" onclick="return confirm(\'Eliminar este horario?\');">Borrar</a>';
          }
          html += '</li>';
        });
        html += '</ul>';
      }
      if(state === 'ocupada'){
        html += '<p class="text-danger">Esta hora está ocupada, no se puede borrar.</p>';
      }
      detailBody.innerHTML = html;
      detailModal.style.display = 'flex';
    }

    function bindMiniView(container, listBox){
      if(!container || !listBox) return;
      container.querySelectorAll('.mini-btn').forEach(function(btn){
        btn.addEventListener('click', function(){
          container.querySelectorAll('.mini-btn').forEach(function(b){ b.classList.remove('active'); });
          btn.classList.add('active');
          var filter = btn.getAttribute('data-filter');
          listBox.querySelectorAll('.timeline-hour-item').forEach(function(item){
            var grp = item.getAttribute('data-group');
            item.style.display = (filter === 'all' || grp === filter) ? '' : 'none';
          });
        });
      });
    }

    bindMiniView(slotMiniView, slotTimelineBox);
    if(slotTimelineBox){
      slotTimelineBox.querySelectorAll('input[type="checkbox"]').forEach(function(cb){
        cb.addEventListener('change', refreshDisabledHalfHours);
      });
    }
    if(fecha){ fecha.addEventListener('change', fetchOccupiedForSchedule); }
    if(slotEncargado){ slotEncargado.addEventListener('change', fetchOccupiedForSchedule); }

    function setTimelineMode(enabled){
      if(!timelineWrap || !startWrap || !endWrap) return;
      timelineWrap.style.display = enabled ? 'block' : 'none';
      startWrap.style.display = enabled ? 'none' : 'block';
      endWrap.style.display = enabled ? 'none' : 'block';
      inicio.required = !enabled;
      fin.required = !enabled;
    }

    openBtn.addEventListener('click', function(){
      title.textContent = 'Crear horario';
      action.value='create_horario';
      sid.value='';
      fecha.value='';
      inicio.value='09:00';
      fin.value='10:00';
      document.querySelectorAll('#slotTimelineBox input[type="checkbox"]').forEach(function(cb){ cb.checked = false; });
      setTimelineMode(!!timelineWrap);
      fetchOccupiedForSchedule();
      modal.style.display='flex';
    });
    cancelBtn.addEventListener('click', function(){ modal.style.display='none'; });
    document.querySelectorAll('.editSlot').forEach(function(el){ el.addEventListener('click', function(){ title.textContent='Editar horario'; action.value='edit_horario'; sid.value=el.getAttribute('data-id'); fecha.value=el.getAttribute('data-fecha'); inicio.value=el.getAttribute('data-inicio'); fin.value=el.getAttribute('data-fin'); setTimelineMode(false); modal.style.display='flex'; }); });
    document.querySelectorAll('.open-slot-detail').forEach(function(el){
      el.addEventListener('click', function(){ openSlotDetail(el); });
    });
    if(detailClose && detailModal){
      detailClose.addEventListener('click', function(){ detailModal.style.display = 'none'; });
      detailModal.addEventListener('click', function(e){ if(e.target === detailModal){ detailModal.style.display = 'none'; } });
    }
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
        <div class="mb-2">
          <label>Justificacion (obligatoria si se reagenda)</label>
          <textarea name="justificacion" id="modal_justificacion" class="form-control" rows="2" maxlength="1000" placeholder="Escribe la justificacion para el estudiante"></textarea>
        </div>
        <div class="form-row d-flex" style="gap:8px;flex-wrap:wrap;margin-bottom:10px;">
          <div style="flex:1 1 40%;min-width:120px;">
            <label>Fecha</label>
            <input type="text" id="modal_date" class="form-control" placeholder="Selecciona fecha">
          </div>
          <div style="flex:1 1 52%;min-width:220px;">
            <label>Hora (línea de tiempo)</label>
            <div class="timeline-mini-view" id="citaMiniView">
              <button type="button" class="mini-btn active" data-filter="all">Todo</button>
              <button type="button" class="mini-btn" data-filter="morning">Mañana</button>
              <button type="button" class="mini-btn" data-filter="afternoon">Tarde</button>
              <button type="button" class="mini-btn" data-filter="evening">Noche</button>
            </div>
            <div class="timeline-picker-box" id="citaTimeTimeline">
              <?php for($h=7;$h<=20;$h++):
                $hh = str_pad((string)$h,2,'0',STR_PAD_LEFT);
                $val = $hh . ':00';
                $hInt = intval($h);
                if($hInt < 12){ $grp = 'morning'; }
                elseif($hInt < 18){ $grp = 'afternoon'; }
                else { $grp = 'evening'; }
              ?>
              <label class="timeline-hour-item" data-time="<?php echo $val; ?>" data-group="<?php echo $grp; ?>"><input type="radio" name="cita_time" value="<?php echo $val; ?>"> <?php echo $val; ?></label>
              <?php endfor; ?>
            </div>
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

  <div id="cancelByStaffModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);align-items:center;justify-content:center;z-index:9999;">
    <div style="background:#fff;padding:20px;border-radius:10px;max-width:520px;width:100%;box-shadow:0 12px 40px rgba(0,0,0,0.2);">
      <h5 class="mb-3">Cancelar cita con justificacion</h5>
      <form method="post" action="cancel_by_staff.php" id="cancelByStaffForm">
        <input type="hidden" name="id" id="cancelByStaffId" value="">
        <div class="mb-3">
          <label>Justificacion</label>
          <textarea name="justificacion" class="form-control" rows="3" required maxlength="1000" placeholder="Motivo de cancelacion para el estudiante"></textarea>
        </div>
        <div class="text-right">
          <button type="button" id="cancelByStaffClose" class="btn btn-secondary">Cerrar</button>
          <button type="submit" class="btn btn-danger">Cancelar cita</button>
        </div>
      </form>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <script>
  (function(){
    var modal = document.getElementById('dateModal');
    var modalId = document.getElementById('modal_id');
    var modalDate = document.getElementById('modal_date');
    var modalHidden = document.getElementById('modal_fecha_cita');
    var slotDate = document.getElementById('slot_fecha');
    var modalJust = document.getElementById('modal_justificacion');
    var citaMiniView = document.getElementById('citaMiniView');
    var citaTimeTimeline = document.getElementById('citaTimeTimeline');
    var citaOccupiedTimes = new Set();
    var cancelByStaffModal = document.getElementById('cancelByStaffModal');
    var cancelByStaffId = document.getElementById('cancelByStaffId');
    var cancelByStaffClose = document.getElementById('cancelByStaffClose');

    var modalPicker = flatpickr(modalDate, {
      dateFormat: 'Y-m-d',
      minDate: 'today',
      locale: { firstDayOfWeek: 1 },
      onChange: function(){ fetchCitaOccupiedTimes(); }
    });

    if(slotDate){
      flatpickr(slotDate, {
        dateFormat: 'Y-m-d',
        minDate: 'today',
        locale: { firstDayOfWeek: 1 },
        onChange: function(){
          var changeEvent = new Event('change');
          slotDate.dispatchEvent(changeEvent);
        }
      });
    }

    if(citaMiniView && citaTimeTimeline){
      citaMiniView.querySelectorAll('.mini-btn').forEach(function(btn){
        btn.addEventListener('click', function(){
          citaMiniView.querySelectorAll('.mini-btn').forEach(function(b){ b.classList.remove('active'); });
          btn.classList.add('active');
          var filter = btn.getAttribute('data-filter');
          citaTimeTimeline.querySelectorAll('.timeline-hour-item').forEach(function(item){
            var grp = item.getAttribute('data-group');
            item.style.display = (filter === 'all' || grp === filter) ? '' : 'none';
          });
        });
      });
    }

    function applyCitaOccupiedStyles(){
      if(!citaTimeTimeline) return;
      citaTimeTimeline.querySelectorAll('.timeline-hour-item').forEach(function(item){
        var radio = item.querySelector('input[type="radio"]');
        var time = item.getAttribute('data-time');
        item.classList.remove('occupied');
        if(!radio) return;
        radio.disabled = false;
        if(citaOccupiedTimes.has(time) && !radio.checked){
          radio.disabled = true;
          item.classList.add('occupied');
        }
      });
    }

    async function fetchCitaOccupiedTimes(){
      var d = modalDate.value;
      if(!d){
        citaOccupiedTimes = new Set();
        applyCitaOccupiedStyles();
        return;
      }
      var excludeId = modalId && modalId.value ? modalId.value : '';
      try {
        var url = 'admin_timeline_occupied.php?kind=cita&date=' + encodeURIComponent(d) + '&exclude_id=' + encodeURIComponent(excludeId);
        var res = await fetch(url);
        var data = await res.json();
        var occ = (data && data.occupiedTimes) ? data.occupiedTimes : [];
        citaOccupiedTimes = new Set(occ.map(function(t){ return String(t).slice(0,2) + ':00'; }));
      } catch (e) {
        citaOccupiedTimes = new Set();
      }
      applyCitaOccupiedStyles();
    }

    if(modalDate){
      modalDate.addEventListener('change', fetchCitaOccupiedTimes);
    }

    function openModal(id, fecha){
      modal.style.display = 'flex';
      modalId.value = id;
      if(modalJust){ modalJust.value = ''; }
      document.querySelectorAll('input[name="cita_time"]').forEach(function(r){ r.checked = false; });
      if(fecha){
        var d = new Date(fecha);
        if(!isNaN(d.getTime())){
          var yyyy = d.getFullYear();
          var mm = ('0'+(d.getMonth()+1)).slice(-2);
          var dd = ('0'+d.getDate()).slice(-2);
          var hh = ('0'+d.getHours()).slice(-2);
          var mi = ('0'+d.getMinutes()).slice(-2);
          modalDate.value = yyyy + '-' + mm + '-' + dd;
          modalPicker.setDate(modalDate.value, true, 'Y-m-d');
          var chosen = hh + ':' + mi;
          var exact = document.querySelector('input[name="cita_time"][value="' + chosen + '"]');
          if(!exact){
            exact = document.querySelector('input[name="cita_time"][value="' + hh + ':00"]');
          }
          if(exact){ exact.checked = true; }
          fetchCitaOccupiedTimes();
        } else {
          modalDate.value = '';
          modalPicker.clear();
          fetchCitaOccupiedTimes();
        }
      } else {
        modalDate.value = '';
        modalPicker.clear();
        fetchCitaOccupiedTimes();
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
      var selected = document.querySelector('input[name="cita_time"]:checked');
      if(!selected){
        e.preventDefault();
        alert('Selecciona una hora en la linea de tiempo.');
        return;
      }
      var parts = selected.value.split(':');
      var hh = parts[0] || '09';
      var mi = parts[1] || '00';
      modalHidden.value = d + 'T' + hh + ':' + mi;
    });

    modal.addEventListener('click', function(e){ if(e.target === modal) closeModal(); });

    document.querySelectorAll('.open-cancel-modal').forEach(function(el){
      el.addEventListener('click', function(e){
        e.preventDefault();
        if(!cancelByStaffModal || !cancelByStaffId) return;
        cancelByStaffId.value = el.getAttribute('data-id');
        cancelByStaffModal.style.display = 'flex';
      });
    });
    if(cancelByStaffClose && cancelByStaffModal){
      cancelByStaffClose.addEventListener('click', function(){ cancelByStaffModal.style.display = 'none'; });
      cancelByStaffModal.addEventListener('click', function(e){ if(e.target === cancelByStaffModal){ cancelByStaffModal.style.display = 'none'; } });
    }
  })();
  </script>

  <?php if($page === 'dashboard'): ?>
  <script>
  (function(){
    var refs = {
      from: document.getElementById('analyticsFrom'),
      to: document.getElementById('analyticsTo'),
      btn: document.getElementById('loadAnalytics')
    };
    if(!refs.from || !refs.to || !refs.btn){ return; }

    var today = new Date();
    var toStr = today.toISOString().slice(0,10);
    var fromDate = new Date(today.getTime() - (30 * 24 * 3600 * 1000));
    var fromStr = fromDate.toISOString().slice(0,10);
    refs.from.value = fromStr;
    refs.to.value = toStr;

    var chartStatus, chartEnc, chartOcc, chartTrend;

    function renderChart(ctxId, type, labels, data, label, oldChart){
      var ctx = document.getElementById(ctxId);
      if(!ctx){ return null; }
      if(oldChart){ oldChart.destroy(); }
      return new Chart(ctx, {
        type: type,
        data: { labels: labels, datasets: [{ label: label, data: data, backgroundColor: ['#0f7c59','#f2b134','#d9534f','#5b7cfa','#35a2eb'], borderWidth: 1 }] },
        options: { responsive: true, maintainAspectRatio: true }
      });
    }

    async function loadAnalytics(){
      var url = 'admin_analytics.php?from=' + encodeURIComponent(refs.from.value) + '&to=' + encodeURIComponent(refs.to.value);
      try {
        var res = await fetch(url);
        var data = await res.json();
        var stLabels = (data.byStatus || []).map(function(x){ return x.label; });
        var stData = (data.byStatus || []).map(function(x){ return parseInt(x.total || 0, 10); });
        chartStatus = renderChart('chartStatus', 'doughnut', stLabels, stData, 'Citas', chartStatus);

        var eLabels = (data.byEncargado || []).map(function(x){ return x.label; });
        var eData = (data.byEncargado || []).map(function(x){ return parseInt(x.total || 0, 10); });
        chartEnc = renderChart('chartEncargado', 'bar', eLabels, eData, 'Citas', chartEnc);

        var oLabels = (data.occupancy || []).map(function(x){ return x.label; });
        var oData = (data.occupancy || []).map(function(x){
          var total = parseInt(x.total_horarios || 0, 10);
          var used = parseInt(x.ocupados || 0, 10);
          if(total <= 0){ return 0; }
          return Math.round((used / total) * 100);
        });
        chartOcc = renderChart('chartOccupancy', 'line', oLabels, oData, 'Ocupacion %', chartOcc);

        var tLabels = (data.timeline || []).map(function(x){ return x.label; });
        var tData = (data.timeline || []).map(function(x){ return parseInt(x.total || 0, 10); });
        chartTrend = renderChart('chartTrend', 'line', tLabels, tData, 'Citas', chartTrend);
      } catch (e) {
        alert('No fue posible cargar las graficas.');
      }
    }

    refs.btn.addEventListener('click', loadAnalytics);
    loadAnalytics();
  })();
  </script>
  <?php endif; ?>
</body>
</html>
