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

// Check if task ID is provided
if (!isset($_GET['id'])) {
    header("Location: tasks.php");
    exit();
}

$task_id = $_GET['id'];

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

// Check if user has permission to edit
if ($user_role !== 'admin' && $task['created_by'] != $user_id) {
    header("Location: view_task.php?id=$task_id");
    exit();
}

// Get task images
$stmt = $conn->prepare("SELECT * FROM task_images WHERE task_id = ? ORDER BY id");
$stmt->bind_param("i", $task_id);
$stmt->execute();
$result = $stmt->get_result();
$images = $result->fetch_all(MYSQLI_ASSOC);

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Begin transaction
    $conn->begin_transaction();
    
    try {
        // Get task data
        $title = $_POST['title'];
        $description = $_POST['description'];
        $assigned_to = $_POST['assigned_to'];
        $priority = $_POST['priority'];
        $status = $_POST['status'];
        $due_date = !empty($_POST['due_date']) ? $_POST['due_date'] : null;
        
        // Handle client data
        $client_id = null;
        $client_name = null;
        
        if ($_POST['client_source'] === 'existing' && !empty($_POST['client_id'])) {
            $client_id = $_POST['client_id'];
        } elseif ($_POST['client_source'] === 'manual' && !empty($_POST['client_name'])) {
            $client_name = $_POST['client_name'];
        }
        
        // Update task
        $stmt = $conn->prepare("UPDATE tasks SET title = ?, description = ?, client_id = ?, client_name = ?, assigned_to = ?, priority = ?, status = ?, due_date = ? WHERE id = ?");
        $stmt->bind_param("ssisssssi", $title, $description, $client_id, $client_name, $assigned_to, $priority, $status, $due_date, $task_id);
        
        if ($stmt->execute()) {
            // Process deleted images
            if (isset($_POST['delete_image']) && is_array($_POST['delete_image'])) {
                foreach ($_POST['delete_image'] as $image_id) {
                    // Get image path before deleting
                    $stmt = $conn->prepare("SELECT image_path FROM task_images WHERE id = ? AND task_id = ?");
                    $stmt->bind_param("ii", $image_id, $task_id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    
                    if ($result->num_rows > 0) {
                        $image = $result->fetch_assoc();
                        
                        // Delete from database
                        $stmt = $conn->prepare("DELETE FROM task_images WHERE id = ? AND task_id = ?");
                        $stmt->bind_param("ii", $image_id, $task_id);
                        $stmt->execute();
                        
                        // Delete file from server
                        if (file_exists($image['image_path'])) {
                            unlink($image['image_path']);
                        }
                    }
                }
            }
            
            // Process updated image descriptions
            if (isset($_POST['image_descriptions']) && is_array($_POST['image_descriptions'])) {
                foreach ($_POST['image_descriptions'] as $image_id => $description) {
                    $stmt = $conn->prepare("UPDATE task_images SET description = ? WHERE id = ? AND task_id = ?");
                    $stmt->bind_param("sii", $description, $image_id, $task_id);
                    $stmt->execute();
                }
            }
            
            // Process new reference images if uploaded
            if (isset($_FILES['new_images']) && !empty($_FILES['new_images']['name'][0])) {
                // Create directory if it doesn't exist
                if (!file_exists('uploads/tasks/')) {
                    mkdir('uploads/tasks/', 0777, true);
                }
                
                $stmt = $conn->prepare("INSERT INTO task_images (task_id, image_path, description) VALUES (?, ?, ?)");
                
                for ($i = 0; $i < count($_FILES['new_images']['name']); $i++) {
                    if ($_FILES['new_images']['error'][$i] === 0) {
                        $file_name = $_FILES['new_images']['name'][$i];
                        $file_tmp = $_FILES['new_images']['tmp_name'][$i];
                        $file_size = $_FILES['new_images']['size'][$i];
                        
                        // Generate unique filename
                        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                        $allowed = array('jpg', 'jpeg', 'png', 'gif');
                        
                        if (in_array($file_ext, $allowed)) {
                            if ($file_size <= 5242880) { // 5MB max
                                $file_name_new = 'task_' . $task_id . '_' . time() . '_' . $i . '.' . $file_ext;
                                $file_destination = 'uploads/tasks/' . $file_name_new;
                                
                                if (move_uploaded_file($file_tmp, $file_destination)) {
                                    $image_description = isset($_POST['new_image_descriptions'][$i]) ? $_POST['new_image_descriptions'][$i] : '';
                                    $stmt->bind_param("iss", $task_id, $file_destination, $image_description);
                                    $stmt->execute();
                                } else {
                                    throw new Exception("Eroare la încărcarea imaginii de referință.");
                                }
                            } else {
                                throw new Exception("Imaginea este prea mare (max 5MB).");
                            }
                        } else {
                            throw new Exception("Tip de fișier neacceptat.");
                        }
                    }
                }
            }
            
            // Log activity
            $action = "a editat task-ul #$task_id";
            $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
            $stmt->bind_param("is", $user_id, $action);
            $stmt->execute();
            
            // Commit transaction
            $conn->commit();
            
            // Redirect to view task
            header("Location: view_task.php?id=$task_id&updated=1");
            exit();
        } else {
            throw new Exception("Eroare la actualizarea task-ului");
        }
    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();
        $error_message = $e->getMessage();
    }
}

