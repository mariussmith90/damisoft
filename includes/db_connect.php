<?php
// Database connection parameters
$host = 'localhost';
$username = 'root';
$password = '';
$database = 'damisoft';
$port = 3306;

// Create connection
$conn = new mysqli($host, $username, $password, $database, $port);

// Check connection
if ($conn->connect_error) {
    die("Conexiunea la baza de date a eșuat: " . $conn->connect_error);
}

// Set charset to utf8
$conn->set_charset("utf8");
?>
