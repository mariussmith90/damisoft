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

// Check if form was submitted
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['task_id']) || !isset($_POST['status'])) {
    header("Location: tasks.php");
    exit();
}

$task_id = $_POST['task_id'];
$new_status = $_POST['status'];

// Validate status
$valid_statuses = ['new', 'in_progress', 'completed', 'cancelled'];
if (!in_array($new_status, $valid_statuses)) {
    header("Location: view_task.php?id=$task_id&error=invalid_status");
    exit();
}

// Get task details
$stmt = $conn->prepare("SELECT * FROM tasks WHERE id = ?");
$stmt->bind_param("i", $task_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: tasks.php");
    exit();
}

$task = $result->fetch_assoc();

// Check if user has permission to update status
$can_update = false;

if ($user_role === 'admin') {
    $can_update = true;
} elseif ($task['assigned_to'] == $user_id) {
    // Assigned users can update status
    $can_update = true;
} elseif ($task['created_by'] == $user_id) {
    // Task creators can cancel or reopen tasks
    $can_update = ($new_status === 'cancelled' || ($task['status'] === 'completed' && $new_status === 'in_progress'));
}

if (!$can_update) {
    header("Location: view_task.php?id=$task_id&error=permission");
    exit();
}

// Validate status transition
$valid_transition = true;

if ($task['status'] === 'new' && !in_array($new_status, ['in_progress', 'cancelled'])) {
    $valid_transition = false;
} elseif ($task['status'] === 'in_progress' && !in_array($new_status, ['completed', 'cancelled'])) {
    $valid_transition = false;
} elseif ($task['status'] === 'completed' && $new_status !== 'in_progress' && $user_role !== 'admin') {
    $valid_transition = false;
} elseif ($task['status'] === 'cancelled' && $new_status !== 'in_progress' && $user_role !== 'admin') {
    $valid_transition = false;
}

if (!$valid_transition && $user_role !== 'admin') {
    header("Location: view_task.php?id=$task_id&error=invalid_transition");
    exit();
}

// Update task status
$stmt = $conn->prepare("UPDATE tasks SET status = ? WHERE id = ?");
$stmt->bind_param("si", $new_status, $task_id);

if ($stmt->execute()) {
    // Log activity
    $status_text = '';
    switch ($new_status) {
        case 'new':
            $status_text = 'nou';
            break;
        case 'in_progress':
            $status_text = 'în lucru';
            break;
        case 'completed':
            $status_text = 'finalizat';
            break;
        case 'cancelled':
            $status_text = 'anulat';
            break;
    }
    
    $action = "a schimbat statusul task-ului #$task_id în '$status_text'";
    $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
    $stmt->bind_param("is", $user_id, $action);
    $stmt->execute();
    
    // Add a comment about the status change
    $comment = "A schimbat statusul task-ului din '" . 
               ($task['status'] === 'new' ? 'nou' : 
               ($task['status'] === 'in_progress' ? 'în lucru' : 
               ($task['status'] === 'completed' ? 'finalizat' : 'anulat'))) . 
               "' în '$status_text'.";
    
    $stmt = $conn->prepare("INSERT INTO task_comments (task_id, user_id, comment) VALUES (?, ?, ?)");
    $stmt->bind_param("iis", $task_id, $user_id, $comment);
    $stmt->execute();
    
    header("Location: view_task.php?id=$task_id&status_updated=1");
    exit();
} else {
    header("Location: view_task.php?id=$task_id&error=db_error");
    exit();
}
