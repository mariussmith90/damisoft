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
$stmt = $conn->prepare("SELECT * FROM worksheets WHERE id = ?");
$stmt->bind_param("i", $worksheet_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
  header("Location: worksheets.php");
  exit();
}

$worksheet = $result->fetch_assoc();

// Check if user has permission to edit
if ($user_role === 'operator' || ($worksheet['status'] === 'completed' && $user_role !== 'admin')) {
  header("Location: view_worksheet.php?id=$worksheet_id");
  exit();
}

// Get clients for dropdown
$stmt = $conn->prepare("SELECT id, name, type FROM clients ORDER BY name");
$stmt->execute();
$result = $stmt->get_result();
$clients = $result->fetch_all(MYSQLI_ASSOC);

// Get users for responsible dropdown
$stmt = $conn->prepare("SELECT id, first_name, last_name FROM users ORDER BY first_name, last_name");
$stmt->execute();
$result = $stmt->get_result();
$users = $result->fetch_all(MYSQLI_ASSOC);

// Get worksheet products
$stmt = $conn->prepare("SELECT * FROM worksheet_products WHERE worksheet_id = ?");
$stmt->bind_param("i", $worksheet_id);
$stmt->execute();
$result = $stmt->get_result();
$products = $result->fetch_all(MYSQLI_ASSOC);

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // Begin transaction
  $conn->begin_transaction();
  
  try {
      // Update worksheet
      $client_id = $_POST['client_id'];
      $responsible_id = $_POST['responsible_id'];
      $description = $_POST['description'];
      $status = $_POST['status'];
      
      // Calculate total price from products
      $total_price = 0;
      if (isset($_POST['product_name']) && is_array($_POST['product_name'])) {
          for ($i = 0; $i < count($_POST['product_name']); $i++) {
              if (!empty($_POST['product_name'][$i])) {
                  $price = floatval($_POST['product_price'][$i]);
                  $quantity = intval($_POST['product_quantity'][$i]);
                  $total_price += $price * $quantity;
              }
          }
      }
      
      // Update worksheet
      $stmt = $conn->prepare("UPDATE worksheets SET client_id = ?, responsible_id = ?, description = ?, status = ?, total_price = ? WHERE id = ?");
      $stmt->bind_param("iissdi", $client_id, $responsible_id, $description, $status, $total_price, $worksheet_id);
      $stmt->execute();
      
      // Get existing products to preserve image paths
      $existing_products = [];
      $stmt = $conn->prepare("SELECT id, reference_image_path, image_path, file_path FROM worksheet_products WHERE worksheet_id = ?");
      $stmt->bind_param("i", $worksheet_id);
      $stmt->execute();
      $result = $stmt->get_result();
      while ($row = $result->fetch_assoc()) {
          $existing_products[$row['id']] = [
              'reference_image_path' => $row['reference_image_path'],
              'image_path' => $row['image_path'],
              'file_path' => $row['file_path']
          ];
      }
      
      // Get existing reference images
      $existing_reference_images = [];
      $stmt = $conn->prepare("SELECT product_id, image_path FROM product_reference_images WHERE product_id IN (SELECT id FROM worksheet_products WHERE worksheet_id = ?)");
      $stmt->bind_param("i", $worksheet_id);
      $stmt->execute();
      $result = $stmt->get_result();
      while ($row = $result->fetch_assoc()) {
          if (!isset($existing_reference_images[$row['product_id']])) {
              $existing_reference_images[$row['product_id']] = [];
          }
          $existing_reference_images[$row['product_id']][] = $row['image_path'];
      }
      
      // Get existing product images
      $existing_product_images = [];
      $stmt = $conn->prepare("SELECT product_id, image_path FROM product_final_images WHERE product_id IN (SELECT id FROM worksheet_products WHERE worksheet_id = ?)");
      $stmt->bind_param("i", $worksheet_id);
      $stmt->execute();
      $result = $stmt->get_result();
      while ($row = $result->fetch_assoc()) {
          if (!isset($existing_product_images[$row['product_id']])) {
              $existing_product_images[$row['product_id']] = [];
          }
          $existing_product_images[$row['product_id']][] = $row['image_path'];
      }
      
      // Delete existing products
      $stmt = $conn->prepare("DELETE FROM worksheet_products WHERE worksheet_id = ?");
      $stmt->bind_param("i", $worksheet_id);
      $stmt->execute();
      
      // Add new products
      if (isset($_POST['product_name']) && is_array($_POST['product_name'])) {
          $stmt = $conn->prepare("INSERT INTO worksheet_products (worksheet_id, name, description, price, quantity, file_path) VALUES (?, ?, ?, ?, ?, ?)");
          
          for ($i = 0; $i < count($_POST['product_name']); $i++) {
              if (!empty($_POST['product_name'][$i])) {
                  $product_name = $_POST['product_name'][$i];
                  $product_description = $_POST['product_description'][$i];
                  $product_price = floatval($_POST['product_price'][$i]);
                  $product_quantity = intval($_POST['product_quantity'][$i]);
                  
                  // Folosim calea manuală introdusă de utilizator
                  $product_file_path = isset($_POST['product_file_path'][$i]) ? $_POST['product_file_path'][$i] : '';
                  
                  // Check if there's an original product ID to get the existing file path
                  $original_id = isset($_POST['original_product_id'][$i]) ? $_POST['original_product_id'][$i] : '';
                  if (empty($product_file_path) && !empty($original_id) && isset($existing_products[$original_id])) {
                      $product_file_path = $existing_products[$original_id]['file_path'];
                  }
                  
                  $stmt->bind_param("issdis", $worksheet_id, $product_name, $product_description, $product_price, $product_quantity, $product_file_path);
                  $stmt->execute();
                  
                  // Get the product ID for image association
                  $product_id = $conn->insert_id;
                  
                  // If there's a previous product ID to keep images from
                  if (!empty($original_id) && isset($existing_products[$original_id])) {
                      // Restore reference image path if exists
                      if (!empty($existing_products[$original_id]['reference_image_path'])) {
                          $ref_path = $existing_products[$original_id]['reference_image_path'];
                          $stmt_ref = $conn->prepare("UPDATE worksheet_products SET reference_image_path = ? WHERE id = ?");
                          $stmt_ref->bind_param("si", $ref_path, $product_id);
                          $stmt_ref->execute();
                      }
                      
                      // Restore final image path if exists
                      if (!empty($existing_products[$original_id]['image_path'])) {
                          $img_path = $existing_products[$original_id]['image_path'];
                          $stmt_img = $conn->prepare("UPDATE worksheet_products SET image_path = ? WHERE id = ?");
                          $stmt_img->bind_param("si", $img_path, $product_id);
                          $stmt_img->execute();
                      }
                      
                      // Restore reference images if exist
                      if (isset($existing_reference_images[$original_id])) {
                          foreach ($existing_reference_images[$original_id] as $ref_img_path) {
                              $stmt_ref_img = $conn->prepare("INSERT INTO product_reference_images (product_id, image_path) VALUES (?, ?)");
                              $stmt_ref_img->bind_param("is", $product_id, $ref_img_path);
                              $stmt_ref_img->execute();
                          }
                      }
                      
                      // Restore product images if exist
                      if (isset($existing_product_images[$original_id])) {
                          foreach ($existing_product_images[$original_id] as $prod_img_path) {
                              $stmt_prod_img = $conn->prepare("INSERT INTO product_final_images (product_id, image_path) VALUES (?, ?)");
                              $stmt_prod_img->bind_param("is", $product_id, $prod_img_path);
                              $stmt_prod_img->execute();
                          }
                      }
                  }
                  
                  // Process new reference images if uploaded
                  if (isset($_FILES['reference_images']) && isset($_FILES['reference_images']['name'][$i]) && is_array($_FILES['reference_images']['name'][$i])) {
                      $reference_images = $_FILES['reference_images'];
                      
                      // Loop through all reference images for this product
                      for ($j = 0; $j < count($reference_images['name'][$i]); $j++) {
                          if (!empty($reference_images['name'][$i][$j])) {
                              $file_name = $reference_images['name'][$i][$j];
                              $file_tmp = $reference_images['tmp_name'][$i][$j];
                              $file_size = $reference_images['size'][$i][$j];
                              $file_error = $reference_images['error'][$i][$j];
                              
                              // Generate unique filename
                              $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                              $allowed = array('jpg', 'jpeg', 'png', 'gif');
                              
                              if (in_array($file_ext, $allowed)) {
                                  if ($file_error === 0) {
                                      $file_name_new = 'reference_' . $worksheet_id . '_' . $product_id . '_' . time() . '_' . $j . '.' . $file_ext;
                                      $file_destination = 'uploads/references/' . $file_name_new;
                                      
                                      // Create directory if it doesn't exist
                                      if (!file_exists('uploads/references/')) {
                                          mkdir('uploads/references/', 0777, true);
                                      }
                                      
                                      if (move_uploaded_file($file_tmp, $file_destination)) {
                                          // Save first reference image as main image if no main image exists
                                          if ($j === 0 && empty($existing_products[$original_id]['reference_image_path'])) {
                                              $stmt_img = $conn->prepare("UPDATE worksheet_products SET reference_image_path = ? WHERE id = ?");
                                              $stmt_img->bind_param("si", $file_destination, $product_id);
                                              $stmt_img->execute();
                                          }
                                          
                                          // Insert into product_reference_images table
                                          $stmt_ref = $conn->prepare("INSERT INTO product_reference_images (product_id, image_path) VALUES (?, ?)");
                                          $stmt_ref->bind_param("is", $product_id, $file_destination);
                                          $stmt_ref->execute();
                                      } else {
                                          throw new Exception("Eroare la încărcarea imaginii de referință pentru produsul: " . $product_name);
                                      }
                                  } else {
                                      throw new Exception("Eroare la încărcarea imaginii de referință pentru produsul: " . $product_name);
                                  }
                              } else if (!empty($file_name)) {
                                  throw new Exception("Tip de fișier neacceptat pentru imaginea de referință a produsului: " . $product_name);
                              }
                          }
                      }
                  }
                  
                  // Process product images if uploaded
                  if (isset($_FILES['product_images']) && isset($_FILES['product_images']['name'][$i]) && is_array($_FILES['product_images']['name'][$i])) {
                      $product_images = $_FILES['product_images'];
                      
                      // Loop through all product images for this product
                      for ($j = 0; $j < count($product_images['name'][$i]); $j++) {
                          if (!empty($product_images['name'][$i][$j])) {
                              $file_name = $product_images['name'][$i][$j];
                              $file_tmp = $product_images['tmp_name'][$i][$j];
                              $file_size = $product_images['size'][$i][$j];
                              $file_error = $product_images['error'][$i][$j];
                              
                              // Generate unique filename
                              $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                              $allowed = array('jpg', 'jpeg', 'png', 'gif');
                              
                              if (in_array($file_ext, $allowed)) {
                                  if ($file_error === 0) {
                                      $file_name_new = 'product_' . $worksheet_id . '_' . $product_id . '_' . time() . '_' . $j . '.' . $file_ext;
                                      $file_destination = 'uploads/products/' . $file_name_new;
                                      
                                      // Create directory if it doesn't exist
                                      if (!file_exists('uploads/products/')) {
                                          mkdir('uploads/products/', 0777, true);
                                      }
                                      
                                      if (move_uploaded_file($file_tmp, $file_destination)) {
                                          // Save first product image as main image if no main image exists
                                          if ($j === 0 && empty($existing_products[$original_id]['image_path'])) {
                                              $stmt_img = $conn->prepare("UPDATE worksheet_products SET image_path = ? WHERE id = ?");
                                              $stmt_img->bind_param("si", $file_destination, $product_id);
                                              $stmt_img->execute();
                                          }
                                          
                                          // Insert into product_final_images table
                                          $stmt_prod = $conn->prepare("INSERT INTO product_final_images (product_id, image_path) VALUES (?, ?)");
                                          $stmt_prod->bind_param("is", $product_id, $file_destination);
                                          $stmt_prod->execute();
                                      } else {
                                          throw new Exception("Eroare la încărcarea imaginii pentru produsul: " . $product_name);
                                      }
                                  } else {
                                      throw new Exception("Eroare la încărcarea imaginii pentru produsul: " . $product_name);
                                  }
                              } else if (!empty($file_name)) {
                                  throw new Exception("Tip de fișier neacceptat pentru produsul: " . $product_name);
                              }
                          }
                      }
                  }
              }
          }
      }
      
      // Log activity
      $action = "a editat fișa de lucru #$worksheet_id";
      $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
      $stmt->bind_param("is", $user_id, $action);
      $stmt->execute();
      
      // Commit transaction
      $conn->commit();
      
      // Redirect to view worksheet
      header("Location: view_worksheet.php?id=$worksheet_id&updated=1");
      exit();
  } catch (Exception $e) {
      // Rollback transaction on error
      $conn->rollback();
      $error_message = "A apărut o eroare la salvarea fișei de lucru: " . $e->getMessage();
  }
}

