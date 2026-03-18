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

// Check if user has permission
if ($user_role === 'operator') {
    header("Location: index.php");
    exit();
}

// Check if worksheet ID is provided
if (!isset($_GET['id'])) {
    header("Location: worksheets.php");
    exit();
}

$worksheet_id = $_GET['id'];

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

// Begin transaction
$conn->begin_transaction();

try {
    // Create a new worksheet with the same details
    $client_id = $worksheet['client_id'];
    $description = $worksheet['description'] . "\n\n[Duplicat al fișei de lucru #" . $worksheet_id . "]";
    $responsible_id = $worksheet['responsible_id'];
    $status = 'new'; // Always set status to 'new' for duplicated worksheets
    $total_price = $worksheet['total_price'];
    
    // Insert new worksheet
    $stmt = $conn->prepare("INSERT INTO worksheets (client_id, description, responsible_id, status, total_price, created_by) 
                           VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("issidi", $client_id, $description, $responsible_id, $status, $total_price, $user_id);
    $stmt->execute();
    
    $new_worksheet_id = $conn->insert_id;
    
    // Get products from original worksheet
    $stmt = $conn->prepare("SELECT * FROM worksheet_products WHERE worksheet_id = ?");
    $stmt->bind_param("i", $worksheet_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $products = $result->fetch_all(MYSQLI_ASSOC);
    
    // Copy products to new worksheet
    if (!empty($products)) {
        $stmt = $conn->prepare("INSERT INTO worksheet_products (worksheet_id, name, description, price, quantity, file_path) 
                               VALUES (?, ?, ?, ?, ?, ?)");
        
        foreach ($products as $product) {
            $stmt->bind_param("issdis", $new_worksheet_id, $product['name'], $product['description'], 
                             $product['price'], $product['quantity'], $product['file_path']);
            $stmt->execute();
        }
    }
    
    // Log activity
    $action = "a duplicat fișa de lucru #$worksheet_id (noua fișă: #$new_worksheet_id)";
    $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
    $stmt->bind_param("is", $user_id, $action);
    $stmt->execute();
    
    // Commit transaction
    $conn->commit();
    
    // Redirect to the new worksheet
    header("Location: view_worksheet.php?id=$new_worksheet_id&duplicated=1");
    exit();
    
} catch (Exception $e) {
    // Rollback transaction on error
    $conn->rollback();
    
    // Redirect with error
    header("Location: view_worksheet.php?id=$worksheet_id&error=duplicate");
    exit();
}
