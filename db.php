<?php
// Database connection. Creates the database and tables on first use (see db_setup.php).
// Defaults match a fresh XAMPP install (user "root", empty password).

const DB_HOST = 'localhost';
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'shotties_hub';

/** Shared PDO connection (one per request). Every query in the site uses prepared statements. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, $options);
        $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo->exec('USE `' . DB_NAME . '`');
        require_once __DIR__ . '/db_setup.php';
        setup_database($pdo);
    } catch (PDOException $e) {
        error_log('Database error: ' . $e->getMessage());
        http_response_code(500);
        exit('<p>Sorry, the database is not available. Please make sure MySQL is running in XAMPP, then reload this page.</p>');
    }
    return $pdo;
}
