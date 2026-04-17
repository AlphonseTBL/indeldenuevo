<?php
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');
if(session_status() === PHP_SESSION_NONE) session_start();

if(empty($_SESSION['user_id']) || (($_SESSION['user_role'] ?? '') !== 'alumnos')){
    http_response_code(401);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

function table_exists($mysqli, $tableName){
    $safeName = $mysqli->real_escape_string((string)$tableName);
    $res = $mysqli->query("SHOW TABLES LIKE '{$safeName}'");
    if(!$res){
        return false;
    }
    $exists = ($res->num_rows > 0);
    $res->free();
    return $exists;
}

$newsTablesReady = table_exists($mysqli, 'avisos_posts') && table_exists($mysqli, 'avisos_vistos');
if(!$newsTablesReady){
    echo json_encode(['posts' => [], 'migration_required' => true], JSON_UNESCAPED_UNICODE);
    exit;
}

$studentId = intval($_SESSION['user_id']);

if($_SERVER['REQUEST_METHOD'] === 'POST'){
    $raw = file_get_contents('php://input');
    $payload = json_decode($raw, true);
    $seenIds = [];

    if(is_array($payload) && isset($payload['seen_ids']) && is_array($payload['seen_ids'])){
        $seenIds = $payload['seen_ids'];
    } elseif(isset($_POST['seen_ids']) && is_array($_POST['seen_ids'])){
        $seenIds = $_POST['seen_ids'];
    }

    $normalized = [];
    foreach($seenIds as $idVal){
        $n = intval($idVal);
        if($n > 0){
            $normalized[$n] = true;
        }
    }

    if(!empty($normalized)){
        $ackStmt = $mysqli->prepare("INSERT INTO avisos_vistos (id_aviso, id_usuario, visto_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE visto_at = VALUES(visto_at)");
        if($ackStmt){
        foreach(array_keys($normalized) as $noticeId){
            $ackStmt->bind_param('ii', $noticeId, $studentId);
            $ackStmt->execute();
        }
        }
    }

    echo json_encode(['ok' => true]);
    exit;
}

$stmt = $mysqli->prepare("SELECT a.id_aviso,
                                a.titulo,
                                a.contenido,
                                a.imagen_path,
                                COALESCE(a.published_at, a.created_at) AS fecha_publicacion,
                                CASE WHEN v.id_usuario IS NULL THEN 0 ELSE 1 END AS visto
                         FROM avisos_posts a
                         LEFT JOIN avisos_vistos v ON v.id_aviso = a.id_aviso AND v.id_usuario = ?
                         WHERE a.estado = 'publicado'
                           AND (a.published_at IS NULL OR a.published_at <= NOW())
                         ORDER BY COALESCE(a.published_at, a.created_at) DESC, a.id_aviso DESC
                         LIMIT 20");
if(!$stmt){
        echo json_encode(['posts' => [], 'error' => 'No se pudieron cargar avisos'], JSON_UNESCAPED_UNICODE);
        exit;
}
$stmt->bind_param('i', $studentId);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

echo json_encode(['posts' => $rows], JSON_UNESCAPED_UNICODE);
