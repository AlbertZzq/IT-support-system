<?php

const APP_NAME = 'IT Support Workflow';
const BASE_URL = '/it_support_system';

if (PHP_SAPI!=='cli') {
    set_exception_handler(static function(Throwable $error): void {
        error_log('Helpdesk: '.$error->getMessage());
        http_response_code($error instanceof PDOException?503:500);
        echo '<p role="alert">This request could not be completed. Check the ticket before retrying. If the problem continues, contact your administrator.</p><a href="'.BASE_URL.'/index.php">Return to home</a>';
    });
}

function db(): PDO
{
    static $pdo;

    if (!$pdo) {
        $pdo = new PDO(
            'mysql:host='.(getenv('IT_DB_HOST') ?: 'localhost').';port='.(int)(getenv('IT_DB_PORT') ?: 3306)
                .';dbname='.(getenv('IT_DB_NAME') ?: 'it_support_system').';charset=utf8mb4',
            getenv('IT_DB_USER') ?: 'root',
            getenv('IT_DB_PASSWORD') !== false ? getenv('IT_DB_PASSWORD') : '',
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        $ip=filter_var($_SERVER['REMOTE_ADDR']??'', FILTER_VALIDATE_IP);
        $pdo->prepare('SET @workflow_request_ip=?')->execute([$ip?:null]);
    }

    return $pdo;
}