// Get reference images for each product
$product_reference_images = [];
foreach ($products as $product) {
    $stmt = $conn->prepare("SELECT * FROM product_reference_images WHERE product_id = ?");
    $stmt->bind_param("i", $product['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $product_reference_images[$product['id']] = $result->fetch_all(MYSQLI_ASSOC);
}

// Get product images for each product
$product_final_images = [];
foreach ($products as $product) {
    $stmt = $conn->prepare("SELECT * FROM product_final_images WHERE product_id = ?");
    $stmt->bind_param("i", $product['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $product_final_images[$product['id']] = $result->fetch_all(MYSQLI_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="ro">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>DamisSoft - Editare Fișă de Lucru</title>
  <link rel="stylesheet" href="css/style.css">
  <link rel="stylesheet" href="css/multiple_images.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
  <style>
      .file-input-container {
          position: relative;
          margin-top: 10px;
      }
      
      .file-input-container input[type="text"] {
          width: 100%;
          padding-right: 110px;
      }
      
      .file-input-container .browse-btn {
          position: absolute;
          right: 0;
          top: 0;
          height: 100%;
          border-top-left-radius: 0;
          border-bottom-left-radius: 0;
      }
      
      .file-path {
          margin-top: 5px;
          font-size: 0.85em;
          color: #666;
          word-break: break-all;
      }
      
      .image-preview {
          max-width: 200px;
          max-height: 200px;
          margin-top: 10px;
          border: 1px solid #ddd;
          border-radius: 4px;
      }
      
      .current-image {
          display: block;
          margin-top: 10px;
          margin-bottom: 10px;
      }
      
      .file-name-display {
          display: block;
          margin-top: 5px;
          font-size: 0.9em;
          color: #555;
      }
      
      .current-file {
          margin-top: 5px;
          padding: 5px 10px;
          background-color: #f8f9fa;
          border: 1px solid #e9ecef;
          border-radius: 4px;
          font-size: 0.9em;
      }
      
      .file-path-input {
          margin-top: 10px;
          width: 100%;
          padding: 8px;
          border: 1px solid #ddd;
          border-radius: 4px;
      }
      
      .file-path-help {
          display: block;
          margin-top: 5px;
          font-size: 0.85em;
          color: #666;
      }
      
      .file-input-group {
          margin-bottom: 10px;
      }
  </style>
</head>
<body>
  <div class="container">
      <?php include 'includes/sidebar.php'; ?>
      
      <div class="main-content">
          <div class="header">
              <h1>Editare Fișă de Lucru #<?php echo $worksheet_id; ?></h1>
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
                      <h2>Detalii Fișă de Lucru</h2>
                  </div>
                  
                  <div class="card-body">
                      <form method="POST" action="" enctype="multipart/form-data">
                          <div class="form-group">
                              <label for="client_id">Client:</label>
                              <select id="client_id" name="client_id" required>
                                  <option value="">Selectează client</option>
                                  <?php foreach ($clients as $client): ?>
                                      <option value="<?php echo $client['id']; ?>" <?php echo $client['id'] == $worksheet['client_id'] ? 'selected' : ''; ?>>
                                          <?php echo $client['name'] . ' (' . ($client['type'] === 'individual' ? 'Persoană Fizică' : 'Firmă') . ')'; ?>
                                      </option>
                                  <?php endforeach; ?>
                              </select>
                          </div>
                          
                          <div class="form-group">
                              <label for="responsible_id">Responsabil:</label>
                              <select id="responsible_id" name="responsible_id" required>
                                  <option value="">Selectează responsabil</option>
                                  <?php foreach ($users as $user): ?>
                                      <option value="<?php echo $user['id']; ?>" <?php echo $user['id'] == $worksheet['responsible_id'] ? 'selected' : ''; ?>>
                                          <?php echo $user['first_name'] . ' ' . $user['last_name']; ?>
                                      </option>
                                  <?php endforeach; ?>
                              </select>
                          </div>
                          
                          <div class="form-group">
                              <label for="status">Status:</label>
                              <select id="status" name="status" required>
                                  <?php if ($user_role === 'admin'): ?>
                                      <option value="new" <?php echo $worksheet['status'] === 'new' ? 'selected' : ''; ?>>Nouă</option>
                                      <option value="in_progress" <?php echo $worksheet['status'] === 'in_progress' ? 'selected' : ''; ?>>În lucru</option>
                                      <option value="completed" <?php echo $worksheet['status'] === 'completed' ? 'selected' : ''; ?>>Finalizată</option>
                                  <?php else: ?>
                                      <?php if ($worksheet['status'] === 'new'): ?>
                                          <option value="new" selected>Nouă</option>
                                          <option value="in_progress">În lucru</option>
                                      <?php elseif ($worksheet['status'] === 'in_progress'): ?>
                                          <option value="in_progress" selected>În lucru</option>
                                          <option value="completed">Finalizată</option>
                                      <?php else: ?>
                                          <option value="completed" selected>Finalizată</option>
                                      <?php endif; ?>
                                  <?php endif; ?>
                              </select>
                          </div>
                          
                          <div class="form-group">
                              <label for="description">Descriere:</label>
                              <textarea id="description" name="description" rows="4"><?php echo $worksheet['description']; ?></textarea>
                          </div>
                          
                          <div class="form-group">
                              <label>Produse:</label>
                              <div id="products-container">
                                  <?php foreach ($products as $index => $product): ?>
                                      <div class="dynamic-field product-field">
                                          <input type="hidden" name="original_product_id[]" value="<?php echo $product['id']; ?>">
                                          <div class="form-row">
                                              <div class="form-group">
                                                  <label for="product_name_<?php echo $index; ?>">Nume Produs:</label>
                                                  <input type="text" id="product_name_<?php echo $index; ?>" name="product_name[]" value="<?php echo $product['name']; ?>" required>
                                              </div>
                                              
                                              <div class="form-group">
                                                  <label for="product_price_<?php echo $index; ?>">Preț (RON):</label>
                                                  <input type="number" id="product_price_<?php echo $index; ?>" name="product_price[]" step="0.01" min="0" value="<?php echo $product['price']; ?>" required>
                                              </div>
                                              
                                              <div class="form-group">
                                                  <label for="product_quantity_<?php echo $index; ?>">Cantitate:</label>
                                                  <input type="number" id="product_quantity_<?php echo $index; ?>" name="product_quantity[]" min="1" value="<?php echo $product['quantity']; ?>" required>
                                              </div>
                                          </div>
                                          
                                          <div class="form-group">
                                              <label for="product_description_<?php echo $index; ?>">Descriere Produs:</label>
                                              <textarea id="product_description_<?php echo $index; ?>" name="product_description[]" rows="2"><?php echo $product['description']; ?></textarea>
                                          </div>
                                          
                                          <div class="form-group">
                                              <label>Fișier asociat:</label>
                                              <div class="file-input-group">
                                                  <?php if (!empty($product['file_path'])): ?>
                                                      <div class="current-file">
                                                          <i class="fas fa-file"></i> Fișier curent: 
                                                          <span class="file-path"><?php echo $product['file_path']; ?></span>
                                                      </div>
                                                  <?php endif; ?>
                                                  
                                                  <label for="product_file_path_<?php echo $index; ?>" class="file-path-help">
                                                      Introduceți calea completă a fișierului:
                                                  </label>
                                                  <input type="text" id="product_file_path_<?php echo $index; ?>" 
                                                         name="product_file_path[]" class="file-path-input" 
                                                         value="<?php echo $product['file_path']; ?>" 
                                                         placeholder="Ex: C:\Folder\Subfolder\fisier.pdf">
                                                  
                                                  <span class="file-path-help">
                                                      <i class="fas fa-info-circle"></i> 
                                                      Introduceți manual calea completă a fișierului de pe computerul dumneavoastră.
                                                  </span>
                                              </div>
                                          </div>
                                          
                                          <div class="images-section">
                                              <h4>Imagini de Referință</h4>
                                              
                                              <?php if (!empty($product_reference_images[$product['id']])): ?>
                                                  <div class="existing-images">
                                                      <p>Imagini de referință existente:</p>
                                                      <div class="image-thumbnails">
                                                          <?php foreach ($product_reference_images[$product['id']] as $img): ?>
                                                              <img src="<?php echo $img['image_path']; ?>" alt="Imagine Referință" class="image-thumb">
                                                          <?php endforeach; ?>
                                                      </div>
                                                  </div>
                                              <?php endif; ?>
                                              
                                              <p>Adaugă imagini noi de referință:</p>
                                              <div id="reference-images-container-<?php echo $index; ?>" class="images-container">
                                                  <div class="image-upload-field">
                                                      <div class="form-group">
                                                          <label for="reference_images_<?php echo $index; ?>_0">Imagine Referință:</label>
                                                          <input type="file" id="reference_images_<?php echo $index; ?>_0" name="reference_images[<?php echo $index; ?>][]" accept="image/*" onchange="previewUploadedImage(this)">
                                                      </div>
                                                      <div class="image-preview-container">
                                                          <img id="reference_preview_<?php echo $index; ?>_0" src="#" alt="Preview" class="image-preview">
                                                      </div>
                                                  </div>
                                              </div>
                                              
                                              <button type="button" class="btn btn-secondary add-image-btn" onclick="addImageField(<?php echo $index; ?>, 'reference')">
                                                  <i class="fas fa-plus"></i> Adaugă Imagine de Referință
                                              </button>
                                          </div>
                                          
                                          <?php if ($worksheet['status'] === 'completed'): ?>
                                          <div class="images-section">
                                              <h4>Imagini Produs</h4>
                                              
                                              <?php if (!empty($product_final_images[$product['id']])): ?>
                                                  <div class="existing-images">
                                                      <p>Imagini de produs existente:</p>
                                                      <div class="image-thumbnails">
                                                          <?php foreach ($product_final_images[$product['id']] as $img): ?>
                                                              <img src="<?php echo $img['image_path']; ?>" alt="Imagine Produs" class="image-thumb">
                                                          <?php endforeach; ?>
                                                      </div>
                                                  </div>
                                              <?php endif; ?>
                                              
                                              <p>Adaugă imagini noi de produs:</p>
                                              <div id="product-images-container-<?php echo $index; ?>" class="images-container">
                                                  <div class="image-upload-field">
                                                      <div class="form-group">
                                                          <label for="product_images_<?php echo $index; ?>_0">Imagine Produs:</label>
                                                          <input type="file" id="product_images_<?php echo $index; ?>_0" name="product_images[<?php echo $index; ?>][]" accept="image/*" onchange="previewUploadedImage(this)">
                                                      </div>
                                                      <div class="image-preview-container">
                                                          <img id="product_preview_<?php echo $index; ?>_0" src="#" alt="Preview" class="image-preview">
                                                      </div>
                                                  </div>
                                              </div>
                                              
                                              <button type="button" class="btn btn-secondary add-image-btn" onclick="addImageField(<?php echo $index; ?>, 'product')">
                                                  <i class="fas fa-plus"></i> Adaugă Imagine Produs
                                              </button>
                                          </div>
                                          <?php endif; ?>
                                          
                                          <?php if ($index > 0): ?>
                                              <button type="button" class="btn btn-danger remove-field">
                                                  <i class="fas fa-trash"></i> Șterge Produs
                                              </button>
                                          <?php endif; ?>
                                      </div>
                                  <?php endforeach; ?>
                                  
                                  <?php if (empty($products)): ?>
                                      <div class="dynamic-field product-field">
                                          <input type="hidden" name="original_product_id[]" value="">
                                          <div class="form-row">
                                              <div class="form-group">
                                                  <label for="product_name_0">Nume Produs:</label>
                                                  <input type="text" id="product_name_0" name="product_name[]" required>
                                              </div>
                                              
                                              <div class="form-group">
                                                  <label for="product_price_0">Preț (RON):</label>
                                                  <input type="number" id="product_price_0" name="product_price[]" step="0.01" min="0" required>
                                              </div>
                                              
                                              <div class="form-group">
                                                  <label for="product_quantity_0">Cantitate:</label>
                                                  <input type="number" id="product_quantity_0" name="product_quantity[]" min="1" value="1" required>
                                              </div>
                                          </div>
                                          
                                          <div class="form-group">
                                              <label for="product_description_0">Descriere Produs:</label>
                                              <textarea id="product_description_0" name="product_description[]" rows="2"></textarea>
                                          </div>
                                          
                                          <div class="form-group">
                                              <label>Fișier asociat:</label>
                                              <div class="file-input-group">
                                                  <label for="product_file_path_0" class="file-path-help">
                                                      Introduceți calea completă a fișierului:
                                                  </label>
                                                  <input type="text" id="product_file_path_0" 
                                                         name="product_file_path
                                                         name="product_file_path[]" class="file-path-input"
                                                         placeholder="Ex: C:\Folder\Subfolder\fisier.pdf">

                                                  <span class="file-path-help">
                                                      <i class="fas fa-info-circle"></i>
                                                      Introduceți manual calea completă a fișierului de pe computerul dumneavoastră.
                                                  </span>
                                              </div>
                                          </div>

                                          <div class="images-section">
                                              <h4>Imagini de Referință</h4>
                                              <p>Adaugă imagini de referință:</p>
                                              <div id="reference-images-container-0" class="images-container">
                                                  <div class="image-upload-field">
                                                      <div class="form-group">
                                                          <label for="reference_images_0_0">Imagine Referință:</label>
                                                          <input type="file" id="reference_images_0_0" name="reference_images[0][]" accept="image/*" onchange="previewUploadedImage(this)">
                                                      </div>
                                                      <div class="image-preview-container">
                                                          <img id="reference_preview_0_0" src="#" alt="Preview" class="image-preview">
                                                      </div>
                                                  </div>
                                              </div>

                                              <button type="button" class="btn btn-secondary add-image-btn" onclick="addImageField(0, 'reference')">
                                                  <i class="fas fa-plus"></i> Adaugă Imagine de Referință
                                              </button>
                                          </div>
                                      </div>
                                  <?php endif; ?>
                              </div>

                              <button type="button" class="btn btn-secondary mt-3" id="add-product">
                                  <i class="fas fa-plus"></i> Adaugă Produs
                              </button>
                          </div>

                          <div class="form-actions">
                              <button type="submit" class="btn btn-primary">Salvează Modificările</button>
                              <a href="view_worksheet.php?id=<?php echo $worksheet_id; ?>" class="btn btn-secondary">Anulează</a>
                          </div>
                      </form>
                  </div>
              </div>
          </div>
      </div>
  </div>

  <script src="js/script.js"></script>
  <script>
      // Add product field
      let productCount = <?php echo count($products) ?: 1; ?>;

      document.getElementById('add-product').addEventListener('click', function() {
          const productHtml =
    '<div class="dynamic-field product-field">' +
        '<input type="hidden" name="original_product_id[]" value="">' +
        '<div class="form-row">' +
            '<div class="form-group">' +
                '<label for="product_name_' + productCount + '">Nume Produs:</label>' +
                '<input type="text" id="product_name_' + productCount + '" name="product_name[]" required>' +
            '</div>' +

            '<div class="form-group">' +
                '<label for="product_price_' + productCount + '">Preț (RON):</label>' +
                '<input type="number" id="product_price_' + productCount + '" name="product_price[]" step="0.01" min="0" required>' +
            '</div>' +

            '<div class="form-group">' +
                '<label for="product_quantity_' + productCount + '">Cantitate:</label>' +
                '<input type="number" id="product_quantity_' + productCount + '" name="product_quantity[]" min="1" value="1" required>' +
            '</div>' +
        '</div>' +

        '<div class="form-group">' +
            '<label for="product_description_' + productCount + '">Descriere Produs:</label>' +
            '<textarea id="product_description_' + productCount + '" name="product_description[]" rows="2"></textarea>' +
        '</div>' +

        '<div class="form-group">' +
            '<label>Fișier asociat:</label>' +
            '<div class="file-input-group">' +
                '<label for="product_file_path_' + productCount + '" class="file-path-help">' +
                    'Introduceți calea completă a fișierului:' +
                '</label>' +
                '<input type="text" id="product_file_path_' + productCount + '" ' +
                       'name="product_file_path[]" class="file-path-input" ' +
                       'placeholder="Ex: C:\\Folder\\Subfolder\\fisier.pdf">' +

                '<span class="file-path-help">' +
                    '<i class="fas fa-info-circle"></i> ' +
                    'Introduceți manual calea completă a fișierului de pe computerul dumneavoastră.' +
                '</span>' +
            '</div>' +
        '</div>' +

        '<div class="images-section">' +
            '<h4>Imagini de Referință</h4>' +
            '<p>Adaugă imagini de referință:</p>' +
            '<div id="reference-images-container-' + productCount + '" class="images-container">' +
                '<div class="image-upload-field">' +
                    '<div class="form-group">' +
                        '<label for="reference_images_' + productCount + '_0">Imagine Referință:</label>' +
                        '<input type="file" id="reference_images_' + productCount + '_0" name="reference_images[' + productCount + '][]" accept="image/*" onchange="previewUploadedImage(this)">' +
                    '</div>' +
                    '<div class="image-preview-container">' +
                        '<img id="reference_preview_' + productCount + '_0" src="#" alt="Preview" class="image-preview">' +
                    '</div>' +
                '</div>' +
            '</div>' +

            '<button type="button" class="btn btn-secondary add-image-btn" onclick="addImageField(' + productCount + ', \'reference\')">' +
                '<i class="fas fa-plus"></i> Adaugă Imagine de Referință' +
            '</button>' +
        '</div>' +

        '<button type="button" class="btn btn-danger remove-field">' +
            '<i class="fas fa-trash"></i> Șterge Produs' +
        '</button>' +
    '</div>';

          const container = document.getElementById('products-container');
          const fieldDiv = document.createElement('div');
          fieldDiv.innerHTML = productHtml;
          container.appendChild(fieldDiv);

          // Add remove button event listener
          const removeBtn = fieldDiv.querySelector('.remove-field');
          removeBtn.addEventListener('click', function() {
              const field = this.closest('.dynamic-field');
              field.parentNode.removeChild(field);
          });

          productCount++;
      });

      // Add remove button event listeners for existing fields
      document.querySelectorAll('.remove-field').forEach(function(button) {
          button.addEventListener('click', function() {
              const field = this.closest('.dynamic-field');
              field.parentNode.removeChild(field);
          });
      });

      // Image preview function
      function previewUploadedImage(input) {
          const previewImg = input.parentElement.nextElementSibling.querySelector("img");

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

      // Add a new image upload field
      function addImageField(productIndex, type) {
    const container = document.getElementById(type + "-images-container-" + productIndex);
    const fieldCount = container.querySelectorAll(".image-upload-field").length;
    const newIndex = fieldCount;

    const fieldId = type + "_images_" + productIndex + "_" + newIndex;
    const previewId = type + "_preview_" + productIndex + "_" + newIndex;

    const fieldHtml =
        '<div class="image-upload-field">' +
            '<div class="form-group">' +
                '<label for="' + fieldId + '">Imagine ' + (type === "reference" ? "Referință" : "Produs") + ' ' + (newIndex + 1) + ':</label>' +
                '<input type="file" id="' + fieldId + '" name="' + type + '_images[' + productIndex + '][]" accept="image/*" onchange="previewUploadedImage(this)">' +
                '<button type="button" class="btn btn-sm btn-danger remove-image-btn" onclick="removeImageField(this)">' +
                    '<i class="fas fa-trash"></i> Șterge' +
                '</button>' +
            '</div>' +
            '<div class="image-preview-container">' +
                '<img id="' + previewId + '" src="#" alt="Preview" class="image-preview">' +
            '</div>' +
        '</div>';

          // Append the new field
          const tempDiv = document.createElement("div");
          tempDiv.innerHTML = fieldHtml;
          const newField = tempDiv.firstElementChild;
          container.appendChild(newField);
      }

      // Remove an image upload field
      function removeImageField(button) {
          const field = button.closest(".image-upload-field");
          field.parentNode.removeChild(field);
      }
  </script>
</body>
</html>
