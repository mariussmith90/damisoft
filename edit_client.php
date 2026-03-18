<?php
// Start session
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Check if user has permission
if ($_SESSION['user_role'] !== 'admin') {
    header("Location: index.php");
    exit();
}

// Include database connection
include 'includes/db_connect.php';

$user_id = $_SESSION['user_id'];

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

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $client_type = $_POST['client_type'];
    $phone = $_POST['phone'];
    $email = isset($_POST['email']) ? $_POST['email'] : '';
    $address = $_POST['address'];
    
    if ($client_type === 'individual') {
        $first_name = $_POST['first_name'];
        $last_name = $_POST['last_name'];
        $full_name = $first_name . ' ' . $last_name;
        
        $stmt = $conn->prepare("UPDATE clients SET type = ?, name = ?, first_name = ?, last_name = ?, phone = ?, email = ?, address = ? WHERE id = ?");
        $stmt->bind_param("sssssssi", $client_type, $full_name, $first_name, $last_name, $phone, $email, $address, $client_id);
    } else {
        $name = $_POST['name'];
        $representative = $_POST['representative'];
        $cui = $_POST['cui'];
        
        $stmt = $conn->prepare("UPDATE clients SET type = ?, name = ?, representative = ?, phone = ?, email = ?, cui = ?, address = ? WHERE id = ?");
        $stmt->bind_param("sssssssi", $client_type, $name, $representative, $phone, $email, $cui, $address, $client_id);
    }
    
    if ($stmt->execute()) {
        // Log activity
        $action = "a actualizat clientul: " . ($client_type === 'individual' ? $full_name : $name);
        $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $action);
        $stmt->execute();
        
        // Redirect to avoid form resubmission
        header("Location: view_client.php?id=$client_id&updated=1");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DamisSoft - Editare Client</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="container">
        <?php include 'includes/sidebar.php'; ?>
        
        <div class="main-content">
            <div class="header">
                <h1>Editare Client</h1>
                <a href="view_client.php?id=<?php echo $client_id; ?>" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Înapoi la Detalii Client
                </a>
            </div>
            
            <div class="content">
                <div class="card">
                    <div class="card-header">
                        <h2>Editare Client: <?php echo $client['name']; ?></h2>
                    </div>
                    
                    <div class="card-body">
                        <form method="POST" action="">
                            <div class="form-group">
                                <label>Tip Client:</label>
                                <div class="radio-group">
                                    <label>
                                        <input type="radio" name="client_type" value="individual" <?php echo $client['type'] === 'individual' ? 'checked' : ''; ?>> Persoană Fizică
                                    </label>
                                    <label>
                                        <input type="radio" name="client_type" value="company" <?php echo $client['type'] === 'company' ? 'checked' : ''; ?>> Persoană Juridică
                                    </label>
                                </div>
                            </div>
                            
                            <div id="individualFields" <?php echo $client['type'] === 'company' ? 'style="display: none;"' : ''; ?>>
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="first_name">Prenume:</label>
                                        <input type="text" id="first_name" name="first_name" value="<?php echo $client['first_name']; ?>" required>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="last_name">Nume:</label>
                                        <input type="text" id="last_name" name="last_name" value="<?php echo $client['last_name']; ?>" required>
                                    </div>
                                </div>
                            </div>
                            
                            <div id="companyFields" <?php echo $client['type'] === 'individual' ? 'style="display: none;"' : ''; ?>>
                                <div class="form-group">
                                    <label for="name">Nume Firmă:</label>
                                    <input type="text" id="name" name="name" value="<?php echo $client['name']; ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="representative">Nume Reprezentant:</label>
                                    <input type="text" id="representative" name="representative" value="<?php echo $client['representative']; ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="cui">CUI:</label>
                                    <input type="text" id="cui" name="cui" value="<?php echo $client['cui']; ?>">
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="phone">Telefon:</label>
                                <input type="text" id="phone" name="phone" value="<?php echo $client['phone']; ?>" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="email">Email:</label>
                                <input type="email" id="email" name="email" value="<?php echo $client['email']; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label for="address">Adresa:</label>
                                <textarea id="address" name="address" rows="3" required><?php echo $client['address']; ?></textarea>
                            </div>
                            
                            <div class="form-actions">
                                <a href="view_client.php?id=<?php echo $client_id; ?>" class="btn btn-secondary">Anulează</a>
                                <button type="submit" class="btn btn-primary">Salvează Modificările</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="js/script.js"></script>
    <script>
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
