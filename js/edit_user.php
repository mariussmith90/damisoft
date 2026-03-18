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

// Check if user ID is provided
if (!isset($_GET['id'])) {
    header("Location: users.php");
    exit();
}

$edit_user_id = $_GET['id'];

// Get user details
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $edit_user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: users.php");
    exit();
}

$edit_user = $result->fetch_assoc();

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $first_name = $_POST['first_name'];
    $last_name = $_POST['last_name'];
    $role = $_POST['role'];
    $error = '';
    
    // Check if password should be updated
    if (!empty($_POST['password'])) {
        $password = $_POST['password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Validate password
        if (empty($password) || empty($confirm_password)) {
            $error = 'Ambele câmpuri pentru parolă trebuie completate.';
        } elseif ($password !== $confirm_password) {
            $error = 'Parolele nu coincid.';
        } elseif (strlen($password) < 6) {
            $error = 'Parola trebuie să aibă cel puțin 6 caractere.';
        } else {
            // Hash password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            // Update user with new password
            $stmt = $conn->prepare("UPDATE users SET first_name = ?, last_name = ?, role = ?, password = ? WHERE id = ?");
            $stmt->bind_param("ssssi", $first_name, $last_name, $role, $hashed_password, $edit_user_id);
        }
    } else {
        // Update user without changing password
        $stmt = $conn->prepare("UPDATE users SET first_name = ?, last_name = ?, role = ? WHERE id = ?");
        $stmt->bind_param("sssi", $first_name, $last_name, $role, $edit_user_id);
    }
    
    if (empty($error)) {
        if ($stmt->execute()) {
            // Log activity
            $action = "a actualizat utilizatorul: " . $edit_user['username'];
            $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
            $stmt->bind_param("is", $user_id, $action);
            $stmt->execute();
            
            // Redirect to avoid form resubmission
            header("Location: users.php?updated=1");
            exit();
        } else {
            $error = 'A apărut o eroare la actualizarea utilizatorului.';
        }
    }
}

