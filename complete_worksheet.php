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

// Check if worksheet ID is provided
if (!isset($_GET['id'])) {
    header("Location: worksheets.php");
    exit();
}

$worksheet_id = $_GET['id'];

// Get worksheet details
$stmt = $conn->prepare("SELECT w.*, c.name as client_name, u.first_name, u.last_name 
                      FROM worksheets w 
                      JOIN clients c ON w.client_id = c.id 
                      JOIN users u ON w.responsible_id = u.id 
                      WHERE w.id = ?");
$stmt->bind_param("i", $worksheet_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: worksheets.php");
    exit();
}

$worksheet = $result->fetch_assoc();

// Check if user has permission to complete this worksheet
if ($user_role !== 'admin' && $worksheet['responsible_id'] != $user_id) {
    header("Location: view_worksheet.php?id=$worksheet_id&error=permission");
    exit();
}

// Check if worksheet is already completed
if ($worksheet['status'] === 'completed') {
    header("Location: view_worksheet.php?id=$worksheet_id");
    exit();
}

// Get worksheet products
$stmt = $conn->prepare("SELECT * FROM worksheet_products WHERE worksheet_id = ?");
$stmt->bind_param("i", $worksheet_id);
$stmt->execute();
$result = $stmt->get_result();
$products = $result->fetch_all(MYSQLI_ASSOC);

// Get all materials
$stmt = $conn->prepare("SELECT * FROM materials ORDER BY name");
$stmt->execute();
$result = $stmt->get_result();
$materials = $result->fetch_all(MYSQLI_ASSOC);

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Begin transaction
    $conn->begin_transaction();
    
    try {
        // Update worksheet status to completed
        $stmt = $conn->prepare("UPDATE worksheets SET status = 'completed', completed_at = CURRENT_TIMESTAMP WHERE id = ?");
        $stmt->bind_param("i", $worksheet_id);
        $stmt->execute();
        
        // Process materials for each product
        foreach ($products as $product) {
            $product_id = $product['id'];
            
            // Check if materials were selected for this product
            if (!isset($_POST['materials'][$product_id]) || empty($_POST['materials'][$product_id])) {
                throw new Exception("Nu ați selectat materiale pentru produsul: " . $product['name']);
            }
            
            // Process each material
            foreach ($_POST['materials'][$product_id] as $material_data) {
                // Check if it's a custom material
                if ($material_data['id'] === 'custom') {
                    // Add custom material
                    if (empty($material_data['name']) || empty($material_data['quantity']) || empty($material_data['unit'])) {
                        throw new Exception("Informații incomplete pentru materialul personalizat la produsul: " . $product['name']);
                    }
                    
                    // Insert custom material for this product
                    $stmt = $conn->prepare("INSERT INTO worksheet_materials 
                                          (worksheet_id, product_id, material_name, quantity, unit, is_custom) 
                                          VALUES (?, ?, ?, ?, ?, 1)");
                    $stmt->bind_param("iisds", $worksheet_id, $product_id, $material_data['name'], 
                                     $material_data['quantity'], $material_data['unit']);
                    $stmt->execute();
                } else {
                    // Regular material from database
                    $material_id = $material_data['id'];
                    $quantity = $material_data['quantity'];
                    
                    // Get material details
                    $stmt_mat = $conn->prepare("SELECT * FROM materials WHERE id = ?");
                    $stmt_mat->bind_param("i", $material_id);
                    $stmt_mat->execute();
                    $result_mat = $stmt_mat->get_result();
                    
                    if ($result_mat->num_rows === 0) {
                        throw new Exception("Materialul selectat nu există în baza de date.");
                    }
                    
                    $material = $result_mat->fetch_assoc();
                    
                    // Check if there's enough material in stock
                    if ($quantity > $material['quantity']) {
                        throw new Exception("Nu există suficient material în stoc: " . $material['name']);
                    }
                    
                    // Update material quantity in stock
                    $new_quantity = $material['quantity'] - $quantity;
                    $stmt_update = $conn->prepare("UPDATE materials SET quantity = ? WHERE id = ?");
                    $stmt_update->bind_param("di", $new_quantity, $material_id);
                    $stmt_update->execute();
                    
                    // Insert material usage record
                    $stmt = $conn->prepare("INSERT INTO worksheet_materials 
                                          (worksheet_id, product_id, material_id, quantity) 
                                          VALUES (?, ?, ?, ?)");
                    $stmt->bind_param("iiid", $worksheet_id, $product_id, $material_id, $quantity);
                    $stmt->execute();
                }
            }
            
            // Process product images if uploaded
            if (isset($_FILES['product_images']) && isset($_FILES['product_images']['name'][$product_id]) && is_array($_FILES['product_images']['name'][$product_id])) {
                $product_images = $_FILES['product_images'];
                $is_first_image = true;
                
                // Loop through all product images for this product
                for ($j = 0; $j < count($product_images['name'][$product_id]); $j++) {
                    if (!empty($product_images['name'][$product_id][$j])) {
                        $file_name = $product_images['name'][$product_id][$j];
                        $file_tmp = $product_images['tmp_name'][$product_id][$j];
                        $file_size = $product_images['size'][$product_id][$j];
                        $file_error = $product_images['error'][$product_id][$j];
                        
                        // Generate unique filename
                        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                        $allowed = array('jpg', 'jpeg', 'png', 'gif');
                        
                        if (in_array($file_ext, $allowed)) {
                            if ($file_error === 0) {
                                if ($file_size <= 5242880) { // 5MB max
                                    $file_name_new = 'product_' . $worksheet_id . '_' . $product_id . '_' . time() . '_' . $j . '.' . $file_ext;
                                    $file_destination = 'uploads/products/' . $file_name_new;
                                    
                                    // Create directory if it doesn't exist
                                    if (!file_exists('uploads/products/')) {
                                        mkdir('uploads/products/', 0777, true);
                                    }
                                    
                                    if (move_uploaded_file($file_tmp, $file_destination)) {
                                        // Save first image as main image
                                        if ($is_first_image) {
                                            $stmt = $conn->prepare("UPDATE worksheet_products SET image_path = ? WHERE id = ?");
                                            $stmt->bind_param("si", $file_destination, $product_id);
                                            $stmt->execute();
                                            $is_first_image = false;
                                        }
                                        
                                        // Insert into product_final_images table
                                        $stmt_prod = $conn->prepare("INSERT INTO product_final_images (product_id, image_path) VALUES (?, ?)");
                                        $stmt_prod->bind_param("is", $product_id, $file_destination);
                                        $stmt_prod->execute();
                                    } else {
                                        throw new Exception("Eroare la încărcarea imaginii pentru produsul: " . $product['name']);
                                    }
                                } else {
                                    throw new Exception("Imaginea este prea mare (max 5MB) pentru produsul: " . $product['name']);
                                }
                            } else {
                                throw new Exception("Eroare la încărcarea imaginii pentru produsul: " . $product['name']);
                            }
                        } else if (!empty($file_name)) {
                            throw new Exception("Tip de fișier neacceptat pentru produsul: " . $product['name']);
                        }
                    }
                }
            }
        }
        
        // Log activity
        $action = "a finalizat fișa de lucru #$worksheet_id și a adăugat materialele utilizate";
        $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $action);
        $stmt->execute();
        
        // Commit transaction
        $conn->commit();
        
        // Redirect to view worksheet
        header("Location: view_worksheet.php?id=$worksheet_id&completed=1");
        exit();
    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();
        $error_message = $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DamisSoft - Finalizare Fișă de Lucru</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .product-section {
            margin-bottom: 30px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 20px;
            background-color: #f9f9f9;
        }
        
        .product-section h3 {
            margin-top: 0;
            padding-bottom: 10px;
            border-bottom: 1px solid var(--border-color);
        }
        
        .material-item {
            background-color: white;
            border: 1px solid var(--border-color);
            border-radius: 6px;
            padding: 15px;
            margin-bottom: 15px;
        }
        
        .material-item .form-row {
            display: flex;
            gap: 15px;
            margin-bottom: 10px;
        }
        
        .material-item .form-row .form-group {
            flex: 1;
        }
        
        .dimensions-container {
            display: flex;
            gap: 10px;
            align-items: center;
            margin-top: 10px;
        }
        
        .dimensions-container .form-group {
            flex: 1;
        }
        
        .dimensions-result {
            background-color: #f0f0f0;
            padding: 8px 12px;
            border-radius: 4px;
            font-weight: bold;
            margin-top: 10px;
        }
        
        .add-material-btn {
            margin-bottom: 20px;
        }
        
        .custom-material {
            background-color: #fff8e1;
        }
        
        .image-preview {
            max-width: 200px;
            max-height: 200px;
            margin-top: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            display: none;
        }

        .images-container {
            margin-bottom: 10px;
        }

        .image-upload-field {
            margin-bottom: 10px;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            background-color: #f9f9f9;
        }

        .image-preview-container {
            margin-top: 5px;
        }

        .add-image-btn {
            margin-bottom: 15px;
        }
        
        /* Material Selection Modal */
        .material-modal {
            display: none;
            position: fixed;
            z-index: 2000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(3px);
        }
        
        .material-modal-content {
            background-color: #fff;
            margin: 10% auto;
            width: 90%;
            max-width: 800px;
            border-radius: 8px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
            animation: modalFadeIn 0.3s;
            max-height: 80vh;
            display: flex;
            flex-direction: column;
        }
        
        @keyframes modalFadeIn {
            from {opacity: 0; transform: translateY(-20px);}
            to {opacity: 1; transform: translateY(0);}
        }
        
        .material-modal-header {
            padding: 15px 20px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            background-color: #fff;
            border-radius: 8px 8px 0 0;
            z-index: 10;
        }
        
        .material-modal-header h3 {
            margin: 0;
            font-size: 1.2rem;
        }
        
        .material-modal-close {
            font-size: 1.5rem;
            cursor: pointer;
            color: #777;
            transition: color 0.2s;
        }
        
        .material-modal-close:hover {
            color: var(--danger-color);
        }
        
        .material-modal-body {
            padding: 20px;
            overflow-y: auto;
            flex: 1;
        }
        
        .material-search-container {
            margin-bottom: 15px;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .material-search-input {
            flex: 1;
            min-width: 200px;
            position: relative;
        }
        
        .material-search-input input {
            width: 100%;
            padding: 10px 15px 10px 40px;
            border: 1px solid var(--border-color);
            border-radius: 30px;
            font-size: 0.9rem;
        }
        
        .material-search-input i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
        }
        
        .material-filter-container {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .material-filter-select {
            min-width: 120px;
            padding: 8px 12px;
            border: 1px solid var(--border-color);
            border-radius: 4px;
            font-size: 0.9rem;
        }
        
        .material-list {
            margin-top: 15px;
            border: 1px solid var(--border-color);
            border-radius: 6px;
            overflow: hidden;
        }
        
        .material-list-header {
            display: grid;
            grid-template-columns: 1fr 100px 100px 100px;
            padding: 10px 15px;
            background-color: #f8f9fa;
            border-bottom: 1px solid var(--border-color);
            font-weight: 600;
        }
        
        .material-list-item {
            display: grid;
            grid-template-columns: 1fr 100px 100px 100px;
            padding: 12px 15px;
            border-bottom: 1px solid var(--border-color);
            cursor: pointer;
            transition: background-color 0.2s;
        }
        
        .material-list-item:last-child {
            border-bottom: none;
        }
        
        .material-list-item:hover {
            background-color: rgba(67, 97, 238, 0.05);
        }
        
        .material-list-item.selected {
            background-color: rgba(67, 97, 238, 0.1);
        }
        
        .material-name {
            font-weight: 500;
        }
        
        .material-quantity, .material-unit, .material-price {
            text-align: center;
        }
        
        .material-modal-footer {
            padding: 15px 20px;
            border-top: 1px solid var(--border-color);
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            position: sticky;
            bottom: 0;
            background-color: #fff;
            border-radius: 0 0 8px 8px;
        }
        
        .no-materials-message {
            padding: 20px;
            text-align: center;
            color: #6c757d;
        }
        
        /* Mobile optimizations */
        @media (max-width: 768px) {
            .material-modal-content {
                width: 95%;
                margin: 5% auto;
                max-height: 90vh;
            }
            
            .material-list-header, .material-list-item {
                grid-template-columns: 1fr 70px 70px 70px;
                font-size: 0.9rem;
                padding: 10px;
            }
            
            .material-modal-header h3 {
                font-size: 1.1rem;
            }
            
            .material-modal-body {
                padding: 15px;
            }
            
            .material-modal-footer .btn {
                padding: 8px 15px;
                font-size: 0.9rem;
            }
        }
        
        @media (max-width: 576px) {
            .material-list-header, .material-list-item {
                grid-template-columns: 1fr 60px 60px;
            }
            
            .material-list-header div:nth-child(4), 
            .material-list-item div:nth-child(4) {
                display: none;
            }
            
            .material-search-container {
                flex-direction: column;
            }
            
            .material-filter-container {
                width: 100%;
            }
            
            .material-filter-select {
                flex: 1;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <?php include 'includes/sidebar.php'; ?>
        
        <div class="main-content">
            <div class="header">
                <h1>Finalizare Fișă de Lucru #<?php echo $worksheet_id; ?></h1>
                <a href="view_worksheet.php?id=<?php echo $worksheet_id; ?>" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Înapoi la Fișa de Lucru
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
                        <h2>Adăugare Materiale Utilizate</h2>
                    </div>
                    
                    <div class="card-body">
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle"></i> Pentru a finaliza fișa de lucru, trebuie să adăugați materialele utilizate pentru fiecare produs. Materialele vor fi scăzute din stoc.
                        </div>
                        
                        <form method="POST" action="" enctype="multipart/form-data">
                            <?php foreach ($products as $product): ?>
                                <div class="product-section" id="product-<?php echo $product['id']; ?>">
                                    <h3><?php echo $product['name']; ?> (<?php echo $product['quantity']; ?> buc)</h3>
                                    
                                    <div class="form-group">
                                        <label>Imagini Produs:</label>
                                        <div id="product-images-container-<?php echo $product['id']; ?>" class="images-container">
                                            <div class="image-upload-field">
                                                <input type="file" name="product_images[<?php echo $product['id']; ?>][]" accept="image/*" onchange="previewUploadedImage(this)">
                                                <div class="image-preview-container">
                                                    <img src="#" alt="Preview" class="image-preview" style="display: none;">
                                                </div>
                                            </div>
                                        </div>
                                        <button type="button" class="btn btn-secondary add-image-btn" onclick="addProductImageField(<?php echo $product['id']; ?>)">
                                            <i class="fas fa-plus"></i> Adaugă Imagine
                                        </button>
                                    </div>
                                    
                                    <div class="materials-container" id="materials-container-<?php echo $product['id']; ?>">
                                        <!-- Materials will be added here dynamically -->
                                    </div>
                                    
                                    <button type="button" class="btn btn-secondary add-material-btn" onclick="openMaterialSelectionModal(<?php echo $product['id']; ?>)">
                                        <i class="fas fa-plus"></i> Adaugă Material din Stoc
                                    </button>
                                    
                                    <button type="button" class="btn btn-secondary add-material-btn" onclick="addMaterial(<?php echo $product['id']; ?>, true)">
                                        <i class="fas fa-plus"></i> Adaugă Material Personalizat
                                    </button>
                                </div>
                            <?php endforeach; ?>
                            
                            <div class="form-actions">
                                <button type="submit" class="btn btn-success">
                                    <i class="fas fa-check"></i> Finalizează Fișa de Lucru
                                </button>
                                <a href="view_worksheet.php?id=<?php echo $worksheet_id; ?>" class="btn btn-secondary">Anulează</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal pentru selecția materialelor -->
    <div id="materialSelectionModal" class="material-modal">
        <div class="material-modal-content">
            <div class="material-modal-header">
                <h3>Selectare Material</h3>
                <span class="material-modal-close">&times;</span>
            </div>
            <div class="material-modal-body">
                <div class="material-search-container">
                    <div class="material-search-input">
                        <i class="fas fa-search"></i>
                        <input type="text" id="materialSearchInput" placeholder="Caută material...">
                    </div>
                    <div class="material-filter-container">
                        <select id="materialUnitFilter" class="material-filter-select">
                            <option value="">Toate unitățile</option>
                            <option value="buc">Bucată</option>
                            <option value="m">Metru</option>
                            <option value="m2">Metru pătrat</option>
                            <option value="kg">Kilogram</option>
                            <option value="l">Litru</option>
                            <option value="set">Set</option>
                        </select>
                        <select id="materialSortFilter" class="material-filter-select">
                            <option value="name">Sortare după nume</option>
                            <option value="quantity_desc">Cantitate (desc)</option>
                            <option value="quantity_asc">Cantitate (asc)</option>
                            <option value="price_desc">Preț (desc)</option>
                            <option value="price_asc">Preț (asc)</option>
                        </select>
                    </div>
                </div>
                
                <div class="material-list">
                    <div class="material-list-header">
                        <div>Nume</div>
                        <div>Cantitate</div>
                        <div>Unitate</div>
                        <div>Preț</div>
                    </div>
                    <div id="materialListContainer">
                        <!-- Materials will be loaded here dynamically -->
                    </div>
                </div>
            </div>
            <div class="material-modal-footer">
                <button type="button" class="btn btn-secondary" id="cancelMaterialSelection">Anulează</button>
                <button type="button" class="btn btn-primary" id="confirmMaterialSelection">Selectează</button>
            </div>
        </div>
    </div>

    <script src="js/script.js"></script>
    <script>
        // Store materials data in JavaScript
        const materials = <?php echo json_encode($materials); ?>;
        let currentProductId = null;
        let selectedMaterialId = null;
        
        // Function to add material field for custom materials
        function addMaterial(productId, isCustom) {
            if (isCustom) {
                // For custom materials, use the original implementation
                const container = document.getElementById(`materials-container-${productId}`);
                const materialCount = container.querySelectorAll('.material-item').length;
                const materialId = `material-${productId}-${materialCount}`;
                
                let html = `
                    <div class="material-item custom-material" id="${materialId}">
                        <div class="form-row">
                            <input type="hidden" name="materials[${productId}][${materialCount}][id]" value="custom">
                            <div class="form-group">
                                <label for="${materialId}-name">Nume Material:</label>
                                <input type="text" id="${materialId}-name" name="materials[${productId}][${materialCount}][name]" required>
                            </div>
                            <div class="form-group">
                                <label for="${materialId}-quantity">Cantitate:</label>
                                <input type="number" id="${materialId}-quantity" name="materials[${productId}][${materialCount}][quantity]" step="0.01" min="0.01" required>
                            </div>
                            <div class="form-group">
                                <label for="${materialId}-unit">Unitate:</label>
                                <select id="${materialId}-unit" name="materials[${productId}][${materialCount}][unit]" required>
                                    <option value="buc">Bucată</option>
                                    <option value="m">Metru</option>
                                    <option value="m2">Metru pătrat</option>
                                    <option value="kg">Kilogram</option>
                                    <option value="l">Litru</option>
                                    <option value="set">Set</option>
                                </select>
                            </div>
                            <div class="form-group" style="flex: 0 0 auto; align-self: flex-end;">
                                <button type="button" class="btn btn-danger" onclick="removeMaterial('${materialId}')">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </div>
                    </div>`;
                
                // Create and append the new material item
                const div = document.createElement('div');
                div.innerHTML = html;
                container.appendChild(div);
            }
        }
        
        // Function to remove material field
        function removeMaterial(materialId) {
            const element = document.getElementById(materialId);
            element.parentNode.removeChild(element);
        }
        
        // Function to update material info when selection changes
        function updateMaterialInfo(materialId) {
            const select = document.getElementById(`${materialId}-select`);
            const quantityInput = document.getElementById(`${materialId}-quantity`);
            const unitDisplay = document.getElementById(`${materialId}-unit`);
            const dimensionsContainer = document.getElementById(`${materialId}-dimensions`);
            
            if (select.value) {
                const selectedOption = select.options[select.selectedIndex];
                const unit = selectedOption.getAttribute('data-unit');
                const stock = selectedOption.getAttribute('data-stock');
                
                quantityInput.disabled = false;
                quantityInput.max = stock;
                unitDisplay.textContent = unit;
                
                // Show dimensions fields for m2 materials
                if (unit === 'm2') {
                    dimensionsContainer.style.display = 'flex';
                } else {
                    dimensionsContainer.style.display = 'none';
                }
            } else {
                quantityInput.disabled = true;
                unitDisplay.textContent = '-';
                dimensionsContainer.style.display = 'none';
            }
        }
        
        // Function to calculate area from dimensions
        function calculateArea(materialId) {
            const lengthInput = document.getElementById(`${materialId}-length`);
            const widthInput = document.getElementById(`${materialId}-width`);
            const quantityInput = document.getElementById(`${materialId}-quantity`);
            const resultDisplay = document.getElementById(`${materialId}-result`);
            
            if (lengthInput.value && widthInput.value) {
                const length = parseFloat(lengthInput.value);
                const width = parseFloat(widthInput.value);
                
                if (length > 0 && width > 0) {
                    // Calculate area in square meters (convert from mm to m)
                    const area = (length * width) / 1000000;
                    const formattedArea = area.toFixed(4);
                    
                    resultDisplay.textContent = `${formattedArea} m²`;
                    quantityInput.value = formattedArea;
                }
            }
        }
        
        // Funcție pentru previzualizarea imaginii încărcate
        function previewUploadedImage(input) {
            const previewImg = input.nextElementSibling.querySelector("img");
            
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    previewImg.src = e.target.result;
                    previewImg.style.display = 'block';
                }
                
                reader.readAsDataURL(input.files[0]);
            } else {
                previewImg.src = '#';
                previewImg.style.display = 'none';
            }
        }

        // Funcție pentru adăugarea unui nou câmp de încărcare imagine
        function addProductImageField(productId) {
            const container = document.getElementById('product-images-container-' + productId);
            
            const fieldHtml = 
                '<div class="image-upload-field">' +
                    '<input type="file" name="product_images[' + productId + '][]" accept="image/*" onchange="previewUploadedImage(this)">' +
                    '<button type="button" class="btn btn-sm btn-danger" style="margin-left: 10px;" onclick="removeImageField(this)">' +
                        '<i class="fas fa-trash"></i> Șterge' +
                    '</button>' +
                    '<div class="image-preview-container">' +
                        '<img src="#" alt="Preview" class="image-preview" style="display: none;">' +
                    '</div>' +
                '</div>';
            
            // Adaugă noul câmp
            const tempDiv = document.createElement('div');
            tempDiv.innerHTML = fieldHtml;
            const newField = tempDiv.firstElementChild;
            container.appendChild(newField);
        }

        // Funcție pentru ștergerea unui câmp de încărcare imagine
        function removeImageField(button) {
            const field = button.closest('.image-upload-field');
            field.parentNode.removeChild(field);
        }
        
        // Material Selection Modal functionality
        document.addEventListener('DOMContentLoaded', function() {
            // Get modal elements
            const materialModal = document.getElementById('materialSelectionModal');
            const materialSearchInput = document.getElementById('materialSearchInput');
            const materialUnitFilter = document.getElementById('materialUnitFilter');
            const materialSortFilter = document.getElementById('materialSortFilter');
            const materialListContainer = document.getElementById('materialListContainer');
            const confirmMaterialBtn = document.getElementById('confirmMaterialSelection');
            const cancelMaterialBtn = document.getElementById('cancelMaterialSelection');
            const closeModalBtn = document.querySelector('.material-modal-close');
            
            // Function to open material selection modal
            window.openMaterialSelectionModal = function(productId) {
                currentProductId = productId;
                selectedMaterialId = null;
                
                // Reset filters
                materialSearchInput.value = '';
                materialUnitFilter.value = '';
                materialSortFilter.value = 'name';
                
                // Load and display materials
                renderMaterialList();
                
                // Show modal
                materialModal.style.display = 'block';
                
                // Focus on search input
                setTimeout(() => {
                    materialSearchInput.focus();
                }, 300);
            };
            
            // Function to close material selection modal
            function closeMaterialSelectionModal() {
                materialModal.style.display = 'none';
                currentProductId = null;
                selectedMaterialId = null;
            }
            
            // Function to filter and sort materials
            function filterAndSortMaterials() {
                const searchTerm = materialSearchInput.value.toLowerCase();
                const unitFilter = materialUnitFilter.value;
                const sortOption = materialSortFilter.value;
                
                // Filter materials
                let filteredMaterials = materials.filter(material => {
                    const nameMatch = material.name.toLowerCase().includes(searchTerm) || 
                                    (material.description && material.description.toLowerCase().includes(searchTerm));
                    const unitMatch = !unitFilter || material.unit === unitFilter;
                    return nameMatch && unitMatch;
                });
                
                // Sort materials
                switch (sortOption) {
                    case 'name':
                        filteredMaterials.sort((a, b) => a.name.localeCompare(b.name));
                        break;
                    case 'quantity_desc':
                        filteredMaterials.sort((a, b) => parseFloat(b.quantity) - parseFloat(a.quantity));
                        break;
                    case 'quantity_asc':
                        filteredMaterials.sort((a, b) => parseFloat(a.quantity) - parseFloat(b.quantity));
                        break;
                    case 'price_desc':
                        filteredMaterials.sort((a, b) => parseFloat(b.price || 0) - parseFloat(a.price || 0));
                        break;
                    case 'price_asc':
                        filteredMaterials.sort((a, b) => parseFloat(a.price || 0) - parseFloat(b.price || 0));
                        break;
                }
                
                return filteredMaterials;
            }
            
            // Function to render material list
            function renderMaterialList() {
                const filteredMaterials = filterAndSortMaterials();
                
                // Clear container
                materialListContainer.innerHTML = '';
                
                if (filteredMaterials.length === 0) {
                    materialListContainer.innerHTML = '<div class="no-materials-message">Nu s-au găsit materiale care să corespundă criteriilor de căutare.</div>';
                    return;
                }
                
                // Add materials to list
                filteredMaterials.forEach(material => {
                    const materialItem = document.createElement('div');
                    materialItem.className = 'material-list-item';
                    materialItem.dataset.id = material.id;
                    
                    if (material.id === selectedMaterialId) {
                        materialItem.classList.add('selected');
                    }
                    
                    materialItem.innerHTML = `
                        <div class="material-name">${material.name}</div>
                        <div class="material-quantity">${parseFloat(material.quantity).toFixed(2)}</div>
                        <div class="material-unit">${material.unit}</div>
                        <div class="material-price">${parseFloat(material.price || 0).toFixed(2)} RON</div>
                    `;
                    
                    materialItem.addEventListener('click', () => {
                        // Deselect all items
                        document.querySelectorAll('.material-list-item').forEach(item => {
                            item.classList.remove('selected');
                        });
                        
                        // Select this item
                        materialItem.classList.add('selected');
                        selectedMaterialId = material.id;
                    });
                    
                    materialListContainer.appendChild(materialItem);
                });
            }
            
            // Function to add selected material to product
            function addSelectedMaterial() {
                if (!selectedMaterialId || !currentProductId) return;
                
                // Find the selected material
                const material = materials.find(m => m.id == selectedMaterialId);
                if (!material) return;
                
                // Add material to the product
                const container = document.getElementById(`materials-container-${currentProductId}`);
                const materialCount = container.querySelectorAll('.material-item').length;
                const materialId = `material-${currentProductId}-${materialCount}`;
                
                let html = `
                    <div class="material-item" id="${materialId}">
                        <div class="form-row">
                            <input type="hidden" name="materials[${currentProductId}][${materialCount}][id]" value="${material.id}">
                            <div class="form-group">
                                <label>Material:</label>
                                <div class="form-control-static"><strong>${material.name}</strong></div>
                            </div>
                            <div class="form-group">
                                <label for="${materialId}-quantity">Cantitate:</label>
                                <input type="number" id="${materialId}-quantity" name="materials[${currentProductId}][${materialCount}][quantity]" 
                                    step="0.01" min="0.01" max="${material.quantity}" required value="1">
                            </div>
                            <div class="form-group">
                                <label>Unitate:</label>
                                <div class="form-control-static">${material.unit}</div>
                            </div>
                            <div class="form-group" style="flex: 0 0 auto; align-self: flex-end;">
                                <button type="button" class="btn btn-danger" onclick="removeMaterial('${materialId}')">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </div>`;
                
                // Add dimensions fields for m2 materials
                if (material.unit === 'm2') {
                    html += `
                        <div class="dimensions-container" id="${materialId}-dimensions">
                            <div class="form-group">
                                <label for="${materialId}-length">Lungime (mm):</label>
                                <input type="number" id="${materialId}-length" min="1" onchange="calculateArea('${materialId}')" onkeyup="calculateArea('${materialId}')">
                            </div>
                            <div class="form-group">
                                <label for="${materialId}-width">Lățime (mm):</label>
                                <input type="number" id="${materialId}-width" min="1" onchange="calculateArea('${materialId}')" onkeyup="calculateArea('${materialId}')">
                            </div>
                            <div class="dimensions-result" id="${materialId}-result">
                                0 m²
                            </div>
                        </div>`;
                }
                
                html += `</div>`;
                
                // Create and append the new material item
                const div = document.createElement('div');
                div.innerHTML = html;
                container.appendChild(div);
                
                // Close modal
                closeMaterialSelectionModal();
            }
            
            // Event listeners for material selection modal
            materialSearchInput.addEventListener('input', renderMaterialList);
            materialUnitFilter.addEventListener('change', renderMaterialList);
            materialSortFilter.addEventListener('change', renderMaterialList);
            confirmMaterialBtn.addEventListener('click', addSelectedMaterial);
            cancelMaterialBtn.addEventListener('click', closeMaterialSelectionModal);
            closeModalBtn.addEventListener('click', closeMaterialSelectionModal);
            
            // Close modal when clicking outside
            window.addEventListener('click', (event) => {
                if (event.target === materialModal) {
                    closeMaterialSelectionModal();
                }
            });
            
            // Keyboard navigation for modal
            document.addEventListener('keydown', (e) => {
                if (materialModal.style.display === 'block') {
                    if (e.key === 'Escape') {
                        closeMaterialSelectionModal();
                    } else if (e.key === 'Enter' && selectedMaterialId) {
                        addSelectedMaterial();
                    }
                }
            });
            
            // Double-click to select material
            materialListContainer.addEventListener('dblclick', (e) => {
                const materialItem = e.target.closest('.material-list-item');
                if (materialItem) {
                    selectedMaterialId = materialItem.dataset.id;
                    addSelectedMaterial();
                }
            });
        });
        
        // Add initial material field for each product
        document.addEventListener('DOMContentLoaded', function() {
            // Nu mai adăugăm automat un material la încărcarea paginii
            // Utilizatorul va adăuga materialele manual
        });
    </script>
</body>
</html>
