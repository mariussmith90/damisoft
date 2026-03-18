<?php
// Include settings
include_once 'includes/load_settings.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? $page_title : 'DamiSoft'; ?></title>
    <!-- Favicon -->
    <link rel="icon" href="images/logo.png" type="image/png">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="css/style.css">
    <!-- Print CSS -->
    <link rel="stylesheet" href="css/print.css" media="print">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <?php if (isset($additional_css)): ?>
        <?php foreach ($additional_css as $css): ?>
            <link rel="stylesheet" href="<?php echo $css; ?>">
        <?php endforeach; ?>
    <?php endif; ?>
    
    <?php if (!empty($custom_css)): ?>
    <style>
        <?php echo $custom_css; ?>
    </style>
    <?php endif; ?>
    
    <style>
        :root {
            --primary-color: <?php echo $app_settings['primary_color'] ?? '#3498db'; ?>;
            --primary-dark: <?php echo adjustBrightness($app_settings['primary_color'] ?? '#3498db', -20); ?>;
            --secondary-color: <?php echo $app_settings['secondary_color'] ?? '#2c3e50'; ?>;
            --sidebar-width: <?php echo ($app_settings['sidebar_width'] ?? '250') . 'px'; ?>;
        }
        
        <?php if (!empty($app_settings['company_logo'])): ?>
        .sidebar-header .logo {
            content: url('<?php echo $app_settings['company_logo']; ?>');
            width: auto;
            height: 80px;
            object-fit: contain;
        }
        <?php endif; ?>
    </style>
</head>
<body>
    <div class="container">
        <!-- Sidebar will be included separately -->
        <div class="main-content">
            <div class="header">
                <!-- Add the menu toggle button for mobile at the beginning of the header content -->
                <button class="menu-toggle">
                    <i class="fas fa-bars"></i>
                </button>
                <!-- Mobile menu toggle button will be added via JavaScript -->
                <h1><?php echo isset($page_title) ? $page_title : 'Dashboard'; ?></h1>
                <div class="user-info">
                    <?php if(isset($_SESSION['user_id'])): ?>
                        <?php 
                        $user_id = $_SESSION['user_id'];
                        $profile_query = "SELECT profile_image FROM users WHERE id = ?";
                        $stmt = $conn->prepare($profile_query);
                        $stmt->bind_param("i", $user_id);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $user = $result->fetch_assoc();
                        
                        $profile_image = 'images/default-profile.png';
                        if($user && !empty($user['profile_image'])) {
                            $profile_image = $user['profile_image'];
                        }
                        ?>
                        <img src="<?php echo $profile_image; ?>" alt="Profile" class="profile-pic">
                        <span><?php echo $_SESSION['username']; ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <!-- Main content will be added here -->

<?php
// Helper function to adjust color brightness
function adjustBrightness($hex, $steps) {
    // Steps should be between -255 and 255. Negative = darker, positive = lighter
    $steps = max(-255, min(255, $steps));

    // Format the hex color string
    $hex = str_replace('#', '', $hex);
    if (strlen($hex) == 3) {
        $hex = str_repeat(substr($hex, 0, 1), 2) . str_repeat(substr($hex, 1, 1), 2) . str_repeat(substr($hex, 2, 1), 2);
    }

    // Get decimal values
    $r = hexdec(substr($hex, 0, 2));
    $g = hexdec(substr($hex, 2, 2));
    $b = hexdec(substr($hex, 4, 2));

    // Adjust
    $r = max(0, min(255, $r + $steps));
    $g = max(0, min(255, $g + $steps));
    $b = max(0, min(255, $b + $steps));

    // Convert back to hex
    $r_hex = str_pad(dechex($r), 2, '0', STR_PAD_LEFT);
    $g_hex = str_pad(dechex($g), 2, '0', STR_PAD_LEFT);
    $b_hex = str_pad(dechex($b), 2, '0', STR_PAD_LEFT);

    return '#' . $r_hex . $g_hex . $b_hex;
}
?>
