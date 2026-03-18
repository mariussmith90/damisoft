<?php
// Include database connection
include 'includes/db_connect.php';

// Check if admin user exists
$checkAdmin = $conn->query("SELECT id FROM users WHERE username = 'admin'");

if ($checkAdmin->num_rows === 0) {
    // Create admin user if it doesn't exist
    $adminPassword = password_hash('admin123', PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (username, password, first_name, last_name, role) 
                           VALUES (?, ?, 'Administrator', 'Sistem', 'admin')");
    $stmt->bind_param("ss", $username, $adminPassword);
    
    $username = 'admin';
    $stmt->execute();
    
    echo "Utilizatorul admin a fost creat cu succes!<br>";
    echo "Nume utilizator: admin<br>";
    echo "Parolă: admin123<br>";
} else {
    // Update admin password if user exists
    $adminPassword = password_hash('admin123', PASSWORD_DEFAULT);
    $stmt = $conn->prepare("UPDATE users SET password = ? WHERE username = 'admin'");
    $stmt->bind_param("s", $adminPassword);
    $stmt->execute();
    
    echo "Parola utilizatorului admin a fost resetată cu succes!<br>";
    echo "Nume utilizator: admin<br>";
    echo "Parolă: admin123<br>";
}

echo "<br><a href='login.php'>Mergi la pagina de login</a>";
?>
