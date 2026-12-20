<?php
$host = "127.0.0.1";
$port = 3307;
$username = "root";
$password = "admin";

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
];

try {
    $hausarzt = new PDO(
        "mysql:host=$host;port=$port;dbname=hausarzt_db;charset=utf8mb4",
        $username,
        $password,
        $options
    );

    $labor = new PDO(
        "mysql:host=$host;port=$port;dbname=labor_db;charset=utf8mb4",
        $username,
        $password,
        $options
    );

    $buchhaltung = new PDO(
        "mysql:host=$host;port=$port;dbname=buchhaltung_db;charset=utf8mb4",
        $username,
        $password,
        $options
    );

} catch (PDOException $e) {
    http_response_code(500);
    exit("Datenbankverbindung fehlgeschlagen.");
}
