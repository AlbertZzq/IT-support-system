<?php

const APP_NAME = 'IT Support Workflow';
const BASE_URL = '/it_support_system';

function db(): PDO
{
    static $pdo;

    if (!$pdo) {
        $pdo = new PDO(
            'mysql:host=localhost;dbname=it_support_system;charset=utf8mb4',
            'root',
            '',
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    }

    return $pdo;
}
