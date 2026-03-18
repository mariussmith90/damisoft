<?php
// Start session
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    // Redirect to login page
    header("Location: login.php");
    exit();
}

// Include database connection
include 'includes/db_connect.php';

// Get user information
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DamisSoft - Dashboard</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="container">
        <?php include 'includes/sidebar.php'; ?>
        
        <div class="main-content">
            <div class="header">
                <h1>Dashboard</h1>
                <div class="user-info">
                    <img src="<?php echo !empty($user['profile_image']) ? 'uploads/profiles/' . $user['profile_image'] : 'images/default-profile.png'; ?>" alt="Profile" class="profile-pic">
                    <span><?php echo $user['first_name'] . ' ' . $user['last_name']; ?></span>
                </div>
            </div>
            
            <div class="dashboard-content">
                <?php if ($user_role === 'admin'): ?>
                    <!-- Admin Dashboard -->
                    <div class="dashboard-cards">
                        <div class="card">
                            <div class="card-icon"><i class="fas fa-file-alt"></i></div>
                            <div class="card-info">
                                <?php
                                $stmt = $conn->prepare("SELECT COUNT(*) as total FROM worksheets");
                                $stmt->execute();
                                $result = $stmt->get_result();
                                $count = $result->fetch_assoc()['total'];
                                ?>
                                <h3><?php echo $count; ?></h3>
                                <p>Fișe de lucru</p>
                            </div>
                        </div>
                        
                        <div class="card">
                            <div class="card-icon"><i class="fas fa-users"></i></div>
                            <div class="card-info">
                                <?php
                                $stmt = $conn->prepare("SELECT COUNT(*) as total FROM clients");
                                $stmt->execute();
                                $result = $stmt->get_result();
                                $count = $result->fetch_assoc()['total'];
                                ?>
                                <h3><?php echo $count; ?></h3>
                                <p>Clienți</p>
                            </div>
                        </div>
                        
                        <div class="card">
                            <div class="card-icon"><i class="fas fa-box"></i></div>
                            <div class="card-info">
                                <?php
                                $stmt = $conn->prepare("SELECT COUNT(*) as total FROM materials");
                                $stmt->execute();
                                $result = $stmt->get_result();
                                $count = $result->fetch_assoc()['total'];
                                ?>
                                <h3><?php echo $count; ?></h3>
                                <p>Materiale</p>
                            </div>
                        </div>
                        
                        <div class="card">
                            <div class="card-icon"><i class="fas fa-user-check"></i></div>
                            <div class="card-info">
                                <?php
                                $stmt = $conn->prepare("SELECT COUNT(*) as total FROM users");
                                $stmt->execute();
                                $result = $stmt->get_result();
                                $count = $result->fetch_assoc()['total'];
                                ?>
                                <h3><?php echo $count; ?></h3>
                                <p>Utilizatori</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="recent-activity">
                        <h2>Activitate recentă</h2>
                        <div class="activity-list">
                            <?php
                            $stmt = $conn->prepare("SELECT a.*, u.first_name, u.last_name FROM activity_log a 
                                                   JOIN users u ON a.user_id = u.id 
                                                   ORDER BY a.timestamp DESC LIMIT 10");
                            $stmt->execute();
                            $result = $stmt->get_result();
                            
                            if ($result->num_rows > 0) {
                                while ($row = $result->fetch_assoc()) {
                                    echo '<div class="activity-item">';
                                    echo '<div class="activity-icon"><i class="fas fa-history"></i></div>';
                                    echo '<div class="activity-details">';
                                    echo '<p><strong>' . $row['first_name'] . ' ' . $row['last_name'] . '</strong> ' . $row['action'] . '</p>';
                                    echo '<span class="activity-time">' . date('d.m.Y H:i', strtotime($row['timestamp'])) . '</span>';
                                    echo '</div>';
                                    echo '</div>';
                                }
                            } else {
                                echo '<p>Nu există activități recente.</p>';
                            }
                            ?>
                        </div>
                    </div>
                <?php elseif ($user_role === 'operator'): ?>
                    <!-- Operator Dashboard -->
                    <div class="dashboard-cards">
                        <div class="card">
                            <div class="card-icon"><i class="fas fa-file-alt"></i></div>
                            <div class="card-info">
                                <?php
                                $stmt = $conn->prepare("SELECT COUNT(*) as total FROM worksheets WHERE responsible_id = ?");
                                $stmt->bind_param("i", $user_id);
                                $stmt->execute();
                                $result = $stmt->get_result();
                                $count = $result->fetch_assoc()['total'];
                                ?>
                                <h3><?php echo $count; ?></h3>
                                <p>Fișe de lucru atribuite</p>
                            </div>
                        </div>
                        
                        <div class="card">
                            <div class="card-icon"><i class="fas fa-check-circle"></i></div>
                            <div class="card-info">
                                <?php
                                $stmt = $conn->prepare("SELECT COUNT(*) as total FROM worksheets WHERE responsible_id = ? AND status = 'completed'");
                                $stmt->bind_param("i", $user_id);
                                $stmt->execute();
                                $result = $stmt->get_result();
                                $count = $result->fetch_assoc()['total'];
                                ?>
                                <h3><?php echo $count; ?></h3>
                                <p>Fișe finalizate</p>
                            </div>
                        </div>
                        
                        <div class="card">
                            <div class="card-icon"><i class="fas fa-spinner"></i></div>
                            <div class="card-info">
                                <?php
                                $stmt = $conn->prepare("SELECT COUNT(*) as total FROM worksheets WHERE responsible_id = ? AND status = 'in_progress'");
                                $stmt->bind_param("i", $user_id);
                                $stmt->execute();
                                $result = $stmt->get_result();
                                $count = $result->fetch_assoc()['total'];
                                ?>
                                <h3><?php echo $count; ?></h3>
                                <p>Fișe în lucru</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="assigned-worksheets">
                        <h2>Fișe de lucru atribuite</h2>
                        <div class="worksheet-list">
                            <?php
                            $stmt = $conn->prepare("SELECT w.*, c.name as client_name FROM worksheets w 
                                                   JOIN clients c ON w.client_id = c.id 
                                                   WHERE w.responsible_id = ? 
                                                   ORDER BY w.created_at DESC");
                            $stmt->bind_param("i", $user_id);
                            $stmt->execute();
                            $result = $stmt->get_result();
                            
                            if ($result->num_rows > 0) {
                                while ($row = $result->fetch_assoc()) {
                                    echo '<div class="worksheet-item">';
                                    echo '<div class="worksheet-header">';
                                    echo '<h3>Fișa #' . $row['id'] . ' - ' . $row['client_name'] . '</h3>';
                                    echo '<span class="status status-' . $row['status'] . '">' . 
                                         ($row['status'] === 'new' ? 'Nouă' : 
                                         ($row['status'] === 'in_progress' ? 'În lucru' : 'Finalizată')) . '</span>';
                                    echo '</div>';
                                    echo '<p>' . $row['description'] . '</p>';
                                    echo '<div class="worksheet-footer">';
                                    echo '<span>Creat la: ' . date('d.m.Y', strtotime($row['created_at'])) . '</span>';
                                    echo '<a href="view_worksheet.php?id=' . $row['id'] . '" class="btn btn-primary">Vizualizare</a>';
                                    echo '</div>';
                                    echo '</div>';
                                }
                            } else {
                                echo '<p>Nu aveți fișe de lucru atribuite.</p>';
                            }
                            ?>
                        </div>
                    </div>
                <?php else: ?>
                    <!-- User Dashboard (similar to Admin but with fewer stats) -->
                    <div class="dashboard-cards">
                        <div class="card">
                            <div class="card-icon"><i class="fas fa-file-alt"></i></div>
                            <div class="card-info">
                                <?php
                                $stmt = $conn->prepare("SELECT COUNT(*) as total FROM worksheets");
                                $stmt->execute();
                                $result = $stmt->get_result();
                                $count = $result->fetch_assoc()['total'];
                                ?>
                                <h3><?php echo $count; ?></h3>
                                <p>Fișe de lucru</p>
                            </div>
                        </div>
                        
                        <div class="card">
                            <div class="card-icon"><i class="fas fa-users"></i></div>
                            <div class="card-info">
                                <?php
                                $stmt = $conn->prepare("SELECT COUNT(*) as total FROM clients");
                                $stmt->execute();
                                $result = $stmt->get_result();
                                $count = $result->fetch_assoc()['total'];
                                ?>
                                <h3><?php echo $count; ?></h3>
                                <p>Clienți</p>
                            </div>
                        </div>
                        
                        <div class="card">
                            <div class="card-icon"><i class="fas fa-box"></i></div>
                            <div class="card-info">
                                <?php
                                $stmt = $conn->prepare("SELECT COUNT(*) as total FROM materials");
                                $stmt->execute();
                                $result = $stmt->get_result();
                                $count = $result->fetch_assoc()['total'];
                                ?>
                                <h3><?php echo $count; ?></h3>
                                <p>Materiale</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="recent-worksheets">
                        <h2>Fișe de lucru recente</h2>
                        <div class="worksheet-list">
                            <?php
                            $stmt = $conn->prepare("SELECT w.*, c.name as client_name, u.first_name, u.last_name 
                                                   FROM worksheets w 
                                                   JOIN clients c ON w.client_id = c.id 
                                                   JOIN users u ON w.responsible_id = u.id 
                                                   ORDER BY w.created_at DESC LIMIT 5");
                            $stmt->execute();
                            $result = $stmt->get_result();
                            
                            if ($result->num_rows > 0) {
                                while ($row = $result->fetch_assoc()) {
                                    echo '<div class="worksheet-item">';
                                    echo '<div class="worksheet-header">';
                                    echo '<h3>Fișa #' . $row['id'] . ' - ' . $row['client_name'] . '</h3>';
                                    echo '<span class="status status-' . $row['status'] . '">' . 
                                         ($row['status'] === 'new' ? 'Nouă' : 
                                         ($row['status'] === 'in_progress' ? 'În lucru' : 'Finalizată')) . '</span>';
                                    echo '</div>';
                                    echo '<p>' . $row['description'] . '</p>';
                                    echo '<div class="worksheet-footer">';
                                    echo '<span>Responsabil: ' . $row['first_name'] . ' ' . $row['last_name'] . '</span>';
                                    echo '<span>Creat la: ' . date('d.m.Y', strtotime($row['created_at'])) . '</span>';
                                    echo '<a href="view_worksheet.php?id=' . $row['id'] . '" class="btn btn-primary">Vizualizare</a>';
                                    echo '</div>';
                                    echo '</div>';
                                }
                            } else {
                                echo '<p>Nu există fișe de lucru.</p>';
                            }
                            ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="js/script.js"></script>
</body>
</html>
