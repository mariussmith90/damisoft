<?php
// Start session
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Check if user is admin
if ($_SESSION['user_role'] !== 'admin') {
    header("Location: index.php");
    exit();
}

// Include database connection
include 'includes/db_connect.php';

$user_id = $_SESSION['user_id'];

// Get all settings
$stmt = $conn->prepare("SELECT * FROM settings ORDER BY setting_group, setting_label");
$stmt->execute();
$result = $stmt->get_result();
$all_settings = $result->fetch_all(MYSQLI_ASSOC);

// Group settings by category
$settings_by_group = [];
foreach ($all_settings as $setting) {
    $settings_by_group[$setting['setting_group']][] = $setting;
}

// Get active tab from URL or default to 'company'
$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'company';

// Define tabs
$tabs = [
    'company' => [
        'icon' => 'fa-building',
        'title' => 'Setări Companie',
        'description' => 'Configurați informațiile despre companie care vor apărea pe documentele tipărite.'
    ],
    'interface' => [
        'icon' => 'fa-palette',
        'title' => 'Setări Interfață',
        'description' => 'Personalizați aspectul și comportamentul interfeței aplicației.'
    ],
    'system' => [
        'icon' => 'fa-cogs',
        'title' => 'Setări Sistem',
        'description' => 'Configurați setările generale ale sistemului.'
    ],
    'worksheets' => [
        'icon' => 'fa-file-alt',
        'title' => 'Setări Fișe de Lucru',
        'description' => 'Personalizați aspectul și comportamentul fișelor de lucru.'
    ],
    'custom_css' => [
        'icon' => 'fa-code',
        'title' => 'CSS Personalizat',
        'description' => 'Adăugați CSS personalizat pentru a modifica aspectul aplicației.'
    ],
    'activity_log' => [
        'icon' => 'fa-history',
        'title' => 'Jurnal Activități',
        'description' => 'Vizualizați și gestionați jurnalul de activități din sistem.'
    ]
];

// Process activity log deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_logs') {
    // Begin transaction
    $conn->begin_transaction();
    
    try {
        if (isset($_POST['delete_all']) && $_POST['delete_all'] === '1') {
            // Delete all logs
            $stmt = $conn->prepare("TRUNCATE TABLE activity_log");
            $stmt->execute();
            $log_message = "a șters tot jurnalul de activități";
        } elseif (isset($_POST['delete_type']) && $_POST['delete_type'] === 'older_than' && isset($_POST['older_than']) && !empty($_POST['older_than'])) {
            // Delete logs older than specified days
            $days = (int)$_POST['older_than'];
            
            // Încercăm să ștergem folosind coloana created_at
            try {
                $stmt = $conn->prepare("DELETE FROM activity_log WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
                $stmt->bind_param("i", $days);
                $stmt->execute();
                
                if ($stmt->affected_rows === 0) {
                    // Dacă nu s-a șters nimic, încercăm cu timestamp
                    $stmt = $conn->prepare("DELETE FROM activity_log WHERE timestamp < DATE_SUB(NOW(), INTERVAL ? DAY)");
                    $stmt->bind_param("i", $days);
                    $stmt->execute();
                }
            } catch (Exception $e) {
                // Dacă a eșuat, încercăm direct cu timestamp
                $stmt = $conn->prepare("DELETE FROM activity_log WHERE timestamp < DATE_SUB(NOW(), INTERVAL ? DAY)");
                $stmt->bind_param("i", $days);
                $stmt->execute();
            }
            
            $log_message = "a șters jurnalul de activități mai vechi de {$days} zile";
        } elseif (isset($_POST['delete_type']) && $_POST['delete_type'] === 'selected' && isset($_POST['log_ids']) && !empty($_POST['log_ids'])) {
            // Delete selected logs
            $log_ids = explode(',', $_POST['log_ids']);
            if (!empty($log_ids)) {
                $placeholders = implode(',', array_fill(0, count($log_ids), '?'));
                $types = str_repeat('i', count($log_ids));
                
                $query = "DELETE FROM activity_log WHERE id IN ($placeholders)";
                $stmt = $conn->prepare($query);
                
                // Bind parameters dynamically
                $params = array();
                $params[] = &$types;
                foreach ($log_ids as $key => $id) {
                    $params[] = &$log_ids[$key];
                }
                
                call_user_func_array(array($stmt, 'bind_param'), $params);
                $stmt->execute();
                
                $log_message = "a șters înregistrări selectate din jurnalul de activități";
            }
        }
        
        // Log this action (if not deleting all logs)
        if (!isset($_POST['delete_all']) || $_POST['delete_all'] !== '1') {
            $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
            $stmt->bind_param("is", $user_id, $log_message);
            $stmt->execute();
        }
        
        // Commit transaction
        $conn->commit();
        
        // Redirect to avoid form resubmission
        header("Location: settings.php?tab=activity_log&success=1");
        exit();
    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();
        $error_message = $e->getMessage();
    }
}

