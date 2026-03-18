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

// Process worksheet deletion (admin only)
if (isset($_GET['delete']) && $user_role === 'admin') {
    $worksheet_id = $_GET['delete'];
    
    // Get worksheet info for activity log
    $stmt = $conn->prepare("SELECT id FROM worksheets WHERE id = ?");
    $stmt->bind_param("i", $worksheet_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $worksheet = $result->fetch_assoc();
    
    // Delete worksheet
    $stmt = $conn->prepare("DELETE FROM worksheets WHERE id = ?");
    $stmt->bind_param("i", $worksheet_id);
    
    if ($stmt->execute()) {
        // Delete worksheet products
        $stmt = $conn->prepare("DELETE FROM worksheet_products WHERE worksheet_id = ?");
        $stmt->bind_param("i", $worksheet_id);
        $stmt->execute();
        
        // Delete worksheet materials
        $stmt = $conn->prepare("DELETE FROM worksheet_materials WHERE worksheet_id = ?");
        $stmt->bind_param("i", $worksheet_id);
        $stmt->execute();
        
        // Delete worksheet images
        $stmt = $conn->prepare("DELETE FROM worksheet_images WHERE worksheet_id = ?");
        $stmt->bind_param("i", $worksheet_id);
        $stmt->execute();
        
        // Log activity
        $action = "a șters fișa de lucru #" . $worksheet_id;
        $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $action);
        $stmt->execute();
        
        header("Location: worksheets.php?deleted=1");
        exit();
    }
}