// Get users for assigned_to dropdown
$stmt = $conn->prepare("SELECT id, first_name, last_name FROM users ORDER BY first_name, last_name");
$stmt->execute();
$result = $stmt->get_result();
$users = $result->fetch_all(MYSQLI_ASSOC);

// Get clients for dropdown
$stmt = $conn->prepare("SELECT id, name, type FROM clients ORDER BY name");
$stmt->execute();
$result = $stmt->get_result();
$clients = $result->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DamisSoft - Editare Task</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .client-section {
            margin-top: 20px;
        }
        
        .client-options {
            margin-bottom: 15px;
        }
        
        .client-option {
            margin-right: 15px;
        }
        
        #existing_client_section, #manual_client_section {
            display: none;
            padding: 15px;
            background-color: #f9f9f9;
            border-radius: 5px;
            margin-top: 10px;
        }
        
        .reference-images-container {
            margin-top: 20px;
        }
        
        .current-images {
            margin-bottom: 20px;
        }
        
        .image-item {
            margin-bottom: 15px;
            padding: 15px;
            background-color: #f9f9f9;
            border-radius: 5px;
            position: relative;
            display: flex;
            align-items: flex-start;
        }
        
        .image-preview {
            width: 100px;
            height: 100px;
            object-fit: cover;
            border: 1px solid #ddd;
            border-radius: 4px;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .image-details {
            flex-grow: 1;
        }
        
        .image-actions {
            display: flex;
            align-items: center;
            margin-top: 10px;
        }
        
        .delete-checkbox {
            margin-right: 10px;
        }
        
        .new-image-item {
            margin-bottom: 15px;
            padding: 15px;
            background-color: #f9f9f9;
            border-radius: 5px;
            position: relative;
        }
        
        .new-image-preview {
            max-width: 200px;
            max-height: 200px;
            margin-top: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            display: none;
        }
        
        .remove-image {
            position: absolute;
            top: 10px;
            right: 10px;
            background-color: #dc3545;
            color: white;
            border: none;
            border-radius: 50%;
            width: 25px;
            height: 25px;
            font-size: 12px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        @media (max-width: 768px) {
            .form-row {
                flex-direction: column;
            }
            
            .form-row .form-group {
                width: 100%;
            }
            
            .image-item {
                flex-direction: column;
            }
            
            .image-preview {
                margin-right: 0;
                margin-bottom: 15px;
                width: 100%;
                height: auto;
                max-height: 150px;
                object-fit: contain;
            }
        }

/* Mobile Optimizations */
@media (max-width: 768px) {
    .card {
        border-radius: 8px;
    }
    
    .card-header {
        padding: 15px;
    }
    
    .card-header h2 {
        font-size: 1.2rem;
    }
    
    .card-body {
        padding: 15px;
    }
    
    .form-row {
        flex-direction: column;
    }
    
    .form-row .form-group {
        width: 100%;
        margin-bottom: 15px;
    }
    
    .form-group {
        margin-bottom: 15px;
    }
    
    .form-group label {
        display: block;
        margin-bottom: 8px;
        font-weight: 500;
        font-size: 0.95rem;
    }
    
    .client-section {
        background-color: rgba(67, 97, 238, 0.03);
        padding: 15px;
        border-radius: 8px;
        margin-bottom: 20px;
    }
    
    .client-options {
        display: flex;
        flex-direction: column;
        gap: 12px;
        margin-top: 10px;
    }
    
    .client-option {
        margin-right: 0;
        display: flex;
        align-items: center;
    }
    
    .client-option input[type="radio"] {
        width: 20px;
        height: 20px;
        margin-right: 10px;
    }
    
    #existing_client_section, 
    #manual_client_section {
        padding: 15px;
        margin-top: 15px;
        border-radius: 8px;
        background-color: rgba(255, 255, 255, 0.7);
        border: 1px solid rgba(0, 0, 0, 0.05);
    }
    
    .image-item {
        flex-direction: column;
        padding: 15px;
        margin-bottom: 15px;
        background-color: rgba(67, 97, 238, 0.03);
        border-radius: 8px;
    }
    
    .image-preview {
        width: 100%;
        height: auto;
        max-height: 200px;
        object-fit: contain;
        margin-right: 0;
        margin-bottom: 15px;
    }
    
    .image-details {
        width: 100%;
    }
    
    .delete-checkbox {
        display: flex;
        align-items: center;
        margin-top: 10px;
    }
    
    .delete-checkbox input[type="checkbox"] {
        width: 20px;
        height: 20px;
        margin-right: 10px;
    }
    
    .new-image-item {
        padding: 15px;
        margin-bottom: 15px;
        background-color: rgba(67, 97, 238, 0.03);
        border-radius: 8px;
    }
    
    .new-image-preview {
        max-width: 100%;
        height: auto;
        max-height: 200px;
        object-fit: contain;
        margin-top: 15px;
    }
    
    .remove-image {
        width: 34px;
        height: 34px;
        font-size: 14px;
        top: 15px;
        right: 15px;
    }
    
    /* Form element improvements */
    input[type="text"],
    input[type="date"],
    select,
    textarea,
    button,
    .btn {
        width: 100%;
        padding: 12px;
        min-height: 44px;
        font-size: 16px !important; /* Prevent iOS zoom */
        border-radius: 8px;
    }
    
    textarea {
        min-height: 100px;
    }
    
    input[type="file"] {
        padding: 10px 0 !important;
    }
    
    .form-text {
        margin-top: 5px;
        font-size: 0.85rem;
        color: #666;
    }
    
    /* Header improvements */
    .header {
        flex-direction: column;
        align-items: flex-start;
        margin-bottom: 15px;
        padding: 15px;
    }
    
    .header h1 {
        margin-bottom: 15px;
        font-size: 1.4rem;
        width: 100%;
    }
    
    .header .btn {
        width: 100%;
        justify-content: center;
    }
    
    /* Current images section */
    .current-images {
        margin-bottom: 25px;
    }
    
    .current-images h4 {
        margin-bottom: 15px;
        font-size: 1.1rem;
        color: var(--primary-color);
    }
    
    /* Form actions */
    .form-actions {
        flex-direction: column;
        gap: 10px;
        margin-top: 25px;
    }
    
    .form-actions .btn {
        width: 100%;
        justify-content: center;
        margin: 0;
    }
    
    /* Reference images container */
    .reference-images-container {
        margin-top: 25px;
    }
    
    .reference-images-container h4 {
        margin-bottom: 15px;
        font-size: 1.1rem;
        color: var(--primary-color);
    }
    
    #add-new-image {
        margin-top: 15px;
        width: 100%;
    }
    
    /* Alert styling */
    .alert {
        padding: 12px 15px;
        font-size: 0.9rem;
        border-radius: 8px;
        margin-bottom: 15px;
    }
}