// Check if profile image was uploaded
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === 0) {
    $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
    $max_size = 2 * 1024 * 1024; // 2MB
    
    if (!in_array($_FILES['profile_image']['type'], $allowed_types)) {
        $error = 'Tipul fișierului nu este permis. Vă rugăm să încărcați o imagine (JPG, PNG, GIF).';
    } elseif ($_FILES['profile_image']['size'] > $max_size) {
        $error = 'Imaginea este prea mare. Dimensiunea maximă permisă este 2MB.';
    } else {
        // Create uploads directory if it doesn't exist
        $upload_dir = 'uploads/profiles/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        // Generate unique filename
        $file_extension = pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION);
        $filename = 'profile_' . $edit_user_id . '_' . time() . '.' . $file_extension;
        $target_file = $upload_dir . $filename;
        
        // Move uploaded file
        if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $target_file)) {
            // Delete old profile image if exists
            if (!empty($edit_user['profile_image']) && file_exists($upload_dir . $edit_user['profile_image'])) {
                unlink($upload_dir . $edit_user['profile_image']);
            }
            
            // Update user profile with new image
            $stmt = $conn->prepare("UPDATE users SET profile_image = ? WHERE id = ?");
            $stmt->bind_param("si", $filename, $edit_user_id);
            
            if ($stmt->execute()) {
                // Log activity
                $action = "a actualizat imaginea de profil pentru utilizatorul: " . $edit_user['username'];
                $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
                $stmt->bind_param("is", $user_id, $action);
                $stmt->execute();
                
                // Refresh user data
                $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
                $stmt->bind_param("i", $edit_user_id);
                $stmt->execute();
                $result = $stmt->get_result();
                $edit_user = $result->fetch_assoc();
                
                $success_message = 'Imaginea de profil a fost actualizată cu succes!';
            } else {
                $error = 'A apărut o eroare la actualizarea imaginii de profil.';
            }
        } else {
            $error = 'A apărut o eroare la încărcarea imaginii.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DamisSoft - Editare Utilizator</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .user-form {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 30px;
        }
        
        .profile-section {
            text-align: center;
        }
        
        .profile-image-container {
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
        
        .password-section {
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid var(--border-color);
        }
        
        .password-section h3 {
            margin-bottom: 15px;
            color: var(--secondary-color);
        }
        
        @media (max-width: 768px) {
            .user-form {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <?php include 'includes/sidebar.php'; ?>
        
        <div class="main-content">
            <div class="header">
                <h1>Editare Utilizator</h1>
                <a href="users.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Înapoi la Lista Utilizatorilor
                </a>
            </div>
            
            <?php if (isset($error) && !empty($error)): ?>
                <div class="alert alert-danger">
                    <?php echo $error; ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($success_message)): ?>
                <div class="alert alert-success">
                    <?php echo $success_message; ?>
                </div>
            <?php endif; ?>
            
            <div class="content">
                <div class="card">
                    <div class="card-header">
                        <h2>Editare Utilizator: <?php echo $edit_user['username']; ?></h2>
                    </div>
                    
                    <div class="card-body">
                        <div class="user-form">
                            <div class="profile-section">
                                <div class="profile-image-container">
                                    <img src="<?php echo !empty($edit_user['profile_image']) ? 'uploads/profiles/' . $edit_user['profile_image'] : 'images/default-profile.png'; ?>" 
                                         alt="Profile" class="profile-image" id="profile-preview">
                                </div>
                                
                                <form method="POST" action="" enctype="multipart/form-data">
                                    <div class="form-group">
                                        <label for="profile_image">Schimbă Imaginea de Profil:</label>
                                        <input type="file" id="profile_image" name="profile_image" accept="image/*" onchange="previewImage(this, 'profile-preview')">
                                        <small class="form-text">Dimensiunea maximă: 2MB. Formate acceptate: JPG, PNG, GIF.</small>
                                    </div>
                                    
                                    <button type="submit" class="btn btn-primary">Încarcă Imaginea</button>
                                </form>
                            </div>
                            
                            <div class="user-details">
                                <form method="POST" action="">
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label for="first_name">Prenume:</label>
                                            <input type="text" id="first_name" name="first_name" value="<?php echo $edit_user['first_name']; ?>" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label for="last_name">Nume:</label>
                                            <input type="text" id="last_name" name="last_name" value="<?php echo $edit_user['last_name']; ?>" required>
                                        </div>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="username">Nume utilizator:</label>
                                        <input type="text" id="username" value="<?php echo $edit_user['username']; ?>" disabled>
                                        <small class="form-text">Numele de utilizator nu poate fi modificat.</small>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="role">Rol:</label>
                                        <select id="role" name="role" required>
                                            <option value="user" <?php echo $edit_user['role'] === 'user' ? 'selected' : ''; ?>>Utilizator</option>
                                            <option value="operator" <?php echo $edit_user['role'] === 'operator' ? 'selected' : ''; ?>>Operator</option>
                                            <option value="admin" <?php echo $edit_user['role'] === 'admin' ? 'selected' : ''; ?>>Administrator</option>
                                        </select>
                                    </div>
                                    
                                    <div class="password-section">
                                        <h3>Schimbare Parolă</h3>
                                        <p>Completați aceste câmpuri doar dacă doriți să schimbați parola utilizatorului.</p>
                                        
                                        <div class="form-row">
                                            <div class="form-group">
                                                <label for="password">Parolă Nouă:</label>
                                                <input type="password" id="password" name="password">
                                            </div>
                                            
                                            <div class="form-group">
                                                <label for="confirm_password">Confirmă Parola:</label>
                                                <input type="password" id="confirm_password" name="confirm_password">
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="form-actions">
                                        <a href="users.php" class="btn btn-secondary">Anulează</a>
                                        <button type="submit" class="btn btn-primary">Salvează Modificările</button>
                                    </div>
                                </form>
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
