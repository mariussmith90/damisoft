<?php
// Start session
session_start();

// Include database connection
include 'includes/db_connect.php';

// Log activity if user is logged in
if (isset($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];
    $action = "s-a deconectat din sistem";
    
    $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
    $stmt->bind_param("is", $user_id, $action);
    $stmt->execute();
}

// Destroy session
session_destroy();

// Redirect to login page
header("Location: login.php");
exit();
?>
