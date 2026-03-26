<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/appointment_utils.php';

sync_finalized_citas($mysqli);
echo 'ok';
