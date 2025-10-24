<?php
// Start the session
session_start();

// Include database connection
include 'database-connection.php';

// Get login_id from session
$login_id = $_SESSION['login_id'] ?? null;

if ($login_id) {
    // Get the actual admin_id from tbl_admin using login_id
    $admin_stmt = $conn->prepare("SELECT admin_id FROM tbl_admin WHERE login_id = ?");
    $admin_stmt->bind_param("i", $login_id);
    $admin_stmt->execute();
    $result = $admin_stmt->get_result();
    $admin_data = $result->fetch_assoc();
    $admin_stmt->close();

    if ($admin_data) {
        $admin_id = $admin_data['admin_id'];
        
        // Get IP address
        $ip_address = $_SERVER['REMOTE_ADDR'];
        
        // Get location using ip-api.com (free service)
        $ip_info = @json_decode(file_get_contents("http://ip-api.com/json/{$ip_address}"), true);
        $location = ($ip_info && $ip_info['status'] === 'success') 
            ? "{$ip_info['city']}, {$ip_info['country']}" 
            : 'Unknown';

        // Prepare action details
        $action_details = "Admin logged out successfully. IP: {$ip_address} Location: {$location}";

        // Insert logout record into tbl_admin_log
        $log_stmt = $conn->prepare("INSERT INTO tbl_admin_log (admin_id, action_type, table_name, action_details) VALUES (?, 'logout', 'tbl_login', ?)");
        $log_stmt->bind_param("is", $admin_id, $action_details);
        $log_stmt->execute();
        $log_stmt->close();
    }
}

// Unset all session variables
$_SESSION = array();

// Destroy the session cookie
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time() - 3600, '/');
}

// Destroy the session
session_destroy();

// Redirect to login page
header("Location: login.php");
exit();
?>
