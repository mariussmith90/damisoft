<?php
// Start session
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Include database connection
include 'includes/db_connect.php';

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];

// Check if worksheet ID and status are provided
if (!isset($_POST['worksheet_id']) || !isset($_POST['status'])) {
    header("Location: worksheets.php");
    exit();
}

$worksheet_id = $_POST['worksheet_id'];
$new_status = $_POST['status'];

// Validate status
if (!in_array($new_status, ['new', 'in_progress', 'completed'])) {
    header("Location: view_worksheet.php?id=$worksheet_id&error=invalid_status");
    exit();
}

// Get worksheet details
$stmt = $conn->prepare("SELECT * FROM worksheets WHERE id = ?");
$stmt->bind_param("i", $worksheet_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: worksheets.php");
    exit();
}

$worksheet = $result->fetch_assoc();

// Check if user has permission to update status
if ($user_role !== 'admin' && $worksheet['responsible_id'] != $user_id) {
    header("Location: view_worksheet.php?id=$worksheet_id&error=permission");
    exit();
}

// Validate status transition
$current_status = $worksheet['status'];

// Only allow specific transitions:
// 1. new -> in_progress (when taking over)
// 2. in_progress -> completed (when finishing)
// 3. completed -> in_progress (if reopening)
// Admin can change to any status
if ($user_role !== 'admin') {
    if (($current_status === 'new' && $new_status !== 'in_progress') ||
        ($current_status === 'completed' && $new_status !== 'in_progress')) {
        header("Location: view_worksheet.php?id=$worksheet_id&error=invalid_transition");
        exit();
    }
}

// Log pentru debugging
$log_message = "Schimbare status fișă #$worksheet_id: din '$current_status' în '$new_status'";
error_log($log_message);

// Verifică încă o dată dacă statusul este valid
if (!in_array($new_status, ['new', 'in_progress', 'completed'])) {
    error_log("Status invalid: $new_status");
    header("Location: view_worksheet.php?id=$worksheet_id&error=invalid_status");
    exit();
}

// If changing to completed status, redirect to the complete_worksheet.php page
if ($new_status === 'completed') {
    header("Location: complete_worksheet.php?id=$worksheet_id");
    exit();
}

// Update worksheet status
$stmt = $conn->prepare("UPDATE worksheets SET status = ? WHERE id = ?");
$stmt->bind_param("si", $new_status, $worksheet_id);

if ($stmt->execute()) {
    // Verifică dacă actualizarea a fost aplicată corect
    $verify_stmt = $conn->prepare("SELECT status FROM worksheets WHERE id = ?");
    $verify_stmt->bind_param("i", $worksheet_id);
    $verify_stmt->execute();
    $result = $verify_stmt->get_result();
    $updated_status = $result->fetch_assoc()['status'];

    if ($updated_status !== $new_status) {
        error_log("Statusul nu a fost actualizat corect. Așteptat: $new_status, Actual: $updated_status");
    }

    // Log activity
    $status_text = $new_status === 'new' ? 'nouă' : ($new_status === 'in_progress' ? 'în lucru' : 'finalizată');
    $action = "a schimbat statusul fișei de lucru #$worksheet_id în '$status_text'";
    $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
    $stmt->bind_param("is", $user_id, $action);
    $stmt->execute();
    
    header("Location: view_worksheet.php?id=$worksheet_id&status_updated=1");
    exit();
} else {
    header("Location: view_worksheet.php?id=$worksheet_id&error=db_error");
    exit();
}
?>
