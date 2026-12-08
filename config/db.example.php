<?php

$host = "127.0.0.1";
$username = "root";
$password = "";
$database = "pbms_v2";
$port = 3307;

try {
    $conn = new mysqli(
        $host,
        $username,
        $password,
        $database,
        $port
    );

    $conn->set_charset("utf8mb4");

} catch (mysqli_sql_exception $e) {
    error_log("Database error: " . $e->getMessage());
    http_response_code(500);
    exit("Database connection failed.");
}