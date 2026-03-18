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

// Process form submission for adding a new client
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_client') {
    // Verificăm dacă utilizatorul are permisiunea de a adăuga clienți (admin sau utilizator obișnuit)
    if ($_SESSION['user_role'] === 'operator') {
        header("Location: clients.php");
        exit();
    }
    
    $client_type = $_POST['client_type'];
    $name = $_POST['name'];
    $phone = $_POST['phone'];
    $email = isset($_POST['email']) ? $_POST['email'] : '';
    $address = $_POST['address'];
    
    if ($client_type === 'individual') {
        $first_name = $_POST['first_name'];
        $last_name = $_POST['last_name'];
        $full_name = $first_name . ' ' . $last_name;
        
        $stmt = $conn->prepare("INSERT INTO clients (type, name, first_name, last_name, phone, email, address) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssss", $client_type, $full_name, $first_name, $last_name, $phone, $email, $address);
    } else {
        $representative = $_POST['representative'];
        $cui = $_POST['cui'];
        
        $stmt = $conn->prepare("INSERT INTO clients (type, name, representative, phone, email, cui, address) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssss", $client_type, $name, $representative, $phone, $email, $cui, $address);
    }
    
    if ($stmt->execute()) {
        // Log activity
        $user_id = $_SESSION['user_id'];
        $action = "a adăugat un client nou: " . ($client_type === 'individual' ? $full_name : $name);
        
        $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $action);
        $stmt->execute();
        
        // Redirect to avoid form resubmission
        header("Location: clients.php?success=1");
        exit();
    }
}

// Process client deletion
if (isset($_GET['delete']) && $_SESSION['user_role'] === 'admin') {
    $client_id = $_GET['delete'];
    
    // Get client name for activity log
    $stmt = $conn->prepare("SELECT name FROM clients WHERE id = ?");
    $stmt->bind_param("i", $client_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $client = $result->fetch_assoc();
    
    // Delete client
    $stmt = $conn->prepare("DELETE FROM clients WHERE id = ?");
    $stmt->bind_param("i", $client_id);
    
    if ($stmt->execute()) {
        // Log activity
        $user_id = $_SESSION['user_id'];
        $action = "a șters clientul: " . $client['name'];
        
        $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $action);
        $stmt->execute();
        
        header("Location: clients.php?deleted=1");
        exit();
    }
}

// Get all clients
$stmt = $conn->prepare("SELECT * FROM clients ORDER BY name");
$stmt->execute();
$result = $stmt->get_result();
$clients = $result->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DamisSoft - Clienți</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="container">
        <?php include 'includes/sidebar.php'; ?>
        
        <div class="main-content">
            <div class="header">
                <h1>Gestionare Clienți</h1>
                <?php if ($_SESSION['user_role'] !== 'operator'): ?>
                <a href="#" class="btn btn-primary" id="addClientBtn">
                    <i class="fas fa-plus"></i> Adaugă Client
                </a>
                <?php endif; ?>
            </div>
            
            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success">
                    Clientul a fost adăugat cu succes!
                </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['deleted'])): ?>
                <div class="alert alert-success">
                    Clientul a fost șters cu succes!
                </div>
            <?php endif; ?>
            
            <div class="content">
                <div class="card">
                    <div class="card-header">
                        <h2>Lista Clienți</h2>
                        <div class="search-box">
                            <input type="text" id="clientSearch" placeholder="Caută client...">
                            <i class="fas fa-search"></i>
                        </div>
                    </div>
                    
                    <div class="card-body">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Nume</th>
                                    <th>Tip</th>
                                    <th>Telefon</th>
                                    <th>Email</th>
                                    <th>Adresa</th>
                                    <th>Acțiuni</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($clients as $client): ?>
                                    <tr>
                                        <td><?php echo $client['name']; ?></td>
                                        <td>
                                            <?php echo $client['type'] === 'individual' ? 'Persoană Fizică' : 'Persoană Juridică'; ?>
                                        </td>
                                        <td><?php echo $client['phone']; ?></td>
                                        <td><?php echo $client['email']; ?></td>
                                        <td><?php echo $client['address']; ?></td>
                                        <td class="actions">
                                            <a href="view_client.php?id=<?php echo $client['id']; ?>" class="btn-icon" title="Vizualizare">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <?php if ($_SESSION['user_role'] === 'admin'): ?>
                                                <a href="edit_client.php?id=<?php echo $client['id']; ?>" class="btn-icon" title="Editare">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="clients.php?delete=<?php echo $client['id']; ?>" class="btn-icon delete-btn" title="Ștergere" 
                                                   onclick="return confirm('Sunteți sigur că doriți să ștergeți acest client?');">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                
                                <?php if (empty($clients)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center">Nu există clienți înregistrați.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Modal pentru adăugare client -->
    <div class="modal" id="addClientModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Adaugă Client Nou</h2>
                <span class="close">&times;</span>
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
                                <label for="first_name">Prenume:</label>
                                <input type="text" id="first_name" name="first_name" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="last_name">Nume:</label>
                                <input type="text" id="last_name" name="last_name" required>
                            </div>
                        </div>
                    </div>
                    
                    <div id="companyFields" style="display: none;">
                        <div class="form-group">
                            <label for="name">Nume Firmă:</label>
                            <input type="text" id="name" name="name">
                        </div>
                        
                        <div class="form-group">
                            <label for="representative">Nume Reprezentant:</label>
                            <input type="text" id="representative" name="representative">
                        </div>
                        
                        <div class="form-group">
                            <label for="cui">CUI:</label>
                            <input type="text" id="cui" name="cui">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="phone">Telefon:</label>
                        <input type="text" id="phone" name="phone" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="email">Email:</label>
                        <input type="email" id="email" name="email">
                    </div>
                    
                    <div class="form-group">
                        <label for="address">Adresa:</label>
                        <textarea id="address" name="address" rows="3" required></textarea>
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
        // Client search functionality
        document.getElementById('clientSearch').addEventListener('keyup', function() {
            const searchValue = this.value.toLowerCase();
            const tableRows = document.querySelectorAll('.data-table tbody tr');
            
            tableRows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(searchValue) ? '' : 'none';
            });
        });
        
        // Modal functionality
        const modal = document.getElementById('addClientModal');
        const addBtn = document.getElementById('addClientBtn');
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
        
        // Toggle client type fields
        const clientTypeRadios = document.querySelectorAll('input[name="client_type"]');
        const individualFields = document.getElementById('individualFields');
        const companyFields = document.getElementById('companyFields');
        
        clientTypeRadios.forEach(radio => {
            radio.addEventListener('change', () => {
                if (radio.value === 'individual') {
                    individualFields.style.display = 'block';
                    companyFields.style.display = 'none';
                    document.getElementById('first_name').setAttribute('required', '');
                    document.getElementById('last_name').setAttribute('required', '');
                    document.getElementById('name').removeAttribute('required');
                    document.getElementById('representative').removeAttribute('required');
                    document.getElementById('cui').removeAttribute('required');
                } else {
                    individualFields.style.display = 'none';
                    companyFields.style.display = 'block';
                    document.getElementById('first_name').removeAttribute('required');
                    document.getElementById('last_name').removeAttribute('required');
                    document.getElementById('name').setAttribute('required', '');
                    document.getElementById('representative').setAttribute('required', '');
                    document.getElementById('cui').setAttribute('required', '');
                }
            });
        });
    </script>
</body>
</html>
