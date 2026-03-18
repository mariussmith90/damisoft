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
        $due_date = !empty($_POST['due_date']) ? $_POST['due_date'] : null;
        
        // Handle client data
        $client_id = null;
        $client_name = null;
        
        if ($_POST['client_source'] === 'existing' && !empty($_POST['client_id'])) {
            $client_id = $_POST['client_id'];
        } elseif ($_POST['client_source'] === 'manual' && !empty($_POST['client_name'])) {
            $client_name = $_POST['client_name'];
        }
        
        // Insert task
        $stmt = $conn->prepare("INSERT INTO tasks (title, description, client_id, client_name, assigned_to, created_by, priority, due_date, status) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'new')");
        $stmt->bind_param("ssisssss", $title, $description, $client_id, $client_name, $assigned_to, $user_id, $priority, $due_date);
        
        if ($stmt->execute()) {
            $task_id = $conn->insert_id;
            
            // Process reference images if uploaded
            if (isset($_FILES['reference_images']) && !empty($_FILES['reference_images']['name'][0])) {
                // Create directory if it doesn't exist
                if (!file_exists('uploads/tasks/')) {
                    mkdir('uploads/tasks/', 0777, true);
                }
                
                $stmt = $conn->prepare("INSERT INTO task_images (task_id, image_path, description) VALUES (?, ?, ?)");
                
                for ($i = 0; $i < count($_FILES['reference_images']['name']); $i++) {
                    if ($_FILES['reference_images']['error'][$i] === 0) {
                        $file_name = $_FILES['reference_images']['name'][$i];
                        $file_tmp = $_FILES['reference_images']['tmp_name'][$i];
                        $file_size = $_FILES['reference_images']['size'][$i];
                        
                        // Generate unique filename
                        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                        $allowed = array('jpg', 'jpeg', 'png', 'gif');
                        
                        if (in_array($file_ext, $allowed)) {
                            if ($file_size <= 5242880) { // 5MB max
                                $file_name_new = 'task_' . $task_id . '_' . time() . '_' . $i . '.' . $file_ext;
                                $file_destination = 'uploads/tasks/' . $file_name_new;
                                
                                if (move_uploaded_file($file_tmp, $file_destination)) {
                                    $image_description = isset($_POST['image_descriptions'][$i]) ? $_POST['image_descriptions'][$i] : '';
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
            $action = "a creat un nou task: $title";
            $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
            $stmt->bind_param("is", $user_id, $action);
            $stmt->execute();
            
            // Commit transaction
            $conn->commit();
            
            // Redirect to tasks page
            header("Location: tasks.php?success=1");
            exit();
        } else {
            throw new Exception("Eroare la crearea task-ului");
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
    <title>DamisSoft - Adaugă Task</title>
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
        
        .image-upload-item {
            margin-bottom: 15px;
            padding: 15px;
            background-color: #f9f9f9;
            border-radius: 5px;
            position: relative;
        }
        
        .image-preview {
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
    
    .image-upload-item {
        padding: 15px;
        margin-bottom: 15px;
        background-color: rgba(67, 97, 238, 0.03);
        border-radius: 8px;
    }
    
    .image-preview {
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
    
    /* Reference images section */
    .reference-images-container {
        background-color: rgba(67, 97, 238, 0.03);
        padding: 15px;
        border-radius: 8px;
        margin-top: 20px;
    }
    
    #add-image {
        margin-top: 15px;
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
    
    .image-upload-item {
        padding: 12px;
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
                <h1>Adaugă Task Nou</h1>
                <a href="tasks.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Înapoi la Lista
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
                                <input type="text" id="title" name="title" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="description">Descriere:</label>
                                <textarea id="description" name="description" rows="4" required></textarea>
                            </div>
                            
                            <div class="client-section">
                                <label>Client:</label>
                                <div class="client-options">
                                    <label class="client-option">
                                        <input type="radio" name="client_source" value="none" checked> Fără client
                                    </label>
                                    <label class="client-option">
                                        <input type="radio" name="client_source" value="existing"> Client existent
                                    </label>
                                    <label class="client-option">
                                        <input type="radio" name="client_source" value="manual"> Introducere manuală
                                    </label>
                                </div>
                                
                                <div id="existing_client_section">
                                    <div class="form-group">
                                        <label for="client_id">Selectează client:</label>
                                        <select id="client_id" name="client_id">
                                            <option value="">Selectează client</option>
                                            <?php foreach ($clients as $client): ?>
                                                <option value="<?php echo $client['id']; ?>">
                                                    <?php echo $client['name'] . ' (' . ($client['type'] === 'individual' ? 'Persoană Fizică' : 'Firmă') . ')'; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                
                                <div id="manual_client_section">
                                    <div class="form-group">
                                        <label for="client_name">Nume client:</label>
                                        <input type="text" id="client_name" name="client_name">
                                    </div>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="assigned_to">Asignat către:</label>
                                    <select id="assigned_to" name="assigned_to" required>
                                        <option value="">Selectează utilizator</option>
                                        <?php foreach ($users as $user): ?>
                                            <option value="<?php echo $user['id']; ?>" <?php echo $user['id'] == $user_id ? 'selected' : ''; ?>>
                                                <?php echo $user['first_name'] . ' ' . $user['last_name']; ?>
                                                <?php echo $user['id'] == $user_id ? ' (Tu)' : ''; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div class="form-group">
                                    <label for="priority">Prioritate:</label>
                                    <select id="priority" name="priority" required>
                                        <option value="low">Scăzută</option>
                                        <option value="medium" selected>Medie</option>
                                        <option value="high">Ridicată</option>
                                    </select>
                                </div>
                                
                                <div class="form-group">
                                    <label for="due_date">Termen limită:</label>
                                    <input type="date" id="due_date" name="due_date" min="<?php echo date('Y-m-d'); ?>">
                                </div>
                            </div>
                            
                            <div class="reference-images-container">
                                <label>Imagini de referință:</label>
                                <div id="images-container">
                                    <div class="image-upload-item">
                                        <div class="form-group">
                                            <label for="reference_image_0">Imagine:</label>
                                            <input type="file" id="reference_image_0" name="reference_images[]" accept="image/*" onchange="previewImage(this, 'image_preview_0')">
                                            <p class="form-text">Format acceptat: JPG, PNG, GIF. Dimensiune maximă: 5MB.</p>
                                            <img id="image_preview_0" src="#" alt="Preview" class="image-preview">
                                        </div>
                                        <div class="form-group">
                                            <label for="image_description_0">Descriere imagine:</label>
                                            <input type="text" id="image_description_0" name="image_descriptions[]" placeholder="Descriere opțională">
                                        </div>
                                    </div>
                                </div>
                                
                                <button type="button" class="btn btn-secondary" id="add-image">
                                    <i class="fas fa-plus"></i> Adaugă Imagine
                                </button>
                            </div>
                            
                            <div class="form-actions">
                                <a href="tasks.php" class="btn btn-secondary">Anulează</a>
                                <button type="submit" class="btn btn-primary">Salvează Task</button>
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
                } else if (this.value === 'manual') {
                    manualClientSection.style.display = 'block';
                }
            });
        });
        
        // Image preview function
        function previewImage(input, previewId) {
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
        
        // Add image field
        let imageCount = 1;
        
        document.getElementById('add-image').addEventListener('click', function() {
            const container = document.getElementById('images-container');
            const newItem = document.createElement('div');
            newItem.className = 'image-upload-item';
            newItem.innerHTML = `
                <button type="button" class="remove-image" onclick="removeImageItem(this)">
                    <i class="fas fa-times"></i>
                </button>
                <div class="form-group">
                    <label for="reference_image_${imageCount}">Imagine:</label>
                    <input type="file" id="reference_image_${imageCount}" name="reference_images[]" accept="image/*" onchange="previewImage(this, 'image_preview_${imageCount}')">
                    <p class="form-text">Format acceptat: JPG, PNG, GIF. Dimensiune maximă: 5MB.</p>
                    <img id="image_preview_${imageCount}" src="#" alt="Preview" class="image-preview">
                </div>
                <div class="form-group">
                    <label for="image_description_${imageCount}">Descriere imagine:</label>
                    <input type="text" id="image_description_${imageCount}" name="image_descriptions[]" placeholder="Descriere opțională">
                </div>
            `;
            
            container.appendChild(newItem);
            imageCount++;
        });
        
        // Remove image item
        function removeImageItem(button) {
            const item = button.parentNode;
            const container = document.getElementById('images-container');
            container.removeChild(item);
        }
    </script>
</body>
</html>