@media (max-width: 480px) {
    .card-header h2 {
        font-size: 1.1rem;
    }
    
    .header h1 {
        font-size: 1.3rem;
    }
    
    .form-group label {
        font-size: 0.9rem;
    }
    
    .form-text {
        font-size: 0.8rem;
    }
    
    .image-item, .new-image-item {
        padding: 12px;
    }
    
    .current-images h4, .reference-images-container h4 {
        font-size: 1rem;
    }
    
    .remove-image {
        width: 30px;
        height: 30px;
        font-size: 12px;
    }
}
    </style>
</head>
<body>
    <div class="container">
        <?php include 'includes/sidebar.php'; ?>
        
        <div class="main-content">
            <div class="header">
                <h1>Editare Task</h1>
                <a href="view_task.php?id=<?php echo $task_id; ?>" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Înapoi la Task
                </a>
            </div>
            
            <?php if (isset($error_message)): ?>
                <div class="alert alert-danger">
                    <?php echo $error_message; ?>
                </div>
            <?php endif; ?>
            
            <div class="content">
                <div class="card">
                    <div class="card-header">
                        <h2>Detalii Task</h2>
                    </div>
                    
                    <div class="card-body">
                        <form method="POST" action="" enctype="multipart/form-data">
                            <div class="form-group">
                                <label for="title">Titlu Task:</label>
                                <input type="text" id="title" name="title" value="<?php echo htmlspecialchars($task['title']); ?>" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="description">Descriere:</label>
                                <textarea id="description" name="description" rows="4" required><?php echo htmlspecialchars($task['description']); ?></textarea>
                            </div>
                            
                            <div class="client-section">
                                <label>Client:</label>
                                <div class="client-options">
                                    <label class="client-option">
                                        <input type="radio" name="client_source" value="none" <?php echo (empty($task['client_id']) && empty($task['client_name'])) ? 'checked' : ''; ?>> Fără client
                                    </label>
                                    <label class="client-option">
                                        <input type="radio" name="client_source" value="existing" <?php echo !empty($task['client_id']) ? 'checked' : ''; ?>> Client existent
                                    </label>
                                    <label class="client-option">
                                        <input type="radio" name="client_source" value="manual" <?php echo (empty($task['client_id']) && !empty($task['client_name'])) ? 'checked' : ''; ?>> Introducere manuală
                                    </label>
                                </div>
                                
                                <div id="existing_client_section" <?php echo !empty($task['client_id']) ? 'style="display: block;"' : ''; ?>>
                                    <div class="form-group">
                                        <label for="client_id">Selectează client:</label>
                                        <select id="client_id" name="client_id">
                                            <option value="">Selectează client</option>
                                            <?php foreach ($clients as $client): ?>
                                                <option value="<?php echo $client['id']; ?>" <?php echo $client['id'] == $task['client_id'] ? 'selected' : ''; ?>>
                                                    <?php echo $client['name'] . ' (' . ($client['type'] === 'individual' ? 'Persoană Fizică' : 'Firmă') . ')'; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                
                                <div id="manual_client_section" <?php echo (empty($task['client_id']) && !empty($task['client_name'])) ? 'style="display: block;"' : ''; ?>>
                                    <div class="form-group">
                                        <label for="client_name">Nume client:</label>
                                        <input type="text" id="client_name" name="client_name" value="<?php echo htmlspecialchars($task['client_name'] ?? ''); ?>">
                                    </div>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="assigned_to">Asignat către:</label>
                                    <select id="assigned_to" name="assigned_to" required>
                                        <option value="">Selectează utilizator</option>
                                        <?php foreach ($users as $user): ?>
                                            <option value="<?php echo $user['id']; ?>" <?php echo $user['id'] == $task['assigned_to'] ? 'selected' : ''; ?>>
                                                <?php echo $user['first_name'] . ' ' . $user['last_name']; ?>
                                                <?php echo $user['id'] == $_SESSION['user_id'] ? ' (Tu)' : ''; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div class="form-group">
                                    <label for="priority">Prioritate:</label>
                                    <select id="priority" name="priority" required>
                                        <option value="low" <?php echo $task['priority'] === 'low' ? 'selected' : ''; ?>>Scăzută</option>
                                        <option value="medium" <?php echo $task['priority'] === 'medium' ? 'selected' : ''; ?>>Medie</option>
                                        <option value="high" <?php echo $task['priority'] === 'high' ? 'selected' : ''; ?>>Ridicată</option>
                                    </select>
                                </div>
                                
                                <div class="form-group">
                                    <label for="status">Status:</label>
                                    <select id="status" name="status" required>
                                        <option value="new" <?php echo $task['status'] === 'new' ? 'selected' : ''; ?>>Nou</option>
                                        <option value="in_progress" <?php echo $task['status'] === 'in_progress' ? 'selected' : ''; ?>>În lucru</option>
                                        <option value="completed" <?php echo $task['status'] === 'completed' ? 'selected' : ''; ?>>Finalizat</option>
                                        <option value="cancelled" <?php echo $task['status'] === 'cancelled' ? 'selected' : ''; ?>>Anulat</option>
                                    </select>
                                </div>
                                
                                <div class="form-group">
                                    <label for="due_date">Termen limită:</label>
                                    <input type="date" id="due_date" name="due_date" value="<?php echo $task['due_date'] ?? ''; ?>">
                                </div>
                            </div>
                            
                            <div class="reference-images-container">
                                <label>Imagini de referință:</label>
                                
                                <?php if (count($images) > 0): ?>
                                <div class="current-images">
                                    <h4>Imagini existente</h4>
                                    <?php foreach ($images as $image): ?>
                                        <div class="image-item">
                                            <img src="<?php echo $image['image_path']; ?>" alt="Imagine referință" class="image-preview">
                                            <div class="image-details">
                                                <div class="form-group">
                                                    <label for="image_description_<?php echo $image['id']; ?>">Descriere imagine:</label>
                                                    <input type="text" id="image_description_<?php echo $image['id']; ?>" name="image_descriptions[<?php echo $image['id']; ?>]" value="<?php echo htmlspecialchars($image['description'] ?? ''); ?>" placeholder="Descriere opțională">
                                                </div>
                                                <div class="image-actions">
                                                    <label class="delete-checkbox">
                                                        <input type="checkbox" name="delete_image[]" value="<?php echo $image['id']; ?>"> Șterge această imagine
                                                    </label>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                                
                                <h4>Adaugă imagini noi</h4>
                                <div id="new-images-container">
                                    <div class="new-image-item">
                                        <div class="form-group">
                                            <label for="new_image_0">Imagine:</label>
                                            <input type="file" id="new_image_0" name="new_images[]" accept="image/*" onchange="previewNewImage(this, 'new_image_preview_0')">
                                            <p class="form-text">Format acceptat: JPG, PNG, GIF. Dimensiune maximă: 5MB.</p>
                                            <img id="new_image_preview_0" src="#" alt="Preview" class="new-image-preview">
                                        </div>
                                        <div class="form-group">
                                            <label for="new_image_description_0">Descriere imagine:</label>
                                            <input type="text" id="new_image_description_0" name="new_image_descriptions[]" placeholder="Descriere opțională">
                                        </div>
                                    </div>
                                </div>
                                
                                <button type="button" class="btn btn-secondary" id="add-new-image">
                                    <i class="fas fa-plus"></i> Adaugă Imagine
                                </button>
                            </div>
                            
                            <div class="form-actions">
                                <a href="view_task.php?id=<?php echo $task_id; ?>" class="btn btn-secondary">Anulează</a>
                                <button type="submit" class="btn btn-primary">Salvează Modificările</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="js/script.js"></script>
    <script>
        // Client source selection
        const clientSourceRadios = document.querySelectorAll('input[name="client_source"]');
        const existingClientSection = document.getElementById('existing_client_section');
        const manualClientSection = document.getElementById('manual_client_section');
        
        clientSourceRadios.forEach(radio => {
            radio.addEventListener('change', function() {
                existingClientSection.style.display = 'none';
                manualClientSection.style.display = 'none';
                
                if (this.value === 'existing') {
                    existingClientSection.style.display = 'block';
                } else if this.value === 'manual') {
                    manualClientSection.style.display = 'block';
                }
            });
        });
        
        // Image preview function for new images
        function previewNewImage(input, previewId) {
            const preview = document.getElementById(previewId);
            
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                }
                
                reader.readAsDataURL(input.files[0]);
            } else {
                preview.src = '#';
                preview.style.display = 'none';
            }
        }
        
        // Add new image field
        let newImageCount = 1;
        
        document.getElementById('add-new-image').addEventListener('click', function() {
            const container = document.getElementById('new-images-container');
            const newItem = document.createElement('div');
            newItem.className = 'new-image-item';
            newItem.innerHTML = `
                <button type="button" class="remove-image" onclick="removeNewImageItem(this)">
                    <i class="fas fa-times"></i>
                </button>
                <div class="form-group">
                    <label for="new_image_${newImageCount}">Imagine:</label>
                    <input type="file" id="new_image_${newImageCount}" name="new_images[]" accept="image/*" onchange="previewNewImage(this, 'new_image_preview_${newImageCount}')">
                    <p class="form-text">Format acceptat: JPG, PNG, GIF. Dimensiune maximă: 5MB.</p>
                    <img id="new_image_preview_${newImageCount}" src="#" alt="Preview" class="new-image-preview">
                </div>
                <div class="form-group">
                    <label for="new_image_description_${newImageCount}">Descriere imagine:</label>
                    <input type="text" id="new_image_description_${newImageCount}" name="new_image_descriptions[]" placeholder="Descriere opțională">
                </div>
            `;
            
            container.appendChild(newItem);
            newImageCount++;
        });
        
        // Remove new image item
        function removeNewImageItem(button) {
            const item = button.parentNode;
            const container = document.getElementById('new-images-container');
            container.removeChild(item);
        }
    </script>
</body>
</html>
