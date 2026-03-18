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

// Include settings
include_once 'includes/load_settings.php';

// Check if worksheet ID is provided
if (!isset($_GET['id'])) {
   header("Location: worksheets.php");
   exit();
}

$worksheet_id = $_GET['id'];
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];

// Get worksheet details
$stmt = $conn->prepare("SELECT w.*, c.name as client_name, c.phone as client_phone, 
                      c.email as client_email, c.address as client_address,
                      u.first_name, u.last_name 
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

// Verifică statusul și asigură-te că este unul valid
if (!in_array($worksheet['status'], ['new', 'in_progress', 'completed'])) {
    // Corecție status invalid
    $worksheet['status'] = 'new'; // Valoare implicită
    
    // Actualizează statusul în baza de date
    $update_stmt = $conn->prepare("UPDATE worksheets SET status = ? WHERE id = ?");
    $update_stmt->bind_param("si", $worksheet['status'], $worksheet_id);
    $update_stmt->execute();
}

// Check if operator has access to this worksheet
if ($user_role === 'operator' && $worksheet['responsible_id'] != $user_id) {
   header("Location: worksheets.php");
   exit();
}

// Get worksheet products
$stmt = $conn->prepare("SELECT * FROM worksheet_products WHERE worksheet_id = ?");
$stmt->bind_param("i", $worksheet_id);
$stmt->execute();
$result = $stmt->get_result();
$products = $result->fetch_all(MYSQLI_ASSOC);

// Get all reference images for each product
$product_reference_images = [];
foreach ($products as $product) {
    $stmt = $conn->prepare("SELECT * FROM product_reference_images WHERE product_id = ?");
    $stmt->bind_param("i", $product['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $product_reference_images[$product['id']] = $result->fetch_all(MYSQLI_ASSOC);
}

// Get all product images for each product
$product_final_images = [];
foreach ($products as $product) {
    $stmt = $conn->prepare("SELECT * FROM product_final_images WHERE product_id = ?");
    $stmt->bind_param("i", $product['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $product_final_images[$product['id']] = $result->fetch_all(MYSQLI_ASSOC);
}

// Get worksheet prefix from settings
$worksheet_prefix = $app_settings['worksheet_prefix'] ?? '';
$worksheet_display_id = !empty($worksheet_prefix) ? $worksheet_prefix . $worksheet_id : '#' . $worksheet_id;

// Log activity
$action = "a vizualizat fișa de lucru #$worksheet_id";
$stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
$stmt->bind_param("is", $user_id, $action);
$stmt->execute();

// Set page title
$page_title = "Vizualizare Fișă de Lucru " . $worksheet_display_id;

// Include header
include 'includes/header.php';

// Include sidebar
include 'includes/sidebar.php';
?>

<style>
/* Mobile-specific styles for view_worksheet.php */
@media (max-width: 768px) {
    /* Improve header layout */
    .header {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .header h1 {
        font-size: 1.5rem;
        margin-bottom: 15px;
        width: 100%;
    }
    
    .header .actions {
        width: 100%;
        justify-content: space-between;
        margin-top: 10px;
    }
    
    /* Adjust card layout */
    .card-header {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .card-header h2 {
        margin-bottom: 15px;
    }
    
    .card-header .actions {
        width: 100%;
        flex-wrap: wrap;
        gap: 8px;
    }
    
    .card-header .actions .btn {
        padding: 8px 12px;
        font-size: 0.85rem;
    }
    
    /* Improve grid layout for client/worksheet info */
    .card-body > div:first-of-type {
        grid-template-columns: 1fr !important;
        gap: 10px !important;
    }
    
    /* Better table display on mobile */
    .data-table {
        display: block;
        width: 100%;
    }
    
    .data-table thead {
        display: none;
    }
    
    .data-table tbody, 
    .data-table tr, 
    .data-table td {
        display: block;
        width: 100%;
    }
    
    .data-table tr {
        margin-bottom: 15px;
        border: 1px solid var(--border-color);
        border-radius: 8px;
        padding: 10px;
        background-color: white;
    }
    
    .data-table td {
        text-align: right;
        padding: 8px 10px;
        position: relative;
        border-bottom: 1px solid #f0f0f0;
    }
    
    .data-table td:last-child {
        border-bottom: none;
    }
    
    .data-table td:before {
        content: attr(data-label);
        position: absolute;
        left: 10px;
        width: 45%;
        white-space: nowrap;
        font-weight: bold;
        text-align: left;
    }
    
    /* Adjust image thumbnails */
    .data-table td img {
        max-width: 80px;
        max-height: 80px;
    }
    
    /* Make buttons more touch-friendly */
    .btn {
        min-height: 44px;
        min-width: 44px;
    }
    
    /* Adjust alert spacing */
    .alert {
        margin-top: 10px;
    }
    
    /* Improve form layout */
    .form-actions {
        flex-direction: column;
    }
    
    .form-actions .btn {
        width: 100%;
        margin-bottom: 10px;
    }
}

.local-file {
    display: flex;
    flex-direction: column;
    gap: 5px;
    font-size: 0.9em;
    word-break: break-all;
}

.local-file button {
    align-self: flex-start;
    margin-top: 5px;
}

/* Enhanced Image Modal Styles */
.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0, 0, 0, 0.8);
    z-index: 1000;
    overflow: auto; /* Enable scroll if needed */
}

.modal-close {
    position: absolute;
    top: 15px;
    right: 15px;
    color: #fff;
    font-size: 2rem;
    cursor: pointer;
    z-index: 1001;
}

.image-modal-content {
    position: relative;
    margin: auto;
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    height: 100%;
}

.modal-image-container {
    position: relative;
    max-width: 90%;
    max-height: 80vh;
    overflow: hidden;
    display: flex;
    justify-content: center;
    align-items: center;
}

.modal-image {
    max-width: 100%;
    max-height: 100%;
    transition: opacity 0.3s ease;
    cursor: grab;
}

.modal-caption {
    color: #fff;
    padding: 10px;
    text-align: center;
    font-size: 1.2rem;
    visibility: hidden;
    opacity: 0;
    transition: visibility 0s, opacity 0.3s linear;
}

.modal-caption.visible {
    visibility: visible;
    opacity: 1;
}

.modal-controls {
    margin-top: 20px;
    display: flex;
    gap: 10px;
}

.modal-control-btn {
    background-color: rgba(255, 255, 255, 0.1);
    color: #fff;
    border: none;
    padding: 10px 15px;
    font-size: 1rem;
    cursor: pointer;
    border-radius: 5px;
    transition: background-color 0.3s ease;
}

.modal-control-btn:hover {
    background-color: rgba(255, 255, 255, 0.3);
}

.modal-loading {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    border: 5px solid #f3f3f3;
    border-top: 5px solid #3498db;
    border-radius: 50%;
    width: 50px;
    height: 50px;
    animation: spin 2s linear infinite;
    z-index: 1001;
    display: none;
}

@keyframes spin {
    0% { transform: translate(-50%, -50%) rotate(0deg); }
    100% { transform: translate(-50%, -50%) rotate(360deg); }
}

/* Mobile adjustments for the modal */
@media (max-width: 768px) {
    .modal-close {
        top: 10px;
        right: 10px;
        font-size: 1.5rem;
    }
    
    .modal-caption {
        font-size: 1rem;
        padding: 5px;
    }
    
    .modal-controls {
        margin-top: 10px;
        gap: 5px;
    }
    
    .modal-control-btn {
        padding: 8px 12px;
        font-size: 0.9rem;
    }
}

.image-thumbnails {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}

.image-thumbnails a {
    display: inline-block;
    border: 1px solid #ddd;
    border-radius: 4px;
    padding: 2px;
    background-color: white;
}

.image-thumbnails a:hover {
    border-color: var(--primary-color);
}
</style>
<div class="main-content">
    <div class="header">
        <h1>Vizualizare Fișă de Lucru <?php echo $worksheet_display_id; ?></h1>
        <div class="actions">
            <a href="worksheets.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Înapoi la Lista
            </a>
        </div>
        <?php if ($worksheet['status'] === 'new' && ($user_id == $worksheet['responsible_id'] || $user_role === 'admin')): ?>
            <div class="alert alert-info" style="margin-top: 15px;">
                <i class="fas fa-info-circle"></i> Această fișă de lucru este nouă și așteaptă să fie preluată.
                <form method="POST" action="update_worksheet_status.php" style="display: inline-block; margin-left: 15px;">
                    <input type="hidden" name="worksheet_id" value="<?php echo $worksheet_id; ?>">
                    <input type="hidden" name="status" value="in_progress">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-play"></i> Preia Fișa de Lucru
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <?php if (isset($_GET['error']) && $_GET['error'] === 'not_completed'): ?>
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle"></i> Raportul de producție poate fi generat doar pentru fișele de lucru finalizate.
        </div>
    <?php endif; ?>
    
    <?php if (isset($_GET['status_updated'])): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> Statusul fișei de lucru a fost actualizat cu succes.
        </div>
    <?php endif; ?>
    
    <?php if (isset($_GET['completed'])): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> Fișa de lucru a fost finalizată cu succes și materialele au fost înregistrate.
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['error'])): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> 
            <?php 
                switch($_GET['error']) {
                    case 'permission':
                        echo 'Nu aveți permisiunea de a modifica statusul acestei fișe de lucru.';
                        break;
                    case 'invalid_status':
                        echo 'Status invalid.';
                        break;
                    case 'invalid_transition':
                        echo 'Tranziția de status nu este permisă.';
                        break;
                    case 'db_error':
                        echo 'Eroare la actualizarea statusului.';
                        break;
                    default:
                        echo 'A apărut o eroare.';
                }
            ?>
        </div>
    <?php endif; ?>
    
    <div class="card">
        <div class="card-header">
            <h2>Detalii Fișă de Lucru</h2>
            <?php if (($user_id == $worksheet['responsible_id'] || $user_role === 'admin') && $worksheet['status'] !== 'completed'): ?>
                <form method="POST" action="update_worksheet_status.php" style="display: inline-block; margin-right: 10px;">
                    <input type="hidden" name="worksheet_id" value="<?php echo $worksheet_id; ?>">
                    <input type="hidden" name="status" value="completed">
                    <button type="submit" class="btn btn-success" onclick="return confirm('Confirmați finalizarea fișei de lucru?');">
                        <i class="fas fa-check"></i> Marchează ca Finalizată
                    </button>
                </form>
            <?php endif; ?>

            <?php if ($user_role === 'admin' && $worksheet['status'] === 'completed'): ?>
                <form method="POST" action="update_worksheet_status.php" style="display: inline-block; margin-right: 10px;">
                    <input type="hidden" name="worksheet_id" value="<?php echo $worksheet_id; ?>">
                    <input type="hidden" name="status" value="in_progress">
                    <button type="submit" class="btn btn-warning" onclick="return confirm('Confirmați redeschiderea fișei de lucru?');">
                        <i class="fas fa-undo"></i> Redeschide Fișa
                    </button>
                </form>
            <?php endif; ?>
            <div class="actions">
                <a href="edit_worksheet.php?id=<?php echo $worksheet_id; ?>" class="btn btn-primary">
                    <i class="fas fa-edit"></i> Editează
                </a>
                <?php if ($worksheet['status'] === 'new' && ($user_id == $worksheet['responsible_id'] || $user_role === 'admin')): ?>
                    <form method="POST" action="update_worksheet_status.php" style="display: inline-block; margin-right: 10px;">
                        <input type="hidden" name="worksheet_id" value="<?php echo $worksheet_id; ?>">
                        <input type="hidden" name="status" value="in_progress">
                        <button type="submit" class="btn btn-warning">
                            <i class="fas fa-play"></i> Preia Fișa
                        </button>
                    </form>
                <?php endif; ?>
                <a href="duplicate_worksheet.php?id=<?php echo $worksheet_id; ?>" class="btn btn-secondary">
                    <i class="fas fa-copy"></i> Duplică
                </a>
                <button type="button" class="btn btn-secondary" onclick="window.print();">
                    <i class="fas fa-print"></i> Printează
                </button>
                <a href="generate_worksheet_pdf.php?id=<?php echo $worksheet_id; ?>" class="btn btn-danger">
                    <i class="fas fa-file-pdf"></i> PDF
                </a>
                <?php if ($worksheet['status'] === 'completed' && ($user_role === 'admin' || $user_role === 'user')): ?>
                <a href="generate_production_report.php?id=<?php echo $worksheet_id; ?>" class="btn btn-success">
                    <i class="fas fa-file-contract"></i> Raport
                </a>
                <?php endif; ?>
            </div>
        </div>
        <div class="card-body">
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                <div>
                    <h3 style="font-size: 1.2rem; margin-bottom: 15px; color: var(--secondary-color);">Informații Client</h3>
                    <p><strong>Nume:</strong> <?php echo $worksheet['client_name']; ?></p>
                    <p><strong>Telefon:</strong> <?php echo $worksheet['client_phone']; ?></p>
                    <?php if (!empty($worksheet['client_email'])): ?>
                    <p><strong>Email:</strong> <?php echo $worksheet['client_email']; ?></p>
                    <?php endif; ?>
                    <?php if (!empty($worksheet['client_address'])): ?>
                    <p><strong>Adresă:</strong> <?php echo $worksheet['client_address']; ?></p>
                    <?php endif; ?>
                </div>
                <div>
                    <h3 style="font-size: 1.2rem; margin-bottom: 15px; color: var(--secondary-color);">Informații Fișă</h3>
                    <p><strong>Data Creării:</strong> <?php echo date('d.m.Y H:i', strtotime($worksheet['created_at'])); ?></p>
                    <p><strong>Responsabil:</strong> <?php echo $worksheet['first_name'] . ' ' . $worksheet['last_name']; ?></p>
                    <p><strong>Status:</strong> 
                        <?php 
                        // Adaug cod pentru debugging
                        // echo "<!-- Debug - Status actual din baza de date: " . $worksheet['status'] . " -->";
                        
                        if ($worksheet['status'] === 'new') {
                            echo '<span class="status status-new">Nouă</span>';
                        } elseif ($worksheet['status'] === 'in_progress') {
                            echo '<span class="status status-in_progress">În lucru</span>';
                        } else {
                            echo '<span class="status status-completed">Finalizată</span>';
                        }
                        ?>
                    </p>
                </div>
            </div>
            
            <?php if (!empty($worksheet['description'])): ?>
            <div style="margin-bottom: 20px;">
                <h3 style="font-size: 1.2rem; margin-bottom: 15px; color: var(--secondary-color);">Descriere</h3>
                <div style="background-color: #f9f9f9; padding: 15px; border-radius: 6px; border: 1px solid var(--border-color);">
                    <?php echo nl2br($worksheet['description']); ?>
                </div>
            </div>
            <?php endif; ?>
            
            <div>
                <h3 style="font-size: 1.2rem; margin-bottom: 15px; color: var(--secondary-color);">Produse</h3>
                <?php if (count($products) > 0): ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Denumire</th>
                                <th>Descriere</th>
                                <th>Cantitate</th>
                                <th>Preț Unitar</th>
                                <th>Total</th>
                                <th>Imagine de Referință</th>
                                <th>Fișier Atașat</th>
                                <?php if ($worksheet['status'] === 'completed'): ?>
                                <th>Imagine Finală</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $total = 0;
                            foreach ($products as $product): 
                                $product_total = $product['price'] * $product['quantity'];
                                $total += $product_total;
                            ?>
                            <tr>
                                <td data-label="Denumire"><?php echo $product['name']; ?></td>
                                <td data-label="Descriere"><?php echo nl2br($product['description']); ?></td>
                                <td data-label="Cantitate"><?php echo $product['quantity']; ?></td>
                                <td data-label="Preț Unitar"><?php echo number_format($product['price'], 2, ',', '.') . ' RON'; ?></td>
                                <td data-label="Total"><?php echo number_format($product_total, 2, ',', '.') . ' RON'; ?></td>
                                <td data-label="Imagine de Referință">
                                    <?php 
                                    $has_images = false;
                                    
                                    // Check if there are reference images in the product_reference_images table
                                    if (isset($product_reference_images[$product['id']]) && !empty($product_reference_images[$product['id']])):
                                        $has_images = true;
                                    ?>
                                    <div class="image-thumbnails">
                                        <?php foreach ($product_reference_images[$product['id']] as $index => $img): ?>
                                            <?php if (file_exists($img['image_path'])): ?>
                                            <a href="javascript:void(0)" onclick="openImageModal('<?php echo $img['image_path']; ?>', '<?php echo htmlspecialchars($product['name']); ?> - Referință <?php echo $index + 1; ?>')">
                                                <img src="<?php echo $img['image_path']; ?>" alt="Referință <?php echo $product['name']; ?>" style="max-width: 50px; max-height: 50px; margin-right: 5px; margin-bottom: 5px;">
                                            </a>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php 
                                    // If no images in the table, check the legacy field
                                    elseif (!empty($product['reference_image_path']) && file_exists($product['reference_image_path'])): 
                                        $has_images = true;
                                    ?>
                                    <a href="javascript:void(0)" onclick="openImageModal('<?php echo $product['reference_image_path']; ?>', '<?php echo htmlspecialchars($product['name']); ?> - Referință')">
                                        <img src="<?php echo $product['reference_image_path']; ?>" alt="Referință <?php echo $product['name']; ?>" style="max-width: 50px; max-height: 50px;">
                                    </a>
                                    <?php endif; ?>
                                    
                                    <?php if (!$has_images): ?>
                                    <span class="text-muted">Fără imagine</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Fișier Atașat">
                                    <?php if (!empty($product['file_path'])): ?>
                                        <span class="local-file">
                                            <i class="fas fa-file"></i> <?php echo $product['file_path']; ?>
                                            <button type="button" class="btn btn-sm btn-info copy-file-path" 
                                                    data-file="<?php echo htmlspecialchars($product['file_path']); ?>">
                                                <i class="fas fa-copy"></i> Copiază
                                            </button>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">Fără fișier</span>
                                    <?php endif; ?>
                                </td>
                                <?php if ($worksheet['status'] === 'completed'): ?>
                                <td data-label="Imagine Finală">
                                    <?php 
                                    $has_images = false;
                                    
                                    // Check if there are product images in the product_final_images table
                                    if (isset($product_final_images[$product['id']]) && !empty($product_final_images[$product['id']])):
                                        $has_images = true;
                                    ?>
                                    <div class="image-thumbnails">
                                        <?php foreach ($product_final_images[$product['id']] as $index => $img): ?>
                                            <?php if (file_exists($img['image_path'])): ?>
                                            <a href="javascript:void(0)" onclick="openImageModal('<?php echo $img['image_path']; ?>', '<?php echo htmlspecialchars($product['name']); ?> - Final <?php echo $index + 1; ?>')">
                                                <img src="<?php echo $img['image_path']; ?>" alt="<?php echo $product['name']; ?>" style="max-width: 50px; max-height: 50px; margin-right: 5px; margin-bottom: 5px;">
                                            </a>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php 
                                    // If no images in the table, check the legacy field
                                    elseif (!empty($product['image_path']) && file_exists($product['image_path'])): 
                                        $has_images = true;
                                    ?>
                                    <a href="javascript:void(0)" onclick="openImageModal('<?php echo $product['image_path']; ?>', '<?php echo htmlspecialchars($product['name']); ?> - Final')">
                                        <img src="<?php echo $product['image_path']; ?>" alt="<?php echo $product['name']; ?>" style="max-width: 50px; max-height: 50px;">
                                    </a>
                                    <?php endif; ?>
                                    
                                    <?php if (!$has_images): ?>
                                    <span class="text-muted">Fără imagine</span>
                                    <?php endif; ?>
                                </td>
                                <?php endif; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="<?php echo $worksheet['status'] === 'completed' ? '7' : '6'; ?>" style="text-align: right; font-weight: bold;">Total:</td>
                                <td style="font-weight: bold;"><?php echo number_format($total, 2, ',', '.') . ' RON'; ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                
                <?php if ($worksheet['status'] === 'completed'): ?>
                <h3 style="font-size: 1.2rem; margin: 20px 0 15px; color: var(--secondary-color);">Materiale Utilizate</h3>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Produs</th>
                                <th>Material</th>
                                <th>Cantitate</th>
                                <th>Unitate</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            // Get materials used for each product
                            $stmt = $conn->prepare("SELECT wm.*, wp.name as product_name, m.name as material_name, m.unit as material_unit 
                                                  FROM worksheet_materials wm 
                                                  JOIN worksheet_products wp ON wm.product_id = wp.id 
                                                  LEFT JOIN materials m ON wm.material_id = m.id 
                                                  WHERE wm.worksheet_id = ?
                                                  ORDER BY wp.name, wm.id");
                            $stmt->bind_param("i", $worksheet_id);
                            $stmt->execute();
                            $result = $stmt->get_result();
                            $materials = $result->fetch_all(MYSQLI_ASSOC);
                            
                            ?>
                            <?php 
                            if (count($materials) > 0):
                                foreach ($materials as $material): 
                                    $material_name = $material['is_custom'] ? $material['material_name'] : $material['material_name'];
                                    $material_unit = $material['is_custom'] ? $material['unit'] : $material['material_unit'];
                            ?>
                            <tr>
                                <td data-label="Produs"><?php echo $material['product_name']; ?></td>
                                <td data-label="Material"><?php echo $material_name; ?></td>
                                <td data-label="Cantitate"><?php echo number_format($material['quantity'], 4, ',', '.'); ?></td>
                                <td data-label="Unitate"><?php echo $material_unit; ?></td>
                            </tr>
                            <?php endforeach; ?>
                            <?php else: ?>
                            <tr>
                                <td colspan="4" class="text-center">Nu există materiale înregistrate pentru această fișă de lucru.</td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
                
                <?php else: ?>
                <p style="color: #777; font-style: italic;">Nu există produse adăugate pentru această fișă de lucru.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Enhanced Image Modal -->
<div id="imageModal" class="modal">
    <div class="modal-close">&times;</div>
    <div class="image-modal-content">
        <div class="modal-image-container">
            <div class="modal-loading"></div>
            <img id="modalImage" class="modal-image" alt="">
        </div>
        <div class="modal-caption"></div>
        <div class="modal-controls">
            <button class="modal-control-btn" id="zoomOut"><i class="fas fa-search-minus"></i></button>
            <button class="modal-control-btn" id="zoomReset"><i class="fas fa-compress-arrows-alt"></i></button>
            <button class="modal-control-btn" id="zoomIn"><i class="fas fa-search-plus"></i></button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('imageModal');
    const modalImg = document.getElementById('modalImage');
    const modalCaption = document.querySelector('.modal-caption');
    const modalClose = document.querySelector('.modal-close');
    const modalLoading = document.querySelector('.modal-loading');
    const zoomInBtn = document.getElementById('zoomIn');
    const zoomOutBtn = document.getElementById('zoomOut');
    const zoomResetBtn = document.getElementById('zoomReset');
    
    let scale = 1;
    let panning = false;
    let pointX = 0;
    let pointY = 0;
    let start = { x: 0, y: 0 };
    
    // Open modal function
    window.openImageModal = function(imgSrc, caption = '') {
        modalLoading.style.display = 'block';
        modalImg.style.opacity = '0';
        modalImg.src = imgSrc;
        
        if (caption) {
            modalCaption.textContent = caption;
            modalCaption.classList.add('visible');
        } else {
            modalCaption.classList.remove('visible');
        }
        
        modal.style.display = 'block';
        document.body.style.overflow = 'hidden'; // Prevent scrolling
        
        // Reset zoom and position
        resetZoom();
        
        // When image loads
        modalImg.onload = function() {
            modalLoading.style.display = 'none';
            modalImg.style.opacity = '1';
        };
        
        modalImg.onerror = function() {
            modalLoading.style.display = 'none';
            modalImg.style.opacity = '1';
            modalImg.src = 'images/image-error.png'; // Fallback image
        };
    };
    
    // Close modal
    function closeModal() {
        modal.style.display = 'none';
        document.body.style.overflow = ''; // Restore scrolling
        resetZoom();
    }
    
    // Reset zoom level
    function resetZoom() {
        scale = 1;
        pointX = 0;
        pointY = 0;
        modalImg.style.transform = `translate(${pointX}px, ${pointY}px) scale(${scale})`;
    }
    
    // Zoom functions
    function zoomIn() {
        if (scale < 3) {
            scale *= 1.2;
            updateTransform();
        }
    }
    
    function zoomOut() {
        if (scale > 0.5) {
            scale /= 1.2;
            updateTransform();
        }
        
        // If zoomed out too far, reset position
        if (scale <= 1) {
            pointX = 0;
            pointY = 0;
            updateTransform();
        }
    }
    
    function updateTransform() {
        modalImg.style.transform = `translate(${pointX}px, ${pointY}px) scale(${scale})`;
    }
    
    // Event listeners
    modalClose.addEventListener('click', closeModal);
    modal.addEventListener('click', function(e) {
        if (e.target === modal) {
            closeModal();
        }
    });
    
    // Zoom buttons
    zoomInBtn.addEventListener('click', zoomIn);
    zoomOutBtn.addEventListener('click', zoomOut);
    zoomResetBtn.addEventListener('click', resetZoom);
    
    // Keyboard controls
    document.addEventListener('keydown', function(e) {
        if (modal.style.display === 'block') {
            if (e.key === 'Escape') {
                closeModal();
            } else if (e.key === '+' || e.key === '=') {
                zoomIn();
            } else if (e.key === '-' || e.key === '_') {
                zoomOut();
            } else if (e.key === '0') {
                resetZoom();
            }
        }
    });
    
    // Mouse wheel zoom
    modalImg.addEventListener('wheel', function(e) {
        e.preventDefault();
        if (e.deltaY < 0) {
            zoomIn();
        } else {
            zoomOut();
        }
    });
    
    // Double-click to zoom
    modalImg.addEventListener('dblclick', function(e) {
        e.preventDefault();
        if (scale === 1) {
            scale = 2;
            // Center zoom at click point
            const rect = modalImg.getBoundingClientRect();
            const offsetX = e.clientX - rect.left;
            const offsetY = e.clientY - rect.top;
            pointX = (window.innerWidth / 2 - offsetX) * 0.5;
            pointY = (window.innerHeight / 2 - offsetY) * 0.5;
        } else {
            resetZoom();
        }
        updateTransform();
    });
    
    // Touch events for mobile
    modalImg.addEventListener('touchstart', function(e) {
        if (e.touches.length === 1) {
            // Single touch - prepare for panning
            panning = true;
            start = { 
                x: e.touches[0].clientX - pointX, 
                y: e.touches[0].clientY - pointY 
            };
        } else if (e.touches.length === 2) {
            // Pinch to zoom
            panning = false;
            // Store initial distance between two fingers
            const dist = Math.hypot(
                e.touches[0].clientX - e.touches[1].clientX,
                e.touches[0].clientY - e.touches[1].clientY
            );
            modalImg.setAttribute('data-pinch-start', dist);
        }
    });
    
    modalImg.addEventListener('touchmove', function(e) {
        e.preventDefault(); // Prevent page scrolling
        
        if (panning && e.touches.length === 1 && scale > 1) {
            // Panning with one finger when zoomed in
            pointX = e.touches[0].clientX - start.x;
            pointY = e.touches[0].clientY - start.y;
            updateTransform();
        } else if (e.touches.length === 2) {
            // Pinch to zoom
            const startDist = parseFloat(modalImg.getAttribute('data-pinch-start'));
            const currentDist = Math.hypot(
                e.touches[0].clientX - e.touches[1].clientX,
                e.touches[0].clientY - e.touches[1].clientY
            );
            
            if (startDist && currentDist) {
                const pinchRatio = currentDist / startDist;
                const newScale = Math.min(Math.max(scale * pinchRatio, 0.5), 3);
                
                if (Math.abs(newScale - scale) > 0.01) {
                    scale = newScale;
                    modalImg.setAttribute('data-pinch-start', currentDist);
                    updateTransform();
                }
            }
        }
    });
    
    modalImg.addEventListener('touchend', function() {
        panning = false;
        modalImg.removeAttribute('data-pinch-start');
        
        // If zoomed out below threshold, reset
        if (scale < 1.05) {
            resetZoom();
        }
    });
    
    // Mouse drag for panning when zoomed
    modalImg.addEventListener('mousedown', function(e) {
        if (scale > 1) {
            e.preventDefault();
            panning = true;
            start = { 
                x: e.clientX - pointX, 
                y: e.clientY - pointY 
            };
            modalImg.style.cursor = 'grabbing';
        }
    });
    
    document.addEventListener('mousemove', function(e) {
        if (panning) {
            e.preventDefault();
            pointX = e.clientX - start.x;
            pointY = e.clientY - start.y;
            updateTransform();
        }
    });
    
    document.addEventListener('mouseup', function() {
        panning = false;
        modalImg.style.cursor = scale > 1 ? 'grab' : 'auto';
    });
    
    // Toggle sidebar on mobile
    const menuToggle = document.querySelector('.menu-toggle');
    if (menuToggle) {
        menuToggle.addEventListener('click', function() {
            const sidebar = document.querySelector('.sidebar');
            if (sidebar) {
                sidebar.classList.toggle('active');
            }
        });
    }
    
    // Auto-hide alerts after 5 seconds
    const alerts = document.querySelectorAll('.alert');
    if (alerts.length > 0) {
        setTimeout(function() {
            alerts.forEach(alert => {
                alert.style.opacity = '0';
                setTimeout(() => {
                    alert.style.display = 'none';
                }, 500);
            });
        }, 5000);
    }
    
    // Funcție pentru copierea căii fișierului
    const copyFilePathButtons = document.querySelectorAll('.copy-file-path');

    copyFilePathButtons.forEach(button => {
        button.addEventListener('click', function() {
            const filePath = this.getAttribute('data-file');
            
            // Încearcă să copieze calea în clipboard
            navigator.clipboard.writeText(filePath).then(() => {
                // Schimbă temporar textul butonului pentru feedback
                const originalHTML = this.innerHTML;
                this.innerHTML = '<i class="fas fa-check"></i> Copiat!';
                this.classList.remove('btn-info');
                this.classList.add('btn-success');
                
                // Revine la textul original după 2 secunde
                setTimeout(() => {
                    this.innerHTML = originalHTML;
                    this.classList.remove('btn-success');
                    this.classList.add('btn-info');
                }, 2000);
            }).catch(err => {
                console.error('Eroare la copierea în clipboard: ', err);
                
                // Fallback pentru browsere mai vechi
                const textArea = document.createElement('textarea');
                textArea.value = filePath;
                document.body.appendChild(textArea);
                textArea.select();
                
                try {
                    document.execCommand('copy');
                    const originalHTML = this.innerHTML;
                    this.innerHTML = '<i class="fas fa-check"></i> Copiat!';
                    this.classList.remove('btn-info');
                    this.classList.add('btn-success');
                    
                    setTimeout(() => {
                        this.innerHTML = originalHTML;
                        this.classList.remove('btn-success');
                        this.classList.add('btn-info');
                    }, 2000);
                } catch (err) {
                    alert('Nu s-a putut copia calea fișierului: ' + filePath);
                }
                
                document.body.removeChild(textArea);
            });
        });
    });
});
</script>

    </div>
    <!-- ./wrapper -->

    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <!-- Bootstrap 4 -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- AdminLTE App -->
    <script src="js/script.js"></script>

    <script>
        // Auto-hide alerts after 5 seconds
        $(document).ready(function() {
            setTimeout(function() {
                $('.alert').fadeOut('slow');
            }, 5000);
            
            // Toggle sidebar on mobile
            $('.menu-toggle').on('click', function() {
                $('.sidebar').toggleClass('active');
            });
        });
        
        // Image modal functionality
        function openImageModal(imgSrc) {
            const modal = document.getElementById('imageModal');
            const modalImg = document.getElementById('modalImage');
            
            // Setează sursa imaginii și afișează modalul
            modalImg.src = imgSrc;
            modal.style.display = "block";
        }
        
        // Adaugă event listeners pentru închiderea modalului
        document.addEventListener('DOMContentLoaded', function() {
            const modal = document.getElementById('imageModal');
            const closeBtn = document.querySelector('#imageModal .close');
            
            // Închide modalul când se face click pe X
            if (closeBtn) {
                closeBtn.addEventListener('click', function() {
                    modal.style.display = "none";
                });
            }
            
            // Închide modalul când se face click în afara imaginii
            window.addEventListener('click', function(event) {
                if (event.target === modal) {
                    modal.style.display = "none";
                }
            });
        });
    </script>

    </body>
    </html>