// Get worksheets based on user role
if ($user_role === 'operator') {
    // Operators can only see worksheets assigned to them
    $stmt = $conn->prepare("SELECT w.*, c.name as client_name, u.first_name, u.last_name 
                           FROM worksheets w 
                           JOIN clients c ON w.client_id = c.id 
                           JOIN users u ON w.responsible_id = u.id 
                           WHERE w.responsible_id = ? 
                           ORDER BY w.created_at DESC");
    $stmt->bind_param("i", $user_id);
} else {
    // Admins and regular users can see all worksheets
    $stmt = $conn->prepare("SELECT w.*, c.name as client_name, u.first_name, u.last_name 
                           FROM worksheets w 
                           JOIN clients c ON w.client_id = c.id 
                           JOIN users u ON w.responsible_id = u.id 
                           ORDER BY w.created_at DESC");
}

$stmt->execute();
$result = $stmt->get_result();
$worksheets = $result->fetch_all(MYSQLI_ASSOC);

// Adăugăm verificarea și normalizarea statusului în pagina worksheets.php
// Adaugă acest cod după obținerea worksheets din baza de date:

// Verifică și normalizează statusul fiecărei fișe de lucru
foreach ($worksheets as &$worksheet) {
    if (!in_array($worksheet['status'], ['new', 'in_progress', 'completed'])) {
        // Corecție status invalid
        $worksheet['status'] = 'new'; // Valoare implicită
        
        // Actualizează statusul în baza de date
        $update_stmt = $conn->prepare("UPDATE worksheets SET status = ? WHERE id = ?");
        $update_stmt->bind_param("si", $worksheet['status'], $worksheet['id']);
        $update_stmt->execute();
        
        // Log pentru debugging
        error_log("Status corectat pentru fișa #" . $worksheet['id'] . ": " . $worksheet['status']);
    }
}

// Normalizează statusul pentru fiecare fișă de lucru
foreach ($worksheets as &$worksheet) {
    // Verifică și normalizează statusul
    if (!in_array($worksheet['status'], ['new', 'in_progress', 'completed'])) {
        // Dacă statusul nu este valid, setează-l la 'new' (implicit)
        error_log("Status invalid detectat pentru fișa #" . $worksheet['id'] . ": '" . $worksheet['status'] . "'");
        
        // Actualizează statusul în baza de date
        $update_stmt = $conn->prepare("UPDATE worksheets SET status = 'new' WHERE id = ?");
        $update_stmt->bind_param("i", $worksheet['id']);
        $update_stmt->execute();
        
        // Actualizează și în array-ul curent
        $worksheet['status'] = 'new';
    }
    
    // Elimină spațiile și normalizează la lowercase
    $worksheet['status'] = trim(strtolower($worksheet['status']));
}
unset($worksheet); // Elimină referința
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DamisSoft - Fișe de Lucru</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
    .filter-controls {
        background-color: #f8f9fa;
        border-radius: 8px;
        padding: 15px;
        margin-bottom: 20px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.05);
    }
    
    .filter-row {
        display: flex;
        flex-wrap: wrap;
        gap: 15px;
        margin-bottom: 15px;
        align-items: center;
    }
    
    .filter-row:last-child {
        margin-bottom: 0;
    }
    
    .filter-group {
        display: flex;
        align-items: center;
        gap: 10px;
        flex: 1;
        min-width: 200px;
        max-width: 100%;
    }
    
    .filter-group label {
        font-size: 0.9rem;
        color: #555;
        font-weight: 500;
        white-space: nowrap;
        min-width: 80px;
    }
    
    .filter-group select,
    .filter-group input[type="text"],
    .filter-group input[type="date"] {
        flex: 1;
        padding: 8px 12px;
        border: 1px solid var(--border-color);
        border-radius: 8px;
        outline: none;
        font-size: 0.9rem;
        background-color: white;
        box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        transition: all 0.2s ease;
        min-width: 120px;
        max-width: 100%;
    }
    
    .filter-group select:focus,
    .filter-group input[type="text"]:focus,
    .filter-group input[type="date"]:focus {
        border-color: var(--primary-color);
        box-shadow: 0 0 0 3px rgba(67,97,238,0.2);
    }
    
    .date-range {
        display: flex;
        align-items: center;
        gap: 5px;
        flex-wrap: wrap;
        max-width: 100%;
    }
    
    .date-range input {
        width: 130px;
        min-width: 130px;
    }
    
    .date-range span {
        margin: 0 5px;
    }
    
    .checkbox-container {
        display: flex;
        align-items: center;
        position: relative;
        padding-left: 30px;
        cursor: pointer;
        font-size: 0.9rem;
        user-select: none;
    }
    
    .checkbox-container input {
        position: absolute;
        opacity: 0;
        cursor: pointer;
        height: 0;
        width: 0;
    }
    
    .checkmark {
        position: absolute;
        left: 0;
        height: 20px;
        width: 20px;
        background-color: #fff;
        border: 1px solid var(--border-color);
        border-radius: 4px;
        transition: all 0.2s ease;
    }
    
    .checkbox-container:hover input ~ .checkmark {
        background-color: #f1f1f1;
    }
    
    .checkbox-container input:checked ~ .checkmark {
        background-color: var(--primary-color);
        border-color: var(--primary-color);
    }
    
    .checkmark:after {
        content: "";
        position: absolute;
        display: none;
    }
    
    .checkbox-container input:checked ~ .checkmark:after {
        display: block;
    }
    
    .checkbox-container .checkmark:after {
        left: 7px;
        top: 3px;
        width: 5px;
        height: 10px;
        border: solid white;
        border-width: 0 2px 2px 0;
        transform: rotate(45deg);
    }
    
    .show-completed {
        margin-left: auto;
    }
    
    /* Buton de resetare filtre */
    #resetFilters {
        white-space: nowrap;
        display: flex;
        align-items: center;
        gap: 5px;
        padding: 8px 15px;
        min-width: 150px;
    }
    
    /* Stiluri pentru evidențierea rezultatelor căutării */
    .highlight {
        background-color: rgba(255, 209, 102, 0.3);
        padding: 2px;
        border-radius: 3px;
    }
    
    /* Stiluri pentru fișele ascunse */
    tr.hidden-row {
        display: none;
    }
    
    /* Media queries pentru responsivitate */
    @media (max-width: 1200px) {
        .filter-row {
            flex-wrap: wrap;
        }
        
        .filter-group {
            min-width: 180px;
            flex-basis: calc(50% - 15px);
        }
        
        .date-range {
            flex-basis: 100%;
            margin-bottom: 10px;
        }
    }
    
    @media (max-width: 768px) {
        .filter-row {
            flex-direction: column;
            gap: 10px;
        }
        
        .filter-group {
            width: 100%;
            flex-basis: 100%;
        }
        
        .show-completed {
            margin-left: 0;
            margin-top: 10px;
        }
        
        .date-range {
            flex-direction: column;
            align-items: flex-start;
        }
        
        .date-range span {
            display: none;
        }
        
        .date-range label {
            margin-bottom: 5px;
        }
        
        .date-range input {
            width: 100%;
        }
    }
