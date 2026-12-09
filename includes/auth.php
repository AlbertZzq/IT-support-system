<?php

const ROLE_SESSION_NAMES = [
    'Administrator' => 'ADMINSESSID',
    'Technician' => 'TECHSESSID',
    'Requester' => 'REQUESTERSESSID',
];

function start_role_session(?string $role = null): void
{
    if ($role !== null && !isset(ROLE_SESSION_NAMES[$role])) {
        throw new InvalidArgumentException('Unknown session role.');
    }
    $name = $role === null ? 'ITSUPPORTPUBLICSESSID' : ROLE_SESSION_NAMES[$role];
    if (session_status() === PHP_SESSION_ACTIVE && session_name() === $name) {
        return;
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    // Never carry an identity or session ID across role namespaces.
    $_SESSION = [];
    session_name($name);
    $id = $_COOKIE[$name] ?? '';
    session_id(is_string($id) && preg_match('/\A[a-zA-Z0-9,-]{1,256}\z/', $id) ? $id : '');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => BASE_URL . '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if (!session_start()) {
        throw new RuntimeException('Could not start the authentication session.');
    }
    if (isset($_SESSION['user'])) {
        $now = time();
        $last = $_SESSION['last_seen'] ?? $now;
        if ($now - $last >= max(1, (int)ini_get('session.gc_maxlifetime'))) {
            $_SESSION = [];
            session_regenerate_id(true);
        } elseif (!isset($_GET['preview']) || !isset($_SESSION['last_seen'])) {
            // Background inbox polling is not user activity.
            $_SESSION['last_seen'] = $now;
        }
    }
}

function route_session_role(): ?string
{
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    foreach (['admin' => 'Administrator', 'technician' => 'Technician', 'requester' => 'Requester'] as $directory => $role) {
        if (str_starts_with($script, BASE_URL . '/' . $directory . '/')) {
            return $role;
        }
    }
    return null;
}

// Call only after checking credentials or successfully registering a requester.
function login_user(array $user): void
{
    start_role_session($user['role_name']);
    session_regenerate_id(true);
    $_SESSION = [
        'last_seen' => time(),
        'user' => [
            'user_id' => (int) $user['user_id'],
            'full_name' => $user['full_name'],
            'email' => $user['email'],
            'role_name' => $user['role_name'],
            'session_version' => (int)($user['session_version']??1),
        ],
    ];
}
