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

// Process form submission for adding a new product (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_product' && $user_role === 'admin') {
    $name = $_POST['name'];
    $description = $_POST['description'] ?? '';
    $price = floatval($_POST['price']);
    
    $stmt = $conn->prepare("INSERT INTO products (name, description, price, created_by) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssdi", $name, $description, $price, $user_id);
    
    if ($stmt->execute()) {
        $product_id = $conn->insert_id;
        
        // Save recipe materials if provided
        if (isset($_POST['material_ids']) && is_array($_POST['material_ids'])) {
            $material_ids = $_POST['material_ids'];
            $material_quantities = $_POST['material_quantities'];
            
            $stmt_mat = $conn->prepare("INSERT INTO product_materials (product_id, material_id, quantity) VALUES (?, ?, ?)");
            
            for ($i = 0; $i < count($material_ids); $i++) {
                if (!empty($material_ids[$i]) && !empty($material_quantities[$i])) {
                    $mat_id = intval($material_ids[$i]);
                    $mat_qty = floatval($material_quantities[$i]);
                    $stmt_mat->bind_param("iid", $product_id, $mat_id, $mat_qty);
                    $stmt_mat->execute();
                }
            }
        }
        
        // Log activity
        $action = "a adăugat un produs nou: $name";
        $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $action);
        $stmt->execute();
        
        header("Location: products.php?success=1");
        exit();
    }
}

// Process product update (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_product' && $user_role === 'admin') {
    $product_id = intval($_POST['product_id']);
    $name = $_POST['name'];
    $description = $_POST['description'] ?? '';
    $price = floatval($_POST['price']);
    
    // Get current product name for logging
    $stmt = $conn->prepare("SELECT name FROM products WHERE id = ?");
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $old_product = $result->fetch_assoc();
    
    // Update product
    $stmt = $conn->prepare("UPDATE products SET name = ?, description = ?, price = ? WHERE id = ?");
    $stmt->bind_param("ssdi", $name, $description, $price, $product_id);
    
    if ($stmt->execute()) {
        // Delete existing recipe materials
        $stmt_del = $conn->prepare("DELETE FROM product_materials WHERE product_id = ?");
        $stmt_del->bind_param("i", $product_id);
        $stmt_del->execute();
        
        // Re-insert recipe materials
        if (isset($_POST['material_ids']) && is_array($_POST['material_ids'])) {
            $material_ids = $_POST['material_ids'];
            $material_quantities = $_POST['material_quantities'];
            
            $stmt_mat = $conn->prepare("INSERT INTO product_materials (product_id, material_id, quantity) VALUES (?, ?, ?)");
            
            for ($i = 0; $i < count($material_ids); $i++) {
                if (!empty($material_ids[$i]) && !empty($material_quantities[$i])) {
                    $mat_id = intval($material_ids[$i]);
                    $mat_qty = floatval($material_quantities[$i]);
                    $stmt_mat->bind_param("iid", $product_id, $mat_id, $mat_qty);
                    $stmt_mat->execute();
                }
            }
        }
        
        // Log activity
        $action = "a actualizat produsul: " . $old_product['name'];
        $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $action);
        $stmt->execute();
        
        header("Location: products.php?updated=1");
        exit();
    }
}

// Process product deletion (admin only)
if (isset($_GET['delete']) && $user_role === 'admin') {
    $product_id = intval($_GET['delete']);
    
    // Get product name for logging
    $stmt = $conn->prepare("SELECT name FROM products WHERE id = ?");
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $product = $result->fetch_assoc();
    
    // Delete product (cascade will delete recipe materials)
    $stmt = $conn->prepare("DELETE FROM products WHERE id = ?");
    $stmt->bind_param("i", $product_id);
    
    if ($stmt->execute()) {
        // Log activity
        $action = "a șters produsul: " . $product['name'];
        $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $action);
        $stmt->execute();
        
        header("Location: products.php?deleted=1");
        exit();
    }
}

// Get all products with creator info
$stmt = $conn->prepare("SELECT p.*, u.first_name, u.last_name FROM products p JOIN users u ON p.created_by = u.id ORDER BY p.name");
$stmt->execute();
$result = $stmt->get_result();
$products = $result->fetch_all(MYSQLI_ASSOC);

