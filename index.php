<?php

require_once __DIR__ . '/includes/functions.php';

$user = current_user();
if (!$user) {
    redirect('/auth/login.php');
}
redirect(role_dashboard($user['role_name']));