// Process form submission for settings update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_settings') {
    $updated_tab = $_POST['tab'];
    
    // Begin transaction
    $conn->begin_transaction();
    
    try {
        // Process file upload for company logo
        if ($updated_tab === 'company' && isset($_FILES['company_logo']) && $_FILES['company_logo']['error'] === 0) {
            $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
            $max_size = 2 * 1024 * 1024; // 2MB
            
            if (!in_array($_FILES['company_logo']['type'], $allowed_types)) {
                throw new Exception('Tipul fișierului nu este permis. Vă rugăm să încărcați o imagine (JPG, PNG, GIF).');
            } elseif ($_FILES['company_logo']['size'] > $max_size) {
                throw new Exception('Imaginea este prea mare. Dimensiunea maximă permisă este 2MB.');
            } else {
                // Create uploads directory if it doesn't exist
                $upload_dir = 'uploads/company/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                // Generate unique filename
                $file_extension = pathinfo($_FILES['company_logo']['name'], PATHINFO_EXTENSION);
                $filename = 'logo_' . time() . '.' . $file_extension;
                $target_file = $upload_dir . $filename;
                
                // Move uploaded file
                if (move_uploaded_file($_FILES['company_logo']['tmp_name'], $target_file)) {
                    // Update setting in database
                    $stmt = $conn->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'company_logo'");
                    $stmt->bind_param("s", $target_file);
                    $stmt->execute();
                } else {
                    throw new Exception('A apărut o eroare la încărcarea imaginii.');
                }
            }
        }
        
        // Update settings in database
        foreach ($_POST as $key => $value) {
            if (strpos($key, 'setting_') === 0) {
                $setting_key = substr($key, 8); // Remove 'setting_' prefix
                
                $stmt = $conn->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = ?");
                $stmt->bind_param("ss", $value, $setting_key);
                $stmt->execute();
            }
        }
        
        // Update custom CSS if on that tab
        if ($updated_tab === 'custom_css' && isset($_POST['custom_css'])) {
            $custom_css = $_POST['custom_css'];
            $stmt = $conn->prepare("UPDATE custom_css SET css_content = ?, updated_at = NOW() WHERE is_active = 1");
            $stmt->bind_param("s", $custom_css);
            $stmt->execute();
        }
        
        // Log activity
        $action = "a actualizat setările " . $tabs[$updated_tab]['title'];
        $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $action);
        $stmt->execute();
        
        // Commit transaction
        $conn->commit();
        
        // Redirect to avoid form resubmission
        header("Location: settings.php?tab=$updated_tab&success=1");
        exit();
    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();
        $error_message = $e->getMessage();
    }
}

// Get custom CSS
$stmt = $conn->prepare("SELECT css_content FROM custom_css WHERE is_active = 1");
$stmt->execute();
$result = $stmt->get_result();
$custom_css = $result->fetch_assoc()['css_content'] ?? '';

// Get activity log if on that tab
$activity_log = [];
$log_pagination = ['total_pages' => 1, 'current_page' => 1, 'total_records' => 0, 'records_per_page' => 20];

