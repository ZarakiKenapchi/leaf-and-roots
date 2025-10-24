<?php
session_start();
include 'database-connection.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;
require 'vendor/autoload.php';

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

$message = '';
$error = '';

if (isset($_POST['test_email'])) {
    $test_email = $_POST['test_email'];
    
    $mail = new PHPMailer(true);
    try {
        // Enable debug output
        $mail->SMTPDebug = 2; // Enable verbose debug output
        $mail->Debugoutput = function($str, $level) {
            echo "<pre>PHPMailer Debug: $str</pre>";
        };
        
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'leafandroots743@gmail.com';
        $mail->Password = 'xvwo agbs leef czdj';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = 587;
        
        // Add timeout settings
        $mail->Timeout = 30;
        $mail->SMTPKeepAlive = true;

        $mail->setFrom('leafandroots743@gmail.com', 'Leaf and Roots Admin');
        $mail->addAddress($test_email);
        $mail->addReplyTo('leafandroots743@gmail.com', 'Information');

        $mail->isHTML(true);
        $mail->Subject = 'Test Email from Leaf and Roots';
        $mail->Body = '<h2>Test Email</h2><p>This is a test email to verify email functionality.</p><p>Time: ' . date('Y-m-d H:i:s') . '</p>';
        $mail->AltBody = 'This is a test email to verify email functionality. Time: ' . date('Y-m-d H:i:s');

        $mail->send();
        $message = "Test email sent successfully to: $test_email";
    } catch (Exception $e) {
        $error = "Email sending failed: " . $mail->ErrorInfo;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Test - Leaf and Roots</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body class="bg-light">
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h4><i class="fas fa-envelope me-2"></i>Email Test Tool</h4>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle me-2"></i><?php echo $message; ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($error): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                            </div>
                        <?php endif; ?>
                        
                        <div class="mb-4">
                            <h6>Current Admin Details:</h6>
                            <p><strong>Name:</strong> <?php echo htmlspecialchars($admin_details['full_name'] ?? 'N/A'); ?></p>
                            <p><strong>Email:</strong> <?php echo htmlspecialchars($admin_details['email'] ?? 'N/A'); ?></p>
                        </div>
                        
                        <form method="POST">
                            <div class="mb-3">
                                <label for="test_email" class="form-label">Test Email Address:</label>
                                <input type="email" class="form-control" id="test_email" name="test_email" 
                                       value="<?php echo htmlspecialchars($admin_details['email'] ?? ''); ?>" required>
                                <div class="form-text">Enter an email address to send a test email</div>
                            </div>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-paper-plane me-2"></i>Send Test Email
                            </button>
                            <a href="settings.php" class="btn btn-secondary ms-2">
                                <i class="fas fa-arrow-left me-2"></i>Back to Settings
                            </a>
                        </form>
                        
                        <div class="mt-4">
                            <h6>Troubleshooting Tips:</h6>
                            <ul>
                                <li>Check if the Gmail app password is correct</li>
                                <li>Ensure 2-factor authentication is enabled on the Gmail account</li>
                                <li>Check if "Less secure app access" is enabled (if not using app password)</li>
                                <li>Verify the email address is valid</li>
                                <li>Check server error logs for detailed error messages</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html> 