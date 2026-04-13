<?php
// Editar estas constantes con los datos de su servidor MySQL
define('DB_HOST','127.0.0.1');
define('DB_USER','root');
define('DB_PASS','');
// Usaremos la base de datos de referencia 'test2'
define('DB_NAME','test2');

$externalLoginUrl = trim((string)getenv('EXTERNAL_LOGIN_URL'));
define('EXTERNAL_LOGIN_URL', $externalLoginUrl);

function redirect_to_external_login(){
    if(EXTERNAL_LOGIN_URL === ''){
        http_response_code(500);
        echo 'Configuracion faltante: define EXTERNAL_LOGIN_URL para usar autenticacion externa.';
        exit;
    }
    header('Location: ' . EXTERNAL_LOGIN_URL);
    exit;
}

$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if($mysqli->connect_errno){
    http_response_code(500);
    echo "Error de conexión a la base de datos: (" . $mysqli->connect_errno . ") " . $mysqli->connect_error;
    exit;
}

// Establecer charset
$mysqli->set_charset('utf8mb4');

?>
