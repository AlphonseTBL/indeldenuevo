<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/appointment_utils.php';

// Autenticación: iniciar sesión y proteger acceso al panel
if(session_status() === PHP_SESSION_NONE) session_start();
if(empty($_SESSION['user_id'])){
  redirect_to_external_login();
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
  $allowedPages = ['dashboard', 'citas', 'horarios', 'avisos'];
  if(!in_array($page, $allowedPages, true)){
    $page = 'citas';
  }
}

if($page === 'students'){
  $page = 'users';
}

$whoStmt = $mysqli->prepare("SELECT COALESCE(NULLIF(nombre_completo, ''), correo) AS etiqueta FROM usuarios WHERE id_usuario = ? LIMIT 1");
$whoStmt->bind_param('i', $currentUserId);
$whoStmt->execute();
$whoRow = $whoStmt->get_result()->fetch_assoc();
if($whoRow && !empty($whoRow['etiqueta'])){
  $currentUserLabel = $whoRow['etiqueta'];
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
    if($form_action === 'create' || $form_action === 'edit'){
      $isCreate = ($form_action === 'create');
      $id_usuario = $isCreate ? 0 : intval($_POST['id_usuario'] ?? 0);
      $nombre_completo = trim($_POST['nombre_completo'] ?? '');
      $correo = trim($_POST['correo'] ?? '');
      $telefono = trim($_POST['telefono'] ?? '');
      $matricula = trim($_POST['matricula'] ?? '');
      $password = $_POST['password'] ?? '';
      $id_departamento = (isset($_POST['id_departamento']) && $_POST['id_departamento'] !== '') ? intval($_POST['id_departamento']) : null;
      $rol = in_array($_POST['rol'] ?? '', ['admin','encargado','alumnos'], true) ? $_POST['rol'] : 'encargado';

      if($rol === 'alumnos'){
        $id_departamento = null;
      } else {
        $matricula = null;
      }

      if(!$isCreate && $id_usuario <= 0){
        $user_error = 'Usuario inválido.';
      } elseif($nombre_completo === '' || $correo === ''){
        $user_error = 'Nombre completo y correo son obligatorios.';
      } elseif($isCreate && $password === ''){
        $user_error = 'La contraseña es obligatoria al crear.';
      } elseif($rol === 'alumnos' && $matricula === ''){
        $user_error = 'La matrícula es obligatoria para usuarios con rol alumnos.';
      } else {
        $sqlCorreo = $isCreate
          ? "SELECT id_usuario FROM usuarios WHERE correo = ? LIMIT 1"
          : "SELECT id_usuario FROM usuarios WHERE correo = ? AND id_usuario != ? LIMIT 1";
        $chkCorreo = $mysqli->prepare($sqlCorreo);
        if($isCreate){
          $chkCorreo->bind_param('s', $correo);
        } else {
          $chkCorreo->bind_param('si', $correo, $id_usuario);
        }
        $chkCorreo->execute();
        $chkCorreo->store_result();
        if($chkCorreo->num_rows > 0){
          $user_error = 'El correo ya está en uso por otro usuario.';
        }

        if(empty($user_error) && $rol === 'alumnos'){
          $sqlMat = $isCreate
            ? "SELECT id_usuario FROM usuarios WHERE matricula = ? LIMIT 1"
            : "SELECT id_usuario FROM usuarios WHERE matricula = ? AND id_usuario != ? LIMIT 1";
          $chkMat = $mysqli->prepare($sqlMat);
          if($isCreate){
            $chkMat->bind_param('s', $matricula);
          } else {
            $chkMat->bind_param('si', $matricula, $id_usuario);
          }
          $chkMat->execute();
          $chkMat->store_result();
          if($chkMat->num_rows > 0){
            $user_error = 'La matrícula ya está vinculada a otro usuario.';
          }
        }

        if(empty($user_error)){
          $mysqli->begin_transaction();
          try {
            if($isCreate){
              $hash = password_hash($password, PASSWORD_DEFAULT);
              $ins = $mysqli->prepare("INSERT INTO usuarios (nombre_completo, matricula, correo, telefono, password_hash, id_departamento, rol) VALUES (?,?,?,?,?,?,?)");
              $ins->bind_param('sssssis', $nombre_completo, $matricula, $correo, $telefono, $hash, $id_departamento, $rol);
              if(!$ins->execute()){
                throw new Exception('No se pudo crear el usuario.');
              }
            } else {
              if($password !== ''){
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $up = $mysqli->prepare("UPDATE usuarios SET nombre_completo=?, matricula=?, correo=?, telefono=?, password_hash=?, id_departamento=?, rol=? WHERE id_usuario=?");
                $up->bind_param('sssssisi', $nombre_completo, $matricula, $correo, $telefono, $hash, $id_departamento, $rol, $id_usuario);
              } else {
                $up = $mysqli->prepare("UPDATE usuarios SET nombre_completo=?, matricula=?, correo=?, telefono=?, id_departamento=?, rol=? WHERE id_usuario=?");
                $up->bind_param('ssssisi', $nombre_completo, $matricula, $correo, $telefono, $id_departamento, $rol, $id_usuario);
              }
              if(!$up->execute()){
                throw new Exception('No se pudo actualizar el usuario.');
              }
            }

            $mysqli->commit();
          } catch (Throwable $e) {
            $mysqli->rollback();
            $user_error = 'Error al guardar usuario: ' . $e->getMessage();
          }
        }
      }
    }
    if(empty($user_error)){
      header('Location: admin.php?page=users'); exit;
    }
  }

  // Obtener lista y departamentos
  $usersRes = $mysqli->query("SELECT u.id_usuario,u.nombre_completo,u.matricula,u.correo,u.telefono,u.id_departamento,u.rol,d.nombre_area FROM usuarios u LEFT JOIN departamentos d ON u.id_departamento = d.id_departamento ORDER BY u.id_usuario DESC");
  $depRes = $mysqli->query("SELECT id_departamento,nombre_area FROM departamentos ORDER BY nombre_area");

}

