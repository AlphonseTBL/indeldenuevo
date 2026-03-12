<?php
require_once __DIR__ . '/config.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if($id <= 0){ header('Location: admin.php'); exit; }

$stmt = $mysqli->prepare('DELETE FROM citas WHERE id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();

header('Location: admin.php');
exit;
