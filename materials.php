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

// Check if user has permission to view the page
if ($user_role === 'operator') {
    header("Location: index.php");
    exit();
}

// Process form submission for adding a new material
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_material') {
    $name = $_POST['name'];
    $description = $_POST['description'];
    $unit = $_POST['unit'];
    $quantity = floatval($_POST['quantity']);
    $price = floatval($_POST['price']);
    $selling_price = floatval($_POST['selling_price']);
    $supplier = $_POST['supplier'] ?? '';
    $order_link = $_POST['order_link'] ?? '';
    
    $stmt = $conn->prepare("INSERT INTO materials (name, description, unit, quantity, price, selling_price, supplier, order_link) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("sssdddss", $name, $description, $unit, $quantity, $price, $selling_price, $supplier, $order_link);
    
    if ($stmt->execute()) {
        // Log activity
        $action = "a adăugat un material nou: $name";
        $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $action);
        $stmt->execute();
        
        // Redirect to avoid form resubmission
        header("Location: materials.php?success=1");
        exit();
    }
}

// Process material update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_material') {
    $material_id = $_POST['material_id'];
    $name = $_POST['name'];
    $quantity = floatval($_POST['quantity']);
    $price = floatval($_POST['price']);
    $selling_price = floatval($_POST['selling_price']);
    $supplier = $_POST['supplier'] ?? '';
    $order_link = $_POST['order_link'] ?? '';
    
    // Get current material info
    $stmt = $conn->prepare("SELECT name, quantity FROM materials WHERE id = ?");
    $stmt->bind_param("i", $material_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $material = $result->fetch_assoc();
    
    // Update material
    $stmt = $conn->prepare("UPDATE materials SET name = ?, quantity = ?, price = ?, selling_price = ?, supplier = ?, order_link = ? WHERE id = ?");
    $stmt->bind_param("sdddssi", $name, $quantity, $price, $selling_price, $supplier, $order_link, $material_id);
    
    if ($stmt->execute()) {
        // Log activity
        $action = "a actualizat materialul: " . $material['name'] . " (nume nou: $name, cantitate: de la " . $material['quantity'] . " la $quantity)";
        $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $action);
        $stmt->execute();
        
        // Redirect to avoid form resubmission
        header("Location: materials.php?updated=1");
        exit();
    }
}

// Process material deletion (admin only)
if (isset($_GET['delete']) && $user_role === 'admin') {
    $material_id = $_GET['delete'];
    
    // Get material name for activity log
    $stmt = $conn->prepare("SELECT name FROM materials WHERE id = ?");
    $stmt->bind_param("i", $material_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $material = $result->fetch_assoc();
    
    // Delete material
    $stmt = $conn->prepare("DELETE FROM materials WHERE id = ?");
    $stmt->bind_param("i", $material_id);
    
    if ($stmt->execute()) {
        // Log activity
        $action = "a șters materialul: " . $material['name'];
        $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $action);
        $stmt->execute();
        
        header("Location: materials.php?deleted=1");
        exit();
    }
}

// Get all materials
$stmt = $conn->prepare("SELECT * FROM materials ORDER BY name");
$stmt->execute();
$result = $stmt->get_result();
$materials = $result->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DamisSoft - Materiale</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="container">
        <?php include 'includes/sidebar.php'; ?>
        
        <div class="main-content">
            <div class="header">
    <h1>Gestionare Materiale</h1>
    <?php if ($_SESSION['user_role'] !== 'operator'): ?>
    <a href="#" class="btn btn-primary" id="addMaterialBtn">
        <i class="fas fa-plus"></i> Adaugă Material
    </a>
    <?php endif; ?>
