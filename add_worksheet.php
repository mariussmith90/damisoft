<?php
// Start session
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
  header("Location: login.php");
  exit();
}

// Check if user has permission
if ($_SESSION['user_role'] === 'operator') {
  header("Location: index.php");
  exit();
}

// Include database connection
include 'includes/db_connect.php';

$user_id = $_SESSION['user_id'];

// Process manual client addition
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_client') {
    $client_type = $_POST['client_type'];
    $phone = $_POST['phone'];
    $email = isset($_POST['email']) ? $_POST['email'] : '';
    $address = $_POST['address'];
    $new_client_id = null;

    if ($client_type === 'individual') {
        $first_name = $_POST['first_name'];
        $last_name = $_POST['last_name'];
        $full_name = $first_name . ' ' . $last_name;

        $stmt = $conn->prepare("INSERT INTO clients (type, name, first_name, last_name, phone, email, address) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssss", $client_type, $full_name, $first_name, $last_name, $phone, $email, $address);
    } else {
        $name = $_POST['name'];
        $representative = $_POST['representative'];
        $cui = $_POST['cui'];

        $stmt = $conn->prepare("INSERT INTO clients (type, name, representative, phone, email, cui, address) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssss", $client_type, $name, $representative, $phone, $email, $cui, $address);
    }

    if ($stmt->execute()) {
        $new_client_id = $conn->insert_id;
        $new_client_name = ($client_type === 'individual') ? $full_name : $name;

        // Log activity
        $action_log = "a adăugat un client nou: " . $new_client_name;
        $stmt_log = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
        $stmt_log->bind_param("is", $user_id, $action_log);
        $stmt_log->execute();

        header("Location: add_worksheet.php?new_client_id=" . $new_client_id);
        exit();
    }
}

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // Begin transaction
  $conn->begin_transaction();
  
  try {
      // Get worksheet data
      $client_id = $_POST['client_id'];
      $description = $_POST['description'];
      $responsible_id = $_POST['responsible_id'];
      $status = 'new'; // Asigură-te că este exact 'new', fără spații sau alte caractere
      
      // Calculate total price from products
      $total_price = 0;
      if (isset($_POST['product_name']) && is_array($_POST['product_name'])) {
          for ($i = 0; $i < count($_POST['product_name']); $i++) {
              $price = floatval($_POST['product_price'][$i]);
              $quantity = intval($_POST['product_quantity'][$i]);
              $total_price += $price * $quantity;
          }
      }
      
      // Insert worksheet
      $stmt = $conn->prepare("INSERT INTO worksheets (client_id, description, responsible_id, status, total_price, created_by) 
                             VALUES (?, ?, ?, ?, ?, ?)");
      $stmt->bind_param("issidi", $client_id, $description, $responsible_id, $status, $total_price, $user_id);
      
      if ($stmt->execute()) {
          $worksheet_id = $conn->insert_id;
          
          // Insert products
          if (isset($_POST['product_name']) && is_array($_POST['product_name'])) {
              $stmt = $conn->prepare("INSERT INTO worksheet_products (worksheet_id, name, description, price, quantity, file_path) 
                                     VALUES (?, ?, ?, ?, ?, ?)");
              
              for ($i = 0; $i < count($_POST['product_name']); $i++) {
                  $product_name = $_POST['product_name'][$i];
                  $product_description = $_POST['product_description'][$i];
                  $product_price = floatval($_POST['product_price'][$i]);
                  $product_quantity = intval($_POST['product_quantity'][$i]);
                  
                  // Folosim calea manuală introdusă de utilizator
                  $product_file_path = isset($_POST['product_file_path'][$i]) ? $_POST['product_file_path'][$i] : '';
                  
                  $stmt->bind_param("issdis", $worksheet_id, $product_name, $product_description, $product_price, $product_quantity, $product_file_path);
                  $stmt->execute();
                  
                  // Get the product ID for image association
                  $product_id = $conn->insert_id;
                  
                  // Process reference images if uploaded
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
                                          // Save first reference image as main image
                                          if ($j === 0) {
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
                                  throw new Exception("Tip de fișier neacceptat pentru produsul: " . $product_name);
                              }
                          }
                      }
                  }
              }
          }
          
          // Log activity
          $action = "a creat o nouă fișă de lucru (#$worksheet_id)";
          $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
          $stmt->bind_param("is", $user_id, $action);
          $stmt->execute();
          
          // Commit transaction
          $conn->commit();
          
          // Redirect to worksheets page
          header("Location: worksheets.php?success=1");
          exit();
      } else {
          throw new Exception("Eroare la crearea fișei de lucru");
      }
  } catch (Exception $e) {
      // Rollback transaction on error
      $conn->rollback();
      $error_message = $e->getMessage();
  }
}

