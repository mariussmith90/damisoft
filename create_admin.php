<?php
// Include database connection
include 'includes/db_connect.php';

// Generare hash corect pentru parola "admin123"
$adminPassword = password_hash('admin123', PASSWORD_DEFAULT);

// Verifică dacă utilizatorul admin există deja
$checkAdmin = $conn->query("SELECT id FROM users WHERE username = 'admin'");

if ($checkAdmin->num_rows === 0) {
    // Creează utilizatorul admin dacă nu există
    $stmt = $conn->prepare("INSERT INTO users (username, password, first_name, last_name, role) 
                           VALUES ('admin', ?, 'Administrator', 'Sistem', 'admin')");
    $stmt->bind_param("s", $adminPassword);
    
    if ($stmt->execute()) {
        echo "<div style='text-align: center; margin-top: 50px; font-family: Arial, sans-serif;'>";
        echo "<h2 style='color: #2c3e50;'>Utilizatorul admin a fost creat cu succes!</h2>";
        echo "<p style='color: #34495e;'>Acum te poți autentifica folosind:</p>";
        echo "<p><strong>Nume utilizator:</strong> admin</p>";
        echo "<p><strong>Parolă:</strong> admin123</p>";
        echo "<a href='login.php' style='display: inline-block; margin-top: 20px; padding: 10px 20px; background-color: #3498db; color: white; text-decoration: none; border-radius: 4px;'>Mergi la pagina de login</a>";
        echo "</div>";
    } else {
        echo "<div style='text-align: center; margin-top: 50px; font-family: Arial, sans-serif;'>";
        echo "<h2 style='color: #e74c3c;'>Eroare la crearea utilizatorului admin!</h2>";
        echo "<p>" . $conn->error . "</p>";
        echo "<a href='login.php' style='display: inline-block; margin-top: 20px; padding: 10px 20px; background-color: #3498db; color: white; text-decoration: none; border-radius: 4px;'>Mergi la pagina de login</a>";
        echo "</div>";
    }
} else {
    // Actualizează parola utilizatorului admin dacă există deja
    $stmt = $conn->prepare("UPDATE users SET password = ? WHERE username = 'admin'");
    $stmt->bind_param("s", $adminPassword);
    
    if ($stmt->execute()) {
        echo "<div style='text-align: center; margin-top: 50px; font-family: Arial, sans-serif;'>";
        echo "<h2 style='color: #2c3e50;'>Parola utilizatorului admin a fost actualizată cu succes!</h2>";
        echo "<p style='color: #34495e;'>Acum te poți autentifica folosind:</p>";
        echo "<p><strong>Nume utilizator:</strong> admin</p>";
        echo "<p><strong>Parolă:</strong> admin123</p>";
        echo "<a href='login.php' style='display: inline-block; margin-top: 20px; padding: 10px 20px; background-color: #3498db; color: white; text-decoration: none; border-radius: 4px;'>Mergi la pagina de login</a>";
        echo "</div>";
    } else {
        echo "<div style='text-align: center; margin-top: 50px; font-family: Arial, sans-serif;'>";
        echo "<h2 style='color: #e74c3c;'>Eroare la actualizarea parolei utilizatorului admin!</h2>";
        echo "<p>" . $conn->error . "</p>";
        echo "<a href='login.php' style='display: inline-block; margin-top: 20px; padding: 10px 20px; background-color: #3498db; color: white; text-decoration: none; border-radius: 4px;'>Mergi la pagina de login</a>";
        echo "</div>";
    }
}
?>
