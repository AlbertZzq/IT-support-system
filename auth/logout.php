<?php

require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: POST'); http_response_code(405); exit; }
$role = $_POST['role'] ?? '';
if (!is_string($role) || !isset(ROLE_SESSION_NAMES[$role])) {
    http_response_code(400);
    exit('Select a role by using Log out in its dashboard.');
}
start_role_session($role);
if (!current_user()) {
    redirect('/auth/login.php');
}
$token = $_POST['csrf_token'] ?? '';
if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
    access_failure('Session',null,'Logout verification failed.');
    http_response_code(403);
    exit('Invalid logout token. Use Log out in the current role dashboard.');
}

audit_event(db(),current_user(),'Logout','Session',null,$role.' signed out.');
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $params['path'],
        'domain' => $params['domain'],
        'secure' => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'],
    ]);
}
session_destroy();
start_role_session();
flash('success', $role . ' has been logged out. Other role sessions are unchanged.');
redirect('/auth/login.php');
