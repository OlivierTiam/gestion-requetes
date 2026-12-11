<?php
// Recrée la base de test à partir de database/tables.sql, puis charge l'application.
require __DIR__ . '/../src/bootstrap.php';

$base = getenv('DB_NAME') ?: 'gestion_requetes_test';
if ($base === DB_NAME) {
    fwrite(STDERR, "Refus : la base de test ne doit pas être la base de production ($base).\n");
    exit(2);
}

$pdo = new PDO(
    'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4',
    DB_USER,
    DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$pdo->exec("DROP DATABASE IF EXISTS `$base`");
$pdo->exec("CREATE DATABASE `$base` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `$base`");
$pdo->exec(file_get_contents(__DIR__ . '/../database/tables.sql'));
unset($pdo);