// Seccion avisos: admin y encargado gestionan publicaciones para alumnos
if($page === 'avisos'){
  $notice_error = '';
  $notice_success = '';
  $notice_edit = null;
  $noticeRows = [];
  $listRes = null;
  $noticeTablesReady = true;
  $uploadsBaseRel = 'uploads/avisos';
  $uploadsBaseAbs = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'avisos';

  if(!is_dir($uploadsBaseAbs)){
    @mkdir($uploadsBaseAbs, 0755, true);
  }

  $tblPosts = $mysqli->query("SHOW TABLES LIKE 'avisos_posts'");
  $tblSeen = $mysqli->query("SHOW TABLES LIKE 'avisos_vistos'");
  if(!$tblPosts || $tblPosts->num_rows === 0 || !$tblSeen || $tblSeen->num_rows === 0){
    $noticeTablesReady = false;
    $notice_error = 'El modulo de avisos requiere migracion de base de datos. Ejecuta SQLPsico/BaseDeDatos.sql para crear avisos_posts y avisos_vistos.';
  }
  if($tblPosts){
    $tblPosts->free();
  }
  if($tblSeen){
    $tblSeen->free();
  }

  if($noticeTablesReady && isset($_GET['notice_ok'])){
    $ok = $_GET['notice_ok'];
    if($ok === 'saved'){
      $notice_success = 'Aviso guardado correctamente.';
    } elseif($ok === 'deleted'){
      $notice_success = 'Aviso eliminado correctamente.';
    } elseif($ok === 'state'){
      $notice_success = 'Estado del aviso actualizado.';
    }
  }

  if($noticeTablesReady && isset($_GET['action'], $_GET['id_aviso'])){
    $noticeAction = $_GET['action'];
    $noticeId = intval($_GET['id_aviso']);
    if($noticeId > 0 && in_array($noticeAction, ['delete_notice', 'publish_notice', 'unpublish_notice'], true)){
      if($currentUserRole === 'encargado'){
        $targetStmt = $mysqli->prepare("SELECT id_aviso, imagen_path FROM avisos_posts WHERE id_aviso = ? AND id_autor = ? LIMIT 1");
        $targetStmt->bind_param('ii', $noticeId, $currentUserId);
      } else {
        $targetStmt = $mysqli->prepare("SELECT id_aviso, imagen_path FROM avisos_posts WHERE id_aviso = ? LIMIT 1");
        $targetStmt->bind_param('i', $noticeId);
      }
      $targetStmt->execute();
      $targetRow = $targetStmt->get_result()->fetch_assoc();

      if(!$targetRow){
        $notice_error = 'Aviso no encontrado o no autorizado.';
      } else {
        if($noticeAction === 'delete_notice'){
          if($currentUserRole === 'encargado'){
            $delStmt = $mysqli->prepare("DELETE FROM avisos_posts WHERE id_aviso = ? AND id_autor = ?");
            $delStmt->bind_param('ii', $noticeId, $currentUserId);
          } else {
            $delStmt = $mysqli->prepare("DELETE FROM avisos_posts WHERE id_aviso = ?");
            $delStmt->bind_param('i', $noticeId);
          }
          if($delStmt->execute()){
            $oldPath = trim((string)($targetRow['imagen_path'] ?? ''));
            if($oldPath !== '' && strpos($oldPath, $uploadsBaseRel . '/') === 0){
              $oldAbs = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldPath);
              if(is_file($oldAbs)){
                @unlink($oldAbs);
              }
            }
            header('Location: admin.php?page=avisos&notice_ok=deleted');
            exit;
          }
          $notice_error = 'No se pudo eliminar el aviso.';
        } else {
          $newState = ($noticeAction === 'publish_notice') ? 'publicado' : 'borrador';
          if($currentUserRole === 'encargado'){
            $stateStmt = $mysqli->prepare("UPDATE avisos_posts SET estado = ?, published_at = CASE WHEN ? = 'publicado' THEN COALESCE(published_at, NOW()) ELSE NULL END WHERE id_aviso = ? AND id_autor = ?");
            $stateStmt->bind_param('ssii', $newState, $newState, $noticeId, $currentUserId);
          } else {
            $stateStmt = $mysqli->prepare("UPDATE avisos_posts SET estado = ?, published_at = CASE WHEN ? = 'publicado' THEN COALESCE(published_at, NOW()) ELSE NULL END WHERE id_aviso = ?");
            $stateStmt->bind_param('ssi', $newState, $newState, $noticeId);
          }
          if($stateStmt->execute()){
            header('Location: admin.php?page=avisos&notice_ok=state');
            exit;
          }
          $notice_error = 'No se pudo actualizar el estado del aviso.';
        }
      }
    }
  }

  if($noticeTablesReady && $_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['form_action'] ?? '') === 'save_notice')){
    $noticeId = intval($_POST['id_aviso'] ?? 0);
    $title = trim($_POST['titulo'] ?? '');
    $content = trim($_POST['contenido'] ?? '');
    $state = in_array($_POST['estado'] ?? '', ['borrador', 'publicado'], true) ? $_POST['estado'] : 'borrador';
    $removeImage = (($_POST['remove_image'] ?? '') === '1');
    $existing = null;
    $imagePathFinal = null;
    $oldImageForDelete = '';

    if($title === ''){
      $notice_error = 'El titulo del aviso es obligatorio.';
    }

    if(empty($notice_error) && $noticeId > 0){
      if($currentUserRole === 'encargado'){
        $editStmt = $mysqli->prepare("SELECT id_aviso, imagen_path FROM avisos_posts WHERE id_aviso = ? AND id_autor = ? LIMIT 1");
        $editStmt->bind_param('ii', $noticeId, $currentUserId);
      } else {
        $editStmt = $mysqli->prepare("SELECT id_aviso, imagen_path FROM avisos_posts WHERE id_aviso = ? LIMIT 1");
        $editStmt->bind_param('i', $noticeId);
      }
      $editStmt->execute();
      $existing = $editStmt->get_result()->fetch_assoc();
      if(!$existing){
        $notice_error = 'El aviso a editar no existe o no tienes permiso.';
      }
    }

    if($existing){
      $imagePathFinal = trim((string)($existing['imagen_path'] ?? ''));
      if($removeImage && $imagePathFinal !== ''){
        $oldImageForDelete = $imagePathFinal;
        $imagePathFinal = null;
      }
    }

    $uploadedImagePath = '';
    if(empty($notice_error) && isset($_FILES['imagen']) && is_array($_FILES['imagen']) && ($_FILES['imagen']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE){
      $uploadErr = $_FILES['imagen']['error'] ?? UPLOAD_ERR_NO_FILE;
      if($uploadErr !== UPLOAD_ERR_OK){
        $notice_error = 'No se pudo subir la imagen seleccionada.';
      } else {
        $tmpName = $_FILES['imagen']['tmp_name'] ?? '';
        $size = intval($_FILES['imagen']['size'] ?? 0);
        if($size <= 0 || $size > (5 * 1024 * 1024)){
          $notice_error = 'La imagen debe pesar maximo 5MB.';
        } else {
          $finfo = finfo_open(FILEINFO_MIME_TYPE);
          $mime = $finfo ? finfo_file($finfo, $tmpName) : '';
          if($finfo){
            finfo_close($finfo);
          }
          $allowedMimes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
          ];
          if(!isset($allowedMimes[$mime])){
            $notice_error = 'Formato de imagen no permitido. Usa JPG, PNG, WEBP o GIF.';
          } elseif(!is_uploaded_file($tmpName)){
            $notice_error = 'Archivo de imagen invalido.';
          } else {
            try {
              $randomPart = bin2hex(random_bytes(6));
            } catch (Throwable $e) {
              $randomPart = substr(md5(uniqid('', true)), 0, 12);
            }
            $fileName = 'aviso_' . date('Ymd_His') . '_' . $randomPart . '.' . $allowedMimes[$mime];
            $destAbs = $uploadsBaseAbs . DIRECTORY_SEPARATOR . $fileName;
            if(!@move_uploaded_file($tmpName, $destAbs)){
              $notice_error = 'No fue posible guardar la imagen en el servidor.';
            } else {
              $uploadedImagePath = $uploadsBaseRel . '/' . $fileName;
            }
          }
        }
      }
    }

    if(empty($notice_error)){
      if($uploadedImagePath !== ''){
        if(!empty($imagePathFinal) && $imagePathFinal !== $uploadedImagePath){
          $oldImageForDelete = $imagePathFinal;
        }
        $imagePathFinal = $uploadedImagePath;
      }

      if($noticeId > 0){
        if($currentUserRole === 'encargado'){
          $saveStmt = $mysqli->prepare("UPDATE avisos_posts SET titulo = ?, contenido = ?, imagen_path = ?, estado = ?, published_at = CASE WHEN ? = 'publicado' THEN COALESCE(published_at, NOW()) ELSE NULL END, updated_at = NOW() WHERE id_aviso = ? AND id_autor = ?");
          $saveStmt->bind_param('sssssii', $title, $content, $imagePathFinal, $state, $state, $noticeId, $currentUserId);
        } else {
          $saveStmt = $mysqli->prepare("UPDATE avisos_posts SET titulo = ?, contenido = ?, imagen_path = ?, estado = ?, published_at = CASE WHEN ? = 'publicado' THEN COALESCE(published_at, NOW()) ELSE NULL END, updated_at = NOW() WHERE id_aviso = ?");
          $saveStmt->bind_param('sssssi', $title, $content, $imagePathFinal, $state, $state, $noticeId);
        }
      } else {
        $authorId = $currentUserId;
        $publishedAt = ($state === 'publicado') ? date('Y-m-d H:i:s') : null;
        $saveStmt = $mysqli->prepare("INSERT INTO avisos_posts (id_autor, titulo, contenido, imagen_path, estado, published_at) VALUES (?,?,?,?,?,?)");
        $saveStmt->bind_param('isssss', $authorId, $title, $content, $imagePathFinal, $state, $publishedAt);
      }

      if($saveStmt->execute()){
        if($oldImageForDelete !== '' && strpos($oldImageForDelete, $uploadsBaseRel . '/') === 0){
          $oldAbs = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldImageForDelete);
          if(is_file($oldAbs)){
            @unlink($oldAbs);
          }
        }
        header('Location: admin.php?page=avisos&notice_ok=saved');
        exit;
      }
      $notice_error = 'No se pudo guardar el aviso.';
    }
  }

  if($noticeTablesReady && isset($_GET['edit_aviso'])){
    $editId = intval($_GET['edit_aviso']);
    if($editId > 0){
      if($currentUserRole === 'encargado'){
        $editLoad = $mysqli->prepare("SELECT * FROM avisos_posts WHERE id_aviso = ? AND id_autor = ? LIMIT 1");
        $editLoad->bind_param('ii', $editId, $currentUserId);
      } else {
        $editLoad = $mysqli->prepare("SELECT * FROM avisos_posts WHERE id_aviso = ? LIMIT 1");
        $editLoad->bind_param('i', $editId);
      }
      $editLoad->execute();
      $notice_edit = $editLoad->get_result()->fetch_assoc();
      if(!$notice_edit){
        $notice_error = 'No se pudo cargar el aviso para editar.';
      }
    }
  }

  if($noticeTablesReady && $currentUserRole === 'encargado'){
    $listStmt = $mysqli->prepare("SELECT n.*, COALESCE(NULLIF(u.nombre_completo, ''), u.correo) AS autor_label FROM avisos_posts n JOIN usuarios u ON u.id_usuario = n.id_autor WHERE n.id_autor = ? ORDER BY COALESCE(n.published_at, n.created_at) DESC, n.id_aviso DESC");
    $listStmt->bind_param('i', $currentUserId);
    $listStmt->execute();
    $listRes = $listStmt->get_result();
  } elseif($noticeTablesReady) {
    $listRes = $mysqli->query("SELECT n.*, COALESCE(NULLIF(u.nombre_completo, ''), u.correo) AS autor_label FROM avisos_posts n JOIN usuarios u ON u.id_usuario = n.id_autor ORDER BY COALESCE(n.published_at, n.created_at) DESC, n.id_aviso DESC");
  }
  if($listRes){
    while($nRow = $listRes->fetch_assoc()){
      $noticeRows[] = $nRow;
    }
  }
}

