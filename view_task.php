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

// Check if task ID is provided
if (!isset($_GET['id'])) {
    header("Location: tasks.php");
    exit();
}

$task_id = $_GET['id'];
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];

// Get task details
$stmt = $conn->prepare("SELECT t.*, 
                      c.name as client_name, 
                      u1.first_name as assigned_first_name, u1.last_name as assigned_last_name,
                      u2.first_name as creator_first_name, u2.last_name as creator_last_name
                      FROM tasks t 
                      LEFT JOIN clients c ON t.client_id = c.id 
                      JOIN users u1 ON t.assigned_to = u1.id 
                      JOIN users u2 ON t.created_by = u2.id 
                      WHERE t.id = ?");
$stmt->bind_param("i", $task_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: tasks.php");
    exit();
}

$task = $result->fetch_assoc();

// Check if user has access to this task
if ($user_role !== 'admin' && $task['assigned_to'] != $user_id && $task['created_by'] != $user_id) {
    header("Location: tasks.php");
    exit();
}

// Get task images
$stmt = $conn->prepare("SELECT * FROM task_images WHERE task_id = ? ORDER BY id");
$stmt->bind_param("i", $task_id);
$stmt->execute();
$result = $stmt->get_result();
$images = $result->fetch_all(MYSQLI_ASSOC);

// Get task comments
$stmt = $conn->prepare("SELECT c.*, u.first_name, u.last_name, u.profile_image 
                      FROM task_comments c 
                      JOIN users u ON c.user_id = u.id 
                      WHERE c.task_id = ? 
                      ORDER BY c.created_at");
$stmt->bind_param("i", $task_id);
$stmt->execute();
$result = $stmt->get_result();
$comments = $result->fetch_all(MYSQLI_ASSOC);

// Process comment submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_comment') {
    $comment = $_POST['comment'];
    
    if (!empty($comment)) {
        $stmt = $conn->prepare("INSERT INTO task_comments (task_id, user_id, comment) VALUES (?, ?, ?)");
        $stmt->bind_param("iis", $task_id, $user_id, $comment);
        
        if ($stmt->execute()) {
            // Log activity
            $action = "a adăugat un comentariu la task-ul #$task_id";
            $stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
            $stmt->bind_param("is", $user_id, $action);
            $stmt->execute();
            
            // Redirect to avoid form resubmission
            header("Location: view_task.php?id=$task_id&comment_added=1");
            exit();
        }
    }
}

// Format dates
$created_at = date('d.m.Y H:i', strtotime($task['created_at']));
$updated_at = date('d.m.Y H:i', strtotime($task['updated_at']));
$due_date = !empty($task['due_date']) ? date('d.m.Y', strtotime($task['due_date'])) : 'Fără termen';

// Check if task is overdue
$is_overdue = !empty($task['due_date']) && strtotime($task['due_date']) < strtotime(date('Y-m-d')) && $task['status'] != 'completed' && $task['status'] != 'cancelled';
$is_due_today = !empty($task['due_date']) && $task['due_date'] == date('Y-m-d');

// Log activity
$action = "a vizualizat task-ul #$task_id";
$stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
$stmt->bind_param("is", $user_id, $action);
$stmt->execute();
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DamisSoft - Vizualizare Task</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .task-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .task-info, .client-info {
            background-color: #f9f9f9;
            padding: 15px;
            border-radius: 5px;
            border: 1px solid #eee;
        }
        
        .task-info h3, .client-info h3 {
            margin-top: 0;
            color: var(--primary-color);
            font-size: 1.1rem;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eee;
        }
        
        .info-item {
            margin-bottom: 10px;
            display: flex;
        }
        
        .info-label {
            font-weight: bold;
            width: 120px;
            flex-shrink: 0;
        }
        
        .info-value {
            flex-grow: 1;
        }
        
        .task-description {
            background-color: #f9f9f9;
            padding: 15px;
            border-radius: 5px;
            border: 1px solid #eee;
            margin-bottom: 20px;
        }
        
        .task-description h3 {
            margin-top: 0;
            color: var(--primary-color);
            font-size: 1.1rem;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eee;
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
        
        .due-date.overdue {
            color: #dc3545;
            font-weight: bold;
        }
        
        .due-date.today {
            color: #fd7e14;
            font-weight: bold;
        }
        
        .reference-images {
            margin-bottom: 20px;
        }
        
        .reference-images h3 {
            color: var(--primary-color);
            font-size: 1.1rem;
            margin-bottom: 15px;
        }
        
        .image-gallery {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 15px;
        }
        
        .image-item {
            border: 1px solid #eee;
            border-radius: 5px;
            overflow: hidden;
            position: relative;
        }
        
        .image-item img {
            width: 100%;
            height: 150px;
            object-fit: cover;
            cursor: pointer;
            transition: transform 0.3s ease;
        }
        
        .image-item:hover img {
            transform: scale(1.05);
        }
        
        .image-caption {
            padding: 10px;
            background-color: #f9f9f9;
            font-size: 0.9rem;
            color: #666;
        }
        
        .comments-section {
            margin-top: 30px;
        }
        
        .comments-section h3 {
            color: var(--primary-color);
            font-size: 1.1rem;
            margin-bottom: 15px;
        }
        
        .comment-list {
            margin-bottom: 20px;
        }
        
        .comment-item {
            padding: 15px;
            border: 1px solid #eee;
            border-radius: 5px;
            margin-bottom: 15px;
            background-color: #f9f9f9;
        }
        
        .comment-header {
            display: flex;
            align-items: center;
            margin-bottom: 10px;
        }
        
        .comment-user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            margin-right: 10px;
            object-fit: cover;
        }
        
        .comment-user-info {
            flex-grow: 1;
        }
        
        .comment-user-name {
            font-weight: bold;
            color: var(--primary-color);
        }
        
        .comment-date {
            font-size: 0.85rem;
            color: #777;
        }
        
        .comment-content {
            margin-left: 50px;
        }
        
        .comment-form textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            resize: vertical;
            min-height: 100px;
        }
        
        /* Modal styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.8);
            z-index: 1000;
            overflow: auto;
        }
        
        .modal-close {
            position: absolute;
            top: 15px;
            right: 15px;
            color: #fff;
            font-size: 2rem;
            cursor: pointer;
            z-index: 1001;
        }
        
        .modal-content {
            position: relative;
            margin: auto;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            height: 100%;
        }
        
        .modal-image {
            max-width: 90%;
            max-height: 80vh;
        }
        
        .modal-caption {
            color: #fff;
            padding: 10px;
            text-align: center;
            font-size: 1.2rem;
        }
        
        @media (max-width: 768px) {
            .task-details {
                grid-template-columns: 1fr;
            }
            
            .image-gallery {
                grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            }
            
            .info-item {
                flex-direction: column;
            }
            
            .info-label {
                width: 100%;
                margin-bottom: 5px;
            }
            
            .comment-content {
                margin-left: 0;
                margin-top: 10px;
            }
        }

        /* Mobile Optimizations */
        @media (max-width: 768px) {
            .card {
                border-radius: 8px;
            }
            
            .card-header {
                flex-direction: column;
                align-items: flex-start;
                padding: 15px;
            }
            
            .card-header h2 {
                margin-bottom: 15px;
                width: 100%;
                font-size: 1.2rem;
            }
            
            .card-body {
                padding: 15px;
            }
            
            .header {
                flex-direction: column;
                align-items: flex-start;
                margin-bottom: 15px;
                padding: 15px;
            }
            
            .header h1 {
                margin-bottom: 15px;
                font-size: 1.4rem;
                width: 100%;
            }
            
            .header .actions {
                width: 100%;
                flex-direction: column;
                gap: 10px;
            }
            
            .header .btn {
                width: 100%;
                justify-content: center;
            }
            
            .card-header .actions {
                width: 100%;
                flex-direction: column;
                gap: 10px;
            }
            
            .card-header .actions .btn, 
            .card-header .actions form {
                width: 100%;
            }
            
            .card-header .actions .btn {
                justify-content: center;
            }
            
            .task-details {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            .task-info, .client-info {
                padding: 15px;
                border-radius: 8px;
            }
            
            .task-description {
                padding: 15px;
                border-radius: 8px;
            }
            
            .info-item {
                flex-direction: column;
                margin-bottom: 15px;
            }
            
            .info-label {
                width: 100%;
                margin-bottom: 5px;
                color: #666;
                font-size: 0.9rem;
            }
            
            .info-value {
                width: 100%;
                font-size: 1rem;
            }
            
            .image-gallery {
                grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
                gap: 10px;
            }
            
            .image-item {
                border-radius: 8px;
            }
            
            .image-item img {
                border-radius: 8px 8px 0 0;
                height: 120px;
            }
            
            .image-caption {
                padding: 8px;
                font-size: 0.85rem;
            }
            
            .comment-item {
                padding: 12px;
                border-radius: 8px;
                margin-bottom: 12px;
            }
            
            .comment-header {
                align-items: flex-start;
            }
            
            .comment-user-avatar {
                width: 35px;
                height: 35px;
            }
            
            .comment-content {
                margin-left: 0;
                margin-top: 10px;
                font-size: 0.95rem;
            }
            
            .comment-form textarea {
                border-radius: 8px;
                min-height: 100px;
                font-size: 16px !important; /* Prevent iOS zoom */
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .form-actions .btn {
                width: 100%;
                justify-content: center;
            }
            
            /* Modal improvements for mobile */
            .modal-close {
                width: 40px;
                height: 40px;
                top: 20px;
                right: 20px;
            }
            
            .modal-controls {
                bottom: 40px;
            }
            
            .modal-control-btn {
                width: 44px;
                height: 44px;
            }
            
            .modal-caption {
                bottom: 100px;
                padding: 15px;
            }
            
            /* Status and priority indicators */
            .status {
                padding: 6px 12px;
                font-size: 0.85rem;
            }
            
            .priority-indicator {
                width: 10px;
                height: 10px;
            }
        }

        @media (max-width: 480px) {
            .card-header h2 {
                font-size: 1.1rem;
            }
            
            .header h1 {
                font-size: 1.3rem;
            }
            
            .info-label {
                font-size: 0.85rem;
            }
            
            .info-value {
                font-size: 0.95rem;
            }
            
            .image-gallery {
                grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
            }
            
            .image-item img {
                height: 100px;
            }
            
            .image-caption {
                padding: 6px;
                font-size: 0.8rem;
            }
            
            .comment-user-avatar {
                width: 30px;
                height: 30px;
            }
            
            .comment-user-name {
                font-size: 0.9rem;
            }
            
            .comment-date {
                font-size: 0.8rem;
            }
            
            .comment-content {
                font-size: 0.9rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <?php include 'includes/sidebar.php'; ?>
        
        <div class="main-content">
            <div class="header">
                <h1>Vizualizare Task</h1>
                <div class="actions">
                    <a href="tasks.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Înapoi la Lista
                    </a>
                    <?php if ($task['created_by'] == $user_id || $user_role === 'admin'): ?>
                        <a href="edit_task.php?id=<?php echo $task_id; ?>" class="btn btn-primary">
                            <i class="fas fa-edit"></i> Editează
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php if (isset($_GET['comment_added'])): ?>
                <div class="alert alert-success">
                    Comentariul a fost adăugat cu succes!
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
                        <h2><?php echo htmlspecialchars($task['title']); ?></h2>
                        <div class="actions">
                            <?php if ($task['status'] === 'new' && $task['assigned_to'] == $user_id): ?>
                                <form method="POST" action="update_task_status.php" style="display: inline;">
                                    <input type="hidden" name="task_id" value="<?php echo $task_id; ?>">
                                    <input type="hidden" name="status" value="in_progress">
                                    <button type="submit" class="btn btn-warning">
                                        <i class="fas fa-play"></i> Începe lucrul
                                    </button>
                                </form>
                            <?php endif; ?>
                            
                            <?php if ($task['status'] === 'in_progress' && $task['assigned_to'] == $user_id): ?>
                                <form method="POST" action="update_task_status.php" style="display: inline;">
                                    <input type="hidden" name="task_id" value="<?php echo $task_id; ?>">
                                    <input type="hidden" name="status" value="completed">
                                    <button type="submit" class="btn btn-success">
                                        <i class="fas fa-check"></i> Marchează ca finalizat
                                    </button>
                                </form>
                            <?php endif; ?>
                            
                            <?php if (($task['status'] === 'new' || $task['status'] === 'in_progress') && ($task['created_by'] == $user_id || $user_role === 'admin')): ?>
                                <form method="POST" action="update_task_status.php" style="display: inline;">
                                    <input type="hidden" name="task_id" value="<?php echo $task_id; ?>">
                                    <input type="hidden" name="status" value="cancelled">
                                    <button type="submit" class="btn btn-danger" onclick="return confirm('Sunteți sigur că doriți să anulați acest task?');">
                                        <i class="fas fa-times"></i> Anulează Task
                                    </button>
                                </form>
                            <?php endif; ?>
                            
                            <?php if ($task['status'] === 'completed' && ($task['created_by'] == $user_id || $user_role === 'admin')): ?>
                                <form method="POST" action="update_task_status.php" style="display: inline;">
                                    <input type="hidden" name="task_id" value="<?php echo $task_id; ?>">
                                    <input type="hidden" name="status" value="in_progress">
                                    <button type="submit" class="btn btn-secondary">
                                        <i class="fas fa-undo"></i> Redeschide Task
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="card-body">
                        <div class="task-details">
                            <div class="task-info">
                                <h3>Informații Task</h3>
                                
                                <div class="info-item">
                                    <div class="info-label">Status:</div>
                                    <div class="info-value">
                                        <span class="status status-<?php echo $task['status']; ?>">
                                            <?php 
                                                echo $task['status'] === 'new' ? 'Nou' : 
                                                    ($task['status'] === 'in_progress' ? 'În lucru' : 
                                                    ($task['status'] === 'completed' ? 'Finalizat' : 'Anulat'));
                                            ?>
                                        </span>
                                    </div>
                                </div>
                                
                                <div class="info-item">
                                    <div class="info-label">Prioritate:</div>
                                    <div class="info-value">
                                        <span class="priority-indicator priority-<?php echo $task['priority']; ?>"></span>
                                        <?php 
                                            echo $task['priority'] === 'high' ? 'Ridicată' : 
                                                ($task['priority'] === 'medium' ? 'Medie' : 'Scăzută');
                                        ?>
                                    </div>
                                </div>
                                
                                <div class="info-item">
                                    <div class="info-label">Termen limită:</div>
                                    <div class="info-value">
                                        <?php if (!empty($task['due_date'])): ?>
                                            <span class="due-date <?php echo $is_overdue ? 'overdue' : ($is_due_today ? 'today' : ''); ?>">
                                                <?php echo $due_date; ?>
                                                <?php if ($is_overdue): ?>
                                                    <i class="fas fa-exclamation-circle" title="Întârziat"></i>
                                                <?php elseif ($is_due_today): ?>
                                                    <i class="fas fa-clock" title="Astăzi"></i>
                                                <?php endif; ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">Fără termen</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <div class="info-item">
                                    <div class="info-label">Asignat către:</div>
                                    <div class="info-value">
                                        <?php echo $task['assigned_first_name'] . ' ' . $task['assigned_last_name']; ?>
                                        <?php if ($task['assigned_to'] == $user_id): ?>
                                            <span class="badge badge-primary">Tu</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <div class="info-item">
                                    <div class="info-label">Creat de:</div>
                                    <div class="info-value">
                                        <?php echo $task['creator_first_name'] . ' ' . $task['creator_last_name']; ?>
                                        <?php if ($task['created_by'] == $user_id): ?>
                                            <span class="badge badge-primary">Tu</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <div class="info-item">
                                    <div class="info-label">Data creării:</div>
                                    <div class="info-value"><?php echo $created_at; ?></div>
                                </div>
                                
                                <div class="info-item">
                                    <div class="info-label">Ultima actualizare:</div>
                                    <div class="info-value"><?php echo $updated_at; ?></div>
                                </div>
                            </div>
                            
                            <div class="client-info">
                                <h3>Informații Client</h3>
                                
                                <?php if (!empty($task['client_id']) && !empty($task['client_name'])): ?>
                                    <div class="info-item">
                                        <div class="info-label">Nume client:</div>
                                        <div class="info-value">
                                            <a href="view_client.php?id=<?php echo $task['client_id']; ?>">
                                                <?php echo htmlspecialchars($task['client_name']); ?>
                                            </a>
                                        </div>
                                    </div>
                                <?php elseif (!empty($task['client_name'])): ?>
                                    <div class="info-item">
                                        <div class="info-label">Nume client:</div>
                                        <div class="info-value"><?php echo htmlspecialchars($task['client_name']); ?></div>
                                    </div>
                                <?php else: ?>
                                    <div class="info-item">
                                        <div class="info-value text-muted">Nu există informații despre client</div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="task-description">
                            <h3>Descriere</h3>
                            <div><?php echo nl2br(htmlspecialchars($task['description'])); ?></div>
                        </div>
                        
                        <?php if (count($images) > 0): ?>
                        <div class="reference-images">
                            <h3>Imagini de referință</h3>
                            <div class="image-gallery">
                                <?php foreach ($images as $image): ?>
                                    <div class="image-item">
                                        <img src="<?php echo $image['image_path']; ?>" alt="Imagine referință" onclick="openImageModal('<?php echo $image['image_path']; ?>', '<?php echo htmlspecialchars($image['description'] ?: 'Imagine referință'); ?>')">
                                        <?php if (!empty($image['description'])): ?>
                                            <div class="image-caption"><?php echo htmlspecialchars($image['description']); ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <div class="comments-section">
                            <h3>Comentarii</h3>
                            
                            <div class="comment-list">
                                <?php if (count($comments) > 0): ?>
                                    <?php foreach ($comments as $comment): ?>
                                        <div class="comment-item">
                                            <div class="comment-header">
                                                <img src="<?php echo !empty($comment['profile_image']) ? 'uploads/profiles/' . $comment['profile_image'] : 'images/default-profile.png'; ?>" alt="Avatar" class="comment-user-avatar">
                                                <div class="comment-user-info">
                                                    <div class="comment-user-name">
                                                        <?php echo $comment['first_name'] . ' ' . $comment['last_name']; ?>
                                                        <?php if ($comment['user_id'] == $user_id): ?>
                                                            <span class="badge badge-primary">Tu</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="comment-date"><?php echo date('d.m.Y H:i', strtotime($comment['created_at'])); ?></div>
                                                </div>
                                            </div>
                                            <div class="comment-content">
                                                <?php echo nl2br(htmlspecialchars($comment['comment'])); ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p class="text-muted">Nu există comentarii pentru acest task.</p>
                                <?php endif; ?>
                            </div>
                            
                            <div class="comment-form">
                                <h4>Adaugă un comentariu</h4>
                                <form method="POST" action="">
                                    <input type="hidden" name="action" value="add_comment">
                                    <div class="form-group">
                                        <textarea name="comment" placeholder="Scrie un comentariu..." required></textarea>
                                    </div>
                                    <div class="form-actions">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-paper-plane"></i> Trimite
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Image Modal -->
    <div id="imageModal" class="modal">
        <span class="modal-close">&times;</span>
        <div class="modal-content">
            <img id="modalImage" class="modal-image" src="/placeholder.svg" alt="Imagine mărită">
            <div id="modalCaption" class="modal-caption"></div>
        </div>
    </div>

    <script src="js/script.js"></script>
    <script>
        // Image modal functionality
        function openImageModal(imgSrc, caption) {
            const modal = document.getElementById('imageModal');
            const modalImg = document.getElementById('modalImage');
            const modalCaption = document.getElementById('modalCaption');
            
            modal.style.display = "block";
            modalImg.src = imgSrc;
            modalCaption.textContent = caption;
        }
        
        // Close modal when clicking on X
        document.querySelector('.modal-close').addEventListener('click', function() {
            document.getElementById('imageModal').style.display = "none";
        });
        
        // Close modal when clicking outside the image
        window.addEventListener('click', function(event) {
            const modal = document.getElementById('imageModal');
            if (event.target === modal) {
                modal.style.display = "none";
            }
        });
    </script>
</body>
</html>
