<?php
// Function to load all settings from database
function load_settings($conn) {
    $settings = [];
    
    $stmt = $conn->prepare("SELECT setting_key, setting_value FROM settings");
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
    
    return $settings;
}

// Load settings
$app_settings = load_settings($conn);

// Define constants for commonly used settings
define('APP_NAME', $app_settings['app_name'] ?? 'DamisSoft');
define('COMPANY_NAME', $app_settings['company_name'] ?? 'Damis Media');
define('COMPANY_ADDRESS', $app_settings['company_address'] ?? 'Strada Exemplu, Nr. 123, Localitatea, Județul');
define('COMPANY_PHONE', $app_settings['company_phone'] ?? '0123 456 789');
define('COMPANY_EMAIL', $app_settings['company_email'] ?? 'contact@damismedia.ro');
define('COMPANY_WEBSITE', $app_settings['company_website'] ?? 'www.damismedia.ro');
define('COMPANY_CUI', $app_settings['company_cui'] ?? 'RO12345678');
define('COMPANY_REG_NO', $app_settings['company_reg_no'] ?? 'J12/123/2020');
define('COMPANY_LOGO', $app_settings['company_logo'] ?? '');

// Load custom CSS
$custom_css = '';
$stmt = $conn->prepare("SELECT css_content FROM custom_css WHERE is_active = 1");
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows > 0) {
    $custom_css = $result->fetch_assoc()['css_content'];
}
?>
