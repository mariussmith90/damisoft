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

$user_role = $_SESSION['user_role'];

// Include database connection
include 'includes/db_connect.php';

$user_id = $_SESSION['user_id'];

// Process form submission for adding a new user
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_user') {
    $username = $_POST['username'];
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $first_name = $_POST['first_name'];
    $last_name = $_POST['last_name'];
    $role = $_POST['role'];
    
    // Validate input
    $error = '';
    
    if (empty($username) || empty($password) || empty($confirm_password) || empty($first_name) || empty($last_name)) {
        $error = 'Toate câmpurile sunt obligatorii.';
    } elseif ($password !== $confirm_password) {
        $error = 'Parolele nu coincid.';
    } elseif (strlen($password) < 6) {
        $error = 'Parola trebuie să aibă cel puțin 6 caractere.';
    } else {
        // Check if username already exists
        $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $error = 'Numele de utilizator există deja.';
        }
    }
    
    if (empty($error)) {
        // Hash password
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        
        // Insert user
        $stmt = $conn->prepare("INSERT INTO users (username, password, first_name, last_name, role) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssss", $username, $hashed_password, $first_name, $last_name, $role);
        
        if ($stmt->execute()) {
            // Log activity
            $action = "a adăugat un utilizator nou: $username ($role)";
            $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
            $stmt->bind_param("is", $user_id, $action);
            $stmt->execute();
            
            // Redirect to avoid form resubmission
            header("Location: users.php?success=1");
            exit();
        } else {
            $error = 'A apărut o eroare la adăugarea utilizatorului.';
        }
    }
}

// Process user deletion
if (isset($_GET['delete'])) {
    $delete_id = $_GET['delete'];
    
    // Prevent deleting yourself
    if ($delete_id == $user_id) {
        header("Location: users.php?error=self_delete");
        exit();
    }
    
    // Get user info for activity log
    $stmt = $conn->prepare("SELECT username FROM users WHERE id = ?");
    $stmt->bind_param("i", $delete_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user_info = $result->fetch_assoc();
    
    // Delete user
    $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
    $stmt->bind_param("i", $delete_id);
    
    if ($stmt->execute()) {
        // Log activity
        $action = "a șters utilizatorul: " . $user_info['username'];
        $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $action);
        $stmt->execute();
        
        header("Location: users.php?deleted=1");
        exit();
    }
}

// Get all users
$stmt = $conn->prepare("SELECT * FROM users ORDER BY first_name, last_name");
$stmt->execute();
$result = $stmt->get_result();
$users = $result->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DamisSoft - Utilizatori</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="container">
        <?php include 'includes/sidebar.php'; ?>
        
        <div class="main-content">
            <div class="header">
                <h1>Gestionare Utilizatori</h1>
                <?php if ($_SESSION['user_role'] === 'admin'): ?>
                <a href="#" class="btn btn-primary" id="addUserBtn">
                    <i class="fas fa-plus"></i> Adaugă Utilizator
                </a>
                <?php endif; ?>
            </div>
            
            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success">
                    Utilizatorul a fost adăugat cu succes!
                </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['deleted'])): ?>
                <div class="alert alert-success">
                    Utilizatorul a fost șters cu succes!
                </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['error']) && $_GET['error'] === 'self_delete'): ?>
                <div class="alert alert-danger">
                    Nu vă puteți șterge propriul cont!
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['updated'])): ?>
                <div class="alert alert-success">
                    Utilizatorul a fost actualizat cu succes!
                </div>
            <?php endif; ?>
            
            <?php if (isset($error) && !empty($error)): ?>
                <div class="alert alert-danger">
                    <?php echo $error; ?>
                </div>
            <?php endif; ?>
            
            <div class="content">
                <div class="card">
                    <div class="card-header">
                        <h2>Lista Utilizatori</h2>
                        <div class="search-box">
                            <input type="text" id="userSearch" placeholder="Caută utilizator...">
                            <i class="fas fa-search"></i>
                        </div>
                    </div>
                    
                    <div class="card-body">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Nume</th>
                                    <th>Nume utilizator</th>
                                    <th>Rol</th>
                                    <th>Acțiuni</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($users as $u): ?>
                                    <tr>
                                        <td>
                                            <div style="display: flex; align-items: center;">
                                                <img src="<?php echo !empty($u['profile_image']) ? 'uploads/profiles/' . $u['profile_image'] : 'images/default-profile.png'; ?>" 
                                                     alt="Profile" style="width: 30px; height: 30px; border-radius: 50%; margin-right: 10px;">
                                                <?php echo $u['first_name'] . ' ' . $u['last_name']; ?>
                                            </div>
                                        </td>
                                        <td><?php echo $u['username']; ?></td>
                                        <td>
                                            <span class="badge badge-<?php echo $u['role']; ?>">
                                                <?php 
                                                    echo $u['role'] === 'admin' ? 'Administrator' : 
                                                        ($u['role'] === 'user' ? 'Utilizator' : 'Operator');
                                                ?>
                                            </span>
                                        </td>
                                        <td class="actions">
                                            <a href="edit_user.php?id=<?php echo $u['id']; ?>" class="btn-icon" title="Editare">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <?php if ($u['id'] != $user_id): ?>
                                                <a href="users.php?delete=<?php echo $u['id']; ?>" class="btn-icon delete-btn" title="Ștergere" 
                                                   onclick="return confirm('Sunteți sigur că doriți să ștergeți acest utilizator?');">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                
                                <?php if (empty($users)): ?>
                                    <tr>
                                        <td colspan="4" class="text-center">Nu există utilizatori înregistrați.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Modal pentru adăugare utilizator -->
    <div class="modal" id="addUserModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Adaugă Utilizator Nou</h2>
                <span class="close">&times;</span>
            </div>
            <div class="modal-body">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="add_user">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="first_name">Prenume:</label>
                            <input type="text" id="first_name" name="first_name" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="last_name">Nume:</label>
                            <input type="text" id="last_name" name="last_name" required>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="username">Nume utilizator:</label>
                        <input type="text" id="username" name="username" required>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="password">Parolă:</label>
                            <input type="password" id="password" name="password" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="confirm_password">Confirmă parola:</label>
                            <input type="password" id="confirm_password" name="confirm_password" required>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="role">Rol:</label>
                        <select id="role" name="role" required>
                            <option value="user">Utilizator</option>
                            <option value="operator">Operator</option>
                            <option value="admin">Administrator</option>
                        </select>
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" id="cancelBtn">Anulează</button>
                        <button type="submit" class="btn btn-primary">Salvează</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="js/script.js"></script>
    <script>
        // User search functionality
        document.getElementById('userSearch').addEventListener('keyup', function() {
            const searchValue = this.value.toLowerCase();
            const tableRows = document.querySelectorAll('.data-table tbody tr');
            
            tableRows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(searchValue) ? '' : 'none';
            });
        });
        
        // Modal functionality
        const modal = document.getElementById('addUserModal');
        const addBtn = document.getElementById('addUserBtn');
        const closeBtn = document.querySelector('.close');
        const cancelBtn = document.getElementById('cancelBtn');

        if (addBtn) {
            addBtn.addEventListener('click', () => {
                modal.style.display = 'block';
            });
        }
        
        closeBtn.addEventListener('click', () => {
            modal.style.display = 'none';
        });
        
        cancelBtn.addEventListener('click', () => {
            modal.style.display = 'none';
        });
        
        window.addEventListener('click', (event) => {
            if (event.target === modal) {
                modal.style.display = 'none';
            }
        });
    </script>
</body>
</html>