</style>
</head>
<body>
    <div class="container">
        <?php include 'includes/sidebar.php'; ?>
        
        <div class="main-content">
            <div class="header">
                <h1>Fișe de Lucru</h1>
                <?php if ($user_role !== 'operator'): ?>
                <a href="add_worksheet.php" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Adaugă Fișă de Lucru
                </a>
                <?php endif; ?>
            </div>
            
            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success">
                    Fișa de lucru a fost adăugată cu succes!
                </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['updated'])): ?>
                <div class="alert alert-success">
                    Fișa de lucru a fost actualizată cu succes!
                </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['deleted'])): ?>
                <div class="alert alert-success">
                    Fișa de lucru a fost ștearsă cu succes!
                </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['duplicated'])): ?>
                <div class="alert alert-success">
                    Fișa de lucru a fost duplicată cu succes!
                </div>
            <?php endif; ?>
            
            <div class="content">
                <div class="card">
                    <div class="card-header">
                        <h2>Lista Fișelor de Lucru</h2>
                        <div class="search-box">
                            <input type="text" id="worksheetSearch" placeholder="Caută fișă de lucru...">
                            <i class="fas fa-search"></i>
                        </div>
                    </div>
                    
                    <div class="card-body">
                        <div class="filter-controls">
                            <div class="filter-row">
                                <div class="filter-group">
                                    <label>Status:</label>
                                    <select id="statusFilter">
                                        <option value="all">Toate</option>
                                        <option value="active">Nouă & În lucru</option>
                                        <option value="new">Nouă</option>
                                        <option value="in_progress">În lucru</option>
                                        <option value="completed">Finalizată</option>
                                    </select>
                                </div>
                                
                                <div class="filter-group">
                                    <label>Client:</label>
                                    <select id="clientFilter">
                                        <option value="all">Toți clienții</option>
                                        <?php
                                        // Obține lista de clienți
                                        $client_query = "SELECT id, name FROM clients ORDER BY name";
                                        $client_result = $conn->query($client_query);
                                        while ($client = $client_result->fetch_assoc()) {
                                            echo '<option value="' . $client['id'] . '">' . htmlspecialchars($client['name']) . '</option>';
                                        }
                                        ?>
                                    </select>
                                </div>
                                
                                <div class="filter-group">
                                    <label>Responsabil:</label>
                                    <select id="responsibleFilter">
                                        <option value="all">Toți responsabilii</option>
                                        <?php
                                        // Obține lista de utilizatori
                                        $user_query = "SELECT id, first_name, last_name FROM users ORDER BY first_name, last_name";
                                        $user_result = $conn->query($user_query);
                                        while ($user = $user_result->fetch_assoc()) {
                                            echo '<option value="' . $user['id'] . '">' . htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) . '</option>';
                                        }
                                        ?>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="filter-row">
                                <div class="filter-group">
                                    <label>Perioada:</label>
                                    <div class="date-range">
                                        <input type="date" id="dateFrom" placeholder="De la">
                                        <span>-</span>
                                        <input type="date" id="dateTo" placeholder="Până la">
                                    </div>
                                </div>
                                
                                <div class="filter-group">
                                    <label>Cuvinte cheie:</label>
                                    <input type="text" id="keywordSearch" placeholder="Caută în descriere...">
                                </div>
                                
                                <div class="filter-group">
                                    <button id="resetFilters" class="btn btn-secondary">
                                        <i class="fas fa-undo"></i> Resetează filtrele
                                    </button>
                                </div>
                            </div>
                            
                            <div class="filter-row">
                                <div class="filter-group show-completed">
                                    <label class="checkbox-container">
                                        <input type="checkbox" id="showCompletedCheckbox">
                                        <span class="checkmark"></span>
                                        Afișează și fișele finalizate
                                    </label>
                                </div>
                            </div>
                        </div>
                        
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Client</th>
                                    <th>Descriere</th>
                                    <th>Responsabil</th>
                                    <th>Status</th>
                                    <th>Preț Total</th>
                                    <th>Data Creării</th>
                                    <th>Acțiuni</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($worksheets as $worksheet): ?>
                                    <tr data-status="<?php echo $worksheet['status']; ?>" data-client-id="<?php echo $worksheet['client_id']; ?>" data-responsible-id="<?php echo $worksheet['responsible_id']; ?>" data-date="<?php echo $worksheet['created_at']; ?>">
                                        <td>#<?php echo $worksheet['id']; ?></td>
                                        <td data-client-id="<?php echo $worksheet['client_id']; ?>"><?php echo $worksheet['client_name']; ?></td>
                                        <td><?php echo substr($worksheet['description'], 0, 50) . (strlen($worksheet['description']) > 50 ? '...' : ''); ?></td>
                                        <td data-responsible-id="<?php echo $worksheet['responsible_id']; ?>"><?php echo $worksheet['first_name'] . ' ' . $worksheet['last_name']; ?></td>
                                        <td>
                                            <span class="status status-<?php echo htmlspecialchars($worksheet['status']); ?>">
                                                <?php 
                                                    $status = trim(strtolower($worksheet['status']));
                                                    if ($status === 'new') {
                                                        echo 'Nouă';
                                                    } elseif ($status === 'in_progress') {
                                                        echo 'În lucru';
                                                    } elseif ($status === 'completed') {
                                                        echo 'Finalizată';
                                                    } else {
                                                        echo 'Nouă'; // Valoare implicită în caz de status necunoscut
                                                        // Log pentru debugging
                                                        error_log("Status necunoscut afișat pentru fișa #" . $worksheet['id'] . ": '" . $worksheet['status'] . "'");
                                                    }
                                                ?>
                                            </span>
                                        </td>
                                        <td><?php echo number_format($worksheet['total_price'], 2, ',', '.') . ' RON'; ?></td>
                                        <td><?php echo date('d.m.Y', strtotime($worksheet['created_at'])); ?></td>
                                        <td class="actions">
                                            <a href="view_worksheet.php?id=<?php echo $worksheet['id']; ?>" class="btn-icon" title="Vizualizare">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <?php if ($worksheet['status'] === 'new' && ($user_id == $worksheet['responsible_id'] || $user_role === 'admin')): ?>
                                                <form method="POST" action="update_worksheet_status.php" style="display: inline; margin: 0;">
                                                    <input type="hidden" name="worksheet_id" value="<?php echo $worksheet['id']; ?>">
                                                    <input type="hidden" name="status" value="in_progress">
                                                    <button type="submit" class="btn-icon" title="Preia Fișa" style="background-color: #f0ad4e;">
                                                        <i class="fas fa-play"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if ($user_role !== 'operator'): ?>
                                                <a href="edit_worksheet.php?id=<?php echo $worksheet['id']; ?>" class="btn-icon" title="Editare">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="duplicate_worksheet.php?id=<?php echo $worksheet['id']; ?>" class="btn-icon" title="Duplicare">
                                                    <i class="fas fa-copy"></i>
                                                </a>
                                            <?php endif; ?>
                                            <?php if ($user_role === 'admin'): ?>
                                                <a href="worksheets.php?delete=<?php echo $worksheet['id']; ?>" class="btn-icon delete-btn" title="Ștergere" 
                                                   onclick="return confirm('Sunteți sigur că doriți să ștergeți această fișă de lucru?');">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                
                                <?php if (empty($worksheets)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center">Nu există fișe de lucru.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="js/script.js"></script>
    <script>
document.addEventListener('DOMContentLoaded', function() {
    // Elemente DOM
    const tableRows = document.querySelectorAll('.data-table tbody tr');
    const statusFilter = document.getElementById('statusFilter');
    const clientFilter = document.getElementById('clientFilter');
    const responsibleFilter = document.getElementById('responsibleFilter');
    const dateFrom = document.getElementById('dateFrom');
    const dateTo = document.getElementById('dateTo');
    const keywordSearch = document.getElementById('keywordSearch');
    const resetFilters = document.getElementById('resetFilters');
    const showCompletedCheckbox = document.getElementById('showCompletedCheckbox');
    const worksheetSearch = document.getElementById('worksheetSearch');
    
    // Setează data curentă pentru dateTo
    const today = new Date();
    const formattedDate = today.toISOString().split('T')[0];
    dateTo.value = formattedDate;
    
    // Setează data de acum 30 de zile pentru dateFrom
    const thirtyDaysAgo = new Date();
    thirtyDaysAgo.setDate(today.getDate() - 30);
    dateFrom.value = thirtyDaysAgo.toISOString().split('T')[0];
    
    // Funcție pentru aplicarea filtrelor
    function applyFilters() {
        const status = statusFilter.value;
        const clientId = clientFilter.value;
        const responsibleId = responsibleFilter.value;
        const fromDate = dateFrom.value ? new Date(dateFrom.value) : null;
        const toDate = dateTo.value ? new Date(dateTo.value) : null;
        const keyword = keywordSearch.value.toLowerCase();
        const showCompleted = showCompletedCheckbox.checked;
        const searchText = worksheetSearch.value.toLowerCase();
        
        // Resetează evidențierea
        document.querySelectorAll('.highlight').forEach(el => {
            el.outerHTML = el.innerHTML;
        });
        
        tableRows.forEach(row => {
            if (row.querySelector('td[colspan]')) return; // Skip "no worksheets" row
            
            // Obține datele din rând
            const rowStatus = row.dataset.status;
            const rowClientId = row.dataset.clientId;
            const rowResponsibleId = row.dataset.responsibleId;
            const rowDate = new Date(row.dataset.date);
            const rowDescription = row.querySelector('td:nth-child(3)').textContent.toLowerCase();
            const rowText = row.textContent.toLowerCase();
            
            // Verifică filtrele
            const statusMatch = 
                (status === 'all') || 
                (status === 'active' && (rowStatus === 'new' || rowStatus === 'in_progress')) ||
                (status === rowStatus);
                
            const clientMatch = clientId === 'all' || rowClientId === clientId;
            const responsibleMatch = responsibleId === 'all' || rowResponsibleId === responsibleId;
            
            const dateMatch = (!fromDate || rowDate >= fromDate) && (!toDate || rowDate <= toDate);
            
            const keywordMatch = keyword === '' || rowDescription.includes(keyword);
            const searchMatch = searchText === '' || rowText.includes(searchText);
            
            // Verifică dacă trebuie să afișăm fișele finalizate
            const completedMatch = showCompleted || rowStatus !== 'completed';
            
            // Aplică filtrele
            const shouldShow = statusMatch && clientMatch && responsibleMatch && 
                              dateMatch && keywordMatch && searchMatch && completedMatch;
            
            row.classList.toggle('hidden-row', !shouldShow);
            
            // Evidențiază cuvintele cheie dacă există
            if (shouldShow && keyword !== '') {
                const descriptionCell = row.querySelector('td:nth-child(3)');
                const originalText = descriptionCell.textContent;
                const highlightedText = originalText.replace(
                    new RegExp(keyword, 'gi'), 
                    match => `<span class="highlight">${match}</span>`
                );
                descriptionCell.innerHTML = highlightedText;
            }
        });
        
        // Verifică dacă există rânduri vizibile
        const visibleRows = document.querySelectorAll('.data-table tbody tr:not(.hidden-row)');
        const noDataRow = document.querySelector('.data-table tbody tr.no-data');
        
        if (visibleRows.length === 0 && !noDataRow) {
            const tbody = document.querySelector('.data-table tbody');
            const tr = document.createElement('tr');
            tr.className = 'no-data';
            tr.innerHTML = '<td colspan="8" class="text-center">Nu s-au găsit fișe de lucru care să corespundă criteriilor de filtrare.</td>';
            tbody.appendChild(tr);
        } else if (visibleRows.length > 0 && noDataRow) {
            noDataRow.remove();
        }
    }
    
    // Adaugă atribute data-* pentru fiecare rând
    tableRows.forEach(row => {
        if (row.querySelector('td[colspan]')) return; // Skip "no worksheets" row
        
        // Extrage data din celula datei
        const dateCell = row.querySelector('td:nth-child(7)');
        const dateText = dateCell.textContent.trim();
        const dateParts = dateText.split('.');
        const dateObj = new Date(`${dateParts[2]}-${dateParts[1]}-${dateParts[0]}`);
        
        // Verifică dacă data este validă
        if (!isNaN(dateObj.getTime())) {
            row.dataset.date = dateObj.toISOString();
        } else {
            console.error('Data invalidă:', dateText);
            // Setează o dată implicită
            row.dataset.date = new Date().toISOString();
        }
    });
    
    // Ascunde implicit fișele finalizate
    showCompletedCheckbox.checked = false;
    
    // Event listeners pentru filtre
    statusFilter.addEventListener('change', applyFilters);
    clientFilter.addEventListener('change', applyFilters);
    responsibleFilter.addEventListener('change', applyFilters);
    dateFrom.addEventListener('change', applyFilters);
    dateTo.addEventListener('change', applyFilters);
    keywordSearch.addEventListener('input', applyFilters);
    showCompletedCheckbox.addEventListener('change', applyFilters);
    worksheetSearch.addEventListener('input', applyFilters);
    
    // Event listener pentru resetarea filtrelor
    resetFilters.addEventListener('click', function() {
        statusFilter.value = 'all';
        clientFilter.value = 'all';
        responsibleFilter.value = 'all';
        
        const today = new Date();
        dateTo.value = today.toISOString().split('T')[0];
        
        const thirtyDaysAgo = new Date();
        thirtyDaysAgo.setDate(today.getDate() - 30);
        dateFrom.value = thirtyDaysAgo.toISOString().split('T')[0];
        
        keywordSearch.value = '';
        worksheetSearch.value = '';
        showCompletedCheckbox.checked = false;
        
        applyFilters();
    });
    
    // Aplică filtrele inițiale
    applyFilters();
});
</script>
</body>
</html>