// Sección horarios: encargados gestionan sus disponibilidades
if($page === 'horarios'){
  $user_id = intval($_SESSION['user_id']);
  $user_role = $_SESSION['user_role'] ?? '';
  $hor_success = '';

  if(isset($_GET['created'])){
    $createdCount = intval($_GET['created']);
    $skippedCount = intval($_GET['skipped'] ?? 0);
    if($createdCount > 0){
      $hor_success = 'Se crearon ' . $createdCount . ' horarios.';
      if($skippedCount > 0){
        $hor_success .= ' Se omitieron ' . $skippedCount . ' por traslape o duplicado.';
      }
    }
  }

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
    $hor_created = 0;
    $hor_skipped = 0;
    if($user_role === 'encargado') $enc = $user_id; // force owner

    if($fa === 'create_horario'){
      $selectedHours = $_POST['selected_hours'] ?? [];
      $weeklyFixed = (($user_role === 'encargado' || $user_role === 'admin')) && (($_POST['weekly_fixed'] ?? '') === '1');
      $weeklyMonths = intval($_POST['weekly_months'] ?? 3);
      if($weeklyMonths < 1){ $weeklyMonths = 1; }
      if($weeklyMonths > 12){ $weeklyMonths = 12; }

      if($weeklyFixed){
        if(!$fecha || !$enc){
          $hor_error = 'Fecha y encargado son obligatorios.';
        } else {
          $startDateObj = DateTime::createFromFormat('Y-m-d', $fecha);
          if(!$startDateObj || $startDateObj->format('Y-m-d') !== $fecha){
            $hor_error = 'Fecha invalida para crear horario.';
          } elseif(intval($startDateObj->format('N')) >= 6){
            $hor_error = 'La fecha base no puede ser sabado o domingo.';
          } else {
            $fixedWeekDaysRaw = $_POST['fixed_week_days'] ?? [];
            $fixedDayHoursRaw = $_POST['fixed_day_hours'] ?? [];
            $fixedWeekDays = [];

            if(!is_array($fixedWeekDaysRaw) || empty($fixedWeekDaysRaw)){
              $hor_error = 'Selecciona al menos un dia de la semana para el horario fijo.';
            } else {
              foreach($fixedWeekDaysRaw as $wd){
                $wd = intval($wd);
                if($wd >= 1 && $wd <= 5){
                  $fixedWeekDays[$wd] = true;
                }
              }
              if(empty($fixedWeekDays)){
                $hor_error = 'Selecciona al menos un dia habil (lunes a viernes).';
              }
            }

            $hoursByWeekday = [];
            if(empty($hor_error)){
              foreach(array_keys($fixedWeekDays) as $weekdayNum){
                $rawHours = [];
                if(is_array($fixedDayHoursRaw)){
                  if(isset($fixedDayHoursRaw[$weekdayNum]) && is_array($fixedDayHoursRaw[$weekdayNum])){
                    $rawHours = $fixedDayHoursRaw[$weekdayNum];
                  } elseif(isset($fixedDayHoursRaw[(string)$weekdayNum]) && is_array($fixedDayHoursRaw[(string)$weekdayNum])){
                    $rawHours = $fixedDayHoursRaw[(string)$weekdayNum];
                  }
                }

                $normalized = [];
                foreach($rawHours as $hour){
                  $hour = trim((string)$hour);
                  if(!preg_match('/^([01]\\d|2[0-3]):(00|30)$/', $hour)){
                    continue;
                  }
                  $normalized[] = $hour;
                }
                $normalized = array_values(array_unique($normalized));
                usort($normalized, function($a, $b){ return strcmp($a, $b); });

                if(empty($normalized)){
                  $hor_error = 'Cada dia seleccionado debe tener al menos una hora.';
                  break;
                }
                $hoursByWeekday[$weekdayNum] = $normalized;
              }
            }

            if(empty($hor_error)){
              $targetDates = [];
              $cursor = clone $startDateObj;
              $endDateObj = (clone $startDateObj)->modify('+' . $weeklyMonths . ' months');
              while($cursor <= $endDateObj){
                $weekday = intval($cursor->format('N'));
                if(isset($hoursByWeekday[$weekday])){
                  $targetDates[] = $cursor->format('Y-m-d');
                }
                $cursor->modify('+1 day');
              }

              if(empty($targetDates)){
                $hor_error = 'No hay fechas dentro del rango para los dias seleccionados.';
              } else {
                $ins = $mysqli->prepare("INSERT INTO horarios (id_usuario,fecha,hora_inicio,hora_fin,disponible) VALUES (?,?,?,?,1)");
                $ov = $mysqli->prepare("SELECT id_horario FROM horarios WHERE id_usuario = ? AND fecha = ? AND ? < hora_fin AND ? > hora_inicio LIMIT 1");
                $acceptedStartByDate = [];

                foreach($targetDates as $targetDate){
                  $w = intval((new DateTime($targetDate))->format('N'));
                  $dayHours = $hoursByWeekday[$w] ?? [];
                  if(!isset($acceptedStartByDate[$targetDate])){
                    $acceptedStartByDate[$targetDate] = [];
                  }

                  foreach($dayHours as $hour){
                    $startTs = strtotime($targetDate . ' ' . $hour . ':00');
                    if($startTs === false){
                      continue;
                    }

                    $overlapLocal = false;
                    foreach($acceptedStartByDate[$targetDate] as $prev){
                      if(abs($startTs - $prev) < 3600){
                        $overlapLocal = true;
                        break;
                      }
                    }
                    if($overlapLocal){
                      $hor_skipped++;
                      continue;
                    }

                    $horaIni = date('H:i:s', $startTs);
                    $horaFin = date('H:i:s', $startTs + 3600);

                    $ov->bind_param('isss', $enc, $targetDate, $horaIni, $horaFin);
                    $ov->execute();
                    $ov->store_result();
                    if($ov->num_rows > 0){
                      $ov->free_result();
                      $hor_skipped++;
                      continue;
                    }
                    $ov->free_result();

                    $ins->bind_param('isss', $enc, $targetDate, $horaIni, $horaFin);
                    if($ins->execute()){
                      $hor_created++;
                      $acceptedStartByDate[$targetDate][] = $startTs;
                    }
                  }
                }

                if($hor_created === 0){
                  $hor_error = 'No se crearon horarios: las horas seleccionadas ya existen o se traslapan en las fechas elegidas.';
                }
              }
            }
          }
        }
      } elseif(is_array($selectedHours) && count($selectedHours) > 0){
        if(!$fecha || !$enc){
          $hor_error = 'Fecha y encargado son obligatorios.';
        } else {
          $startDateObj = DateTime::createFromFormat('Y-m-d', $fecha);
          if(!$startDateObj || $startDateObj->format('Y-m-d') !== $fecha){
            $hor_error = 'Fecha invalida para crear horario.';
          } elseif(intval($startDateObj->format('N')) >= 6){
            $hor_error = 'No se pueden crear horarios en sabado o domingo.';
          } else {
            $targetDates = [];
            if($weeklyFixed){
              $cursor = clone $startDateObj;
              $endDateObj = (clone $startDateObj)->modify('+' . $weeklyMonths . ' months');
              while($cursor <= $endDateObj){
                $targetDates[] = $cursor->format('Y-m-d');
                $cursor->modify('+7 days');
              }
            } else {
              $targetDates[] = $fecha;
            }

            $ins = $mysqli->prepare("INSERT INTO horarios (id_usuario,fecha,hora_inicio,hora_fin,disponible) VALUES (?,?,?,?,1)");
            $ov = $mysqli->prepare("SELECT id_horario FROM horarios WHERE id_usuario = ? AND fecha = ? AND ? < hora_fin AND ? > hora_inicio LIMIT 1");
            $created = 0;
            $skippedOverlap = 0;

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
            if(empty($normalized)){
              $hor_error = 'No se detectaron horas validas para crear horarios.';
            }

            $acceptedStartByDate = [];
            foreach($targetDates as $targetDate){
              if(!isset($acceptedStartByDate[$targetDate])){
                $acceptedStartByDate[$targetDate] = [];
              }

              foreach($normalized as $hour){
                $startTs = strtotime($targetDate . ' ' . $hour . ':00');
                if($startTs === false){
                  continue;
                }

                $overlapLocal = false;
                foreach($acceptedStartByDate[$targetDate] as $prev){
                  if(abs($startTs - $prev) < 3600){
                    $overlapLocal = true;
                    break;
                  }
                }
                if($overlapLocal){
                  continue;
                }

                $horaIni = date('H:i:s', $startTs);
                $horaFin = date('H:i:s', $startTs + 3600);

                $ov->bind_param('isss', $enc, $targetDate, $horaIni, $horaFin);
                $ov->execute();
                $ov->store_result();
                if($ov->num_rows > 0){
                  $ov->free_result();
                  $skippedOverlap++;
                  continue;
                }
                $ov->free_result();

                $ins->bind_param('isss', $enc, $targetDate, $horaIni, $horaFin);
                if($ins->execute()){
                  $created++;
                  $acceptedStartByDate[$targetDate][] = $startTs;
                }
              }
            }

            if($created === 0){
              if($skippedOverlap > 0){
                $hor_error = 'No se crearon horarios: las horas seleccionadas ya existen o se traslapan en las fechas elegidas.';
              } else {
                $hor_error = 'No se pudieron crear horarios con la selección realizada.';
              }
            } else {
              $hor_created = $created;
              $hor_skipped = $skippedOverlap;
            }
          }
        }
      } else {
        if(!$fecha || !$hora_inicio || !$hora_fin){ $hor_error = 'Fecha, hora inicio y hora fin son obligatorios.'; }
        elseif((($dtFechaSimple = DateTime::createFromFormat('Y-m-d', $fecha)) === false) || $dtFechaSimple->format('Y-m-d') !== $fecha){ $hor_error = 'Fecha invalida para crear horario.'; }
        elseif(intval($dtFechaSimple->format('N')) >= 6){ $hor_error = 'No se pueden crear horarios en sabado o domingo.'; }
        elseif(strtotime($hora_inicio) >= strtotime($hora_fin)){ $hor_error = 'La hora inicio debe ser anterior a la hora fin.'; }
        else {
          $ins = $mysqli->prepare("INSERT INTO horarios (id_usuario,fecha,hora_inicio,hora_fin,disponible) VALUES (?,?,?,?,1)");
          $ins->bind_param('isss',$enc,$fecha,$hora_inicio,$hora_fin);
          if(!$ins->execute()) $hor_error = 'Error al crear horario.';
          else $hor_created = 1;
        }
      }
    } elseif($fa === 'edit_horario'){
      $hid = intval($_POST['id_horario'] ?? 0);
      if($hid <= 0 || !$fecha || !$hora_inicio || !$hora_fin){ $hor_error = 'Datos inválidos.'; }
      elseif((($dtFechaEdit = DateTime::createFromFormat('Y-m-d', $fecha)) === false) || $dtFechaEdit->format('Y-m-d') !== $fecha){ $hor_error = 'Fecha invalida para editar horario.'; }
      elseif(intval($dtFechaEdit->format('N')) >= 6){ $hor_error = 'No se pueden usar sabado o domingo en horarios.'; }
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
      if($fa === 'create_horario'){
        header('Location: admin.php?page=horarios&created=' . intval($hor_created) . '&skipped=' . intval($hor_skipped));
      } else {
        header('Location: admin.php?page=horarios');
      }
      exit;
    }
  }

  // Obtener encargados (si admin) y horarios visibles
  if($_SESSION['user_role'] === 'admin'){
    $encRes = $mysqli->query("SELECT u.id_usuario, COALESCE(NULLIF(u.nombre_completo, ''), u.correo) AS encargado_label FROM usuarios u WHERE u.rol = 'encargado' ORDER BY encargado_label");
    $horRes = $mysqli->query("SELECT h.*, COALESCE(NULLIF(u.nombre_completo, ''), u.correo) AS encargado FROM horarios h LEFT JOIN usuarios u ON h.id_usuario = u.id_usuario ORDER BY fecha DESC, hora_inicio ASC");
  } else {
    $encRes = null;
    $horRes = $mysqli->prepare("SELECT h.*, COALESCE(NULLIF(u.nombre_completo, ''), u.correo) AS encargado FROM horarios h LEFT JOIN usuarios u ON h.id_usuario = u.id_usuario WHERE h.id_usuario = ? ORDER BY fecha DESC, hora_inicio ASC");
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

  $dailyScheduleStats = [];
  foreach($slotMap as $dateKey => $line){
    $total = 0;
    $free = 0;
    foreach($timeSlots as $slotHour){
      $cell = $line[$slotHour] ?? ['state' => 'vacio'];
      $state = (string)($cell['state'] ?? 'vacio');
      if($state !== 'vacio'){
        $total++;
      }
      if($state === 'disponible'){
        $free++;
      }
    }

    if($total === 0){
      $status = 'gray';
    } elseif($free === 0){
      $status = 'red';
    } elseif($free <= 2){
      $status = 'yellow';
    } else {
      $status = 'green';
    }

    $dailyScheduleStats[$dateKey] = [
      'total' => $total,
      'free' => $free,
      'status' => $status,
    ];
  }


}

