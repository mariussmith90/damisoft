<?php
// Start session
session_start();

// Check if user is already logged in
if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

// Include database connection
include 'includes/db_connect.php';

$error = '';

// Process login form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'];
    $password = $_POST['password'];
    
    // Validate input
    if (empty($username) || empty($password)) {
        $error = 'Vă rugăm să completați toate câmpurile.';
    } else {
        // Check user credentials
        $stmt = $conn->prepare("SELECT id, username, password, role, first_name, last_name FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            
            // Verify password
            if (password_verify($password, $user['password'])) {
                // Set session variables
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['user_role'] = $user['role'];
                $_SESSION['user_name'] = $user['first_name'] . ' ' . $user['last_name'];
                
                // Log activity
                $action = "s-a conectat în sistem";
                $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
                $stmt->bind_param("is", $user['id'], $action);
                $stmt->execute();
                
                // Redirect to dashboard
                header("Location: index.php");
                exit();
            } else {
                $error = 'Numele de utilizator sau parola sunt incorecte.';
            }
        } else {
            $error = 'Numele de utilizator sau parola sunt incorecte.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DamisSoft - Login</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body class="login-page">
    <div class="login-container">
        <div class="login-logo">
            <img src="images/logo.png" alt="DamisSoft Logo">
        </div>
        <div class="login-form">
            <h2>Autentificare</h2>
            
            <?php if (!empty($error)): ?>
                <div class="alert alert-danger">
                    <?php echo $error; ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <div class="form-group">
                    <label for="username">Nume utilizator</label>
                    <div class="input-icon">
                        <i class="fas fa-user"></i>
                        <input type="text" id="username" name="username" placeholder="Introduceți numele de utilizator" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="password">Parolă</label>
                    <div class="input-icon">
                        <i class="fas fa-lock"></i>
                        <input type="password" id="password" name="password" placeholder="Introduceți parola" required>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary btn-block">Autentificare</button>
            </form>
        </div>
        <div class="login-footer">
            <p>&copy; <?php echo date('Y'); ?> DamisSoft - Sistem de Management al Fișelor de Lucru</p>
        </div>
    </div>
</body>
</html>
