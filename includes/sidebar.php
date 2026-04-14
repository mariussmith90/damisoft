<?php
// Include settings if not already included
if (!defined('APP_NAME')) {
    include_once 'includes/load_settings.php';
}
?>
<div class="sidebar">
    <div class="sidebar-header">
        <img src="<?php echo !empty(COMPANY_LOGO) ? COMPANY_LOGO : 'images/logo.png'; ?>" alt="<?php echo APP_NAME; ?> Logo" class="logo">
        <h2><?php echo APP_NAME; ?></h2>
    </div>
    
    <div class="sidebar-menu">
        <ul>
            <li class="<?php echo basename($_SERVER['PHP_SELF']) === 'index.php' ? 'active' : ''; ?>">
                <a href="index.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
            </li>
            
            <li class="<?php echo basename($_SERVER['PHP_SELF']) === 'worksheets.php' ? 'active' : ''; ?>">
                <a href="worksheets.php"><i class="fas fa-file-alt"></i> Fișe de lucru</a>
            </li>
            
            <li class="<?php echo basename($_SERVER['PHP_SELF']) === 'tasks.php' ? 'active' : ''; ?>">
                <a href="tasks.php"><i class="fas fa-tasks"></i> Task-uri</a>
            </li>
            
            <li class="<?php echo basename($_SERVER['PHP_SELF']) === 'clients.php' ? 'active' : ''; ?>">
                <a href="clients.php"><i class="fas fa-users"></i> Clienți</a>
            </li>
            
            <li class="<?php echo basename($_SERVER['PHP_SELF']) === 'materials.php' ? 'active' : ''; ?>">
                <a href="materials.php"><i class="fas fa-box"></i> Materiale</a>
            </li>
            
            <li class="<?php echo basename($_SERVER['PHP_SELF']) === 'products.php' ? 'active' : ''; ?>">
                <a href="products.php"><i class="fas fa-cube"></i> Produse</a>
            </li>
            
            <?php if ($_SESSION['user_role'] === 'admin'): ?>
            <li class="<?php echo basename($_SERVER['PHP_SELF']) === 'users.php' ? 'active' : ''; ?>">
                <a href="users.php"><i class="fas fa-user-cog"></i> Utilizatori</a>
            </li>
            
            <li class="<?php echo basename($_SERVER['PHP_SELF']) === 'settings.php' ? 'active' : ''; ?>">
                <a href="settings.php"><i class="fas fa-cogs"></i> Setări</a>
            </li>
            <?php endif; ?>
            
            <li class="<?php echo basename($_SERVER['PHP_SELF']) === 'profile.php' ? 'active' : ''; ?>">
                <a href="profile.php"><i class="fas fa-user"></i> Profil</a>
            </li>
        </ul>
    </div>
    
    <div class="sidebar-footer">
        <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Deconectare</a>
    </div>
</div>
