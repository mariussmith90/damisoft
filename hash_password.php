<?php
// Un script simplu pentru a genera hash-uri de parole din linia de comandă
// Poate fi rulat cu: php hash_password.php parola_mea

if ($argc < 2) {
    echo "Utilizare: php hash_password.php parola_de_hash\n";
    exit(1);
}

$password = $argv[1];
$hash = password_hash($password, PASSWORD_DEFAULT);

echo "Parola: $password\n";
echo "Hash: $hash\n";
echo "\n";
echo "SQL pentru actualizare utilizator:\n";
echo "UPDATE users SET password = '$hash' WHERE username = 'nume_utilizator';\n";
echo "\n";
echo "SQL pentru adăugare utilizator nou:\n";
echo "INSERT INTO users (username, password, first_name, last_name, role) VALUES ('nume_utilizator', '$hash', 'Prenume', 'Nume', 'user');\n";
?>
