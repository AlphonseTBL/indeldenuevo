<?php
require_once __DIR__ . '/config.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if($id <= 0){ header('Location: users.php'); exit; }

// Evitar que el sistema borre el único admin — simple comprobación: si existe otro admin
$res = $mysqli->prepare("SELECT rol FROM usuarios WHERE id_usuario = ? LIMIT 1");
$res->bind_param('i',$id);
$res->execute();
$r = $res->get_result()->fetch_assoc();
if(!$r){ header('Location: users.php'); exit; }

if($r['rol'] === 'admin'){
    // ¿Hay otro admin diferente a este?
    $chk = $mysqli->query("SELECT COUNT(*) AS cnt FROM usuarios WHERE rol = 'admin' AND id_usuario != " . intval($id));
    $c = $chk->fetch_assoc();
    if($c['cnt'] == 0){
        // No borrar último admin
        header('Location: users.php'); exit;
    }
}

$del = $mysqli->prepare("DELETE FROM usuarios WHERE id_usuario = ?");
$del->bind_param('i',$id);
$del->execute();

header('Location: users.php');
exit;
