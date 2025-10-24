<?php
session_start();
include 'database-connection.php';

// Import PHPMailer classes
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

// Load Composer's autoloader
require 'vendor/autoload.php';

// Function to send email with PHPMailer
function sendEmailNotification($to, $subject, $message) {
    try {
        // Create a new PHPMailer instance
        $mail = new PHPMailer(true);

        // Enable verbose debug output
        $mail->SMTPDebug = SMTP::DEBUG_SERVER;
        $mail->Debugoutput = function($str, $level) {
            error_log("PHPMailer Debug: $str");
        };

        // Server settings
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'leafandroots743@gmail.com';
        $mail->Password = 'xuik pism rddd aguv';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS; // Changed to SMTPS
        $mail->Port = 465; // Changed to 465 for SMTPS

        // Additional settings for better deliverability
        $mail->SMTPOptions = array(
            'ssl' => array(
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            )
        );

        // Set timeout to 30 seconds
        $mail->Timeout = 30;

        // Recipients
        $mail->setFrom('leafandroots743@gmail.com', 'Leaf and Roots');
        $mail->addAddress($to);
        $mail->addReplyTo('leafandroots743@gmail.com', 'Leaf and Roots');

        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $message;
        $mail->AltBody = strip_tags($message);

        // Log attempt to send email
        error_log("Attempting to send email to: " . $to);

        // Send the email
        if (!$mail->send()) {
            error_log("Email sending failed: " . $mail->ErrorInfo);
            return false;
        }

        error_log("Email sent successfully to: " . $to);
        return true;
    } catch (Exception $e) {
        error_log("Email sending failed with exception: " . $e->getMessage());
        error_log("PHPMailer Error Info: " . $mail->ErrorInfo);
        return false;
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['query_id']) && isset($_POST['response'])) {
    $query_id = $_POST['query_id'];
    $response = trim($_POST['response']);
    
    if (!empty($response)) {
        // Get query details
        $stmt = $conn->prepare("SELECT * FROM user_queries WHERE query_id = ?");
        $stmt->bind_param("i", $query_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $query = $result->fetch_assoc();
        $stmt->close();
        
        if ($query) {
            // Update query with response
            $update_stmt = $conn->prepare("UPDATE user_queries SET response = ?, status = 'Resolved', responded_at = CURRENT_TIMESTAMP WHERE query_id = ?");
            $update_stmt->bind_param("si", $response, $query_id);
            
            if ($update_stmt->execute()) {
                // Prepare email content
                $to = $query['email'];
                $subject = "Response to Your Query - Leaf and Roots";
                
                $email_message = "
                <html>
                <head>
                    <style>
                        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                        .header { background-color: #228be6; color: white; padding: 20px; text-align: center; }
                        .content { padding: 20px; background-color: #f8f9fa; }
                        .query-details { background-color: white; padding: 15px; border-left: 4px solid #228be6; margin: 20px 0; }
                        .footer { text-align: center; padding: 20px; font-size: 12px; color: #666; }
                        .details-table { width: 100%; border-collapse: collapse; margin: 15px 0; }
                        .details-table td { padding: 8px; border-bottom: 1px solid #eee; }
                        .details-table td:first-child { font-weight: bold; width: 30%; }
                    </style>
                </head>
                <body>
                    <div class='container'>
                        <div class='header'>
                            <h2>Leaf and Roots</h2>
                        </div>
                        <div class='content'>
                            <h3>Dear " . htmlspecialchars($query['name']) . ",</h3>
                            <p>Thank you for reaching out to us. We appreciate your patience and are pleased to provide you with a response to your query.</p>
                            
                            <div class='query-details'>
                                <h4>Query Details</h4>
                                <table class='details-table'>
                                    <tr>
                                        <td>Query ID:</td>
                                        <td>#" . $query['query_id'] . "</td>
                                    </tr>
                                    <tr>
                                        <td>Submitted On:</td>
                                        <td>" . date('F j, Y, g:i a', strtotime($query['created_at'])) . "</td>
                                    </tr>
                                    <tr>
                                        <td>Subject:</td>
                                        <td>" . htmlspecialchars($query['subject']) . "</td>
                                    </tr>
                                </table>
                                
                                <h4>Your Message:</h4>
                                <p>" . nl2br(htmlspecialchars($query['message'])) . "</p>
                                
                                <h4>Our Response:</h4>
                                <p>" . nl2br(htmlspecialchars($response)) . "</p>
                            </div>
                            
                            <p>We hope this response addresses your query satisfactorily. If you have any further questions or need additional assistance, please don't hesitate to contact us again.</p>
                            
                            <p>Thank you for choosing Leaf and Roots.</p>
                            
                            <p>Best regards,<br>
                            <strong>Leaf and Roots Team</strong><br>
                            <small>Customer Support</small></p>
                        </div>
                        <div class='footer'>
                            <p>This is an automated message. Please do not reply to this email.</p>
                            <p>If you need to contact us, please visit our website or use our contact form.</p>
                        </div>
                    </div>
                </body>
                </html>";
                
                // Send email
                if (sendEmailNotification($to, $subject, $email_message)) {
                    $_SESSION['success'] = "Response sent successfully and email notification delivered!";
                } else {
                    $_SESSION['error'] = "Response saved but email notification failed to send. Please check your email configuration.";
                }
            } else {
                $_SESSION['error'] = "Failed to save response. Please try again.";
            }
            $update_stmt->close();
        } else {
            $_SESSION['error'] = "Query not found.";
        }
    } else {
        $_SESSION['error'] = "Response cannot be empty.";
    }
    
    // Redirect back to query manager
    header("Location: query_manager.php");
    exit();
}
?>
