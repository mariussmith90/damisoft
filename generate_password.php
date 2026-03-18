<?php
// Inițializare variabile
$password = '';
$hash = '';
$message = '';

// Procesare formular
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['password']) && !empty($_POST['password'])) {
        $password = $_POST['password'];
        
        // Generare hash folosind password_hash() cu algoritmul default (bcrypt)
        $hash = password_hash($password, PASSWORD_DEFAULT);
        
        $message = 'Hash-ul a fost generat cu succes!';
    } else {
        $message = 'Vă rugăm să introduceți o parolă.';
    }
}
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Generator Parole Hash - DamisSoft</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .container {
            max-width: 800px;
            margin: 50px auto;
            padding: 20px;
        }
        .copy-btn {
            margin-left: 10px;
            padding: 5px 10px;
            background-color: #f0f0f0;
            border: 1px solid #ddd;
            border-radius: 4px;
            cursor: pointer;
        }
        .copy-btn:hover {
            background-color: #e0e0e0;
        }
        .hash-container {
            margin-top: 20px;
            padding: 15px;
            background-color: #f9f9f9;
            border: 1px solid #ddd;
            border-radius: 4px;
            word-break: break-all;
        }
        .success-message {
            color: green;
            margin-bottom: 15px;
        }
        .back-link {
            display: inline-block;
            margin-top: 20px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Generator Parole Hash</h1>
        <p>Folosește acest instrument pentru a genera hash-uri pentru parole care pot fi stocate în baza de date.</p>
        
        <form method="POST" action="">
            <div class="form-group">
                <label for="password">Introduceți parola:</label>
                <input type="text" id="password" name="password" value="<?php echo htmlspecialchars($password); ?>" required>
            </div>
            
            <button type="submit" class="btn btn-primary">Generează Hash</button>
        </form>
        
        <?php if (!empty($message)): ?>
            <p class="success-message"><?php echo $message; ?></p>
        <?php endif; ?>
        
        <?php if (!empty($hash)): ?>
            <div>
                <h3>Hash-ul generat:</h3>
                <div class="hash-container">
                    <code id="hash-value"><?php echo $hash; ?></code>
                    <button class="copy-btn" onclick="copyHash()">Copiază</button>
                </div>
                
                <h3>SQL pentru actualizarea unui utilizator:</h3>
                <div class="hash-container">
                    <code id="sql-query">UPDATE users SET password = '<?php echo $hash; ?>' WHERE username = 'nume_utilizator';</code>
                    <button class="copy-btn" onclick="copySql()">Copiază</button>
                </div>
                
                <h3>SQL pentru adăugarea unui utilizator nou:</h3>
                <div class="hash-container">
                    <code id="sql-insert">INSERT INTO users (username, password, first_name, last_name, role) VALUES ('nume_utilizator', '<?php echo $hash; ?>', 'Prenume', 'Nume', 'user');</code>
                    <button class="copy-btn" onclick="copyInsert()">Copiază</button>
                </div>
            </div>
        <?php endif; ?>
        
        <a href="login.php" class="back-link">Înapoi la pagina de login</a>
    </div>
    
    <script>
        function copyHash() {
            copyToClipboard('hash-value');
        }
        
        function copySql() {
            copyToClipboard('sql-query');
        }
        
        function copyInsert() {
            copyToClipboard('sql-insert');
        }
        
        function copyToClipboard(elementId) {
            const element = document.getElementById(elementId);
            const textArea = document.createElement('textarea');
            textArea.value = element.textContent;
            document.body.appendChild(textArea);
            textArea.select();
            document.execCommand('copy');
            document.body.removeChild(textArea);
            
            alert('Textul a fost copiat în clipboard!');
        }
    </script>
</body>
</html>