// Get clients
$stmt = $conn->prepare("SELECT id, name FROM clients ORDER BY name");
$stmt->execute();
$result = $stmt->get_result();
$clients = $result->fetch_all(MYSQLI_ASSOC);

// Get users who can be responsible (operators and admins)
$stmt = $conn->prepare("SELECT id, first_name, last_name FROM users WHERE role IN ('operator', 'admin', 'user') ORDER BY first_name");
$stmt->execute();
$result = $stmt->get_result();
$users = $result->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="ro">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>DamisSoft - Adaugă Fișă de Lucru</title>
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
          display: none;
      }
      
      .reference-image-section {
          background-color: #f5f8ff;
          padding: 15px;
          border-radius: 8px;
          border: 1px solid #d0d9f0;
          margin-top: 15px;
      }
      
      .reference-image-section h4 {
          color: #3a5998;
          margin-top: 0;
          margin-bottom: 10px;
      }
      
      .reference-image-section p {
          color: #666;
          font-size: 0.9em;
          margin-bottom: 15px;
      }
      
      .file-name-display {
          display: block;
          margin-top: 5px;
          font-size: 0.9em;
          color: #555;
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
              <h1>Adaugă Fișă de Lucru</h1>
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
                              <div style="display:flex; gap:10px; align-items:center;">
                                  <select id="client_id" name="client_id" required style="flex:1;">
                                      <option value="">Selectează client</option>
                                      <?php foreach ($clients as $client): ?>
                                          <option value="<?php echo $client['id']; ?>"
                                              <?php if (isset($_GET['new_client_id']) && $_GET['new_client_id'] == $client['id']) echo 'selected'; ?>>
                                              <?php echo $client['name']; ?>
                                          </option>
                                      <?php endforeach; ?>
                                  </select>
                                  <button type="button" class="btn btn-secondary" id="addClientManualBtn">
                                      <i class="fas fa-user-plus"></i> Adaugă client manual
                                  </button>
                              </div>
                          </div>
                          
                          <div class="form-group">
                              <label for="description">Descriere:</label>
                              <textarea id="description" name="description" rows="4" required></textarea>
                          </div>
                          
                          <div class="form-group">
                              <label for="responsible_id">Responsabil:</label>
                              <select id="responsible_id" name="responsible_id" required>
                                  <option value="">Selectează responsabil</option>
                                  <?php foreach ($users as $user): ?>
                                      <option value="<?php echo $user['id']; ?>"><?php echo $user['first_name'] . ' ' . $user['last_name']; ?></option>
                                  <?php endforeach; ?>
                              </select>
                          </div>
                          
                          <div class="form-group">
                              <label>Produse:</label>
                              <div id="products-container">
                                  <div class="dynamic-field product-field">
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
                                                     name="product_file_path[]" class="file-path-input" 
                                                     placeholder="Ex: C:\Folder\Subfolder\fisier.pdf">
                                              
                                              <span class="file-path-help">
                                                  <i class="fas fa-info-circle"></i> 
                                                  Introduceți manual calea completă a fișierului de pe computerul dumneavoastră.
                                              </span>
                                          </div>
                                      </div>
                                      
                                      <div class="reference-image-section">
                                          <h4>Imagini de Referință</h4>
                                          <p>Încărcați imagini care arată cum ar trebui să arate produsul final. Aceste imagini vor fi folosite ca referință în procesul de producție.</p>
                                          
                                          <div id="reference-images-container-0" class="images-container">
                                              <div class="image-upload-field">
                                                  <div class="form-group">
                                                      <label for="reference_images_0_0">Imagine Referință 1:</label>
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
                              </div>
                              
                              <button type="button" class="btn btn-secondary mt-3" id="add-product">
                                  <i class="fas fa-plus"></i> Adaugă Produs
                              </button>
                          </div>
                          
                          <div class="form-actions">
                              <a href="worksheets.php" class="btn btn-secondary">Anulează</a>
                              <button type="submit" class="btn btn-primary">Salvează Fișa de Lucru</button>
                          </div>
                      </form>
                  </div>
              </div>
          </div>
      </div>
  </div>

  <script src="js/script.js"></script>

  <!-- Modal pentru adăugare client manual -->
  <div class="modal" id="addClientModal">
      <div class="modal-content">
          <div class="modal-header">
              <h2>Adaugă Client Nou</h2>
              <span class="close" id="closeAddClientModal">&times;</span>
          </div>
          <div class="modal-body">
              <form method="POST" action="">
                  <input type="hidden" name="action" value="add_client">

                  <div class="form-group">
                      <label>Tip Client:</label>
                      <div class="radio-group">
                          <label>
                              <input type="radio" name="client_type" value="individual" checked> Persoană Fizică
                          </label>
                          <label>
                              <input type="radio" name="client_type" value="company"> Persoană Juridică
                          </label>
                      </div>
                  </div>

                  <div id="individualFields">
                      <div class="form-row">
                          <div class="form-group">
                              <label for="modal_first_name">Prenume:</label>
                              <input type="text" id="modal_first_name" name="first_name" required>
                          </div>
                          <div class="form-group">
                              <label for="modal_last_name">Nume:</label>
                              <input type="text" id="modal_last_name" name="last_name" required>
                          </div>
                      </div>
                  </div>

                  <div id="companyFields" style="display: none;">
                      <div class="form-group">
                          <label for="modal_name">Nume Firmă:</label>
                          <input type="text" id="modal_name" name="name">
                      </div>
                      <div class="form-group">
                          <label for="modal_representative">Nume Reprezentant:</label>
                          <input type="text" id="modal_representative" name="representative">
                      </div>
                      <div class="form-group">
                          <label for="modal_cui">CUI:</label>
                          <input type="text" id="modal_cui" name="cui">
                      </div>
                  </div>

                  <div class="form-group">
                      <label for="modal_phone">Telefon:</label>
                      <input type="text" id="modal_phone" name="phone" required>
                  </div>

                  <div class="form-group">
                      <label for="modal_email">Email:</label>
                      <input type="email" id="modal_email" name="email">
                  </div>

                  <div class="form-group">
                      <label for="modal_address">Adresa:</label>
                      <textarea id="modal_address" name="address" rows="3" required></textarea>
                  </div>

                  <div class="form-actions">
                      <button type="button" class="btn btn-secondary" id="cancelAddClientBtn">Anulează</button>
                      <button type="submit" class="btn btn-primary">Salvează</button>
                  </div>
              </form>
          </div>
      </div>
  </div>

  <script>
      // Modal pentru adăugare client manual
      const addClientModal = document.getElementById('addClientModal');
      const addClientManualBtn = document.getElementById('addClientManualBtn');
      const closeAddClientModal = document.getElementById('closeAddClientModal');
      const cancelAddClientBtn = document.getElementById('cancelAddClientBtn');

      addClientManualBtn.addEventListener('click', () => {
          addClientModal.style.display = 'block';
      });

      closeAddClientModal.addEventListener('click', () => {
          addClientModal.style.display = 'none';
      });

      cancelAddClientBtn.addEventListener('click', () => {
          addClientModal.style.display = 'none';
      });

      window.addEventListener('click', (event) => {
          if (event.target === addClientModal) {
              addClientModal.style.display = 'none';
          }
      });

      // Toggle câmpuri tip client în modal
      const clientTypeRadios = document.querySelectorAll('#addClientModal input[name="client_type"]');
      const individualFields = document.getElementById('individualFields');
      const companyFields = document.getElementById('companyFields');

      clientTypeRadios.forEach(radio => {
          radio.addEventListener('change', () => {
              if (radio.value === 'individual') {
                  individualFields.style.display = 'block';
                  companyFields.style.display = 'none';
                  document.getElementById('modal_first_name').setAttribute('required', '');
                  document.getElementById('modal_last_name').setAttribute('required', '');
                  document.getElementById('modal_name').removeAttribute('required');
                  document.getElementById('modal_representative').removeAttribute('required');
                  document.getElementById('modal_cui').removeAttribute('required');
              } else {
                  individualFields.style.display = 'none';
                  companyFields.style.display = 'block';
                  document.getElementById('modal_first_name').removeAttribute('required');
                  document.getElementById('modal_last_name').removeAttribute('required');
                  document.getElementById('modal_name').setAttribute('required', '');
                  document.getElementById('modal_representative').setAttribute('required', '');
                  document.getElementById('modal_cui').setAttribute('required', '');
              }
          });
      });
  </script>
  <script>
      // Add product field
      let productCount = 1;
      
      document.getElementById('add-product').addEventListener('click', function() {
          const productHtml = `
              <div class="dynamic-field product-field">
                  <div class="form-row">
                      <div class="form-group">
                          <label for="product_name_${productCount}">Nume Produs:</label>
                          <input type="text" id="product_name_${productCount}" name="product_name[]" required>
                      </div>
                      
                      <div class="form-group">
                          <label for="product_price_${productCount}">Preț (RON):</label>
                          <input type="number" id="product_price_${productCount}" name="product_price[]" step="0.01" min="0" required>
                      </div>
                      
                      <div class="form-group">
                          <label for="product_quantity_${productCount}">Cantitate:</label>
                          <input type="number" id="product_quantity_${productCount}" name="product_quantity[]" min="1" value="1" required>
                      </div>
                  </div>
                  
                  <div class="form-group">
                      <label for="product_description_${productCount}">Descriere Produs:</label>
                      <textarea id="product_description_${productCount}" name="product_description[]" rows="2"></textarea>
                  </div>
                  
                  <div class="form-group">
                      <label>Fișier asociat:</label>
                      <div class="file-input-group">
                          <label for="product_file_path_${productCount}" class="file-path-help">
                              Introduceți calea completă a fișierului:
                          </label>
                          <input type="text" id="product_file_path_${productCount}" 
                                 name="product_file_path[]" class="file-path-input" 
                                 placeholder="Ex: C:\\Folder\\Subfolder\\fisier.pdf">
                          
                          <span class="file-path-help">
                              <i class="fas fa-info-circle"></i> 
                              Introduceți manual calea completă a fișierului de pe computerul dumneavoastră.
                          </span>
                      </div>
                  </div>
                  
                  <div class="reference-image-section">
                      <h4>Imagini de Referință</h4>
                      <p>Încărcați imagini care arată cum ar trebui să arate produsul final. Aceste imagini vor fi folosite ca referință în procesul de producție.</p>
                      
                      <div id="reference-images-container-${productCount}" class="images-container">
                          <div class="image-upload-field">
                              <div class="form-group">
                                  <label for="reference_images_${productCount}_0">Imagine Referință 1:</label>
                                  <input type="file" id="reference_images_${productCount}_0" name="reference_images[${productCount}][]" accept="image/*" onchange="previewUploadedImage(this)">
                              </div>
                              <div class="image-preview-container">
                                  <img id="reference_preview_${productCount}_0" src="#" alt="Preview" class="image-preview">
                              </div>
                          </div>
                      </div>
                      
                      <button type="button" class="btn btn-secondary add-image-btn" onclick="addImageField(${productCount}, 'reference')">
                          <i class="fas fa-plus"></i> Adaugă Imagine de Referință
                      </button>
                  </div>
                  
                  <button type="button" class="btn btn-danger remove-field">
                      <i class="fas fa-trash"></i> Șterge Produs
                  </button>
              </div>
          `;
          
          const container = document.getElementById('products-container');
          const fieldDiv = document.createElement('div');
          fieldDiv.innerHTML = productHtml;
          container.appendChild(fieldDiv);
          
          // Add remove button event listener
          const removeBtn = fieldDiv.querySelector('.remove-field');
          removeBtn.addEventListener('click', function() {
              container.removeChild(fieldDiv);
          });
          
          productCount++;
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
          const container = document.getElementById(`${type}-images-container-${productIndex}`);
          const fieldCount = container.querySelectorAll(".image-upload-field").length;
          const newIndex = fieldCount;
          
          const fieldId = `${type}_images_${productIndex}_${newIndex}`;
          const previewId = `${type}_preview_${productIndex}_${newIndex}`;
          
          const fieldHtml = `
              <div class="image-upload-field">
                  <div class="form-group">
                      <label for="${fieldId}">Imagine ${type === "reference" ? "Referință" : "Produs"} ${newIndex + 1}:</label>
                      <input type="file" id="${fieldId}" name="${type}_images[${productIndex}][]" accept="image/*" onchange="previewUploadedImage(this)">
                      <button type="button" class="btn btn-sm btn-danger remove-image-btn" onclick="removeImageField(this)">
                          <i class="fas fa-trash"></i> Șterge
                      </button>
                  </div>
                  <div class="image-preview-container">
                      <img id="${previewId}" src="#" alt="Preview" class="image-preview">
                  </div>
              </div>
          `;
          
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