// Get all materials for the recipe dropdown
$stmt = $conn->prepare("SELECT id, name, unit FROM materials ORDER BY name");
$stmt->execute();
$result = $stmt->get_result();
$materials = $result->fetch_all(MYSQLI_ASSOC);

// Get product materials (recipes) for all products
$product_recipes = [];
$stmt = $conn->prepare("SELECT pm.*, m.name as material_name, m.unit FROM product_materials pm JOIN materials m ON pm.material_id = m.id");
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $product_recipes[$row['product_id']][] = $row;
}
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DamisSoft - Produse</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="container">
        <?php include 'includes/sidebar.php'; ?>
        
        <div class="main-content">
            <div class="header">
                <h1>Gestionare Produse</h1>
                <?php if ($user_role === 'admin'): ?>
                <a href="#" class="btn btn-primary" id="addProductBtn">
                    <i class="fas fa-plus"></i> Adaugă Produs
                </a>
                <?php endif; ?>
            </div>
            
            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success">
                    Produsul a fost adăugat cu succes!
                </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['updated'])): ?>
                <div class="alert alert-success">
                    Produsul a fost actualizat cu succes!
                </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['deleted'])): ?>
                <div class="alert alert-success">
                    Produsul a fost șters cu succes!
                </div>
            <?php endif; ?>
            
            <div class="content">
                <div class="card">
                    <div class="card-header">
                        <h2>Lista Produse</h2>
                        <div class="search-box">
                            <input type="text" id="productSearch" placeholder="Caută produs...">
                            <i class="fas fa-search"></i>
                        </div>
                    </div>
                    
                    <div class="card-body">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Nume Produs</th>
                                    <th>Descriere</th>
                                    <th>Preț</th>
                                    <th>Rețetar</th>
                                    <th>Creat de</th>
                                    <th>Acțiuni</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($products as $product): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($product['name']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($product['description']); ?></td>
                                        <td><?php echo number_format($product['price'], 2, ',', '.') . ' RON'; ?></td>
                                        <td>
                                            <?php if (isset($product_recipes[$product['id']]) && count($product_recipes[$product['id']]) > 0): ?>
                                                <ul class="recipe-list">
                                                    <?php foreach ($product_recipes[$product['id']] as $recipe_item): ?>
                                                        <li><?php echo htmlspecialchars($recipe_item['material_name']); ?> - <?php echo $recipe_item['quantity']; ?> <?php echo $recipe_item['unit']; ?></li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            <?php else: ?>
                                                <span class="text-muted">Fără rețetar</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo $product['first_name'] . ' ' . $product['last_name']; ?></td>
                                        <td class="actions">
                                            <button class="btn-icon view-product" 
                                                    data-id="<?php echo $product['id']; ?>"
                                                    data-name="<?php echo htmlspecialchars($product['name']); ?>"
                                                    data-description="<?php echo htmlspecialchars($product['description']); ?>"
                                                    data-price="<?php echo $product['price']; ?>"
                                                    data-recipe='<?php echo json_encode($product_recipes[$product['id']] ?? []); ?>'
                                                    title="Vizualizare">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <?php if ($user_role === 'admin'): ?>
                                                <button class="btn-icon edit-product" 
                                                        data-id="<?php echo $product['id']; ?>"
                                                        data-name="<?php echo htmlspecialchars($product['name']); ?>"
                                                        data-description="<?php echo htmlspecialchars($product['description']); ?>"
                                                        data-price="<?php echo $product['price']; ?>"
                                                        data-recipe='<?php echo json_encode($product_recipes[$product['id']] ?? []); ?>'
                                                        title="Editare">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <a href="products.php?delete=<?php echo $product['id']; ?>" class="btn-icon delete-btn" title="Ștergere" 
                                                   onclick="return confirm('Sunteți sigur că doriți să ștergeți acest produs?');">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                
                                <?php if (empty($products)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center">Nu există produse înregistrate.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Modal pentru adăugare produs -->
    <div class="modal" id="addProductModal">
        <div class="modal-content modal-lg">
            <div class="modal-header">
                <h2>Adaugă Produs Nou</h2>
                <span class="close">&times;</span>
            </div>
            <div class="modal-body">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="add_product">
                    
                    <div class="form-group">
                        <label for="name">Nume Produs:</label>
                        <input type="text" id="name" name="name" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="description">Descriere:</label>
                        <textarea id="description" name="description" rows="3"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="price">Preț (RON):</label>
                        <input type="number" id="price" name="price" step="0.01" min="0" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Rețetar (opțional):</label>
                        <div id="addRecipeContainer">
                            <!-- Recipe rows will be added here -->
                        </div>
                        <button type="button" class="btn btn-secondary btn-sm" id="addRecipeRowBtn">
                            <i class="fas fa-plus"></i> Adaugă material
                        </button>
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" id="cancelAddBtn">Anulează</button>
                        <button type="submit" class="btn btn-primary">Salvează</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Modal pentru editare produs -->
    <div class="modal" id="editProductModal">
        <div class="modal-content modal-lg">
            <div class="modal-header">
                <h2>Editare Produs</h2>
                <span class="close">&times;</span>
            </div>
            <div class="modal-body">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="update_product">
                    <input type="hidden" id="edit_product_id" name="product_id">
                    
                    <div class="form-group">
                        <label for="edit_name">Nume Produs:</label>
                        <input type="text" id="edit_name" name="name" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="edit_description">Descriere:</label>
                        <textarea id="edit_description" name="description" rows="3"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="edit_price">Preț (RON):</label>
                        <input type="number" id="edit_price" name="price" step="0.01" min="0" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Rețetar (opțional):</label>
                        <div id="editRecipeContainer">
                            <!-- Recipe rows will be added here -->
                        </div>
                        <button type="button" class="btn btn-secondary btn-sm" id="editRecipeRowBtn">
                            <i class="fas fa-plus"></i> Adaugă material
                        </button>
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" id="cancelEditBtn">Anulează</button>
                        <button type="submit" class="btn btn-primary">Salvează</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Modal pentru vizualizare produs -->
    <div class="modal" id="viewProductModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Detalii Produs</h2>
                <span class="close">&times;</span>
            </div>
            <div class="modal-body">
                <div class="detail-row">
                    <label>Nume Produs:</label>
                    <span id="view_name"></span>
                </div>
                <div class="detail-row">
                    <label>Descriere:</label>
                    <span id="view_description"></span>
                </div>
                <div class="detail-row">
                    <label>Preț:</label>
                    <span id="view_price"></span>
                </div>
                <div class="detail-row">
                    <label>Rețetar:</label>
                    <div id="view_recipe"></div>
                </div>
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" id="closeViewBtn">Închide</button>
                </div>
            </div>
        </div>
    </div>

    <script src="js/script.js"></script>
    <script>
        // Materials data for dropdowns
        const materialsData = <?php echo json_encode($materials); ?>;
        
        // Create recipe row HTML
        function createRecipeRow(materialId = '', quantity = '') {
            const row = document.createElement('div');
            row.className = 'recipe-row';
            row.style.display = 'flex';
            row.style.gap = '10px';
            row.style.marginBottom = '10px';
            row.style.alignItems = 'center';
            
            let materialOptions = '<option value="">Selectează material</option>';
            materialsData.forEach(m => {
                const selected = m.id == materialId ? 'selected' : '';
                materialOptions += `<option value="${m.id}" ${selected}>${m.name} (${m.unit})</option>`;
            });
            
            row.innerHTML = `
                <select name="material_ids[]" style="flex:2;" required>
                    ${materialOptions}
                </select>
                <input type="number" name="material_quantities[]" placeholder="Cantitate" step="0.0001" min="0" value="${quantity}" style="flex:1;" required>
                <button type="button" class="btn-icon remove-recipe-row" title="Șterge"><i class="fas fa-times"></i></button>
            `;
            
            row.querySelector('.remove-recipe-row').addEventListener('click', () => row.remove());
            
            return row;
        }
        
        // Product search functionality
        document.getElementById('productSearch').addEventListener('keyup', function() {
            const searchValue = this.value.toLowerCase();
            const tableRows = document.querySelectorAll('.data-table tbody tr');
            
            tableRows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(searchValue) ? '' : 'none';
            });
        });
        
        // Add Product Modal
        const addModal = document.getElementById('addProductModal');
        const addBtn = document.getElementById('addProductBtn');
        const addRecipeContainer = document.getElementById('addRecipeContainer');
        
        if (addBtn) {
            addBtn.addEventListener('click', () => {
                addRecipeContainer.innerHTML = '';
                addModal.style.display = 'block';
            });
        }
        
        document.getElementById('addRecipeRowBtn').addEventListener('click', () => {
            addRecipeContainer.appendChild(createRecipeRow());
        });
        
        addModal.querySelector('.close').addEventListener('click', () => addModal.style.display = 'none');
        document.getElementById('cancelAddBtn').addEventListener('click', () => addModal.style.display = 'none');
        
        // Edit Product Modal
        const editModal = document.getElementById('editProductModal');
        const editRecipeContainer = document.getElementById('editRecipeContainer');
        
        document.querySelectorAll('.edit-product').forEach(btn => {
            btn.addEventListener('click', () => {
                const id = btn.dataset.id;
                const name = btn.dataset.name;
                const description = btn.dataset.description;
                const price = btn.dataset.price;
                const recipe = JSON.parse(btn.dataset.recipe || '[]');
                
                document.getElementById('edit_product_id').value = id;
                document.getElementById('edit_name').value = name;
                document.getElementById('edit_description').value = description;
                document.getElementById('edit_price').value = price;
                
                editRecipeContainer.innerHTML = '';
                recipe.forEach(item => {
                    editRecipeContainer.appendChild(createRecipeRow(item.material_id, item.quantity));
                });
                
                editModal.style.display = 'block';
            });
        });
        
        document.getElementById('editRecipeRowBtn').addEventListener('click', () => {
            editRecipeContainer.appendChild(createRecipeRow());
        });
        
        editModal.querySelector('.close').addEventListener('click', () => editModal.style.display = 'none');
        document.getElementById('cancelEditBtn').addEventListener('click', () => editModal.style.display = 'none');
        
        // View Product Modal
        const viewModal = document.getElementById('viewProductModal');
        
        document.querySelectorAll('.view-product').forEach(btn => {
            btn.addEventListener('click', () => {
                const name = btn.dataset.name;
                const description = btn.dataset.description;
                const price = btn.dataset.price;
                const recipe = JSON.parse(btn.dataset.recipe || '[]');
                
                document.getElementById('view_name').textContent = name;
                document.getElementById('view_description').textContent = description || '-';
                document.getElementById('view_price').textContent = parseFloat(price).toFixed(2).replace('.', ',') + ' RON';
                
                const recipeHtml = recipe.length > 0 
                    ? '<ul class="recipe-list">' + recipe.map(item => 
                        `<li>${item.material_name} - ${item.quantity} ${item.unit}</li>`
                      ).join('') + '</ul>'
                    : '<span class="text-muted">Fără rețetar</span>';
                document.getElementById('view_recipe').innerHTML = recipeHtml;
                
                viewModal.style.display = 'block';
            });
        });
        
        viewModal.querySelector('.close').addEventListener('click', () => viewModal.style.display = 'none');
        document.getElementById('closeViewBtn').addEventListener('click', () => viewModal.style.display = 'none');
        
        // Close modals when clicking outside
        window.addEventListener('click', (event) => {
            if (event.target === addModal) addModal.style.display = 'none';
            if (event.target === editModal) editModal.style.display = 'none';
            if (event.target === viewModal) viewModal.style.display = 'none';
        });
    </script>
    
    <style>
        .recipe-list {
            list-style: none;
            padding: 0;
            margin: 0;
            font-size: 0.9em;
        }
        .recipe-list li {
            padding: 2px 0;
            color: #555;
        }
        .recipe-list li::before {
            content: "• ";
            color: var(--primary-color, #3498db);
        }
        .modal-lg {
            max-width: 600px;
        }
        .detail-row {
            margin-bottom: 15px;
        }
        .detail-row label {
            display: block;
            font-weight: 600;
            margin-bottom: 5px;
            color: #333;
        }
        .detail-row span, .detail-row div {
            color: #555;
        }
        .btn-sm {
            padding: 5px 10px;
            font-size: 0.85em;
        }
        .remove-recipe-row {
            color: #e74c3c;
            background: none;
            border: none;
            cursor: pointer;
        }
        .remove-recipe-row:hover {
            color: #c0392b;
        }
    </style>
</body>
</html>