</div>
            
            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success">
                    Materialul a fost adăugat cu succes!
                </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['updated'])): ?>
                <div class="alert alert-success">
                    Materialul a fost actualizat cu succes!
                </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['deleted'])): ?>
                <div class="alert alert-success">
                    Materialul a fost șters cu succes!
                </div>
            <?php endif; ?>
            
            <div class="content">
                <div class="card">
                    <div class="card-header">
                        <h2>Lista Materiale</h2>
                        <div class="search-box">
                            <input type="text" id="materialSearch" placeholder="Caută material...">
                            <i class="fas fa-search"></i>
                        </div>
                    </div>
                    
                    <div class="card-body">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Nume</th>
                                    <th>Descriere</th>
                                    <th>Unitate</th>
                                    <th>Cantitate</th>
                                    <th>Preț Achiziție</th>
                                    <th>Preț Vânzare</th>
                                    <th>Furnizor</th>
                                    <th>Link Comandă</th>
                                    <th>Acțiuni</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($materials as $material): ?>
                                    <tr>
                                        <td><?php echo $material['name']; ?></td>
                                        <td><?php echo $material['description']; ?></td>
                                        <td><?php echo $material['unit']; ?></td>
                                        <td><?php echo $material['quantity']; ?></td>
                                        <td><?php echo number_format($material['price'], 2, ',', '.') . ' RON'; ?></td>
                                        <td><?php echo number_format($material['selling_price'] ?? 0, 2, ',', '.') . ' RON'; ?></td>
                                        <td><?php echo $material['supplier'] ?? '-'; ?></td>
                                        <td>
                                            <?php if (!empty($material['order_link'])): ?>
                                                <a href="<?php echo $material['order_link']; ?>" target="_blank" title="Deschide link comandă">
                                                    <i class="fas fa-external-link-alt"></i> Link
                                                </a>
                                            <?php else: ?>
                                                -
                                            <?php endif; ?>
                                        </td>
                                        <td class="actions">
                                            <button class="btn-icon update-material" data-id="<?php echo $material['id']; ?>" 
                                                    data-name="<?php echo $material['name']; ?>"
                                                    data-quantity="<?php echo $material['quantity']; ?>"
                                                    data-price="<?php echo $material['price']; ?>"
                                                    data-selling-price="<?php echo $material['selling_price'] ?? 0; ?>"
                                                    data-supplier="<?php echo $material['supplier'] ?? ''; ?>"
                                                    data-order-link="<?php echo $material['order_link'] ?? ''; ?>"
                                                    title="Actualizare">
                                                <i class="fas fa-sync-alt"></i>
                                            </button>
                                            <?php if ($user_role === 'admin'): ?>
                                                <a href="materials.php?delete=<?php echo $material['id']; ?>" class="btn-icon delete-btn" title="Ștergere" 
                                                   onclick="return confirm('Sunteți sigur că doriți să ștergeți acest material?');">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                
                                <?php if (empty($materials)): ?>
                                    <tr>
                                        <td colspan="9" class="text-center">Nu există materiale înregistrate.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Modal pentru adăugare material -->
    <div class="modal" id="addMaterialModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Adaugă Material Nou</h2>
                <span class="close">&times;</span>
            </div>
            <div class="modal-body">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="add_material">
                    
                    <div class="form-group">
                        <label for="name">Nume Material:</label>
                        <input type="text" id="name" name="name" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="description">Descriere:</label>
                        <textarea id="description" name="description" rows="3"></textarea>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="unit">Unitate de măsură:</label>
                            <select id="unit" name="unit" required>
                                <option value="buc">Bucată</option>
                                <option value="m">Metru</option>
                                <option value="m2">Metru pătrat</option>
                                <option value="kg">Kilogram</option>
                                <option value="l">Litru</option>
                                <option value="set">Set</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="quantity">Cantitate:</label>
                            <input type="number" id="quantity" name="quantity" step="0.01" min="0" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="price">Preț Achiziție (RON):</label>
                            <input type="number" id="price" name="price" step="0.01" min="0" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="selling_price">Preț Vânzare (RON):</label>
                            <input type="number" id="selling_price" name="selling_price" step="0.01" min="0" required>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="supplier">Furnizor (opțional):</label>
                        <input type="text" id="supplier" name="supplier">
                    </div>
                    
                    <div class="form-group">
                        <label for="order_link">Link Comandă (opțional):</label>
                        <input type="url" id="order_link" name="order_link" placeholder="https://...">
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" id="cancelAddBtn">Anulează</button>
                        <button type="submit" class="btn btn-primary">Salvează</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Modal pentru actualizare material -->
    <div class="modal" id="updateMaterialModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Actualizare Material</h2>
                <span class="close">&times;</span>
            </div>
            <div class="modal-body">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="update_material">
                    <input type="hidden" id="update_material_id" name="material_id">
                    
                    <div class="form-group">
                        <label for="update_name">Nume Material:</label>
                        <input type="text" id="update_name" name="name" required>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="update_quantity">Cantitate:</label>
                            <input type="number" id="update_quantity" name="quantity" step="0.01" min="0" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="update_price">Preț Achiziție (RON):</label>
                            <input type="number" id="update_price" name="price" step="0.01" min="0" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="update_selling_price">Preț Vânzare (RON):</label>
                            <input type="number" id="update_selling_price" name="selling_price" step="0.01" min="0" required>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="update_supplier">Furnizor (opțional):</label>
                        <input type="text" id="update_supplier" name="supplier">
                    </div>
                    
                    <div class="form-group">
                        <label for="update_order_link">Link Comandă (opțional):</label>
                        <input type="url" id="update_order_link" name="order_link" placeholder="https://...">
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" id="cancelUpdateBtn">Anulează</button>
                        <button type="submit" class="btn btn-primary">Actualizează</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="js/script.js"></script>
    <script>
        // Material search functionality
        document.getElementById('materialSearch').addEventListener('keyup', function() {
            const searchValue = this.value.toLowerCase();
            const tableRows = document.querySelectorAll('.data-table tbody tr');
            
            tableRows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(searchValue) ? '' : 'none';
            });
        });
        
        // Add Material Modal
        const addModal = document.getElementById('addMaterialModal');
        const addBtn = document.getElementById('addMaterialBtn');
        const addCloseBtn = addModal.querySelector('.close');
        const cancelAddBtn = document.getElementById('cancelAddBtn');

        if (addBtn) {
            addBtn.addEventListener('click', () => {
                addModal.style.display = 'block';
            });
        }
        
        addCloseBtn.addEventListener('click', () => {
            addModal.style.display = 'none';
        });
        
        cancelAddBtn.addEventListener('click', () => {
            addModal.style.display = 'none';
        });
        
        // Update Material Modal
        const updateModal = document.getElementById('updateMaterialModal');
        const updateCloseBtns = updateModal.querySelectorAll('.close, #cancelUpdateBtn');
        const updateButtons = document.querySelectorAll('.update-material');
        
        updateButtons.forEach(button => {
            button.addEventListener('click', () => {
                const id = button.dataset.id;
                const name = button.dataset.name;
                const quantity = button.dataset.quantity;
                const price = button.dataset.price;
                const sellingPrice = button.dataset.sellingPrice;
                const supplier = button.dataset.supplier;
                const orderLink = button.dataset.orderLink;
                
                document.getElementById('update_material_id').value = id;
                document.getElementById('update_name').value = name;
                document.getElementById('update_quantity').value = quantity;
                document.getElementById('update_price').value = price;
                document.getElementById('update_selling_price').value = sellingPrice;
                document.getElementById('update_supplier').value = supplier;
                document.getElementById('update_order_link').value = orderLink;
                
                updateModal.style.display = 'block';
            });
        });
        
        updateCloseBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                updateModal.style.display = 'none';
            });
        });
        
        // Close modals when clicking outside
        window.addEventListener('click', (event) => {
            if (event.target === addModal) {
                addModal.style.display = 'none';
            }
            if (event.target === updateModal) {
                updateModal.style.display = 'none';
            }
        });
    </script>
</body>
</html>
