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

// Process task deletion
if (isset($_GET['delete']) && ($user_role === 'admin' || $_SESSION['user_id'] == $_GET['created_by'])) {
    $task_id = $_GET['delete'];
    
    // Get task info for activity log
    $stmt = $conn->prepare("SELECT title FROM tasks WHERE id = ?");
    $stmt->bind_param("i", $task_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $task = $result->fetch_assoc();
    
    // Delete task
    $stmt = $conn->prepare("DELETE FROM tasks WHERE id = ?");
    $stmt->bind_param("i", $task_id);
    
    if ($stmt->execute()) {
        // Log activity
        $action = "a șters task-ul: " . $task['title'];
        $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $action);
        $stmt->execute();
        
        header("Location: tasks.php?deleted=1");
        exit();
    }
}

// Get tasks based on user role
if ($user_role === 'admin') {
    // Admins can see all tasks
    $stmt = $conn->prepare("SELECT t.*, 
                           c.name as client_name, 
                           u1.first_name as assigned_first_name, u1.last_name as assigned_last_name,
                           u2.first_name as creator_first_name, u2.last_name as creator_last_name
                           FROM tasks t 
                           LEFT JOIN clients c ON t.client_id = c.id 
                           JOIN users u1 ON t.assigned_to = u1.id 
                           JOIN users u2 ON t.created_by = u2.id 
                           ORDER BY 
                           CASE 
                               WHEN t.status = 'new' THEN 1
                               WHEN t.status = 'in_progress' THEN 2
                               WHEN t.status = 'completed' THEN 3
                               WHEN t.status = 'cancelled' THEN 4
                           END,
                           CASE 
                               WHEN t.priority = 'high' THEN 1
                               WHEN t.priority = 'medium' THEN 2
                               WHEN t.priority = 'low' THEN 3
                           END,
                           t.due_date ASC, t.created_at DESC");
} else {
    // Regular users and operators can see tasks assigned to them or created by them
    $stmt = $conn->prepare("SELECT t.*, 
                           c.name as client_name, 
                           u1.first_name as assigned_first_name, u1.last_name as assigned_last_name,
                           u2.first_name as creator_first_name, u2.last_name as creator_last_name
                           FROM tasks t 
                           LEFT JOIN clients c ON t.client_id = c.id 
                           JOIN users u1 ON t.assigned_to = u1.id 
                           JOIN users u2 ON t.created_by = u2.id 
                           WHERE t.assigned_to = ? OR t.created_by = ?
                           ORDER BY 
                           CASE 
                               WHEN t.status = 'new' THEN 1
                               WHEN t.status = 'in_progress' THEN 2
                               WHEN t.status = 'completed' THEN 3
                               WHEN t.status = 'cancelled' THEN 4
                           END,
                           CASE 
                               WHEN t.priority = 'high' THEN 1
                               WHEN t.priority = 'medium' THEN 2
                               WHEN t.priority = 'low' THEN 3
                           END,
                           t.due_date ASC, t.created_at DESC");
    $stmt->bind_param("ii", $user_id, $user_id);
}

$stmt->execute();
$result = $stmt->get_result();
$tasks = $result->fetch_all(MYSQLI_ASSOC);

// Get task counts for filters
$task_counts = [
    'all' => count($tasks),
    'new' => 0,
    'in_progress' => 0,
    'completed' => 0,
    'cancelled' => 0,
    'assigned_to_me' => 0,
    'created_by_me' => 0,
    'due_today' => 0,
    'overdue' => 0
];

$today = date('Y-m-d');

foreach ($tasks as $task) {
    $task_counts[$task['status']]++;
    
    if ($task['assigned_to'] == $user_id) {
        $task_counts['assigned_to_me']++;
    }
    
    if ($task['created_by'] == $user_id) {
        $task_counts['created_by_me']++;
    }
    
    if (!empty($task['due_date'])) {
        if ($task['due_date'] == $today) {
            $task_counts['due_today']++;
        } elseif ($task['due_date'] < $today && $task['status'] != 'completed' && $task['status'] != 'cancelled') {
            $task_counts['overdue']++;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DamisSoft - Task-uri</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .task-filters {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .filter-badge {
            display: inline-flex;
            align-items: center;
            padding: 8px 15px;
            border-radius: 20px;
            background-color: #f0f0f0;
            cursor: pointer;
            transition: all 0.2s;
            font-size: 0.9rem;
        }
        
        .filter-badge:hover {
            background-color: #e0e0e0;
        }
        
        .filter-badge.active {
            background-color: var(--primary-color);
            color: white;
        }
        
        .filter-badge .count {
            display: inline-block;
            background-color: rgba(0,0,0,0.1);
            border-radius: 10px;
            padding: 2px 8px;
            margin-left: 8px;
            font-size: 0.8rem;
        }
        
        .filter-badge.active .count {
            background-color: rgba(255,255,255,0.2);
        }
        
        .priority-indicator {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            margin-right: 5px;
        }
        
        .priority-high {
            background-color: #dc3545;
        }
        
        .priority-medium {
            background-color: #ffc107;
        }
        
        .priority-low {
            background-color: #28a745;
        }
        
        .due-date {
            white-space: nowrap;
        }
        
        .due-date.overdue {
            color: #dc3545;
            font-weight: bold;
        }
        
        .due-date.today {
            color: #fd7e14;
            font-weight: bold;
        }
        
        .task-title {
            font-weight: bold;
            color: var(--primary-color);
            text-decoration: none;
        }
        
        .task-title:hover {
            text-decoration: underline;
        }
        
        .task-client {
            font-size: 0.9rem;
            color: #666;
        }
        
        /* Mobile Optimizations */
        @media (max-width: 768px) {
    .container {
        width: 100%;
        max-width: 100%;
        overflow-x: hidden;
    }
    
    .main-content {
        width: 100%;
        padding: 10px;
        overflow-x: hidden;
    }
    
    .content {
        padding: 0;
        width: 100%;
        overflow-x: hidden;
    }
    
    .card {
        width: 100%;
        margin: 0 0 15px 0;
        overflow-x: hidden;
    }
    
    .task-filters {
        overflow-x: auto;
        padding-bottom: 10px;
        flex-wrap: nowrap;
        justify-content: flex-start;
        -webkit-overflow-scrolling: touch;
        scrollbar-width: none; /* Firefox */
        -ms-overflow-style: none; /* IE and Edge */
        margin: 0 -15px 15px -15px;
        padding: 0 15px 10px 15px;
        width: calc(100% + 30px);
    }
    
    .task-filters::-webkit-scrollbar {
        display: none; /* Chrome, Safari, Opera */
    }
    
    .filter-badge {
        flex-shrink: 0;
        padding: 8px 12px;
        font-size: 0.85rem;
        white-space: nowrap;
    }
    
    .filter-badge .count {
        padding: 1px 6px;
        font-size: 0.75rem;
    }
    
    .card {
        border-radius: 8px;
    }
    
    .card-header {
        flex-direction: column;
        align-items: flex-start;
        padding: 12px 15px;
    }
    
    .card-header h2 {
        margin-bottom: 15px;
        width: 100%;
        font-size: 1.2rem;
    }
    
    .card-body {
        padding: 12px 15px;
    }
    
    .search-box {
        width: 100%;
        margin-bottom: 10px;
    }
    
    /* Convert table to cards on mobile */
    .table-responsive {
        width: 100%;
        overflow-x: hidden;
    }
    
    .data-table {
        border-collapse: separate;
        border-spacing: 0 12px;
        background-color: transparent;
        display: block;
        width: 100%;
        table-layout: fixed;
    }
    
    .data-table thead {
        display: none;
    }
    
    .data-table tbody {
        display: block;
        width: 100%;
    }
    
    .data-table tr {
        display: block;
        width: 100%;
        margin-bottom: 15px;
        border-radius: 8px;
        background-color: white;
        box-shadow: var(--card-shadow);
        overflow: hidden;
        border-left: 4px solid var(--primary-color);
    }
    
    .data-table tr[data-status="in_progress"] {
        border-left-color: var(--warning-color);
    }
    
    .data-table tr[data-status="completed"] {
        border-left-color: var(--success-color);
    }
    
    .data-table tr[data-status="cancelled"] {
        border-left-color: var(--danger-color);
    }
    
    .data-table tr[data-due="overdue"] {
        border-left-color: #dc3545;
    }
    
    .data-table td {
        display: block;
        padding: 10px 15px;
        text-align: left;
        border-bottom: 1px solid rgba(0,0,0,0.05);
        position: relative;
        width: 100%;
        box-sizing: border-box;
        word-wrap: break-word;
    }
    
    .data-table td:before {
        content: attr(data-label);
        display: block;
        font-weight: bold;
        font-size: 0.85rem;
        color: #666;
        margin-bottom: 5px;
    }
    
    .data-table td:first-child {
        padding-top: 15px;
        background-color: rgba(67, 97, 238, 0.03);
    }
    
    .data-table td:last-child {
        padding-bottom: 15px;
        border-bottom: none;
    }
    
    .task-title {
        font-size: 1.1rem;
        margin-bottom: 5px;
        display: block;
        word-break: break-word;
    }
    
    .task-client {
        font-size: 0.85rem;
        margin-top: 5px;
    }
    
    /* Improve actions styling */
    .data-table td.actions {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        padding: 15px;
        justify-content: flex-start;
    }
    
    .data-table td.actions:before {
        width: 100%;
        margin-bottom: 10px;
    }
    
    .btn-icon {
        width: 44px;
        height: 44px;
        border-radius: 10px;
    }
    
    /* Button improvements */
    .btn {
        padding: 12px 20px;
        height: auto;
        font-size: 0.95rem;
    }
    
    /* Improve touch targets */
    button, select, input[type="button"], input[type="submit"] {
        min-height: 44px;
        min-width: 44px;
    }
    
    /* Status Styling */
    .status {
        display: inline-flex;
        align-items: center;
        padding: 6px 12px;
        border-radius: 30px;
        font-size: 0.85rem;
        line-height: 1;
    }
    
    /* Alert Styling */
    .alert {
        padding: 12px 15px;
        font-size: 0.9rem;
        margin-bottom: 15px;
        width: 100%;
        box-sizing: border-box;
    }
    
    /* Header styling */
    .header {
        flex-direction: column;
        align-items: flex-start;
        padding: 15px;
        margin-bottom: 15px;
        width: 100%;
        box-sizing: border-box;
    }
    
    .header h1 {
        margin-bottom: 15px;
        font-size: 1.4rem;
        width: 100%;
    }
    
    .header .actions, 
    .header .btn {
        width: 100%;
        justify-content: center;
    }
}

        @media (max-width: 480px) {
            .filter-badge {
                padding: 6px 10px;
                font-size: 0.8rem;
            }
            
            .filter-badge .count {
                padding: 1px 5px;
                font-size: 0.7rem;
                margin-left: 5px;
            }
            
            .card-header h2 {
                font-size: 1.1rem;
            }
            
            .task-title {
                font-size: 1rem;
            }
            
            .btn-icon {
                width: 40px;
                height: 40px;
            }
            
            .header h1 {
                font-size: 1.3rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <?php include 'includes/sidebar.php'; ?>
        
        <div class="main-content">
            <div class="header">
                <h1>Gestionare Task-uri</h1>
                <a href="add_task.php" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Adaugă Task
                </a>
            </div>
            
            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success">
                    Task-ul a fost adăugat cu succes!
                </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['updated'])): ?>
                <div class="alert alert-success">
                    Task-ul a fost actualizat cu succes!
                </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['deleted'])): ?>
                <div class="alert alert-success">
                    Task-ul a fost șters cu succes!
                </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['status_updated'])): ?>
                <div class="alert alert-success">
                    Statusul task-ului a fost actualizat cu succes!
                </div>
            <?php endif; ?>
            
            <div class="content">
                <div class="card">
                    <div class="card-header">
                        <h2>Lista Task-uri</h2>
                        <div class="search-box">
                            <input type="text" id="taskSearch" placeholder="Caută task...">
                            <i class="fas fa-search"></i>
                        </div>
                    </div>
                    
                    <div class="card-body">
                        <div class="task-filters">
                            <div class="filter-badge active" data-filter="all">
                                <i class="fas fa-list"></i> Toate
                                <span class="count"><?php echo $task_counts['all']; ?></span>
                            </div>
                            <div class="filter-badge" data-filter="new">
                                <i class="fas fa-star"></i> Noi
                                <span class="count"><?php echo $task_counts['new']; ?></span>
                            </div>
                            <div class="filter-badge" data-filter="in_progress">
                                <i class="fas fa-spinner"></i> În lucru
                                <span class="count"><?php echo $task_counts['in_progress']; ?></span>
                            </div>
                            <div class="filter-badge" data-filter="completed">
                                <i class="fas fa-check"></i> Finalizate
                                <span class="count"><?php echo $task_counts['completed']; ?></span>
                            </div>
                            <div class="filter-badge" data-filter="assigned_to_me">
                                <i class="fas fa-user-check"></i> Asignate mie
                                <span class="count"><?php echo $task_counts['assigned_to_me']; ?></span>
                            </div>
                            <div class="filter-badge" data-filter="created_by_me">
                                <i class="fas fa-edit"></i> Create de mine
                                <span class="count"><?php echo $task_counts['created_by_me']; ?></span>
                            </div>
                            <?php if ($task_counts['overdue'] > 0): ?>
                            <div class="filter-badge" data-filter="overdue">
                                <i class="fas fa-exclamation-triangle"></i> Întârziate
                                <span class="count"><?php echo $task_counts['overdue']; ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if ($task_counts['due_today'] > 0): ?>
                            <div class="filter-badge" data-filter="due_today">
                                <i class="fas fa-calendar-day"></i> Pentru azi
                                <span class="count"><?php echo $task_counts['due_today']; ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Titlu & Client</th>
                                        <th>Prioritate</th>
                                        <th>Asignat</th>
                                        <th>Status</th>
                                        <th>Termen</th>
                                        <th>Acțiuni</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($tasks) > 0): ?>
                                        <?php foreach ($tasks as $task): 
                                            $is_overdue = !empty($task['due_date']) && $task['due_date'] < $today && $task['status'] != 'completed' && $task['status'] != 'cancelled';
                                            $is_due_today = !empty($task['due_date']) && $task['due_date'] == $today;
                                            $client_display = !empty($task['client_name']) ? $task['client_name'] : $task['client_name'];
                                        ?>
                                            <tr data-status="<?php echo $task['status']; ?>" 
                                                data-assigned="<?php echo $task['assigned_to'] == $user_id ? 'assigned_to_me' : ''; ?>"
                                                data-created="<?php echo $task['created_by'] == $user_id ? 'created_by_me' : ''; ?>"
                                                data-due="<?php echo $is_overdue ? 'overdue' : ($is_due_today ? 'due_today' : ''); ?>">
                                                <td data-label="Titlu & Client">
                                                    <a href="view_task.php?id=<?php echo $task['id']; ?>" class="task-title">
                                                        <?php echo htmlspecialchars($task['title']); ?>
                                                    </a>
                                                    <?php if (!empty($client_display)): ?>
                                                    <div class="task-client">
                                                        <i class="fas fa-user-tie"></i> <?php echo htmlspecialchars($client_display); ?>
                                                    </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td data-label="Prioritate">
                                                    <span class="priority-indicator priority-<?php echo $task['priority']; ?>"></span>
                                                    <?php 
                                                        echo $task['priority'] === 'high' ? 'Ridicată' : 
                                                            ($task['priority'] === 'medium' ? 'Medie' : 'Scăzută');
                                                    ?>
                                                </td>
                                                <td data-label="Asignat">
                                                    <?php echo $task['assigned_first_name'] . ' ' . $task['assigned_last_name']; ?>
                                                    <?php if ($task['assigned_to'] == $user_id): ?>
                                                        <span class="badge badge-primary">Tu</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td data-label="Status">
                                                    <span class="status status-<?php echo $task['status']; ?>">
                                                        <?php 
                                                            echo $task['status'] === 'new' ? 'Nou' : 
                                                                ($task['status'] === 'in_progress' ? 'În lucru' : 
                                                                ($task['status'] === 'completed' ? 'Finalizat' : 'Anulat'));
                                                        ?>
                                                    </span>
                                                </td>
                                                <td data-label="Termen">
                                                    <?php if (!empty($task['due_date'])): ?>
                                                        <span class="due-date <?php echo $is_overdue ? 'overdue' : ($is_due_today ? 'today' : ''); ?>">
                                                            <?php echo date('d.m.Y', strtotime($task['due_date'])); ?>
                                                            <?php if ($is_overdue): ?>
                                                                <i class="fas fa-exclamation-circle" title="Întârziat"></i>
                                                            <?php elseif ($is_due_today): ?>
                                                                <i class="fas fa-clock" title="Astăzi"></i>
                                                            <?php endif; ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="text-muted">Fără termen</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="actions">
                                                    <a href="view_task.php?id=<?php echo $task['id']; ?>" class="btn-icon" title="Vizualizare">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    
                                                    <?php if ($task['status'] === 'new' && $task['assigned_to'] == $user_id): ?>
                                                        <form method="POST" action="update_task_status.php" style="display: inline;">
                                                            <input type="hidden" name="task_id" value="<?php echo $task['id']; ?>">
                                                            <input type="hidden" name="status" value="in_progress">
                                                            <button type="submit" class="btn-icon" style="background-color: #f0ad4e;" title="Începe lucrul">
                                                                <i class="fas fa-play"></i>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                    
                                                    <?php if ($task['status'] === 'in_progress' && $task['assigned_to'] == $user_id): ?>
                                                        <form method="POST" action="update_task_status.php" style="display: inline;">
                                                            <input type="hidden" name="task_id" value="<?php echo $task['id']; ?>">
                                                            <input type="hidden" name="status" value="completed">
                                                            <button type="submit" class="btn-icon" style="background-color: #5cb85c;" title="Marchează ca finalizat">
                                                                <i class="fas fa-check"></i>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                    
                                                    <?php if ($task['created_by'] == $user_id || $user_role === 'admin'): ?>
                                                        <a href="edit_task.php?id=<?php echo $task['id']; ?>" class="btn-icon" title="Editare">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        
                                                        <a href="tasks.php?delete=<?php echo $task['id']; ?>" class="btn-icon delete-btn" title="Ștergere" 
                                                           onclick="return confirm('Sunteți sigur că doriți să ștergeți acest task?');">
                                                            <i class="fas fa-trash"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="6" class="text-center">Nu există task-uri.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="js/script.js"></script>
    <script>
        // Task search functionality
        document.getElementById('taskSearch').addEventListener('keyup', function() {
            const searchValue = this.value.toLowerCase();
            filterTasks();
        });
        
        // Filter badges functionality
        document.querySelectorAll('.filter-badge').forEach(badge => {
            badge.addEventListener('click', function() {
                document.querySelectorAll('.filter-badge').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                filterTasks();
            });
        });
        
        function filterTasks() {
            const searchValue = document.getElementById('taskSearch').value.toLowerCase();
            const activeFilter = document.querySelector('.filter-badge.active').dataset.filter;
            const tableRows = document.querySelectorAll('.data-table tbody tr');
            
            tableRows.forEach(row => {
                if (row.querySelector('td[colspan]')) return; // Skip "no tasks" row
                
                const text = row.textContent.toLowerCase();
                const status = row.dataset.status;
                const assigned = row.dataset.assigned;
                const created = row.dataset.created;
                const due = row.dataset.due;
                
                let filterMatch = false;
                
                switch(activeFilter) {
                    case 'all':
                        filterMatch = true;
                        break;
                    case 'new':
                    case 'in_progress':
                    case 'completed':
                    case 'cancelled':
                        filterMatch = status === activeFilter;
                        break;
                    case 'assigned_to_me':
                        filterMatch = assigned === 'assigned_to_me';
                        break;
                    case 'created_by_me':
                        filterMatch = created === 'created_by_me';
                        break;
                    case 'overdue':
                        filterMatch = due === 'overdue';
                        break;
                    case 'due_today':
                        filterMatch = due === 'due_today';
                        break;
                }
                
                const textMatch = text.includes(searchValue);
                
                row.style.display = (filterMatch && textMatch) ? '' : 'none';
            });
        }
    </script>
</body>
</html>
