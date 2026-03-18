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

// Check if client ID is provided
if (!isset($_GET['id'])) {
    header("Location: clients.php");
    exit();
}

$client_id = $_GET['id'];

// Get client details
$stmt = $conn->prepare("SELECT * FROM clients WHERE id = ?");
$stmt->bind_param("i", $client_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: clients.php");
    exit();
}

$client = $result->fetch_assoc();

// Get worksheets for this client
$stmt = $conn->prepare("SELECT w.*, u.first_name, u.last_name 
                       FROM worksheets w 
                       JOIN users u ON w.responsible_id = u.id 
                       WHERE w.client_id = ? 
                       ORDER BY w.created_at DESC");
$stmt->bind_param("i", $client_id);
$stmt->execute();
$result = $stmt->get_result();
$worksheets = $result->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DamisSoft - Vizualizare Client</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .client-details {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .detail-card {
            background-color: #f9f9f9;
            border-radius: 8px;
            padding: 15px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }
        
        .detail-card h3 {
            margin-bottom: 10px;
            color: var(--secondary-color);
            font-size: 1.1rem;
            display: flex;
            align-items: center;
        }
        
        .detail-card h3 i {
            margin-right: 10px;
            color: var(--primary-color);
        }
        
        .detail-card p {
            margin: 5px 0;
        }
        
        .detail-card .label {
            font-weight: 600;
            color: #555;
        }
        
        .worksheet-list {
            margin-top: 15px;
        }
        
        .worksheet-item {
            background-color: white;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05);
            padding: 15px;
            margin-bottom: 15px;
        }
        
        .worksheet-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }
        
        .worksheet-header h3 {
            font-size: 1.1rem;
            color: var(--secondary-color);
        }
        
        .worksheet-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 15px;
            font-size: 0.9rem;
            color: #777;
        }
        
        .action-buttons {
            display: flex;
            gap: 10px;
        }
    </style>
</head>
<body>
    <div class="container">
        <?php include 'includes/sidebar.php'; ?>
        
        <div class="main-content">
            <div class="header">
                <h1>Vizualizare Client</h1>
                <div class="action-buttons">
                    <?php if ($_SESSION['user_role'] === 'admin'): ?>
                        <a href="edit_client.php?id=<?php echo $client_id; ?>" class="btn btn-secondary">
                            <i class="fas fa-edit"></i> Editează Client
                        </a>
                    <?php endif; ?>
                    <a href="clients.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Înapoi la Lista Clienților
                    </a>
                </div>
            </div>
            
            <div class="content">
                <div class="card">
                    <div class="card-header">
                        <h2><?php echo $client['name']; ?></h2>
                        <span class="badge badge-<?php echo $client['type']; ?>">
                            <?php echo $client['type'] === 'individual' ? 'Persoană Fizică' : 'Persoană Juridică'; ?>
                        </span>
                    </div>
                    
                    <div class="card-body">
                        <div class="client-details">
                            <div class="detail-card">
                                <h3><i class="fas fa-user"></i> Informații Generale</h3>
                                <?php if ($client['type'] === 'individual'): ?>
                                    <p><span class="label">Prenume:</span> <?php echo $client['first_name']; ?></p>
                                    <p><span class="label">Nume:</span> <?php echo $client['last_name']; ?></p>
                                <?php else: ?>
                                    <p><span class="label">Reprezentant:</span> <?php echo $client['representative']; ?></p>
                                    <p><span class="label">CUI:</span> <?php echo $client['cui']; ?></p>
                                <?php endif; ?>
                            </div>
                            
                            <div class="detail-card">
                                <h3><i class="fas fa-address-card"></i> Contact</h3>
                                <p><span class="label">Telefon:</span> <?php echo $client['phone']; ?></p>
                                <p><span class="label">Email:</span> <?php echo $client['email'] ?: 'Nu este specificat'; ?></p>
                                <p><span class="label">Adresa:</span> <?php echo $client['address']; ?></p>
                            </div>
                            
                            <div class="detail-card">
                                <h3><i class="fas fa-info-circle"></i> Statistici</h3>
                                <?php
                                // Get total worksheets count
                                $stmt = $conn->prepare("SELECT COUNT(*) as count FROM worksheets WHERE client_id = ?");
                                $stmt->bind_param("i", $client_id);
                                $stmt->execute();
                                $result = $stmt->get_result();
                                $total_worksheets = $result->fetch_assoc()['count'];
                                
                                // Get completed worksheets count
                                $stmt = $conn->prepare("SELECT COUNT(*) as count FROM worksheets WHERE client_id = ? AND status = 'completed'");
                                $stmt->bind_param("i", $client_id);
                                $stmt->execute();
                                $result = $stmt->get_result();
                                $completed_worksheets = $result->fetch_assoc()['count'];
                                
                                // Get total value
                                $stmt = $conn->prepare("SELECT SUM(total_price) as total FROM worksheets WHERE client_id = ?");
                                $stmt->bind_param("i", $client_id);
                                $stmt->execute();
                                $result = $stmt->get_result();
                                $total_value = $result->fetch_assoc()['total'] ?: 0;
                                ?>
                                <p><span class="label">Total fișe de lucru:</span> <?php echo $total_worksheets; ?></p>
                                <p><span class="label">Fișe finalizate:</span> <?php echo $completed_worksheets; ?></p>
                                <p><span class="label">Valoare totală:</span> <?php echo number_format($total_value, 2, ',', '.') . ' RON'; ?></p>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="card mt-3">
                    <div class="card-header">
                        <h2>Fișe de Lucru</h2>
                        <?php if ($_SESSION['user_role'] !== 'operator'): ?>
                            <a href="add_worksheet.php?client_id=<?php echo $client_id; ?>" class="btn btn-primary">
                                <i class="fas fa-plus"></i> Adaugă Fișă de Lucru
                            </a>
                        <?php endif; ?>
                    </div>
                    
                    <div class="card-body">
                        <div class="worksheet-list">
                            <?php if (!empty($worksheets)): ?>
                                <?php foreach ($worksheets as $worksheet): ?>
                                    <div class="worksheet-item">
                                        <div class="worksheet-header">
                                            <h3>Fișa #<?php echo $worksheet['id']; ?></h3>
                                            <span class="status status-<?php echo $worksheet['status']; ?>">
                                                <?php 
                                                    echo $worksheet['status'] === 'new' ? 'Nouă' : 
                                                        ($worksheet['status'] === 'in_progress' ? 'În lucru' : 'Finalizată');
                                                ?>
                                            </span>
                                        </div>
                                        <p><?php echo substr($worksheet['description'], 0, 150) . (strlen($worksheet['description']) > 150 ? '...' : ''); ?></p>
                                        <div class="worksheet-footer">
                                            <div>
                                                <span>Responsabil: <?php echo $worksheet['first_name'] . ' ' . $worksheet['last_name']; ?></span>
                                                <span class="ml-3">Data: <?php echo date('d.m.Y', strtotime($worksheet['created_at'])); ?></span>
                                            </div>
                                            <a href="view_worksheet.php?id=<?php echo $worksheet['id']; ?>" class="btn btn-primary btn-sm">
                                                Vizualizare
                                            </a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p>Nu există fișe de lucru pentru acest client.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="js/script.js"></script>
</body>
</html>