// Consulta de citas (se mantiene para la sección principal)
if($currentUserRole === 'encargado'){
  $sqlCitasEncargado = "SELECT c.id,c.info,c.fecha_cita,c.estatus,c.created_at,u.correo,u.telefono,u.nombre_completo,u.matricula
                       FROM citas c
                       JOIN usuarios u ON c.id_usuario = u.id_usuario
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
  $res = $mysqli->query("SELECT c.id,c.info,c.fecha_cita,c.estatus,c.created_at,u.correo,u.telefono,u.nombre_completo,u.matricula FROM citas c JOIN usuarios u ON c.id_usuario = u.id_usuario ORDER BY c.created_at DESC");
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
    .admin-sidebar .list-group-item{border-radius:12px;margin-bottom:8px;border:1px solid rgba(158,112,88,.35);font-weight:700;background:rgba(255,255,255,.82);color:#5a3f34}
    .admin-sidebar .list-group-item.active{background:linear-gradient(135deg,#dc7a54 0%,#e7a86f 100%);border-color:#d87f59;color:#fff}
    .admin-card{background:rgba(255,255,255,.88);border:1px solid rgba(158,112,88,.28);border-radius:20px;box-shadow:0 18px 50px rgba(80,52,40,.12);overflow:visible;backdrop-filter:none!important;-webkit-backdrop-filter:none!important}
    .admin-card .card-body{padding:1.25rem}
    .table{width:100%;border-collapse:collapse}
    .table th,.table td{padding:9px;border:1px solid rgba(153,114,94,.24);text-align:left;font-size:14px}
    .actions{display:flex;gap:8px;flex-wrap:wrap}
    .actions a{margin-right:0}
    .citas-footer{margin-top:14px}
    .schedule-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:8px}
    .schedule-toolbar{display:flex;gap:8px;flex-wrap:wrap}
    .schedule-note{margin-top:8px;padding:10px 12px;border:1px solid rgba(160,121,97,.28);border-radius:12px;background:rgba(255,247,238,.95);color:#6b4e43;font-weight:600}
    .schedule-calendar-wrap{margin-top:12px;border:1px solid rgba(160,121,97,.3);border-radius:16px;background:linear-gradient(180deg,rgba(255,251,246,.98) 0%,rgba(255,244,236,.98) 100%);padding:12px;box-shadow:inset 0 1px 0 rgba(255,255,255,.84)}
    .schedule-calendar-panel .flatpickr-calendar.inline{width:100%;max-width:none;border:0;border-radius:14px;box-shadow:none;background:transparent}
    .schedule-calendar-panel .flatpickr-rContainer,.schedule-calendar-panel .flatpickr-days,.schedule-calendar-panel .dayContainer{width:100%;min-width:100%;max-width:none}
    .schedule-calendar-panel .flatpickr-day{border-radius:10px;height:40px;line-height:40px;margin:2px 0;max-width:calc(100%/7);font-weight:700;color:#5b3f34;border-color:rgba(171,129,105,.24)}
    .schedule-calendar-panel .flatpickr-day.prevMonthDay,.schedule-calendar-panel .flatpickr-day.nextMonthDay{color:#bcaba0;opacity:.82}
    .schedule-calendar-panel .flatpickr-day.today{border-color:#d57e57;color:#9d5638}
    .schedule-calendar-panel .flatpickr-day.selected,.schedule-calendar-panel .flatpickr-day.startRange,.schedule-calendar-panel .flatpickr-day.endRange{background:linear-gradient(135deg,#dc7a54 0%,#e8ad6c 100%);border-color:transparent;color:#fff;box-shadow:0 10px 18px rgba(162,84,46,.24)}
    .schedule-calendar-panel .flatpickr-day.schedule-status-green:not(.selected):not(.today){background:#dff3e6;border-color:#b6deca;color:#2f6d45}
    .schedule-calendar-panel .flatpickr-day.schedule-status-yellow:not(.selected):not(.today){background:#fff3df;border-color:#f0d5a9;color:#80571f}
    .schedule-calendar-panel .flatpickr-day.schedule-status-red:not(.selected):not(.today){background:#ffe9e9;border-color:#efc4c4;color:#9c3d3d}
    .schedule-calendar-panel .flatpickr-day.schedule-status-gray:not(.selected):not(.today){background:#faf7f3;border-color:#efe5dc;color:#b5a59a}
    .schedule-calendar-panel .flatpickr-day.weekend-locked:not(.selected):not(.today){background:#f7f5f2;border-color:#ebe3dc;color:#b9ada2}
    .schedule-calendar-panel .flatpickr-day.weekend-locked.flatpickr-disabled{opacity:1;cursor:not-allowed}
    .schedule-legend{display:flex;gap:10px;flex-wrap:wrap;margin-top:10px}
    .schedule-legend-item{display:inline-flex;align-items:center;gap:6px;color:#6a5650;font-size:12px;font-weight:700}
    .schedule-dot{width:11px;height:11px;border-radius:999px;display:inline-block}
    .schedule-dot-green{background:#58a374}
    .schedule-dot-gray{background:#9f9b97}
    .schedule-dot-red{background:#cc6262}
    .schedule-dot-yellow{background:#d7a04f}
    .day-schedule-hour-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(94px,1fr));gap:8px;margin-bottom:10px}
    .day-hour-pill{border-radius:10px;padding:6px 8px;font-size:12px;font-weight:700;text-align:center;border:1px solid rgba(160,121,97,.34);background:#fff;color:#5b4640}
    .day-hour-pill.disponible{background:#e2f5e8;border-color:#bedfca;color:#2f6d45}
    .day-hour-pill.ocupada{background:#ffe9e9;border-color:#efc4c4;color:#9c3d3d}
    .day-hour-pill.asignada{background:#fff3df;border-color:#f0d5a9;color:#80571f}
    .day-hour-pill.vacio{background:#f2ece7;border-color:#dfd1c6;color:#917f73}
    .slot-detail-delete{display:inline-flex;align-items:center;justify-content:center;padding:2px 8px;border-radius:999px;border:1px solid rgba(191,89,89,.45);background:#fff1f1;color:#8d3131;font-size:11px;font-weight:700;text-decoration:none;vertical-align:middle}
    .slot-detail-delete:hover{background:#be5959;border-color:#be5959;color:#fff}
    .admin-nav{background:linear-gradient(120deg,rgba(106,58,40,.95) 0%,rgba(140,78,53,.95) 100%)!important;backdrop-filter:blur(10px)}
    .timeline-picker-box{border:1px solid rgba(163,127,104,.36);border-radius:12px;background:linear-gradient(180deg,rgba(255,251,246,.98) 0%,rgba(255,243,232,.98) 100%);padding:10px;display:flex;gap:8px;flex-wrap:wrap;overflow:visible}
    .timeline-hour-item{display:inline-flex;align-items:center;padding:8px 10px;border:1px solid rgba(180,143,119,.38);border-radius:10px;background:#fff;margin-bottom:0;min-width:84px;justify-content:center;color:#5b4740}
    .timeline-hour-item input{margin-right:6px}
    .timeline-hour-item.disabled{background:#efe8e3;border-color:#dbc8ba;color:#8e7b70}
    .timeline-hour-item.occupied{background:#ffe8e8;border-color:#efb9b9;color:#9f3636}
    .weekly-days-config{margin-top:10px;display:grid;gap:10px}
    .weekly-day-card{border:1px solid rgba(163,127,104,.34);border-radius:12px;background:rgba(255,249,242,.9);padding:10px}
    .weekly-day-card.inactive{opacity:.62}
    .weekly-day-head{display:flex;align-items:center;gap:8px;font-weight:700;color:#63493f;margin-bottom:8px}
    .weekly-day-hours{display:flex;flex-wrap:wrap;gap:8px}
    .weekly-day-hours .timeline-hour-item{min-width:76px;padding:6px 8px;font-size:12px}
    .timeline-mini-view{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px}
    .timeline-mini-view .mini-btn{border:1px solid rgba(161,123,100,.42);background:#fff;border-radius:999px;padding:4px 10px;font-size:12px;font-weight:700;cursor:pointer;color:#65483e}
    .timeline-mini-view .mini-btn.active{background:linear-gradient(135deg,#dc7a54 0%,#e6a064 100%);color:#fff;border-color:#d67d57}
    .school-wrap{overflow:auto;border:1px solid rgba(160,121,97,.3);border-radius:12px;background:rgba(255,255,255,.9)}
    .school-table{border-collapse:collapse;min-width:1100px;width:100%}
    .school-table th,.school-table td{border:1px solid rgba(160,121,97,.3);padding:6px 8px;font-size:12px;text-align:center}
    .school-table th.sticky-col,.school-table td.sticky-col{position:sticky;left:0;background:#fff;z-index:1;text-align:left;font-weight:600}
    .school-table th.sticky-head{position:sticky;top:0;background:#fff;z-index:2}
    .slot-disponible{background:#e9f6ee}
    .slot-ocupada{background:#ffecec}
    .slot-asignada{background:#fff4e3}
    .slot-vacio{background:#f6f0eb;color:#9b8d83}
    .slot-cell{vertical-align:middle;min-width:82px}
    .slot-btn{border:0;border-radius:8px;padding:6px 8px;font-size:11px;font-weight:700;width:100%;cursor:pointer}
    .slot-btn.disponible{background:#cce9d7;color:#29553c}
    .slot-btn.ocupada{background:#f6cccc;color:#7f2626}
    .slot-btn.asignada{background:#ffe6b9;color:#7a5620}
    .slot-btn.vacio{background:#f0e9e3;color:#89786b}
    .text-right{display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap}
    .modal-overlay{display:none;position:fixed;inset:0;background:rgba(45,28,20,.45);align-items:flex-start;justify-content:center;z-index:9999;padding:24px 16px;backdrop-filter:blur(2px);overflow-y:auto;overscroll-behavior:contain}
    .admin-card .modal-overlay{position:fixed;inset:0}
    .modal-card{background:rgba(255,249,243,.98);padding:20px;border-radius:12px;max-width:520px;width:100%;max-height:calc(100vh - 48px);overflow-y:auto;box-shadow:0 14px 42px rgba(32,18,12,.25);border:1px solid rgba(177,130,104,.3)}
    .modal-card-wide{max-width:620px}
    .modal-card-compact{max-width:500px}
    @media (max-width: 768px){.modal-overlay{padding:12px}.modal-card{max-height:calc(100vh - 24px);padding:16px}}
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
          <?php endif; ?>
          <a href="admin.php?page=horarios" class="list-group-item list-group-item-action <?php echo ($page==='horarios') ? 'active' : ''; ?>">Horarios</a>
          <a href="admin.php?page=avisos" class="list-group-item list-group-item-action <?php echo ($page==='avisos') ? 'active' : ''; ?>">Avisos</a>
        </div>
      </div>
      <div class="col-12 col-md-10">
        <div class="card admin-card">
          <div class="card-body">
<?php if($page === 'users'): ?>
            <h4 class="card-title">Panel administrador - Usuarios</h4>
            <p class="card-text text-muted">Desde aquí puedes crear, editar o eliminar usuarios.</p>
            <p class="actions mb-2">
              <a href="admin.php?page=citas" class="btn btn-sm btn-secondary">Volver a Citas</a>
              <button id="openCreateUser" class="btn btn-sm btn-primary">Crear usuario</button>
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
                    <td><?php echo htmlspecialchars(trim($u['nombre_completo'] ?? '') ?: '-'); ?></td>
                    <td><?php echo htmlspecialchars($u['correo']); ?></td>
                    <td><?php echo htmlspecialchars($u['telefono'] ?: '-'); ?></td>
                    <td><?php echo htmlspecialchars($u['nombre_area'] ?: '-'); ?></td>
                    <td><?php echo htmlspecialchars((($u['rol'] ?? '') === 'alumnos') ? ($u['matricula'] ?: '-') : '-'); ?></td>
                    <td><?php echo htmlspecialchars($u['rol']); ?></td>
                    <td class="actions">
                      <button class="btn btn-sm btn-primary editUser" data-id="<?php echo $u['id_usuario']; ?>" data-nombre="<?php echo htmlspecialchars($u['nombre_completo'] ?? '', ENT_QUOTES); ?>" data-correo="<?php echo htmlspecialchars($u['correo'], ENT_QUOTES); ?>" data-telefono="<?php echo htmlspecialchars($u['telefono'] ?? '', ENT_QUOTES); ?>" data-dep="<?php echo htmlspecialchars($u['id_departamento']); ?>" data-rol="<?php echo htmlspecialchars($u['rol']); ?>" data-matricula="<?php echo htmlspecialchars($u['matricula'] ?? '', ENT_QUOTES); ?>">Editar</button>
                      <a href="admin.php?page=users&action=delete&id=<?php echo urlencode($u['id_usuario']); ?>" class="btn btn-sm btn-danger" onclick="return confirm('Eliminar este usuario?');">Eliminar</a>
                    </td>
                  </tr>
<?php endwhile; ?>
                </tbody>
              </table>
            </div>

            <!-- Modal usuario (crear/editar) -->
            <div id="userModal" class="modal-overlay">
              <div class="modal-card modal-card-wide">
                <h5 id="userModalTitle">Crear usuario</h5>
                <form id="userForm" method="post" action="admin.php?page=users">
                  <input type="hidden" name="form_action" id="form_action" value="create">
                  <input type="hidden" name="id_usuario" id="id_usuario" value="">
                  <div class="mb-3">
                    <label>Nombre completo</label>
                    <input type="text" name="nombre_completo" id="u_nombre" class="form-control" maxlength="180" required>
                  </div>
                  <div class="mb-3">
                    <label>Correo</label>
                    <input type="email" name="correo" id="u_correo" class="form-control" required>
                  </div>
                  <div class="mb-3">
                    <label>Teléfono</label>
                    <input type="text" name="telefono" id="u_telefono" class="form-control" maxlength="50">
                  </div>
                  <div class="mb-3" id="u_matricula_wrap" style="display:none;">
                    <label>Matrícula (solo alumnos)</label>
                    <input type="text" name="matricula" id="u_matricula" class="form-control" maxlength="50" placeholder="Ej. A001">
                    <small class="text-muted">Debe ser única entre cuentas de alumnos.</small>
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
              var nombre = document.getElementById('u_nombre');
              var correo = document.getElementById('u_correo');
              var telefono = document.getElementById('u_telefono');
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
                if(depWrap){ depWrap.style.display = isAlumno ? 'none' : 'block'; }
                if(matricula){
                  matricula.required = isAlumno;
                  matricula.disabled = !isAlumno;
                }
                if(dep){ dep.disabled = isAlumno; }
              }

              function openCreate(){
                title.textContent = 'Crear usuario';
                formAction.value = 'create';
                idField.value = '';
                nombre.value = '';
                correo.value = '';
                telefono.value = '';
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
                nombre.value = data.nombre || '';
                correo.value = data.correo || '';
                telefono.value = data.telefono || '';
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
                    nombre: el.getAttribute('data-nombre'),
                    correo: el.getAttribute('data-correo'),
                    telefono: el.getAttribute('data-telefono'),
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

<?php elseif($page === 'dashboard'): ?>
            <h4 class="card-title">Dashboard de graficas</h4>
            <p class="card-text text-muted">Resumen de citas, ocupacion y carga por encargado.</p>
            <div class="row g-3 mb-3">
              <div class="col-12 col-md-4"><label>Desde</label><input type="date" id="analyticsFrom" class="form-control"></div>
              <div class="col-12 col-md-4"><label>Hasta</label><input type="date" id="analyticsTo" class="form-control"></div>
              <div class="col-12 col-md-4 d-flex align-items-end">
                <div class="w-100 d-grid gap-2">
                  <button id="loadAnalytics" class="btn btn-primary">Actualizar graficas</button>
                  <button id="downloadAnalyticsPdf" class="btn btn-secondary">Descargar PDF (graficas + historial)</button>
                </div>
              </div>
            </div>
            <div class="row g-3">
              <div class="col-12 col-lg-6"><div class="mini-card"><h5>Citas por estatus</h5><canvas id="chartStatus"></canvas></div></div>
              <div class="col-12 col-lg-6"><div class="mini-card"><h5>Citas por encargado</h5><canvas id="chartEncargado"></canvas></div></div>
              <div class="col-12 col-lg-6"><div class="mini-card"><h5>Ocupacion de horarios por dia</h5><canvas id="chartOccupancy"></canvas></div></div>
              <div class="col-12 col-lg-6"><div class="mini-card"><h5>Tendencia de citas</h5><canvas id="chartTrend"></canvas></div></div>
              <div class="col-12">
                <div class="mini-card">
                  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                    <h5 class="mb-0">Historial de citas del periodo seleccionado</h5>
                    <small id="analyticsHistoryRange" class="text-muted"></small>
                  </div>
                  <div class="table-responsive">
                    <table class="table table-striped mb-0">
                      <thead>
                        <tr>
                          <th>ID</th>
                          <th>Alumno</th>
                          <th>Encargado</th>
                          <th>Estatus</th>
                          <th>Fecha cita</th>
                          <th>Creada</th>
                        </tr>
                      </thead>
                      <tbody id="analyticsHistoryBody">
                        <tr><td colspan="6" class="text-muted">Cargando historial...</td></tr>
                      </tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>
<?php elseif($page === 'avisos'): ?>
            <h4 class="card-title">Noticias y avisos para alumnos</h4>
            <p class="card-text text-muted">Crea publicaciones con imagen, ordénalas por fecha y decide cuándo publicarlas.</p>
            <?php if(!empty($notice_error)): ?><div class="alert alert-danger"><?php echo htmlspecialchars($notice_error); ?></div><?php endif; ?>
            <?php if(!empty($notice_success)): ?><div class="alert alert-success"><?php echo htmlspecialchars($notice_success); ?></div><?php endif; ?>
            <div class="row g-3">
              <div class="col-12 col-xl-4">
                <div class="mini-card">
                  <?php $isEditingNotice = !empty($notice_edit); ?>
                  <h5><?php echo $isEditingNotice ? 'Editar aviso' : 'Nuevo aviso'; ?></h5>
                  <form method="post" action="admin.php?page=avisos" enctype="multipart/form-data">
                    <input type="hidden" name="form_action" value="save_notice">
                    <input type="hidden" name="id_aviso" value="<?php echo $isEditingNotice ? intval($notice_edit['id_aviso']) : 0; ?>">
                    <div class="mb-2">
                      <label>Título</label>
                      <input type="text" name="titulo" class="form-control" maxlength="180" required value="<?php echo htmlspecialchars($isEditingNotice ? ($notice_edit['titulo'] ?? '') : ''); ?>">
                    </div>
                    <div class="mb-2">
                      <label>Contenido</label>
                      <textarea name="contenido" class="form-control" rows="5" maxlength="5000" placeholder="Escribe la información del aviso para alumnos"><?php echo htmlspecialchars($isEditingNotice ? ($notice_edit['contenido'] ?? '') : ''); ?></textarea>
                    </div>
                    <div class="mb-2">
                      <label>Imagen (opcional)</label>
                      <input type="file" name="imagen" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif">
                      <small class="text-muted">Máximo 5MB. Formatos: JPG, PNG, WEBP, GIF.</small>
                    </div>
                    <?php if($isEditingNotice && !empty($notice_edit['imagen_path'])): ?>
                    <div class="mb-2">
                      <div class="mb-1"><img src="<?php echo htmlspecialchars($notice_edit['imagen_path']); ?>" alt="Imagen del aviso" style="max-width:100%;max-height:160px;border-radius:10px;border:1px solid rgba(160,121,97,.3);"></div>
                      <label class="d-flex align-items-center" style="gap:8px;"><input type="checkbox" name="remove_image" value="1"> Quitar imagen actual</label>
                    </div>
                    <?php endif; ?>
                    <div class="mb-3">
                      <label>Estado</label>
                      <?php $selectedState = $isEditingNotice ? ($notice_edit['estado'] ?? 'borrador') : 'borrador'; ?>
                      <select name="estado" class="form-control">
                        <option value="borrador" <?php echo ($selectedState === 'borrador') ? 'selected' : ''; ?>>Borrador</option>
                        <option value="publicado" <?php echo ($selectedState === 'publicado') ? 'selected' : ''; ?>>Publicado</option>
                      </select>
                    </div>
                    <div class="actions">
                      <?php if($isEditingNotice): ?>
                      <a href="admin.php?page=avisos" class="btn btn-sm btn-secondary">Nuevo aviso</a>
                      <?php endif; ?>
                      <button type="submit" class="btn btn-sm btn-primary"><?php echo $isEditingNotice ? 'Guardar cambios' : 'Crear aviso'; ?></button>
                    </div>
                  </form>
                </div>
              </div>
              <div class="col-12 col-xl-8">
                <div class="mini-card">
                  <h5>Publicaciones recientes</h5>
                  <div class="table-responsive">
                    <table class="table table-striped mb-0">
                      <thead>
                        <tr>
                          <th>ID</th>
                          <th>Título</th>
                          <th>Estado</th>
                          <th>Autor</th>
                          <th>Fecha</th>
                          <th>Imagen</th>
                          <th>Acciones</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php if(empty($noticeRows)): ?>
                        <tr><td colspan="7" class="text-muted">No hay avisos registrados.</td></tr>
                        <?php else: ?>
                        <?php foreach($noticeRows as $nRow): ?>
                        <tr>
                          <td><?php echo intval($nRow['id_aviso']); ?></td>
                          <td>
                            <strong><?php echo htmlspecialchars($nRow['titulo']); ?></strong>
                            <?php if(!empty($nRow['contenido'])): ?>
                            <?php $noticePreview = (string)$nRow['contenido']; if(strlen($noticePreview) > 140){ $noticePreview = substr($noticePreview, 0, 137) . '...'; } ?>
                            <div class="text-muted" style="font-size:12px;"><?php echo htmlspecialchars($noticePreview); ?></div>
                            <?php endif; ?>
                          </td>
                          <td>
                            <?php if(($nRow['estado'] ?? '') === 'publicado'): ?>
                              <span class="badge bg-success">Publicado</span>
                            <?php else: ?>
                              <span class="badge bg-secondary">Borrador</span>
                            <?php endif; ?>
                          </td>
                          <td><?php echo htmlspecialchars($nRow['autor_label'] ?? '-'); ?></td>
                          <td><?php echo htmlspecialchars(($nRow['published_at'] ?: $nRow['created_at']) ?: '-'); ?></td>
                          <td>
                            <?php if(!empty($nRow['imagen_path'])): ?>
                              <img src="<?php echo htmlspecialchars($nRow['imagen_path']); ?>" alt="Imagen" style="width:56px;height:56px;object-fit:cover;border-radius:8px;border:1px solid rgba(160,121,97,.35);">
                            <?php else: ?>
                              <span class="text-muted">-</span>
                            <?php endif; ?>
                          </td>
                          <td class="actions">
                            <a href="admin.php?page=avisos&edit_aviso=<?php echo intval($nRow['id_aviso']); ?>" class="btn btn-sm btn-primary">Editar</a>
                            <?php if(($nRow['estado'] ?? '') === 'publicado'): ?>
                            <a href="admin.php?page=avisos&action=unpublish_notice&id_aviso=<?php echo intval($nRow['id_aviso']); ?>" class="btn btn-sm btn-secondary">Despublicar</a>
                            <?php else: ?>
                            <a href="admin.php?page=avisos&action=publish_notice&id_aviso=<?php echo intval($nRow['id_aviso']); ?>" class="btn btn-sm btn-secondary">Publicar</a>
                            <?php endif; ?>
                            <a href="admin.php?page=avisos&action=delete_notice&id_aviso=<?php echo intval($nRow['id_aviso']); ?>" class="btn btn-sm btn-danger" onclick="return confirm('Eliminar este aviso?');">Eliminar</a>
                          </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                      </tbody>
                    </table>
                  </div>
                </div>
              </div>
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
                    <td><?php echo htmlspecialchars(trim($row['nombre_completo'] ?? '') ?: '-'); ?></td>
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
                      <a href="#" class="btn btn-sm btn-primary open-modal" data-id="<?php echo htmlspecialchars($row['id']); ?>" data-fecha="<?php echo htmlspecialchars($row['fecha_cita']); ?>">Asignar fecha</a>
                      <a href="#" class="btn btn-sm btn-secondary open-cancel-modal" data-id="<?php echo htmlspecialchars($row['id']); ?>">Cancelar con motivo</a>
                      <a href="delete.php?id=<?php echo urlencode($row['id']); ?>" class="btn btn-sm btn-danger" onclick="return confirm('Eliminar esta cita?');">Eliminar</a>
                    </td>
                  </tr>
<?php endwhile; ?>
                </tbody>
              </table>
            </div>
            <div class="citas-footer"><a href="CitasPsi.php" class="btn btn-sm btn-secondary">Volver al formulario</a></div>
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
            <div class="schedule-head">
              <div>
                <h4 class="card-title">Horarios</h4>
                <p class="card-text text-muted mb-0">Administra tus franjas horarias disponibles.</p>
              </div>
              <div class="schedule-toolbar">
                <button id="openCreateSlot" class="btn btn-sm btn-primary">Crear horario</button>
              </div>
            </div>
            <?php if(!empty($hor_error)): ?><div class="alert alert-danger"><?php echo htmlspecialchars($hor_error); ?></div><?php endif; ?>
            <?php if(!empty($hor_success)): ?><div class="alert alert-success"><?php echo htmlspecialchars($hor_success); ?></div><?php endif; ?>
            <p class="schedule-note">Calendario mensual de disponibilidad: verde disponible, gris sin horario, rojo lleno y amarillo cuando quedan 2 o menos horas libres.</p>
            <div class="schedule-calendar-wrap">
              <input type="text" id="scheduleCalendarInput" style="position:absolute;opacity:0;pointer-events:none;width:1px;height:1px;" aria-hidden="true" tabindex="-1">
              <div id="scheduleCalendarPanel" class="schedule-calendar-panel"></div>
              <div class="schedule-legend">
                <span class="schedule-legend-item"><span class="schedule-dot schedule-dot-green"></span>Disponible</span>
                <span class="schedule-legend-item"><span class="schedule-dot schedule-dot-gray"></span>Sin horario</span>
                <span class="schedule-legend-item"><span class="schedule-dot schedule-dot-red"></span>Lleno</span>
                <span class="schedule-legend-item"><span class="schedule-dot schedule-dot-yellow"></span>2 o menos horas libres</span>
              </div>
            </div>

            <div id="dayScheduleModal" class="modal-overlay">
              <div class="modal-card modal-card-wide">
                <h5 id="dayScheduleTitle">Horario del día</h5>
                <div id="dayScheduleStats" class="mb-2 text-muted"></div>
                <div id="dayScheduleBody" class="mb-3"></div>
                <div class="text-right">
                  <button type="button" id="dayScheduleAdd" class="btn btn-primary">Agregar horas</button>
                  <button type="button" id="dayScheduleClose" class="btn btn-secondary">Cerrar</button>
                </div>
              </div>
            </div>

            <script>
              window.scheduleSlotMap = <?php echo json_encode($slotMap, JSON_UNESCAPED_UNICODE); ?>;
              window.scheduleTimeSlots = <?php echo json_encode($timeSlots, JSON_UNESCAPED_UNICODE); ?>;
              window.scheduleDailyStats = <?php echo json_encode($dailyScheduleStats, JSON_UNESCAPED_UNICODE); ?>;
            </script>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Modal crear/editar horario -->
  <div id="slotModal" class="modal-overlay">
    <div class="modal-card modal-card-compact">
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
        <?php if($currentUserRole === 'encargado' || $currentUserRole === 'admin'): ?>
        <div class="mb-3" id="weeklyFixedWrap">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" value="1" id="weekly_fixed" name="weekly_fixed">
            <label class="form-check-label" for="weekly_fixed">Aplicar horario semanal fijo</label>
          </div>
          <div id="weeklyMonthsWrap" style="display:none;margin-top:8px;">
            <label>Meses a repetir</label>
            <select name="weekly_months" id="weekly_months" class="form-control">
              <?php for($m=1; $m<=12; $m++): ?>
              <option value="<?php echo $m; ?>" <?php echo ($m === 3) ? 'selected' : ''; ?>><?php echo $m; ?> <?php echo ($m === 1) ? 'mes' : 'meses'; ?></option>
              <?php endfor; ?>
            </select>
            <small class="text-muted">Se repetira desde la fecha elegida durante el numero de meses indicado.</small>
          </div>
          <div id="weeklyDaysConfig" class="weekly-days-config" style="display:none;">
            <small class="text-muted">Selecciona los dias y las horas de cada dia para repetirlos semanalmente.</small>
            <?php
              $weeklyDayLabels = [
                1 => 'Lunes',
                2 => 'Martes',
                3 => 'Miercoles',
                4 => 'Jueves',
                5 => 'Viernes',
              ];
            ?>
            <?php foreach($weeklyDayLabels as $wdNum => $wdLabel): ?>
            <div class="weekly-day-card inactive" data-weekday="<?php echo $wdNum; ?>">
              <label class="weekly-day-head" for="fixed_week_day_<?php echo $wdNum; ?>">
                <input type="checkbox" id="fixed_week_day_<?php echo $wdNum; ?>" class="fixed-week-day" name="fixed_week_days[]" value="<?php echo $wdNum; ?>">
                <?php echo $wdLabel; ?>
              </label>
              <div class="weekly-day-hours">
                <?php for($h=7;$h<=20;$h++):
                  $hh = str_pad((string)$h,2,'0',STR_PAD_LEFT);
                  $val = $hh . ':00';
                ?>
                <label class="timeline-hour-item">
                  <input type="checkbox" class="fixed-day-hour" name="fixed_day_hours[<?php echo $wdNum; ?>][]" value="<?php echo $val; ?>" disabled>
                  <?php echo $val; ?>
                </label>
                <?php endfor; ?>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>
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
        <div class="mb-3" id="slotStartWrap"><label>Hora inicio</label><input type="time" name="hora_inicio" id="slot_inicio" class="form-control" required></div>
        <div class="mb-3" id="slotEndWrap"><label>Hora fin</label><input type="time" name="hora_fin" id="slot_fin" class="form-control" required></div>
        <div class="text-right"><button type="button" id="cancelSlot" class="btn btn-secondary">Cancelar</button> <button type="submit" class="btn btn-primary">Guardar</button></div>
      </form>
    </div>
  </div>

  <script>
  (function(){
    var modal = document.getElementById('slotModal');
    var slotForm = document.getElementById('slotForm');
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
    var weeklyFixed = document.getElementById('weekly_fixed');
    var weeklyMonthsWrap = document.getElementById('weeklyMonthsWrap');
    var weeklyMonths = document.getElementById('weekly_months');
    var weeklyDaysConfig = document.getElementById('weeklyDaysConfig');
    var defaultOwnerId = <?php echo ($currentUserRole === 'encargado') ? intval($currentUserId) : 0; ?>;
    var occupiedSlotTimes = new Set();
    var dayModal = document.getElementById('dayScheduleModal');
    var dayTitle = document.getElementById('dayScheduleTitle');
    var dayStats = document.getElementById('dayScheduleStats');
    var dayBody = document.getElementById('dayScheduleBody');
    var dayClose = document.getElementById('dayScheduleClose');
    var dayAdd = document.getElementById('dayScheduleAdd');
    var scheduleCalendarInput = document.getElementById('scheduleCalendarInput');
    var scheduleCalendarPanel = document.getElementById('scheduleCalendarPanel');
    var scheduleSlotMap = window.scheduleSlotMap || {};
    var scheduleTimeSlots = window.scheduleTimeSlots || [];
    var scheduleDailyStats = window.scheduleDailyStats || {};
    var selectedScheduleDate = '';
    var flatpickrSpanishLocale = {
      firstDayOfWeek: 1,
      weekdays: {
        shorthand: ['Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sa'],
        longhand: ['Domingo', 'Lunes', 'Martes', 'Miercoles', 'Jueves', 'Viernes', 'Sabado']
      },
      months: {
        shorthand: ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'],
        longhand: ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre']
      }
    };

    function esc(v){
      return String(v == null ? '' : v)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
    }

    function getScheduleOwnerId(){
      if(slotEncargado && slotEncargado.value){
        return parseInt(slotEncargado.value, 10) || 0;
      }
      return defaultOwnerId;
    }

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
      var ownerId = getScheduleOwnerId();
      if(!slotTimelineBox || !fecha || !fecha.value || ownerId <= 0){
        occupiedSlotTimes = new Set();
        refreshDisabledHalfHours();
        return;
      }
      try {
        var url = 'admin_timeline_occupied.php?kind=horario&date=' + encodeURIComponent(fecha.value) + '&id_usuario=' + encodeURIComponent(ownerId);
        var res = await fetch(url);
        var data = await res.json();
        var occ = (data && data.occupiedTimes) ? data.occupiedTimes : [];
        occupiedSlotTimes = new Set(occ.map(function(t){ return String(t).slice(0,2) + ':00'; }));
      } catch (e) {
        occupiedSlotTimes = new Set();
      }
      refreshDisabledHalfHours();
    }

    function formatScheduleDateLabel(dateStr){
      var d = new Date(dateStr + 'T00:00:00');
      if(isNaN(d.getTime())) return dateStr;
      var days = ['Domingo','Lunes','Martes','Miercoles','Jueves','Viernes','Sabado'];
      var months = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
      return days[d.getDay()] + ', ' + d.getDate() + ' de ' + months[d.getMonth()] + ' de ' + d.getFullYear();
    }

    function openDaySchedule(dateStr){
      if(!dayModal || !dayTitle || !dayBody || !dayStats) return;
      selectedScheduleDate = dateStr;
      var dayCells = scheduleSlotMap[dateStr] || {};
      var stat = scheduleDailyStats[dateStr] || { total: 0, free: 0, status: 'gray' };
      var used = Math.max(0, (stat.total || 0) - (stat.free || 0));
      var statusLabel = stat.status === 'green' ? 'Disponible' : (stat.status === 'yellow' ? '2 o menos horas libres' : (stat.status === 'red' ? 'Lleno' : 'Sin horario'));

      var hourHtml = scheduleTimeSlots.map(function(hour){
        var cell = dayCells[hour] || { state: 'vacio' };
        var state = cell.state || 'vacio';
        return '<div class="day-hour-pill ' + esc(state) + '">' + esc(hour) + '</div>';
      }).join('');

      var blockMap = {};
      scheduleTimeSlots.forEach(function(hour){
        var cell = dayCells[hour] || { items: [], state: 'vacio' };
        var items = Array.isArray(cell.items) ? cell.items : [];
        items.forEach(function(it){
          var key = String(it.id_horario || '') + '|' + String(it.hora_inicio || '') + '|' + String(it.hora_fin || '') + '|' + String(it.encargado || '');
          if(!blockMap[key]){
            blockMap[key] = {
              id_horario: it.id_horario || 0,
              encargado: it.encargado || 'Encargado',
              hora_inicio: it.hora_inicio || '--:--',
              hora_fin: it.hora_fin || '--:--',
              occupied: false
            };
          }
          if(cell.state === 'ocupada'){
            blockMap[key].occupied = true;
          }
        });
      });

      var blocks = Object.keys(blockMap).map(function(k){ return blockMap[k]; });
      blocks.sort(function(a, b){
        return String(a.hora_inicio).localeCompare(String(b.hora_inicio)) || String(a.encargado).localeCompare(String(b.encargado));
      });

      var html = '<div class="day-schedule-hour-grid">' + hourHtml + '</div>';
      if(blocks.length === 0){
        html += '<p class="text-muted mb-0">No hay horarios registrados para este día.</p>';
      } else {
        html += '<ul class="mb-0">';
        blocks.forEach(function(b){
          var inicioTxt = String(b.hora_inicio).slice(0, 5);
          var finTxt = String(b.hora_fin).slice(0, 5);
          html += '<li><strong>' + esc(inicioTxt) + ' - ' + esc(finTxt) + '</strong> · ' + esc(b.encargado);
          if(b.id_horario && !b.occupied){
            html += ' <a class="slot-detail-delete" href="admin.php?page=horarios&action=delete_horario&id=' + encodeURIComponent(b.id_horario) + '" onclick="return confirm(\'Eliminar este horario?\');">Quitar</a>';
          } else if(b.occupied){
            html += ' <span class="badge bg-danger">Ocupada</span>';
          }
          html += '</li>';
        });
        html += '</ul>';
      }

      dayTitle.textContent = 'Horario del día · ' + formatScheduleDateLabel(dateStr);
      dayStats.textContent = 'Estado: ' + statusLabel + ' | Total horas: ' + (stat.total || 0) + ' | Libres: ' + (stat.free || 0) + ' | Ocupadas/asignadas: ' + used;
      dayBody.innerHTML = html;
      dayModal.style.display = 'flex';
    }

    function initScheduleCalendar(){
      if(!scheduleCalendarInput || !scheduleCalendarPanel || typeof flatpickr !== 'function'){
        return;
      }

      function trimCalendarExternalWeeks(fp){
        if(!fp || !fp.daysContainer){ return; }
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
            week.forEach(function(day){ day.style.display = hasCurrentMonthDay ? '' : 'none'; });
          }
        });
      }

      function scheduleTrimExternalWeeks(fp){
        window.requestAnimationFrame(function(){ trimCalendarExternalWeeks(fp); });
      }

      flatpickr(scheduleCalendarInput, {
        dateFormat: 'Y-m-d',
        inline: true,
        appendTo: scheduleCalendarPanel,
        disableMobile: true,
        disable: [
          function(dateObj){
            var weekday = dateObj.getDay();
            return weekday === 0 || weekday === 6;
          }
        ],
        locale: flatpickrSpanishLocale,
        onReady: function(selectedDates, dateStr, fp){
          fp.clear(false);
          scheduleTrimExternalWeeks(fp);
        },
        onMonthChange: function(selectedDates, dateStr, fp){
          scheduleTrimExternalWeeks(fp);
        },
        onYearChange: function(selectedDates, dateStr, fp){
          scheduleTrimExternalWeeks(fp);
        },
        onDayCreate: function(dObj, dStr, fp, dayElem){
          var weekday = dayElem.dateObj.getDay();
          if(weekday === 0 || weekday === 6){
            dayElem.classList.add('weekend-locked');
            dayElem.title = 'Fin de semana bloqueado';
            return;
          }
          var key = fp.formatDate(dayElem.dateObj, 'Y-m-d');
          var stat = scheduleDailyStats[key] || { total: 0, free: 0, status: 'gray' };
          dayElem.classList.add('schedule-status-' + stat.status);
          var used = Math.max(0, (stat.total || 0) - (stat.free || 0));
          dayElem.title = 'Disponibles: ' + (stat.free || 0) + ' | Ocupadas/asignadas: ' + used + ' | Total: ' + (stat.total || 0);
        },
        onChange: function(selectedDates, dateStr){
          if(dateStr){
            openDaySchedule(dateStr);
          }
        }
      });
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

    function setWeeklyDayEnabled(card, enabled){
      if(!card) return;
      card.classList.toggle('inactive', !enabled);
      card.querySelectorAll('.fixed-day-hour').forEach(function(cb){
        cb.disabled = !enabled;
        if(!enabled){ cb.checked = false; }
      });
    }

    function resetWeeklyDaySelection(){
      if(!weeklyDaysConfig){ return; }
      weeklyDaysConfig.querySelectorAll('.weekly-day-card').forEach(function(card){
        var dayCheck = card.querySelector('.fixed-week-day');
        if(dayCheck){ dayCheck.checked = false; }
        setWeeklyDayEnabled(card, false);
      });
    }

    if(weeklyDaysConfig){
      weeklyDaysConfig.querySelectorAll('.weekly-day-card').forEach(function(card){
        var dayCheck = card.querySelector('.fixed-week-day');
        if(!dayCheck){ return; }
        dayCheck.addEventListener('change', function(){
          setWeeklyDayEnabled(card, !!dayCheck.checked);
        });
      });
    }

    if(fecha){ fecha.addEventListener('change', fetchOccupiedForSchedule); }
    if(slotEncargado){ slotEncargado.addEventListener('change', fetchOccupiedForSchedule); }

    function syncWeeklyFixed(){
      if(!weeklyFixed || !weeklyMonthsWrap){
        return;
      }
      var enabled = !!weeklyFixed.checked;
      weeklyMonthsWrap.style.display = enabled ? 'block' : 'none';
      if(weeklyMonths){
        weeklyMonths.disabled = !enabled;
      }
      if(weeklyDaysConfig){
        weeklyDaysConfig.style.display = enabled ? 'grid' : 'none';
      }
      if(timelineWrap){
        timelineWrap.style.display = enabled ? 'none' : 'block';
      }
      if(!enabled){
        resetWeeklyDaySelection();
      }
    }

    if(weeklyFixed){
      weeklyFixed.addEventListener('change', syncWeeklyFixed);
    }
    syncWeeklyFixed();

    function setTimelineMode(enabled){
      if(!timelineWrap || !startWrap || !endWrap) return;
      timelineWrap.style.display = enabled ? 'block' : 'none';
      startWrap.style.display = enabled ? 'none' : 'block';
      endWrap.style.display = enabled ? 'none' : 'block';
      inicio.required = !enabled;
      fin.required = !enabled;
    }

    function openCreateSlotModal(prefillDate){
      title.textContent = 'Crear horario';
      action.value = 'create_horario';
      sid.value = '';
      fecha.value = prefillDate || '';
      inicio.value = '09:00';
      fin.value = '10:00';
      if(slotTimelineBox){
        slotTimelineBox.querySelectorAll('input[type="checkbox"]').forEach(function(cb){ cb.checked = false; });
      }
      if(weeklyFixed){
        weeklyFixed.checked = false;
      }
      if(weeklyMonths){
        weeklyMonths.value = '3';
      }
      resetWeeklyDaySelection();
      syncWeeklyFixed();
      setTimelineMode(!!timelineWrap);
      fetchOccupiedForSchedule();
      modal.style.display = 'flex';
    }

    if(slotForm){
      slotForm.addEventListener('submit', function(e){
        if(!(weeklyFixed && weeklyFixed.checked)){
          return;
        }
        if(!weeklyDaysConfig){
          return;
        }

        var checkedDays = Array.from(weeklyDaysConfig.querySelectorAll('.fixed-week-day:checked'));
        if(checkedDays.length === 0){
          e.preventDefault();
          alert('Selecciona al menos un dia de la semana para horario fijo.');
          return;
        }

        for(var i = 0; i < checkedDays.length; i++){
          var dayInput = checkedDays[i];
          var dayCard = dayInput.closest('.weekly-day-card');
          if(!dayCard){
            continue;
          }
          var hasHour = dayCard.querySelectorAll('.fixed-day-hour:checked').length > 0;
          if(!hasHour){
            e.preventDefault();
            alert('Cada dia seleccionado debe tener al menos una hora.');
            return;
          }
        }
      });
    }

    if(openBtn){
      openBtn.addEventListener('click', function(){ openCreateSlotModal(''); });
    }
    cancelBtn.addEventListener('click', function(){ modal.style.display='none'; });

    if(dayAdd){
      dayAdd.addEventListener('click', function(){
        if(!selectedScheduleDate){ return; }
        if(dayModal){ dayModal.style.display = 'none'; }
        openCreateSlotModal(selectedScheduleDate);
      });
    }
    if(dayClose && dayModal){
      dayClose.addEventListener('click', function(){ dayModal.style.display = 'none'; });
      dayModal.addEventListener('click', function(e){ if(e.target === dayModal){ dayModal.style.display = 'none'; } });
    }

    if(document.readyState === 'complete'){
      initScheduleCalendar();
    } else {
      window.addEventListener('load', initScheduleCalendar);
    }

    modal.addEventListener('click', function(e){ if(e.target === modal) modal.style.display='none'; });
  })();
  </script>
  <?php endif; ?>

  <!-- Modal overlay para asignar fecha (estilos inline, reutiliza bootstrap botones) -->
  <div id="dateModal" class="modal-overlay">
    <div class="modal-card modal-card-compact">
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

  <div id="cancelByStaffModal" class="modal-overlay">
    <div class="modal-card">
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
    var flatpickrSpanishLocale = {
      firstDayOfWeek: 1,
      weekdays: {
        shorthand: ['Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sa'],
        longhand: ['Domingo', 'Lunes', 'Martes', 'Miercoles', 'Jueves', 'Viernes', 'Sabado']
      },
      months: {
        shorthand: ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'],
        longhand: ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre']
      }
    };
    var cancelByStaffModal = document.getElementById('cancelByStaffModal');
    var cancelByStaffId = document.getElementById('cancelByStaffId');
    var cancelByStaffClose = document.getElementById('cancelByStaffClose');

    var modalPicker = flatpickr(modalDate, {
      dateFormat: 'Y-m-d',
      minDate: 'today',
      locale: flatpickrSpanishLocale,
      onChange: function(){ fetchCitaOccupiedTimes(); }
    });

    if(slotDate){
      flatpickr(slotDate, {
        dateFormat: 'Y-m-d',
        minDate: 'today',
        locale: flatpickrSpanishLocale,
        disable: [
          function(dateObj){
            var weekday = dateObj.getDay();
            return weekday === 0 || weekday === 6;
          }
        ],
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
  <script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/jspdf-autotable@3.8.2/dist/jspdf.plugin.autotable.min.js"></script>
  <script>
  (function(){
    var refs = {
      from: document.getElementById('analyticsFrom'),
      to: document.getElementById('analyticsTo'),
      btn: document.getElementById('loadAnalytics'),
      pdfBtn: document.getElementById('downloadAnalyticsPdf'),
      historyBody: document.getElementById('analyticsHistoryBody'),
      historyRange: document.getElementById('analyticsHistoryRange')
    };
    if(!refs.from || !refs.to || !refs.btn){ return; }

    var today = new Date();
    var toStr = today.toISOString().slice(0,10);
    var fromDate = new Date(today.getTime() - (30 * 24 * 3600 * 1000));
    var fromStr = fromDate.toISOString().slice(0,10);
    refs.from.value = fromStr;
    refs.to.value = toStr;

    var chartStatus, chartEnc, chartOcc, chartTrend;
    var latestAnalytics = null;

    function esc(v){
      return String(v == null ? '' : v)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/\"/g, '&quot;')
        .replace(/'/g, '&#39;');
    }

    function renderHistory(historyRows, range){
      if(refs.historyRange && range && range.from && range.to){
        refs.historyRange.textContent = 'Periodo: ' + range.from + ' a ' + range.to;
      }
      if(!refs.historyBody){
        return;
      }
      if(!Array.isArray(historyRows) || historyRows.length === 0){
        refs.historyBody.innerHTML = '<tr><td colspan="6" class="text-muted">Sin citas en el periodo seleccionado.</td></tr>';
        return;
      }
      var html = historyRows.map(function(row){
        return '<tr>' +
          '<td>' + esc(row.id || '-') + '</td>' +
          '<td>' + esc(row.alumno || '-') + '</td>' +
          '<td>' + esc(row.encargado || '-') + '</td>' +
          '<td>' + esc(row.estatus || '-') + '</td>' +
          '<td>' + esc(row.fecha_cita || '-') + '</td>' +
          '<td>' + esc(row.created_at || '-') + '</td>' +
        '</tr>';
      }).join('');
      refs.historyBody.innerHTML = html;
    }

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
        if(!res.ok){ throw new Error('HTTP ' + res.status); }
        var data = await res.json();
        if(data && data.error){ throw new Error(String(data.error)); }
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

        latestAnalytics = data;
        renderHistory(data.history || [], data.range || null);
      } catch (e) {
        alert('No fue posible cargar las graficas.');
      }
    }

    function getPageWidth(doc){
      return (doc.internal && doc.internal.pageSize && doc.internal.pageSize.getWidth)
        ? doc.internal.pageSize.getWidth()
        : 210;
    }

    function getPageHeight(doc){
      return (doc.internal && doc.internal.pageSize && doc.internal.pageSize.getHeight)
        ? doc.internal.pageSize.getHeight()
        : 297;
    }

    function drawReportHeader(doc, title, subtitle){
      var pageW = getPageWidth(doc);
      doc.setFillColor(37, 50, 65);
      doc.rect(0, 0, pageW, 18, 'F');

      doc.setTextColor(255, 255, 255);
      doc.setFont('helvetica', 'bold');
      doc.setFontSize(13);
      doc.text(String(title || 'Informe'), 14, 11.5);

      doc.setTextColor(71, 85, 105);
      doc.setFont('helvetica', 'normal');
      doc.setFontSize(9);
      if(subtitle){
        doc.text(String(subtitle), 14, 24);
      }
      return 30;
    }

    function drawReportFooter(doc){
      var totalPages = doc.getNumberOfPages();
      var pageW = getPageWidth(doc);
      var pageH = getPageHeight(doc);
      for(var i = 1; i <= totalPages; i++){
        doc.setPage(i);
        doc.setDrawColor(205, 214, 224);
        doc.line(14, pageH - 10, pageW - 14, pageH - 10);
        doc.setTextColor(100, 116, 139);
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(8);
        doc.text('Pagina ' + i + ' de ' + totalPages, pageW - 14, pageH - 6, { align: 'right' });
      }
    }

    function drawExecutiveSummary(doc, y, data){
      var pageW = getPageWidth(doc);
      var boxX = 14;
      var boxW = pageW - 28;
      var boxH = 22;

      var totalCitas = (data.byStatus || []).reduce(function(acc, item){
        return acc + parseInt(item.total || 0, 10);
      }, 0);
      var ocupadosTotal = (data.occupancy || []).reduce(function(acc, item){
        return acc + parseInt(item.ocupados || 0, 10);
      }, 0);
      var horariosTotal = (data.occupancy || []).reduce(function(acc, item){
        return acc + parseInt(item.total_horarios || 0, 10);
      }, 0);
      var ocupacionProm = horariosTotal > 0 ? Math.round((ocupadosTotal / horariosTotal) * 100) : 0;
      var encargadosActivos = (data.byEncargado || []).filter(function(item){
        return parseInt(item.total || 0, 10) > 0;
      }).length;

      doc.setFillColor(248, 250, 252);
      doc.setDrawColor(203, 213, 225);
      doc.roundedRect(boxX, y, boxW, boxH, 2, 2, 'FD');

      doc.setTextColor(31, 41, 55);
      doc.setFont('helvetica', 'bold');
      doc.setFontSize(10);
      doc.text('Resumen ejecutivo del periodo', boxX + 3, y + 5.5);

      doc.setTextColor(55, 65, 81);
      doc.setFont('helvetica', 'normal');
      doc.setFontSize(9);
      doc.text('Total de citas: ' + totalCitas, boxX + 3, y + 11.5);
      doc.text('Encargados con actividad: ' + encargadosActivos, boxX + 68, y + 11.5);
      doc.text('Ocupacion promedio: ' + ocupacionProm + '%', boxX + 145, y + 11.5);
      doc.text('Fuente: sistema de citas institucional', boxX + 3, y + 17.5);
      return y + boxH + 7;
    }

    function addChartBlock(doc, y, title, chartRef){
      if(!chartRef || !chartRef.canvas){
        return y;
      }

      var pageW = getPageWidth(doc);
      var pageH = getPageHeight(doc);
      var cardX = 14;
      var cardW = pageW - 28;
      var cardH = 64;
      if((y + cardH + 12) > (pageH - 12)){
        doc.addPage();
        y = drawReportHeader(doc, 'Informe estadistico de citas', 'Graficas del periodo seleccionado');
      }

      doc.setFillColor(255, 255, 255);
      doc.setDrawColor(203, 213, 225);
      doc.roundedRect(cardX, y, cardW, cardH, 2, 2, 'FD');

      doc.setTextColor(30, 41, 59);
      doc.setFont('helvetica', 'bold');
      doc.setFontSize(10);
      doc.text(String(title), cardX + 3, y + 5.5);

      var imgData = '';
      if(typeof chartRef.toBase64Image === 'function'){
        imgData = chartRef.toBase64Image();
      } else {
        imgData = chartRef.canvas.toDataURL('image/png');
      }

      var naturalW = (chartRef.canvas && chartRef.canvas.width) ? chartRef.canvas.width : 0;
      var naturalH = (chartRef.canvas && chartRef.canvas.height) ? chartRef.canvas.height : 0;
      if((!naturalW || !naturalH) && typeof doc.getImageProperties === 'function'){
        try {
          var props = doc.getImageProperties(imgData);
          naturalW = props && props.width ? props.width : naturalW;
          naturalH = props && props.height ? props.height : naturalH;
        } catch (e) {
          naturalW = naturalW || 16;
          naturalH = naturalH || 9;
        }
      }
      if(!naturalW || !naturalH){
        naturalW = 16;
        naturalH = 9;
      }

      var boxX = cardX + 3;
      var boxY = y + 8.5;
      var boxW = cardW - 6;
      var boxH = cardH - 12;
      var scale = Math.min(boxW / naturalW, boxH / naturalH);
      var drawW = Math.max(1, naturalW * scale);
      var drawH = Math.max(1, naturalH * scale);
      var drawX = boxX + ((boxW - drawW) / 2);
      var drawY = boxY + ((boxH - drawH) / 2);
      doc.addImage(imgData, 'PNG', drawX, drawY, drawW, drawH, undefined, 'FAST');

      y += cardH + 7;
      return y;
    }

    async function downloadAnalyticsPdf(){
      if(!latestAnalytics){
        await loadAnalytics();
      }
      if(!latestAnalytics){
        alert('Primero carga las graficas para exportar.');
        return;
      }

      var jsPDFCtor = window.jspdf && window.jspdf.jsPDF ? window.jspdf.jsPDF : null;
      if(!jsPDFCtor){
        alert('No se pudo cargar la libreria de PDF.');
        return;
      }

      var btnLabel = refs.pdfBtn ? refs.pdfBtn.textContent : '';
      if(refs.pdfBtn){
        refs.pdfBtn.disabled = true;
        refs.pdfBtn.textContent = 'Generando PDF...';
      }

      try {
        var doc = new jsPDFCtor({ orientation: 'p', unit: 'mm', format: 'a4' });
        var range = latestAnalytics.range || { from: refs.from.value, to: refs.to.value };
        var generatedOn = new Date();
        var generatedAt = generatedOn.getFullYear() + '-' + String(generatedOn.getMonth() + 1).padStart(2, '0') + '-' + String(generatedOn.getDate()).padStart(2, '0') + ' ' + String(generatedOn.getHours()).padStart(2, '0') + ':' + String(generatedOn.getMinutes()).padStart(2, '0');
        var y = drawReportHeader(
          doc,
          'Informe estadistico de citas',
          'Periodo: ' + String(range.from || '-') + ' a ' + String(range.to || '-') + ' | Emitido: ' + generatedAt
        );

        y = drawExecutiveSummary(doc, y, latestAnalytics);

        y = addChartBlock(doc, y, 'Citas por estatus', chartStatus);
        y = addChartBlock(doc, y, 'Citas por encargado', chartEnc);
        y = addChartBlock(doc, y, 'Ocupacion de horarios por dia', chartOcc);
        y = addChartBlock(doc, y, 'Tendencia de citas', chartTrend);

        doc.addPage();
        drawReportHeader(doc, 'Informe estadistico de citas', 'Historial de citas del periodo seleccionado');

        doc.setTextColor(31, 41, 55);
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(12);
        doc.text('Historial de citas', 14, 34);

        doc.setTextColor(71, 85, 105);
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(9);
        doc.text('Periodo evaluado: ' + String(range.from || '-') + ' a ' + String(range.to || '-'), 14, 39);

        var rows = (latestAnalytics.history || []).map(function(item){
          return [
            String(item.id || '-'),
            String(item.alumno || '-'),
            String(item.encargado || '-'),
            String(item.estatus || '-'),
            String(item.fecha_cita || '-'),
            String(item.created_at || '-')
          ];
        });

        if(typeof doc.autoTable === 'function'){
          doc.autoTable({
            startY: 43,
            head: [['ID', 'Alumno', 'Encargado', 'Estatus', 'Fecha cita', 'Creada']],
            body: rows.length ? rows : [['-', 'Sin citas en el periodo', '-', '-', '-', '-']],
            styles: {
              fontSize: 8,
              cellPadding: 1.8,
              textColor: [51, 65, 85],
              lineColor: [226, 232, 240],
              lineWidth: 0.1
            },
            headStyles: {
              fillColor: [37, 50, 65],
              textColor: [255, 255, 255],
              fontStyle: 'bold'
            },
            alternateRowStyles: {
              fillColor: [248, 250, 252]
            },
            theme: 'striped'
          });
        }

        drawReportFooter(doc);

        var fileName = 'reporte_graficas_' + String(range.from || 'inicio') + '_a_' + String(range.to || 'fin') + '.pdf';
        doc.save(fileName.replace(/[^a-zA-Z0-9_\-.]/g, '_'));
      } catch (err) {
        alert('No fue posible generar el PDF.');
      } finally {
        if(refs.pdfBtn){
          refs.pdfBtn.disabled = false;
          refs.pdfBtn.textContent = btnLabel || 'Descargar PDF (graficas + historial)';
        }
      }
    }

    refs.btn.addEventListener('click', loadAnalytics);
    if(refs.pdfBtn){
      refs.pdfBtn.addEventListener('click', downloadAnalyticsPdf);
    }
    loadAnalytics();
  })();
  </script>
  <?php endif; ?>
</body>
</html>
