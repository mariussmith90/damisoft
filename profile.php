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
$success_message = '';
$error_message = '';

// Get user information
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

// Process profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $first_name = $_POST['first_name'];
    $last_name = $_POST['last_name'];
    
    // Check if profile image was uploaded
    if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === 0) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
        $max_size = 2 * 1024 * 1024; // 2MB
        
        if (!in_array($_FILES['profile_image']['type'], $allowed_types)) {
            $error_message = 'Tipul fișierului nu este permis. Vă rugăm să încărcați o imagine (JPG, PNG, GIF).';
        } elseif ($_FILES['profile_image']['size'] > $max_size) {
            $error_message = 'Imaginea este prea mare. Dimensiunea maximă permisă este 2MB.';
        } else {
            // Create uploads directory if it doesn't exist
            $upload_dir = 'uploads/profiles/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            // Generate unique filename
            $file_extension = pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION);
            $filename = 'profile_' . $user_id . '_' . time() . '.' . $file_extension;
            $target_file = $upload_dir . $filename;
            
            // Move uploaded file
            if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $target_file)) {
                // Delete old profile image if exists
                if (!empty($user['profile_image']) && file_exists($upload_dir . $user['profile_image'])) {
                    unlink($upload_dir . $user['profile_image']);
                }
                
                // Update user profile with new image
                $stmt = $conn->prepare("UPDATE users SET first_name = ?, last_name = ?, profile_image = ? WHERE id = ?");
                $stmt->bind_param("sssi", $first_name, $last_name, $filename, $user_id);
            } else {
                $error_message = 'A apărut o eroare la încărcarea imaginii.';
            }
        }
    } else {
        // Update user profile without changing image
        $stmt = $conn->prepare("UPDATE users SET first_name = ?, last_name = ? WHERE id = ?");
        $stmt->bind_param("ssi", $first_name, $last_name, $user_id);
    }
    
    if (empty($error_message) && $stmt->execute()) {
        // Log activity
        $action = "și-a actualizat profilul";
        $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $action);
        $stmt->execute();
        
        $success_message = 'Profilul a fost actualizat cu succes!';
        
        // Update session variable
        $_SESSION['user_name'] = $first_name . ' ' . $last_name;
        
        // Refresh user data
        $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
    } elseif (empty($error_message)) {
        $error_message = 'A apărut o eroare la actualizarea profilului.';
    }
}
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DamisSoft - Profil</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .profile-container {
            display: flex;
            gap: 30px;
        }
        
        .profile-sidebar {
            flex: 1;
            max-width: 300px;
        }
        
        .profile-content {
            flex: 2;
        }
        
        .profile-image-container {
            text-align: center;
            margin-bottom: 20px;
        }
        
        .profile-image {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            object-fit: cover;
            border: 5px solid #f5f5f5;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        
        .profile-info {
            text-align: center;
            margin-bottom: 20px;
        }
        
        .profile-info h3 {
            margin-bottom: 5px;
            color: var(--secondary-color);
        }
        
        .profile-info p {
            color: #777;
            font-size: 0.9rem;
        }
        
        .profile-stats {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .stat-item {
            background-color: #f9f9f9;
            padding: 15px;
            border-radius: 8px;
            text-align: center;
        }
        
        .stat-item h4 {
            font-size: 1.5rem;
            margin-bottom: 5px;
            color: var(--primary-color);
        }
        
        .stat-item p {
            font-size: 0.8rem;
            color: #777;
            margin: 0;
        }
        
        @media (max-width: 768px) {
            .profile-container {
                flex-direction: column;
            }
            
            .profile-sidebar {
                max-width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <?php include 'includes/sidebar.php'; ?>
        
        <div class="main-content">
            <div class="header">
                <h1>Profil Utilizator</h1>
            </div>
            
            <?php if (!empty($success_message)): ?>
                <div class="alert alert-success">
                    <?php echo $success_message; ?>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($error_message)): ?>
                <div class="alert alert-danger">
                    <?php echo $error_message; ?>
                </div>
            <?php endif; ?>
            
            <div class="content">
                <div class="profile-container">
                    <div class="profile-sidebar">
                        <div class="card">
                            <div class="card-body">
                                <div class="profile-image-container">
                                    <img src="<?php echo !empty($user['profile_image']) ? 'uploads/profiles/' . $user['profile_image'] : 'images/default-profile.png'; ?>" 
                                         alt="Profile" class="profile-image" id="profile-preview">
                                </div>
                                
                                <div class="profile-info">
                                    <h3><?php echo $user['first_name'] . ' ' . $user['last_name']; ?></h3>
                                    <p><?php echo ucfirst($user['role']); ?></p>
                                </div>
                                
                                <div class="profile-stats">
                                    <?php
                                    // Get worksheets count
                                    if ($user['role'] === 'operator') {
                                        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM worksheets WHERE responsible_id = ?");
                                        $stmt->bind_param("i", $user_id);
                                    } else {
                                        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM worksheets WHERE created_by = ?");
                                        $stmt->bind_param("i", $user_id);
                                    }
                                    $stmt->execute();
                                    $result = $stmt->get_result();
                                    $worksheets_count = $result->fetch_assoc()['count'];
                                    
                                    // Get completed worksheets count
                                    if ($user['role'] === 'operator') {
                                        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM worksheets WHERE responsible_id = ? AND status = 'completed'");
                                        $stmt->bind_param("i", $user_id);
                                    } else {
                                        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM worksheets WHERE created_by = ? AND status = 'completed'");
                                        $stmt->bind_param("i", $user_id);
                                    }
                                    $stmt->execute();
                                    $result = $stmt->get_result();
                                    $completed_count = $result->fetch_assoc()['count'];
                                    ?>
                                    
                                    <div class="stat-item">
                                        <h4><?php echo $worksheets_count; ?></h4>
                                        <p>Fișe de lucru</p>
                                    </div>
                                    
                                    <div class="stat-item">
                                        <h4><?php echo $completed_count; ?></h4>
                                        <p>Finalizate</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="profile-content">
                        <div class="card">
                            <div class="card-header">
                                <h2>Editare Profil</h2>
                            </div>
                            
                            <div class="card-body">
                                <form method="POST" action="" enctype="multipart/form-data">
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label for="first_name">Prenume:</label>
                                            <input type="text" id="first_name" name="first_name" value="<?php echo $user['first_name']; ?>" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label for="last_name">Nume:</label>
                                            <input type="text" id="last_name" name="last_name" value="<?php echo $user['last_name']; ?>" required>
                                        </div>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="username">Nume utilizator:</label>
                                        <input type="text" id="username" value="<?php echo $user['username']; ?>" disabled>
                                        <small class="form-text">Numele de utilizator nu poate fi modificat.</small>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="role">Rol:</label>
                                        <input type="text" id="role" value="<?php echo ucfirst($user['role']); ?>" disabled>
                                        <small class="form-text">Rolul utilizatorului nu poate fi modificat.</small>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="profile_image">Imagine profil:</label>
                                        <input type="file" id="profile_image" name="profile_image" accept="image/*" onchange="previewImage(this, 'profile-preview')">
                                        <small class="form-text">Dimensiunea maximă: 2MB. Formate acceptate: JPG, PNG, GIF.</small>
                                    </div>
                                    
                                    <div class="form-actions">
                                        <button type="submit" class="btn btn-primary">Salvează modificările</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                        
                        <div class="card mt-3">
                            <div class="card-header">
                                <h2>Activitate recentă</h2>
                            </div>
                            
                            <div class="card-body">
                                <div class="activity-list">
                                    <?php
                                    $stmt = $conn->prepare("SELECT * FROM activity_log WHERE user_id = ? ORDER BY timestamp DESC LIMIT 5");
                                    $stmt->bind_param("i", $user_id);
                                    $stmt->execute();
                                    $result = $stmt->get_result();
                                    
                                    if ($result->num_rows > 0) {
                                        while ($row = $result->fetch_assoc()) {
                                            echo '<div class="activity-item">';
                                            echo '<div class="activity-icon"><i class="fas fa-history"></i></div>';
                                            echo '<div class="activity-details">';
                                            echo '<p>' . $row['action'] . '</p>';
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
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="js/script.js"></script>
</body>
</html>