if ($active_tab === 'activity_log') {
    // Determinăm coloana de timestamp disponibilă
    $timestamp_column = null;
    
    // Verificăm dacă există coloana created_at
    try {
        $stmt = $conn->prepare("SELECT 1 FROM activity_log WHERE created_at IS NOT NULL LIMIT 1");
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $timestamp_column = 'created_at';
        }
    } catch (Exception $e) {
        // Coloana nu există, continuăm cu verificarea următoarei
    }
    
    // Dacă created_at nu există, verificăm timestamp
    if (!$timestamp_column) {
        try {
            $stmt = $conn->prepare("SELECT 1 FROM activity_log WHERE timestamp IS NOT NULL LIMIT 1");
            $stmt->execute();
            if ($stmt->get_result()->num_rows > 0) {
                $timestamp_column = 'timestamp';
            }
        } catch (Exception $e) {
            // Coloana nu există, continuăm cu verificarea următoarei
        }
    }
    
    // Dacă nici timestamp nu există, verificăm datetime
    if (!$timestamp_column) {
        try {
            $stmt = $conn->prepare("SELECT 1 FROM activity_log WHERE datetime IS NOT NULL LIMIT 1");
            $stmt->execute();
            if ($stmt->get_result()->num_rows > 0) {
                $timestamp_column = 'datetime';
            }
        } catch (Exception $e) {
            // Coloana nu există
        }
    }
    
    // Dacă nu am găsit nicio coloană de timestamp, folosim id pentru ordonare
    if (!$timestamp_column) {
        $timestamp_column = 'id';
    }
    
    // Set up pagination
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $records_per_page = 20;
    $offset = ($page - 1) * $records_per_page;
    
    // Count total records
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM activity_log");
    $stmt->execute();
    $total_records = $stmt->get_result()->fetch_assoc()['total'];
    $total_pages = ceil($total_records / $records_per_page);
    
    // Get paginated records with user info
    if ($timestamp_column === 'id') {
        $query = "
            SELECT a.*, u.first_name, u.last_name, u.role 
            FROM activity_log a 
            LEFT JOIN users u ON a.user_id = u.id 
            ORDER BY a.id DESC 
            LIMIT ? OFFSET ?
        ";
    } else {
        $query = "
            SELECT a.*, u.first_name, u.last_name, u.role 
            FROM activity_log a 
            LEFT JOIN users u ON a.user_id = u.id 
            ORDER BY a.{$timestamp_column} DESC 
            LIMIT ? OFFSET ?
        ";
    }
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ii", $records_per_page, $offset);
    $stmt->execute();
    $activity_log = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    // Set up pagination data
    $log_pagination = [
        'total_pages' => $total_pages,
        'current_page' => $page,
        'total_records' => $total_records,
        'records_per_page' => $records_per_page
    ];
}
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DamisSoft - Setări</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/codemirror.min.css">
    <style>
        .settings-container {
            display: flex;
            gap: 20px;
        }
        
        .settings-sidebar {
            width: 250px;
            flex-shrink: 0;
        }
        
        .settings-content {
            flex: 1;
        }
        
        .settings-nav {
            background-color: white;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .settings-nav-item {
            display: flex;
            align-items: center;
            padding: 15px;
            border-bottom: 1px solid var(--border-color);
            color: var(--text-color);
            transition: all 0.2s ease;
        }
        
        .settings-nav-item:last-child {
            border-bottom: none;
        }
        
        .settings-nav-item.active {
            background-color: var(--primary-color);
            color: white;
        }
        
        .settings-nav-item:hover:not(.active) {
            background-color: #f5f5f5;
        }
        
        .settings-nav-item i {
            margin-right: 10px;
            width: 20px;
            text-align: center;
        }
        
        .settings-header {
            margin-bottom: 20px;
        }
        
        .settings-header h2 {
            margin-bottom: 5px;
            color: var(--secondary-color);
        }
        
        .settings-header p {
            color: #777;
        }
        
        .settings-form {
            background-color: white;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            padding: 20px;
        }
        
        .settings-section {
            margin-bottom: 30px;
        }
        
        .settings-section:last-child {
            margin-bottom: 0;
        }
        
        .settings-section h3 {
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid var(--border-color);
            color: var(--secondary-color);
        }
        
        .color-preview {
            display: inline-block;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            margin-left: 10px;
            border: 1px solid #ddd;
            vertical-align: middle;
        }
        
        .CodeMirror {
            height: 400px;
            border: 1px solid var(--border-color);
            border-radius: 4px;
        }
        
        .logo-preview {
            max-width: 200px;
            max-height: 100px;
            margin-top: 10px;
            margin-bottom: 20px;
            border: 1px solid #ddd;
            padding: 5px;
            border-radius: 4px;
            display: block;
        }
        
        .file-upload-wrapper {
            margin-top: 15px;
            margin-bottom: 10px;
            display: block;
            width: 100%;
        }
        
        .logo-preview img {
            max-width: 100%;
            max-height: 100%;
        }
        
        /* Activity Log Styles */
        .activity-logs {
            margin-top: 20px;
        }
        
        .log-tools {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .log-actions {
            display: flex;
            gap: 10px;
        }
        
        .log-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .log-table th, .log-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid var(--border-color);
        }
        
        .log-table th {
            background-color: #f8f9fa;
            font-weight: 600;
        }
        
        .log-table tr:hover {
            background-color: #f8f9fa;
        }
        
        .checkbox-column {
            width: 40px;
            text-align: center;
        }
        
        .delete-options {
            margin-bottom: 20px;
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            border: 1px solid var(--border-color);
        }
        
        .delete-options h4 {
            margin-top: 0;
            margin-bottom: 15px;
            color: var(--secondary-color);
        }
        
        .delete-option {
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border-color);
        }
        
        .delete-option:last-child {
            margin-bottom: 0;
            padding-bottom: 0;
            border-bottom: none;
        }
        
        .delete-confirmation {
            color: #dc3545;
            font-weight: bold;
            font-size: 0.9em;
            margin-top: 5px;
        }
        
        .pagination {
            display: flex;
            justify-content: center;
            margin-top: 20px;
            gap: 5px;
        }
        
        .pagination a, .pagination span {
            display: inline-block;
            padding: 8px 12px;
            border: 1px solid var(--border-color);
            border-radius: 4px;
            text-decoration: none;
            color: var(--text-color);
        }
        
        .pagination a:hover {
            background-color: #f5f5f5;
        }
        
        .pagination span.current {
            background-color: var(--primary-color);
            color: white;
            border-color: var(--primary-color);
        }
        
        @media (max-width: 768px) {
            .settings-container {
                flex-direction: column;
            }
            
            .settings-sidebar {
                width: 100%;
            }
            
            .log-tools {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .log-actions {
                margin-top: 10px;
                width: 100%;
                justify-content: space-between;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <?php include 'includes/sidebar.php'; ?>
        
        <div class="main-content">
            <div class="header">
                <h1>Setări Sistem</h1>
            </div>
            
            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success">
                    <?php if ($active_tab === 'activity_log'): ?>
                        Jurnalul de activități a fost actualizat cu succes!
                    <?php else: ?>
                        Setările au fost actualizate cu succes!
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($error_message)): ?>
                <div class="alert alert-danger">
                    <?php echo $error_message; ?>
                </div>
            <?php endif; ?>
            
            <div class="content">
                <div class="settings-container">
                    <div class="settings-sidebar">
                        <div class="settings-nav">
                            <?php foreach ($tabs as $tab_key => $tab): ?>
                                <a href="?tab=<?php echo $tab_key; ?>" class="settings-nav-item <?php echo $active_tab === $tab_key ? 'active' : ''; ?>">
                                    <i class="fas <?php echo $tab['icon']; ?>"></i>
                                    <?php echo $tab['title']; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <div class="settings-content">
                        <div class="settings-header">
                            <h2><?php echo $tabs[$active_tab]['title']; ?></h2>
                            <p><?php echo $tabs[$active_tab]['description']; ?></p>
                        </div>
                        
                        <?php if ($active_tab === 'activity_log'): ?>
                            <!-- Activity Log Management -->
                            <div class="settings-form">
                                <!-- Delete Options -->
                                <div class="delete-options">
                                    <h4>Opțiuni de Ștergere</h4>
                                    
                                    <form method="POST" action="" id="delete-logs-form">
                                        <input type="hidden" name="action" value="delete_logs">
                                        
                                        <div class="delete-option">
                                            <div class="form-group">
                                                <label>
                                                    <input type="radio" name="delete_type" value="selected" checked> 
                                                    Șterge înregistrările selectate
                                                </label>
                                                <input type="hidden" name="log_ids" id="selected-log-ids" value="">
                                                <div class="delete-confirmation" id="selected-confirmation" style="display: none;">
                                                    0 înregistrări selectate pentru ștergere
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="delete-option">
                                            <div class="form-group">
                                                <label>
                                                    <input type="radio" name="delete_type" value="older_than"> 
                                                    Șterge înregistrările mai vechi de
                                                </label>
                                                <div class="input-group" style="margin-top: 8px;">
                                                    <input type="number" name="older_than" min="1" value="30" class="form-control" style="width: 80px;"> 
                                                    <span style="margin-left: 10px;">zile</span>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="delete-option">
                                            <div class="form-group">
                                                <label>
                                                    <input type="radio" name="delete_type" value="all"> 
                                                    Șterge tot jurnalul de activități
                                                </label>
                                                <input type="hidden" name="delete_all" id="delete-all-input" value="0">
                                                <div class="delete-confirmation">
                                                    Această acțiune va șterge TOATE înregistrările din jurnal și nu poate fi anulată!
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="form-actions" style="margin-top: 15px;">
                                            <button type="submit" class="btn btn-danger" id="delete-logs-btn">
                                                <i class="fas fa-trash"></i> Șterge Înregistrări
                                            </button>
                                        </div>
                                    </form>
                                </div>
                                
                                <!-- Activity Log Table -->
                                <div class="activity-logs">
                                    <div class="log-tools">
                                        <div class="log-info">
                                            <strong>Total înregistrări:</strong> <?php echo $log_pagination['total_records']; ?>
                                        </div>
                                        <div class="log-actions">
                                            <button id="select-all-logs" class="btn btn-sm btn-secondary">
                                                <i class="fas fa-check-square"></i> Selectează tot
                                            </button>
                                            <button id="deselect-all-logs" class="btn btn-sm btn-secondary">
                                                <i class="fas fa-square"></i> Deselectează tot
                                            </button>
                                        </div>
                                    </div>
                                    
                                    <?php if (empty($activity_log)): ?>
                                        <p>Nu există înregistrări în jurnalul de activități.</p>
                                    <?php else: ?>
                                        <div class="table-responsive">
                                            <table class="log-table">
                                                <thead>
                                                    <tr>
                                                        <th class="checkbox-column">
                                                            <input type="checkbox" id="select-all-checkbox">
                                                        </th>
                                                        <th>Utilizator</th>
                                                        <th>Acțiune</th>
                                                        <th>Data și Ora</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($activity_log as $log): ?>
                                                        <tr>
                                                            <td class="checkbox-column">
                                                                <input type="checkbox" class="log-checkbox" value="<?php echo $log['id']; ?>">
                                                            </td>
                                                            <td>
                                                                <?php 
                                                                if (!empty($log['first_name']) && !empty($log['last_name'])) {
                                                                    echo htmlspecialchars($log['first_name'] . ' ' . $log['last_name']) . ' (' . htmlspecialchars($log['role']) . ')';
                                                                } else {
                                                                    echo '<em>Utilizator necunoscut</em>';
                                                                }
                                                                ?>
                                                            </td>
                                                            <td><?php echo htmlspecialchars($log['action']); ?></td>
                                                            <td>
                                                                <?php 
                                                                // Determină coloana de timestamp
                                                                $timestamp_value = null;
                                                                if (isset($log['created_at']) && $log['created_at']) {
                                                                    $timestamp_value = $log['created_at'];
                                                                } elseif (isset($log['timestamp']) && $log['timestamp']) {
                                                                    $timestamp_value = $log['timestamp'];
                                                                } elseif (isset($log['datetime']) && $log['datetime']) {
                                                                    $timestamp_value = $log['datetime'];
                                                                }
                                                                
                                                                if ($timestamp_value) {
                                                                    echo date('d.m.Y H:i:s', strtotime($timestamp_value));
                                                                } else {
                                                                    echo '<em>Data necunoscută</em>';
                                                                }
                                                                ?>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                        
                                        <!-- Pagination -->
                                        <?php if ($log_pagination['total_pages'] > 1): ?>
                                            <div class="pagination">
                                                <?php if ($log_pagination['current_page'] > 1): ?>
                                                    <a href="?tab=activity_log&page=1">«</a>
                                                    <a href="?tab=activity_log&page=<?php echo $log_pagination['current_page'] - 1; ?>">‹</a>
                                                <?php endif; ?>
                                                
                                                <?php
                                                $start_page = max(1, $log_pagination['current_page'] - 2);
                                                $end_page = min($log_pagination['total_pages'], $log_pagination['current_page'] + 2);
                                                
                                                for ($i = $start_page; $i <= $end_page; $i++):
                                                ?>
                                                    <?php if ($i == $log_pagination['current_page']): ?>
                                                        <span class="current"><?php echo $i; ?></span>
                                                    <?php else: ?>
                                                        <a href="?tab=activity_log&page=<?php echo $i; ?>"><?php echo $i; ?></a>
                                                    <?php endif; ?>
                                                <?php endfor; ?>
                                                
                                                <?php if ($log_pagination['current_page'] < $log_pagination['total_pages']): ?>
                                                    <a href="?tab=activity_log&page=<?php echo $log_pagination['current_page'] + 1; ?>">›</a>
                                                    <a href="?tab=activity_log&page=<?php echo $log_pagination['total_pages']; ?>">»</a>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php elseif ($active_tab === 'custom_css'): ?>
                            <!-- Custom CSS Editor -->
                            <div class="settings-form">
                                <form method="POST" action="">
                                    <input type="hidden" name="action" value="update_settings">
                                    <input type="hidden" name="tab" value="<?php echo $active_tab; ?>">
                                    
                                    <div class="form-group">
                                        <label for="custom_css">CSS Personalizat:</label>
                                        <textarea id="custom_css" name="custom_css"><?php echo htmlspecialchars($custom_css); ?></textarea>
                                        <small class="form-text">Adăugați CSS personalizat pentru a modifica aspectul aplicației. Aceste modificări vor suprascrie stilurile implicite.</small>
                                    </div>
                                    
                                    <div class="form-actions">
                                        <button type="submit" class="btn btn-primary">Salvează Modificările</button>
                                    </div>
                                </form>
                            </div>
                        <?php else: ?>
                            <!-- Regular Settings Form -->
                            <div class="settings-form">
                                <form method="POST" action="" enctype="multipart/form-data">
                                    <input type="hidden" name="action" value="update_settings">
                                    <input type="hidden" name="tab" value="<?php echo $active_tab; ?>">
                                    
                                    <?php if (isset($settings_by_group[$active_tab])): ?>
                                        <?php foreach ($settings_by_group[$active_tab] as $setting): ?>
                                            <div class="form-group">
                                                <label for="setting_<?php echo $setting['setting_key']; ?>">
                                                    <?php echo $setting['setting_label']; ?>:
                                                    <?php if ($setting['setting_type'] === 'color'): ?>
                                                        <span class="color-preview" style="background-color: <?php echo $setting['setting_value']; ?>"></span>
                                                    <?php endif; ?>
                                                </label>
                                                
                                                <?php if ($setting['setting_type'] === 'text' || $setting['setting_type'] === 'email' || $setting['setting_type'] === 'number'): ?>
                                                    <input 
                                                        type="<?php echo $setting['setting_type']; ?>" 
                                                        id="setting_<?php echo $setting['setting_key']; ?>" 
                                                        name="setting_<?php echo $setting['setting_key']; ?>" 
                                                        value="<?php echo htmlspecialchars($setting['setting_value']); ?>"
                                                        <?php echo $setting['is_required'] ? 'required' : ''; ?>
                                                    >
                                                <?php elseif ($setting['setting_type'] === 'textarea'): ?>
                                                    <textarea 
                                                        id="setting_<?php echo $setting['setting_key']; ?>" 
                                                        name="setting_<?php echo $setting['setting_key']; ?>" 
                                                        rows="4"
                                                        <?php echo $setting['is_required'] ? 'required' : ''; ?>
                                                    ><?php echo htmlspecialchars($setting['setting_value']); ?></textarea>
                                                <?php elseif ($setting['setting_type'] === 'select'): ?>
                                                    <select 
                                                        id="setting_<?php echo $setting['setting_key']; ?>" 
                                                        name="setting_<?php echo $setting['setting_key']; ?>"
                                                        <?php echo $setting['is_required'] ? 'required' : ''; ?>
                                                    >
                                                        <?php 
                                                        $options = explode(',', $setting['setting_options']);
                                                        foreach ($options as $option): 
                                                            list($value, $label) = explode(':', $option);
                                                        ?>
                                                            <option value="<?php echo $value; ?>" <?php echo $setting['setting_value'] === $value ? 'selected' : ''; ?>>
                                                                <?php echo $label; ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                <?php elseif ($setting['setting_type'] === 'color'): ?>
                                                    <input 
                                                        type="color" 
                                                        id="setting_<?php echo $setting['setting_key']; ?>" 
                                                        name="setting_<?php echo $setting['setting_key']; ?>" 
                                                        value="<?php echo htmlspecialchars($setting['setting_value']); ?>"
                                                        <?php echo $setting['is_required'] ? 'required' : ''; ?>
                                                        onchange="updateColorPreview(this)"
                                                    >
                                                <?php elseif ($setting['setting_type'] === 'file'): ?>
                                                    <?php if ($setting['setting_key'] === 'company_logo' && !empty($setting['setting_value'])): ?>
                                                        <div class="logo-preview" style="margin-bottom: 15px;">
                                                            <img src="<?php echo $setting['setting_value']; ?>" alt="Logo companie">
                                                        </div>
                                                    <?php endif; ?>
                                                    <div class="file-upload-wrapper" style="margin-top: 10px;">
                                                        <input 
                                                            type="file" 
                                                            id="<?php echo $setting['setting_key']; ?>" 
                                                            name="<?php echo $setting['setting_key']; ?>" 
                                                            accept="<?php echo $setting['setting_key'] === 'company_logo' ? 'image/*' : ''; ?>"
                                                            class="form-control"
                                                        >
                                                    </div>
                                                <?php endif; ?>
                                                
                                                <?php if (!empty($setting['setting_description'])): ?>
                                                    <small class="form-text"><?php echo $setting['setting_description']; ?></small>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <p>Nu există setări disponibile pentru această categorie.</p>
                                    <?php endif; ?>
                                    
                                    <div class="form-actions">
                                        <button type="submit" class="btn btn-primary">Salvează Modificările</button>
                                    </div>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="js/script.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/codemirror.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/mode/css/css.min.js"></script>
    <script>
        // Initialize CodeMirror for CSS editor if it exists
        const cssTextarea = document.getElementById('custom_css');
        if (cssTextarea) {
            const editor = CodeMirror.fromTextArea(cssTextarea, {
                mode: "css",
                lineNumbers: true,
                lineWrapping: true,
                theme: "default",
                indentUnit: 2,
                tabSize: 2,
                autoCloseBrackets: true,
                matchBrackets: true
            });
        }
        
        // Update color preview when color input changes
        function updateColorPreview(input) {
            const preview = input.parentNode.querySelector('.color-preview');
            if (preview) {
                preview.style.backgroundColor = input.value;
            }
        }
        
        // Initialize color previews
        document.addEventListener('DOMContentLoaded', function() {
            const colorInputs = document.querySelectorAll('input[type="color"]');
            colorInputs.forEach(function(input) {
                const preview = input.parentNode.querySelector('.color-preview');
                if (preview) {
                    preview.style.backgroundColor = input.value;
                }
            });
            
            // Activity Log - Select functionality
            const selectAllCheckbox = document.getElementById('select-all-checkbox');
            const logCheckboxes = document.querySelectorAll('.log-checkbox');
            const selectedLogIdsInput = document.getElementById('selected-log-ids');
            const selectedConfirmation = document.getElementById('selected-confirmation');
            const deleteLogsForm = document.getElementById('delete-logs-form');
            const deleteAllInput = document.getElementById('delete-all-input');
            
            // Select All checkbox functionality
            if (selectAllCheckbox) {
                selectAllCheckbox.addEventListener('change', function() {
                    const isChecked = this.checked;
                    logCheckboxes.forEach(checkbox => {
                        checkbox.checked = isChecked;
                    });
                    updateSelectedIds();
                });
            }
            
            // Individual checkbox functionality
            logCheckboxes.forEach(checkbox => {
                checkbox.addEventListener('change', function() {
                    updateSelectedIds();
                    
                    // Update select all checkbox
                    if (selectAllCheckbox) {
                        const allChecked = Array.from(logCheckboxes).every(cb => cb.checked);
                        selectAllCheckbox.checked = allChecked;
                    }
                });
            });
            
            // Select All button
            const selectAllButton = document.getElementById('select-all-logs');
            if (selectAllButton) {
                selectAllButton.addEventListener('click', function() {
                    logCheckboxes.forEach(checkbox => {
                        checkbox.checked = true;
                    });
                    if (selectAllCheckbox) {
                        selectAllCheckbox.checked = true;
                    }
                    updateSelectedIds();
                });
            }
            
            // Deselect All button
            const deselectAllButton = document.getElementById('deselect-all-logs');
            if (deselectAllButton) {
                deselectAllButton.addEventListener('click', function() {
                    logCheckboxes.forEach(checkbox => {
                        checkbox.checked = false;
                    });
                    if (selectAllCheckbox) {
                        selectAllCheckbox.checked = false;
                    }
                    updateSelectedIds();
                });
            }
            
            // Update selected IDs hidden input
            function updateSelectedIds() {
                if (selectedLogIdsInput) {
                    const selectedIds = Array.from(logCheckboxes)
                        .filter(checkbox => checkbox.checked)
                        .map(checkbox => checkbox.value);
                    
                    selectedLogIdsInput.value = selectedIds.join(',');
                    
                    // Update confirmation message
                    if (selectedConfirmation) {
                        selectedConfirmation.textContent = `${selectedIds.length} înregistrări selectate pentru ștergere`;
                        selectedConfirmation.style.display = selectedIds.length > 0 ? 'block' : 'none';
                    }
                }
            }
            
            // Handle form submission
            if (deleteLogsForm) {
                deleteLogsForm.addEventListener('submit', function(e) {
                    const deleteType = document.querySelector('input[name="delete_type"]:checked').value;
                    
                    if (deleteType === 'selected' && (!selectedLogIdsInput.value || selectedLogIdsInput.value === '')) {
                        e.preventDefault();
                        alert('Vă rugăm să selectați cel puțin o înregistrare pentru ștergere.');
                        return;
                    }
                    
                    if (deleteType === 'all') {
                        if (!confirm('ATENȚIE: Sunteți sigur că doriți să ștergeți TOATE înregistrările din jurnalul de activități? Această acțiune nu poate fi anulată!')) {
                            e.preventDefault();
                            return;
                        }
                        deleteAllInput.value = '1';
                    } else {
                        deleteAllInput.value = '0';
                    }
                });
            }
            
            // Handle deletion type radio buttons
            const deleteTypeRadios = document.querySelectorAll('input[name="delete_type"]');
            deleteTypeRadios.forEach(radio => {
                radio.addEventListener('change', function() {
                    const deleteType = this.value;
                    
                    // Update delete button text
                    const deleteButton = document.getElementById('delete-logs-btn');
                    if (deleteButton) {
                        if (deleteType === 'all') {
                            deleteButton.innerHTML = '<i class="fas fa-trash"></i> Șterge Tot Jurnalul';
                            deleteButton.classList.add('btn-danger');
                            deleteButton.classList.remove('btn-primary');
                        } else if (deleteType === 'older_than') {
                            deleteButton.innerHTML = '<i class="fas fa-trash"></i> Șterge Înregistrări Vechi';
                            deleteButton.classList.remove('btn-danger');
                            deleteButton.classList.add('btn-primary');
                        } else {
                            deleteButton.innerHTML = '<i class="fas fa-trash"></i> Șterge Înregistrări Selectate';
                            deleteButton.classList.remove('btn-danger');
                            deleteButton.classList.add('btn-primary');
                        }
                    }
                });
            });
        });
    </script>
</body>
</html>
