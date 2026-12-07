<?php
// logout.php - End the session
require_once 'config/db.php';

if (!empty($_SESSION['user_id'])) {
    log_activity('LOGOUT', "User #{$_SESSION['user_id']} logged out");
}

session_unset();
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();
header("Location: index.php");
exit();
