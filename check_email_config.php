<?php
session_start();
include 'database-connection.php';

// Check if user is logged in and is an admin
if (!isset($_SESSION['login_id']) || $_SESSION['user_type'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// Get admin details
$admin_id = $_SESSION['login_id'];
$stmt = $conn->prepare("
    SELECT a.*, l.email 
    FROM tbl_admin a 
    JOIN tbl_login l ON a.login_id = l.login_id 
    WHERE a.login_id = ?
");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$admin_details = $stmt->get_result()->fetch_assoc();
$stmt->close();

$issues = [];
$recommendations = [];

// Check if admin has an email address
if (empty($admin_details['email'])) {
    $issues[] = "No email address found for your account";
    $recommendations[] = "Update your profile with a valid email address";
} else {
    // Validate email format
    if (!filter_var($admin_details['email'], FILTER_VALIDATE_EMAIL)) {
        $issues[] = "Invalid email format: " . $admin_details['email'];
        $recommendations[] = "Update your email address to a valid format";
    }
}

// Check PHPMailer availability
if (!class_exists('PHPMailer\PHPMailer\PHPMailer')) {
    $issues[] = "PHPMailer library not found";
    $recommendations[] = "Run 'composer install' to install PHPMailer";
}

// Check if vendor/autoload.php exists
if (!file_exists('vendor/autoload.php')) {
    $issues[] = "Composer autoloader not found";
    $recommendations[] = "Run 'composer install' to install dependencies";
}

// Check SMTP settings
$smtp_settings = [
    'host' => 'smtp.gmail.com',
    'port' => 587,
    'username' => 'leafandroots743@gmail.com',
    'encryption' => 'STARTTLS'
];

// Check if we can connect to Gmail SMTP (basic check)
$connection_test = @fsockopen($smtp_settings['host'], $smtp_settings['port'], $errno, $errstr, 10);
if (!$connection_test) {
    $issues[] = "Cannot connect to Gmail SMTP server";
    $recommendations[] = "Check your internet connection and firewall settings";
} else {
    fclose($connection_test);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Configuration Check - Leaf and Roots</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body class="bg-light">
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-10">
                <div class="card">
                    <div class="card-header">
                        <h4><i class="fas fa-cog me-2"></i>Email Configuration Check</h4>
                    </div>
                    <div class="card-body">
                        <div class="mb-4">
                            <h6>Current Admin Details:</h6>
                            <p><strong>Name:</strong> <?php echo htmlspecialchars($admin_details['full_name'] ?? 'N/A'); ?></p>
                            <p><strong>Email:</strong> <?php echo htmlspecialchars($admin_details['email'] ?? 'N/A'); ?></p>
                        </div>
                        
                        <div class="mb-4">
                            <h6>SMTP Configuration:</h6>
                            <div class="table-responsive">
                                <table class="table table-sm">
                                    <tbody>
                                        <tr><td><strong>Host:</strong></td><td><?php echo $smtp_settings['host']; ?></td></tr>
                                        <tr><td><strong>Port:</strong></td><td><?php echo $smtp_settings['port']; ?></td></tr>
                                        <tr><td><strong>Username:</strong></td><td><?php echo $smtp_settings['username']; ?></td></tr>
                                        <tr><td><strong>Encryption:</strong></td><td><?php echo $smtp_settings['encryption']; ?></td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        
                        <?php if (!empty($issues)): ?>
                            <div class="alert alert-warning">
                                <h6><i class="fas fa-exclamation-triangle me-2"></i>Issues Found:</h6>
                                <ul class="mb-0">
                                    <?php foreach ($issues as $issue): ?>
                                        <li><?php echo htmlspecialchars($issue); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                            
                            <div class="alert alert-info">
                                <h6><i class="fas fa-lightbulb me-2"></i>Recommendations:</h6>
                                <ul class="mb-0">
                                    <?php foreach ($recommendations as $rec): ?>
                                        <li><?php echo htmlspecialchars($rec); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle me-2"></i>
                                <strong>Configuration looks good!</strong> No obvious issues found with your email setup.
                            </div>
                        <?php endif; ?>
                        
                        <div class="mt-4">
                            <h6>Gmail App Password Setup:</h6>
                            <div class="alert alert-secondary">
                                <ol>
                                    <li>Go to <a href="https://myaccount.google.com/security" target="_blank">Google Account Security</a></li>
                                    <li>Make sure <strong>2-Step Verification</strong> is enabled</li>
                                    <li>Click on <strong>App passwords</strong> (under 2-Step Verification)</li>
                                    <li>Select <strong>Mail</strong> as the app</li>
                                    <li>Select <strong>Other</strong> as the device and name it "Leaf and Roots"</li>
                                    <li>Click <strong>Generate</strong> and copy the 16-character password</li>
                                    <li>Replace the current password in your code with the new App Password</li>
                                </ol>
                            </div>
                        </div>
                        
                        <div class="mt-4">
                            <h6>Common Issues:</h6>
                            <ul>
                                <li><strong>Authentication failed:</strong> Usually means the app password is incorrect or expired</li>
                                <li><strong>Connection timeout:</strong> Check firewall settings or try a different network</li>
                                <li><strong>Email not received:</strong> Check spam folder and email address spelling</li>
                                <li><strong>SMTP error:</strong> Verify Gmail account settings and app password</li>
                            </ul>
                        </div>
                        
                        <div class="mt-4">
                            <a href="test_email.php" class="btn btn-primary">
                                <i class="fas fa-envelope me-2"></i>Test Email Sending
                            </a>
                            <a href="settings.php" class="btn btn-secondary ms-2">
                                <i class="fas fa-arrow-left me-2"></i>Back to Settings
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html> 