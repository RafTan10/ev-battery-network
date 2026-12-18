<?php
require_once __DIR__ . '/../app/auth.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Use the Log out button.');
}
checkCsrf();
$_SESSION = [];
setcookie(session_name(), '', time() - 3600, '/');
session_destroy();
redirectTo('/');
