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
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port = 465;
        
        // Additional settings for better deliverability
        $mail->SMTPOptions = array(
            'ssl' => array(
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            )
        );
        
        // Set timeout to 60 seconds
        $mail->Timeout = 60;
        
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
        
        // Send email
        if (!$mail->send()) {
            error_log("Email sending failed: " . $mail->ErrorInfo);
            throw new Exception("Failed to send email: " . $mail->ErrorInfo);
        }
        
        error_log("Email sent successfully to: " . $to);
        return true;
    } catch (Exception $e) {
        error_log("Email sending failed with exception: " . $e->getMessage());
        error_log("PHPMailer Error Info: " . $mail->ErrorInfo);
        return false;
    }
}

// Check if user is logged in and is an admin
if (!isset($_SESSION['login_id']) || $_SESSION['user_type'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// Get count of pending queries
$query_count_sql = "SELECT COUNT(*) as pending_count FROM user_queries WHERE status = 'pending'";
$query_count_result = $conn->query($query_count_sql);
$pending_queries = 0;
if ($query_count_result && $row = $query_count_result->fetch_assoc()) {
    $pending_queries = $row['pending_count'];
}

// Create staff invites table if it doesn't exist
$create_table_sql = "CREATE TABLE IF NOT EXISTS tbl_staff_invites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) NOT NULL,
    token VARCHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    is_used TINYINT(1) DEFAULT 0,
    created_by_admin_id INT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by_admin_id) REFERENCES tbl_login(login_id)
)";

if (!$conn->query($create_table_sql)) {
    $_SESSION['error_message'] = "Error creating staff invites table: " . $conn->error;
}

// Handle staff status updates (Activate/Deactivate for accepted staff)
if (isset($_POST['action']) && isset($_POST['staff_id'])) {
    $staff_id = $_POST['staff_id'];
    $action = $_POST['action'];

    // Check if the action is for query management staff
    if ($action === 'assign' || $action === 'remove' || $action === 'reactivate') {
        try {
            // Start transaction
            $conn->begin_transaction();
            
            // Get admin_id from tbl_admin using login_id
            $stmt = $conn->prepare("SELECT admin_id FROM tbl_admin WHERE login_id = ?");
            $stmt->bind_param("i", $_SESSION['login_id']);
            $stmt->execute();
            $admin_result = $stmt->get_result();
            
            if ($admin_row = $admin_result->fetch_assoc()) {
                $admin_id = $admin_row['admin_id'];
                
                if ($action === 'assign') {
                    // First deactivate any currently active staff assignments
                    $stmt = $conn->prepare("UPDATE staff_query_manager SET is_active = 0 WHERE is_active = 1");
                    $stmt->execute();
                    
                    // Get the staff_id from tbl_staff using login_id
                    $stmt = $conn->prepare("SELECT staff_id, first_name FROM tbl_staff WHERE login_id = ?");
                    $stmt->bind_param("i", $staff_id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    
                    if ($row = $result->fetch_assoc()) {
                        $actual_staff_id = $row['staff_id'];
                        
                        // Insert new staff assignment
                        $stmt = $conn->prepare("INSERT INTO staff_query_manager (staff_id, assigned_by_admin_id, assigned_at, is_active) 
                                               VALUES (?, ?, CURRENT_TIMESTAMP, 1)");
                        $stmt->bind_param("ii", $actual_staff_id, $admin_id);
                        $stmt->execute();
                        
                        // Get the assigned staff details for logging
                        $stmt = $conn->prepare("SELECT CONCAT(s.first_name, ' ', s.last_name) as full_name, l.email 
                                               FROM tbl_staff s 
                                               JOIN tbl_login l ON s.login_id = l.login_id 
                                               WHERE s.staff_id = ?");
                        $stmt->bind_param("i", $actual_staff_id);
                        $stmt->execute();
                        $staff_details = $stmt->get_result()->fetch_assoc();
                        
                        // Insert into admin log
                        $action_type = "ASSIGN_QUERY_MANAGER";
                        $table_name = "staff_query_manager";
                        $record_id = $actual_staff_id;
                        $action_details = sprintf(
                            "Assigned staff member %s (%s) as query manager. Assignment made by admin ID: %d",
                            $staff_details['full_name'],
                            $staff_details['email'],
                            $admin_id
                        );
                        
                        $stmt = $conn->prepare("INSERT INTO tbl_admin_log (admin_id, action_type, table_name, record_id, action_details, created_at) 
                                               VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)");
                        $stmt->bind_param("issis", $admin_id, $action_type, $table_name, $record_id, $action_details);
                        $stmt->execute();
                        
                        $_SESSION['success_message'] = "Staff member successfully assigned as query manager.";
                    } else {
                        throw new Exception("Invalid staff member selected. No matching record found in tbl_staff.");
                    }
                } 
                elseif ($action === 'remove') {
                    // Get staff details before deactivating
                    $stmt = $conn->prepare("SELECT CONCAT(s.first_name, ' ', s.last_name) as full_name, l.email 
                                          FROM tbl_staff s 
                                          JOIN tbl_login l ON s.login_id = l.login_id 
                                          WHERE s.staff_id = ?");
                    $stmt->bind_param("i", $staff_id);
                    $stmt->execute();
                    $staff_details = $stmt->get_result()->fetch_assoc();
                    
                    // Deactivate the staff assignment
                    $stmt = $conn->prepare("UPDATE staff_query_manager SET is_active = 0 WHERE staff_id = ? AND is_active = 1");
                    $stmt->bind_param("i", $staff_id);
                    $stmt->execute();
                    
                    if ($stmt->affected_rows > 0) {
                        // Log the removal action
                        $action_type = "REMOVE_QUERY_MANAGER";
                        $table_name = "staff_query_manager";
                        $record_id = $staff_id;
                        $action_details = sprintf(
                            "Removed staff member %s (%s) from query management. Action by admin ID: %d",
                            $staff_details['full_name'],
                            $staff_details['email'],
                            $admin_id
                        );
                        
                        $stmt = $conn->prepare("INSERT INTO tbl_admin_log (admin_id, action_type, table_name, record_id, action_details, created_at) 
                                               VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)");
                        $stmt->bind_param("issis", $admin_id, $action_type, $table_name, $record_id, $action_details);
                        $stmt->execute();
                        
                        $_SESSION['success_message'] = "Staff member successfully removed from query management.";
                    } else {
                        throw new Exception("Staff member is not currently assigned or already removed.");
                    }
                }
                elseif ($action === 'reactivate') {
                    // First deactivate any currently active staff assignments
                    $stmt = $conn->prepare("UPDATE staff_query_manager SET is_active = 0 WHERE is_active = 1");
                    $stmt->execute();
                    
                    // Get staff details before reactivating
                    $stmt = $conn->prepare("SELECT CONCAT(s.first_name, ' ', s.last_name) as full_name, l.email 
                                          FROM tbl_staff s 
                                          JOIN tbl_login l ON s.login_id = l.login_id 
                                          WHERE s.staff_id = ?");
                    $stmt->bind_param("i", $staff_id);
                    $stmt->execute();
                    $staff_details = $stmt->get_result()->fetch_assoc();
                    
                    // Reactivate the staff assignment
                    $stmt = $conn->prepare("UPDATE staff_query_manager SET is_active = 1 WHERE staff_id = ?");
                    $stmt->bind_param("i", $staff_id);
                    $stmt->execute();
                    
                    if ($stmt->affected_rows > 0) {
                        // Log the reactivation action
                        $action_type = "REACTIVATE_QUERY_MANAGER";
                        $table_name = "staff_query_manager";
                        $record_id = $staff_id;
                        $action_details = sprintf(
                            "Reactivated staff member %s (%s) as query manager. Action by admin ID: %d",
                            $staff_details['full_name'],
                            $staff_details['email'],
                            $admin_id
                        );
                        
                        $stmt = $conn->prepare("INSERT INTO tbl_admin_log (admin_id, action_type, table_name, record_id, action_details, created_at) 
                                               VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)");
                        $stmt->bind_param("issis", $admin_id, $action_type, $table_name, $record_id, $action_details);
                        $stmt->execute();
                        
                        $_SESSION['success_message'] = "Staff member successfully reactivated as query manager.";
                    } else {
                        throw new Exception("Failed to reactivate staff member.");
                    }
                }
                
                // Commit transaction
                $conn->commit();
            } else {
                throw new Exception("Admin record not found. Please make sure you are logged in as an admin.");
            }
        } catch (Exception $e) {
            // Rollback transaction on error
            $conn->rollback();
            $_SESSION['error_message'] = "Operation failed. Error: " . $e->getMessage();
        }
        
        header("Location: staff_management.php");
        exit();
    }

    // Check if the action is activate or deactivate
    if ($action === 'activate' || $action === 'deactivate') {
        // Determine the new value for is_active (1 for activate, 0 for deactivate)
        $new_is_active = ($action === 'activate') ? 1 : 0;

        // Get staff email before updating status
        $get_email_sql = "SELECT l.email, s.first_name, s.last_name 
                         FROM tbl_login l 
                         JOIN tbl_staff s ON l.login_id = s.login_id 
                         WHERE l.login_id = ?";
        $stmt_email = $conn->prepare($get_email_sql);
        $stmt_email->bind_param("i", $staff_id);
        $stmt_email->execute();
        $email_result = $stmt_email->get_result();
        $staff_info = $email_result->fetch_assoc();
        $stmt_email->close();

        // Update the is_active column in tbl_login for staff with 'accepted' status in tbl_staff
        $sql = "UPDATE tbl_login l JOIN tbl_staff s ON l.login_id = s.login_id SET l.is_active = ? WHERE l.login_id = ? AND l.user_type = 'staff' AND s.status = 'accepted'";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $new_is_active, $staff_id);

        if ($stmt->execute()) {
            // Check if any rows were affected to confirm the staff was accepted
            if ($stmt->affected_rows > 0) {
                $_SESSION['success_message'] = "Staff account has been " . $action . "d successfully.";
                
                // Send email notification if account is deactivated
                if ($action === 'deactivate' && isset($staff_info['email'])) {
                    $subject = "Account Deactivation Notice - Leaf and Roots";
                    $email_message = "
                    <html>
                    <head>
                        <style>
                            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                            .header { background-color: #dc3545; color: white; padding: 20px; text-align: center; }
                            .content { padding: 20px; background-color: #f8f9fa; }
                            .footer { text-align: center; padding: 20px; font-size: 12px; color: #666; }
                        </style>
                    </head>
                    <body>
                        <div class='container'>
                            <div class='header'>
                                <h2>Leaf and Roots</h2>
                            </div>
                            <div class='content'>
                                <h3>Account Deactivation Notice</h3>
                                <p>Dear " . htmlspecialchars($staff_info['first_name'] . ' ' . $staff_info['last_name']) . ",</p>
                                <p>This email is to inform you that your staff account at Leaf and Roots has been deactivated.</p>
                                <p>If you believe this is an error or if you have any questions, please contact the administrator immediately.</p>
                                <p>Best regards,<br>
                                <strong>Leaf and Roots Team</strong></p>
                            </div>
                            <div class='footer'>
                                <p>This is an automated message. Please do not reply to this email.</p>
                            </div>
                        </div>
                    </body>
                    </html>";

                    if (sendEmailNotification($staff_info['email'], $subject, $email_message)) {
                        $_SESSION['success_message'] .= " A notification email has been sent to the staff member.";
                    } else {
                        $_SESSION['error_message'] = "Account deactivated but failed to send notification email.";
                    }
                }
            } else {
                $_SESSION['error_message'] = "Error updating staff status: Staff account not found or not in 'accepted' status.";
            }
        } else {
            $_SESSION['error_message'] = "Error updating staff status: " . $stmt->error;
        }
        $stmt->close();
    }

    header("Location: staff_management.php");
    exit();
}

// Handle staff invite
if (isset($_POST['invite_staff'])) {
    $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
    
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        // Check if email already exists
        $check_sql = "SELECT email FROM tbl_login WHERE email = ?";
        $stmt = $conn->prepare($check_sql);
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $_SESSION['error_message'] = "This email is already registered.";
        } else {
            // Generate secure token
            $token = bin2hex(random_bytes(32));
            $expires_at = date("Y-m-d H:i:s", strtotime("+24 hours"));
            
            // Store invite in database
            $sql = "INSERT INTO tbl_staff_invites (email, token, expires_at, created_by_admin_id) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssi", $email, $token, $expires_at, $_SESSION['login_id']);
            
            if ($stmt->execute()) {
                // Generate signup URL
                $signup_url = "http://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']) . "/staff_signup.php?token=" . $token;
                
                // Prepare email content
                $subject = "Staff Account Invitation - Leaf and Roots";
                $email_message = "
                <html>
                <head>
                    <style>
                        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                        .header { background-color: #198754; color: white; padding: 20px; text-align: center; }
                        .content { padding: 20px; background-color: #f8f9fa; }
                        .button { display: inline-block; padding: 12px 24px; background-color: #198754; color: white; text-decoration: none; border-radius: 5px; margin: 20px 0; }
                        .footer { text-align: center; padding: 20px; font-size: 12px; color: #666; }
                    </style>
                </head>
                <body>
                    <div class='container'>
                        <div class='header'>
                            <h2>Leaf and Roots</h2>
                        </div>
                        <div class='content'>
                            <h3>Staff Account Invitation</h3>
                            <p>Hello,</p>
                            <p>You have been invited to join Leaf and Roots as a staff member.</p>
                            <p>Click the button below to create your account (valid for 24 hours):</p>
                            <p style='text-align: center;'>
                                <a href='" . $signup_url . "' class='button'>Create Account</a>
                            </p>
                            <p>Or copy and paste this link into your browser:</p>
                            <p style='word-break: break-all;'>" . $signup_url . "</p>
                            <p>If you did not request this invitation, please ignore this email.</p>
                            <p>Best regards,<br>
                            <strong>Leaf and Roots Team</strong></p>
                        </div>
                        <div class='footer'>
                            <p>This is an automated message. Please do not reply to this email.</p>
                        </div>
                    </div>
                </body>
                </html>";
                
                if (sendEmailNotification($email, $subject, $email_message)) {
                    $_SESSION['success_message'] = "Invitation sent successfully to " . $email;
                } else {
                    $_SESSION['error_message'] = "Error sending invitation email. Please check the error logs for details.";
                }
            } else {
                $_SESSION['error_message'] = "Error creating invitation: " . $stmt->error;
            }
            $stmt->close();
        }
    } else {
        $_SESSION['error_message'] = "Invalid email address.";
    }
    
    header("Location: staff_management.php");
    exit();
}

// Handle Accept/Reject actions for pending staff
if (isset($_POST['pending_action']) && isset($_POST['pending_staff_id'])) {
    $staff_id = $_POST['pending_staff_id'];
    $action = $_POST['pending_action'];

    if ($action === 'accept_staff') {
        // Begin transaction for acceptance
        $conn->begin_transaction();
        try {
            // Update status in tbl_staff to 'accepted'
            $sql_staff = "UPDATE tbl_staff SET status = 'accepted' WHERE login_id = ?";
            $stmt_staff = $conn->prepare($sql_staff);
            if ($stmt_staff === false) { throw new Exception("MySQL prepare error (accept staff - tbl_staff): " . $conn->error); }
            $stmt_staff->bind_param("i", $staff_id);
            if (!$stmt_staff->execute()) { throw new Exception("Error accepting staff (tbl_staff): " . $stmt_staff->error); }

            // Update is_active in tbl_login to 1
            $sql_login = "UPDATE tbl_login SET is_active = 1 WHERE login_id = ?";
            $stmt_login = $conn->prepare($sql_login);
            if ($stmt_login === false) { throw new Exception("MySQL prepare error (accept staff - tbl_login): " . $conn->error); }
            $stmt_login->bind_param("i", $staff_id);
            if (!$stmt_login->execute()) { throw new Exception("Error accepting staff (tbl_login): " . $stmt_login->error); }

            // Commit transaction
            $conn->commit();
            $_SESSION['success_message'] = "Staff account accepted and activated successfully.";
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['error_message'] = "Error accepting staff: " . $e->getMessage();
        } finally {
            if (isset($stmt_staff)) $stmt_staff->close();
            if (isset($stmt_login)) $stmt_login->close();
        }

    } elseif ($action === 'reject_staff') {
        // Begin transaction for rejection
        $conn->begin_transaction();
        try {
            // Update status in tbl_staff to 'rejected'
            $sql_staff = "UPDATE tbl_staff SET status = 'rejected' WHERE login_id = ?";
            $stmt_staff = $conn->prepare($sql_staff);
            if ($stmt_staff === false) { throw new Exception("MySQL prepare error (reject staff - tbl_staff): " . $conn->error); }
            $stmt_staff->bind_param("i", $staff_id);
            if (!$stmt_staff->execute()) { throw new Exception("Error rejecting staff (tbl_staff): " . $stmt_staff->error); }

            // Update is_active in tbl_login to 0
            $sql_login = "UPDATE tbl_login SET is_active = 0 WHERE login_id = ?";
            $stmt_login = $conn->prepare($sql_login);
            if ($stmt_login === false) { throw new Exception("MySQL prepare error (reject staff - tbl_login): " . $conn->error); }
            $stmt_login->bind_param("i", $staff_id);
             if (!$stmt_login->execute()) { throw new Exception("Error rejecting staff (tbl_login): " . $stmt_login->error); }

            // Commit transaction
            $conn->commit();
            $_SESSION['success_message'] = "Staff account rejected and deactivated.";
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['error_message'] = "Error rejecting staff: " . $e->getMessage();
        } finally {
            if (isset($stmt_staff)) $stmt_staff->close();
            if (isset($stmt_login)) $stmt_login->close();
        }
    }

    header("Location: staff_management.php");
    exit();
}

// Fetch all ACCEPTED staff members for Activate/Deactivate section
$sql = "SELECT l.login_id, l.email, l.is_active, l.created_at, s.first_name, s.last_name, s.phone_number
        FROM tbl_login l
        JOIN tbl_staff s ON l.login_id = s.login_id
        WHERE l.user_type = 'staff' AND s.status = 'accepted'
        ORDER BY l.created_at DESC";
$result = $conn->query($sql);

// Fetch PENDING staff members for Accept/Reject section
$pending_sql = "SELECT l.login_id, l.email, l.created_at, s.first_name, s.last_name, s.phone_number, s.status
                FROM tbl_login l
                JOIN tbl_staff s ON l.login_id = s.login_id
                WHERE l.user_type = 'staff' AND s.status = 'pending'
                ORDER BY l.created_at DESC";
$pending_result = $conn->query($pending_sql);

// Fetch pending invites
$invites_sql = "SELECT * FROM tbl_staff_invites WHERE is_used = 0 AND expires_at > NOW() ORDER BY created_at DESC";
$invites_result = $conn->query($invites_sql);

// Get current assigned staff
$stmt = $conn->prepare("SELECT s.staff_id, CONCAT(s.first_name, ' ', s.last_name) as full_name, l.email, sqm.assigned_at 
                        FROM staff_query_manager sqm 
                        JOIN tbl_staff s ON sqm.staff_id = s.staff_id 
                        JOIN tbl_login l ON s.login_id = l.login_id
                        WHERE sqm.is_active = 1 
                        ORDER BY sqm.assigned_at DESC LIMIT 1");
$stmt->execute();
$current_staff = $stmt->get_result()->fetch_assoc();

// Get all accepted & active staff
$stmt = $conn->prepare("SELECT s.login_id, s.staff_id, CONCAT(s.first_name, ' ', s.last_name) as full_name, l.email 
                        FROM tbl_staff s 
                        JOIN tbl_login l ON s.login_id = l.login_id 
                        WHERE s.status = 'accepted' AND l.is_active = 1");
$stmt->execute();
$all_staff = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Fetch query management history
$history_sql = "SELECT sqm.staff_id, sqm.assigned_at, sqm.is_active, s.first_name, s.last_name, l.email, a.full_name as assigned_by
                FROM staff_query_manager sqm
                LEFT JOIN tbl_staff s ON sqm.staff_id = s.staff_id
                LEFT JOIN tbl_login l ON s.login_id = l.login_id
                LEFT JOIN tbl_admin a ON sqm.assigned_by_admin_id = a.admin_id
                ORDER BY sqm.assigned_at DESC";
$history_result = $conn->query($history_sql);

// Determine active section
$section = isset($_GET['section']) ? $_GET['section'] : 'staff';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Management - Leaf and Roots</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- SweetAlert2 -->
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #00a859;
            --secondary-color: #e8f5e9;
            --dark-color: #1a1a1a;
            --light-color: #f8f9fa;
            --success-color: #00a859;
            --warning-color: #ff9800;
            --danger-color: #f44336;
        }
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f0f2f5;
        }
        .sidebar {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            width: 16.6667%;
            min-width: 200px;
            max-width: 260px;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.05);
            border-right: 1px solid rgba(0, 0, 0, 0.05);
            z-index: 1040;
            overflow-y: auto;
        }
        .sidebar-header {
            display: none;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1rem;
        }
        .hamburger {
            display: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--primary-color);
            padding: 8px 10px;
            border-radius: 8px;
            transition: background 0.2s ease;
        }
        .hamburger:hover { background: #f3f6f4; }
        .sidebar .nav-link {
            color: var(--dark-color);
            margin: 8px 0;
            border-radius: 10px;
            transition: all 0.3s ease;
            position: relative;
            display: flex;
            align-items: center;
        }
        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            background-color: var(--secondary-color);
            color: var(--primary-color);
        }
        .sidebar .nav-link i {
            width: 24px;
            text-align: center;
        }
        .main-content {
            background-color: #f0f2f5;
            margin-left: 16.6667%;
            min-height: 100vh;
            transition: margin-left 0.3s;
        }
        
        @media (max-width: 991.98px) {
            .sidebar {
                position: static;
                width: 100%;
                min-width: unset;
                max-width: unset;
                height: auto;
                position: relative;
            }
            .main-content {
                margin-left: 0;
            }
            .sidebar-header { 
                display: flex; 
                padding: 1rem 1rem 0;
            }
            .hamburger { 
                display: block; 
            }
            .sidebar .nav.flex-column { 
                display: none; 
                padding: 0 1rem;
            }
            .sidebar .nav.flex-column.mobile-show { 
                display: flex !important; 
            }
            .logout-container { 
                display: none; 
                position: static; 
                padding: 1rem;
                margin-top: 0;
            }
            .logout-container.mobile-show { 
                display: block !important; 
            }
            .sidebar-dropdown-menu {
                position: static;
                box-shadow: none;
                border: none;
                padding-left: 1.5rem;
            }
            .mb-4.d-flex.align-items-center.justify-content-center { display: none !important; }
            .mb-0.text-center { display: none !important; }
        }

        .card {
            border: 1px solid #e0e0e0;
            border-radius: 14px;
            background: #f8f9fa;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            transition: box-shadow 0.3s, transform 0.3s;
        }
        .card:hover {
            box-shadow: 0 8px 24px rgba(0,0,0,0.10);
            transform: translateY(-2px) scale(1.01);
        }
        .card-header {
            background: none;
            color: var(--primary-color);
            font-weight: 600;
            font-size: 1.15rem;
            border-bottom: 1px solid #e0e0e0;
            border-radius: 14px 14px 0 0 !important;
            padding: 1rem 1.5rem;
        }
        .card-body {
            padding: 1.5rem;
            border-radius: 0 0 14px 14px;
            background: #f8f9fa;
        }
        .sidebar-dropdown-menu {
            display: none;
            background: #fff;
            border-radius: 10px;
            z-index: 2000;
            padding: 0.5rem 0;
            margin: 0 0 10px 0;
            border: 1px solid #e0e0e0;
            box-shadow: 0 4px 16px rgba(0,0,0,0.10);
            position: static;
        }
        .sidebar-dropdown-menu.show {
            display: block;
        }
        .sidebar-dropdown-menu .dropdown-item {
            display: flex;
            align-items: center;
            padding: 8px 22px;
            color: #1a1a1a;
            text-decoration: none;
            font-size: 0.95rem;
            border-radius: 0;
            transition: background 0.2s;
            background: none;
            margin: 0;
        }
        .sidebar-dropdown-menu .dropdown-item:hover {
            background: #e8f5e9;
            color: #00a859;
        }
        .prune-dropdown-parent, .project-dropdown-parent {
            position: relative;
        }
        .prune-dropdown-parent .nav-link, .project-dropdown-parent .nav-link {
            margin-bottom: 0;
        }
        /* Logout button styles */
        .logout-container {
            position: absolute;
            bottom: 20px;
            left: 0;
            right: 0;
            padding: 0 1.5rem;
            margin-top: auto;
        }

        @media (max-width: 991.98px) {
            .logout-container {
                position: static;
                padding: 1rem;
            }
        }

        .logout-btn {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            background: linear-gradient(145deg, #ff4d4d, #dc3545);
            color: white;
            border-radius: 12px;
            text-decoration: none;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 15px rgba(220, 53, 69, 0.2);
        }

        .logout-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(220, 53, 69, 0.3);
            color: white;
        }

        .logout-btn i {
            margin-right: 10px;
            transition: transform 0.3s ease;
        }

        .logout-btn:hover i {
            transform: translateX(-4px) rotate(-180deg);
        }

        .logout-btn .btn-text {
            font-weight: 500;
            letter-spacing: 0.5px;
        }

        /* Add pulse animation */
        @keyframes pulse {
            0% {
                box-shadow: 0 4px 15px rgba(220, 53, 69, 0.2);
            }
            50% {
                box-shadow: 0 4px 25px rgba(220, 53, 69, 0.4);
            }
            100% {
                box-shadow: 0 4px 15px rgba(220, 53, 69, 0.2);
            }
        }

        .logout-btn:active {
            transform: scale(0.95);
            animation: pulse 0.3s ease-in-out;
        }

        /* Notification Badge Styles */
        .notification-badge {
            font-size: 0.7rem;
            padding: 0.25rem 0.5rem;
            font-weight: 600;
            animation: badge-pulse 2s infinite;
            box-shadow: 0 0 0 rgba(220, 53, 69, 0.4);
        }

        @keyframes badge-pulse {
            0% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0.4); }
            70% { box-shadow: 0 0 0 10px rgba(220, 53, 69, 0); }
            100% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0); }
        }

        .nav-link .notification-badge {
            transition: all 0.3s ease;
        }

        .nav-link:hover .notification-badge {
            transform: scale(1.1);
        }

        /* Mobile menu overlay */
        .mobile-menu-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1039;
        }
        .mobile-menu-overlay.show {
            display: block;
        }

        .search-box {
            position: relative;
        }
        .search-box .form-control {
            padding-right: 35px;
            border-radius: 20px;
            border: 1px solid #e0e0e0;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
            transition: all 0.3s ease;
        }
        .search-box .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 2px 8px rgba(0,168,89,0.1);
        }
        .search-box button {
            opacity: 0.6;
            transition: opacity 0.3s ease;
        }
        .search-box button:hover {
            opacity: 1;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Mobile Menu Overlay -->
            <div class="mobile-menu-overlay" id="mobileMenuOverlay"></div>
            
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 px-0 sidebar">
                <div class="p-4">
                    <div class="sidebar-header">
                        <div class="d-flex align-items-center">
                            <div style="background:#fff; border-radius:12px; box-shadow:0 2px 8px rgba(0,0,0,0.08); padding:12px 18px; display:flex; flex-direction:column; align-items:center; min-width:90px;">
                                <span style="font-size:1.5rem; font-weight:700; color:var(--primary-color); line-height:1;">leaf</span>
                                <span style="font-size:1.1rem; font-weight:700; color:var(--primary-color); line-height:1;">
                                    <span style="font-size:0.9rem; font-weight:600;">&amp;</span> root
                                </span>
                            </div>
                        </div>
                        <div class="hamburger" id="staffHamburger" aria-label="Toggle navigation" tabindex="0">
                            <i class="fas fa-bars"></i>
                        </div>
                    </div>
                    <div class="mb-4 d-none d-lg-flex align-items-center justify-content-center">
                        <div style="background:#fff; border-radius:12px; box-shadow:0 2px 8px rgba(0,0,0,0.08); padding:12px 18px; display:flex; flex-direction:column; align-items:center; min-width:90px;">
                            <span style="font-size:1.5rem; font-weight:700; color:var(--primary-color); line-height:1;">leaf</span>
                            <span style="font-size:1.1rem; font-weight:700; color:var(--primary-color); line-height:1;">
                                <span style="font-size:0.9rem; font-weight:600;">&amp;</span> root
                            </span>
                        </div>
                    </div>
                    <h4 class="mb-0 text-center d-none d-lg-block" style="font-weight:700; color:var(--primary-color); letter-spacing:1px;">Leaf and Roots</h4>
                    <ul class="nav flex-column" id="staffSidebarNav">
                        <li class="nav-item">
                            <a class="nav-link" href="admindashboard.php"><i class="fas fa-home me-2"></i>Dashboard</a>
                        </li>
                        <li class="nav-item prune-dropdown-parent">
                            <a class="nav-link<?php echo ($section == 'staff') ? ' active' : ''; ?>" href="prune_manager.php" id="pruneManagerLink" aria-haspopup="true" aria-expanded="false" tabindex="0">
                                <i class="fas fa-scissors me-2"></i>Prune Manager
                            </a>
                            <div class="sidebar-dropdown-menu" id="pruneDropdownMenu">
                                <a href="prune_manager.php?section=plant" class="dropdown-item<?php echo ($section == 'plant') ? ' active' : ''; ?>" role="menuitem" tabindex="0"><i class="fas fa-seedling me-2"></i>Plant Management</a>
                                <a href="prune_manager.php?section=category" class="dropdown-item<?php echo ($section == 'category') ? ' active' : ''; ?>" role="menuitem" tabindex="0"><i class="fas fa-tag me-2"></i>Category Management</a>
                                <a href="staff_management.php?section=staff" class="dropdown-item<?php echo ($section == 'staff') ? ' active' : ''; ?>" role="menuitem" tabindex="0"><i class="fas fa-user-friends me-2"></i>Staff Management</a>
                            </div>
                        </li>
                        <li class="nav-item project-dropdown-parent">
                            <a class="nav-link" href="#" id="projectManagerLink" aria-haspopup="true" aria-expanded="false" tabindex="0">
                                <i class="fas fa-project-diagram me-2"></i>Projects
                            </a>
                            <div class="sidebar-dropdown-menu" id="projectDropdownMenu" role="menu" aria-label="Project Submenu">
                                <a href="manage_project.php" class="dropdown-item" role="menuitem" tabindex="0"><i class="fas fa-tasks me-2"></i>Manage Projects</a>
                            </div>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="query_manager.php">
                                <i class="fas fa-message me-2"></i>User queries
                                <?php if ($pending_queries > 0): ?>
                                    <span class="badge bg-danger rounded-pill ms-2 notification-badge"><?php echo $pending_queries; ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="reports.php"><i class="fas fa-chart-bar me-2"></i>Reports</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="settings.php"><i class="fas fa-cog me-2"></i>Settings</a>
                        </li>
                    </ul>
                    <div class="logout-container" id="staffLogoutContainer">
                        <a href="logout.php" class="logout-btn">
                            <i class="fas fa-sign-out-alt"></i>
                            <span class="btn-text">Logout</span>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 main-content">
                <div class="p-4">
                    <div class="text-center mb-4">
                        <h2 style="font-weight:700; color:var(--primary-color); font-size:2.2rem; letter-spacing:0.5px; text-shadow:0 2px 8px rgba(0,168,89,0.08);">
                            <i class="fas fa-users"></i> Staff Management
                        </h2>
                        <div style="width:80px; height:4px; background:linear-gradient(90deg, var(--primary-color), #81c784); border-radius:2px; margin:16px auto 0 auto;"></div>
                    </div>

                    <?php if (isset($_SESSION['success_message'])): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <?php if (isset($_SESSION['error_message'])): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <!-- Invite Staff -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="fas fa-user-plus me-2"></i>Invite New Staff Member</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" class="row g-3">
                                <div class="col-md-8">
                                    <input type="email" class="form-control" name="email" placeholder="Enter email address" required>
                                </div>
                                <div class="col-md-4">
                                    <button type="submit" name="invite_staff" class="btn btn-success w-100">
                                        <i class="fas fa-paper-plane me-2"></i>Send Invite
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Pending Invites -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="fas fa-clock me-2"></i>Pending Invitations</h5>
                        </div>
                        <div class="card-body">
                            <?php if ($invites_result->num_rows > 0): ?>
                                <?php while ($invite = $invites_result->fetch_assoc()): ?>
                                    <div class="bg-light rounded shadow-sm p-3 mb-3 w-100 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 gap-sm-3">
                                        <div class="flex-fill">
                                            <div class="fw-semibold" style="word-break:break-all;font-size:1.08rem;"> <?php echo htmlspecialchars($invite['email']); ?> </div>
                                            <div class="small text-muted mt-1"><i class="fas fa-clock text-warning me-1"></i>Expires: <?php echo date('M d, Y H:i', strtotime($invite['expires_at'])); ?></div>
                                        </div>
                                        <span class="badge bg-warning align-self-start align-self-sm-center" style="font-size: 0.98rem; padding: 0.55em 1.2em; border-radius: 20px; white-space:nowrap;">Pending</span>
                                    </div>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <p class="text-muted text-center">No pending invitations</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Pending Staff -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="fas fa-user-clock me-2"></i>Pending Staff Applications</h5>
                        </div>
                        <div class="card-body">
                            <?php if ($pending_result->num_rows > 0): ?>
                                <?php while ($staff = $pending_result->fetch_assoc()): ?>
                                    <div class="border rounded p-3 mb-3">
                                        <div class="d-flex justify-content-between">
                                            <div>
                                                <h6><?php echo htmlspecialchars($staff['first_name'] . ' ' . $staff['last_name']); ?></h6>
                                                <small><?php echo htmlspecialchars($staff['email']); ?> | <?php echo htmlspecialchars($staff['phone_number']); ?></small>
                                            </div>
                                            <div>
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="pending_staff_id" value="<?php echo $staff['login_id']; ?>">
                                                    <input type="hidden" name="pending_action" value="accept_staff">
                                                    <button type="submit" class="btn btn-success btn-sm">Accept</button>
                                                </form>
                                                <form method="POST" class="d-inline ms-1">
                                                    <input type="hidden" name="pending_staff_id" value="<?php echo $staff['login_id']; ?>">
                                                    <input type="hidden" name="pending_action" value="reject_staff">
                                                    <button type="submit" class="btn btn-danger btn-sm">Reject</button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <p class="text-muted text-center">No pending applications</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Query Manager Assignment -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="fas fa-user-tie me-2"></i>Query Manager</h5>
                        </div>
                        <div class="card-body">
                            <?php if ($current_staff): ?>
                                <div class="alert alert-success">
                                    <strong>Assigned:</strong> <?php echo htmlspecialchars($current_staff['full_name']); ?> 
                                    <small class="d-block">(<?php echo htmlspecialchars($current_staff['email']); ?>)</small>
                                    <form method="POST" class="mt-2">
                                        <input type="hidden" name="action" value="remove">
                                        <input type="hidden" name="staff_id" value="<?php echo $current_staff['staff_id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">Remove</button>
                                    </form>
                                </div>
                            <?php else: ?>
                                <p class="text-muted">No staff assigned.</p>
                            <?php endif; ?>

                            <form method="POST" class="mt-3">
                                <div class="row g-3">
                                    <div class="col-md-8">
                                        <select name="staff_id" class="form-select" required>
                                            <option value="">Select Staff</option>
                                            <?php foreach ($all_staff as $s): ?>
                                                <option value="<?php echo $s['login_id']; ?>">
                                                    <?php echo htmlspecialchars($s['full_name']); ?> (<?php echo htmlspecialchars($s['email']); ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <input type="hidden" name="action" value="assign">
                                        <button type="submit" class="btn btn-primary w-100">Assign</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- History -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="fas fa-history me-2"></i>Assignment History</h5>
                        </div>
                        <div class="card-body">
                            <?php if ($history_result->num_rows > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-sm">
                                        <thead>
                                            <tr>
                                                <th>Staff</th>
                                                <th>Assigned By</th>
                                                <th>Date</th>
                                                <th>Status</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php while ($h = $history_result->fetch_assoc()): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($h['first_name'] . ' ' . $h['last_name']); ?></td>
                                                    <td><?php echo htmlspecialchars($h['assigned_by']); ?></td>
                                                    <td><?php echo date('M d, Y', strtotime($h['assigned_at'])); ?></td>
                                                    <td>
                                                        <span class="badge <?php echo $h['is_active'] ? 'bg-success' : 'bg-secondary'; ?>">
                                                            <?php echo $h['is_active'] ? 'Active' : 'Inactive'; ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <?php if (!$h['is_active']): ?>
                                                            <form method="POST" class="d-inline">
                                                                <input type="hidden" name="action" value="reactivate">
                                                                <input type="hidden" name="staff_id" value="<?php echo $h['staff_id']; ?>">
                                                                <button type="submit" class="btn btn-sm btn-success">Reactivate</button>
                                                            </form>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <p class="text-muted text-center">No history</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Staff List -->
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><i class="fas fa-users me-2"></i>Staff Members</h5>
                            <div class="search-box" style="width: 280px;">
                                <input type="text" class="form-control" id="staffSearch" placeholder="Search staff...">
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="row" id="staffList">
                                <?php if ($result->num_rows > 0): ?>
                                    <?php while ($staff = $result->fetch_assoc()): ?>
                                        <div class="col-md-6 col-lg-4 mb-3 staff-card">
                                            <div class="card h-100">
                                                <div class="card-body text-center">
                                                    <div class="avatar mb-3">
                                                        <i class="fas fa-user-circle fa-3x text-success"></i>
                                                    </div>
                                                    <h6 class="mb-1"><?php echo htmlspecialchars($staff['first_name'] . ' ' . $staff['last_name']); ?></h6>
                                                    <small class="text-muted d-block"><?php echo htmlspecialchars($staff['email']); ?></small>
                                                    <small class="text-muted d-block"><?php echo htmlspecialchars($staff['phone_number']); ?></small>
                                                    <span class="badge mt-2 <?php echo $staff['is_active'] ? 'bg-success' : 'bg-danger'; ?>">
                                                        <?php echo $staff['is_active'] ? 'Active' : 'Inactive'; ?>
                                                    </span>
                                                    <div class="mt-3">
                                                        <form method="POST">
                                                            <input type="hidden" name="staff_id" value="<?php echo $staff['login_id']; ?>">
                                                            <input type="hidden" name="action" value="<?php echo $staff['is_active'] ? 'deactivate' : 'activate'; ?>">
                                                            <button type="submit" class="btn btn-sm <?php echo $staff['is_active'] ? 'btn-danger' : 'btn-success'; ?>">
                                                                <?php echo $staff['is_active'] ? 'Deactivate' : 'Activate'; ?>
                                                            </button>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <p class="text-center text-muted">No staff members found.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const pruneLink = document.getElementById('pruneManagerLink');
            const pruneDropdown = document.getElementById('pruneDropdownMenu');
            const projectLink = document.getElementById('projectManagerLink');
            const projectDropdown = document.getElementById('projectDropdownMenu');
            const hamburger = document.getElementById('staffHamburger');
            const sidebarNav = document.getElementById('staffSidebarNav');
            const logoutContainer = document.getElementById('staffLogoutContainer');
            const mobileOverlay = document.getElementById('mobileMenuOverlay');
            const isMobile = window.innerWidth < 992;

            // Mobile menu toggle function
            function toggleMobileMenu() {
                const isActive = sidebarNav.classList.contains('mobile-show');
                
                if (isActive) {
                    sidebarNav.classList.remove('mobile-show');
                    logoutContainer.classList.remove('mobile-show');
                    mobileOverlay.classList.remove('show');
                    document.body.style.overflow = '';
                } else {
                    sidebarNav.classList.add('mobile-show');
                    logoutContainer.classList.add('mobile-show');
                    mobileOverlay.classList.add('show');
                    document.body.style.overflow = 'hidden';
                }
            }

            // Close mobile menu when clicking overlay
            if (mobileOverlay) {
                mobileOverlay.addEventListener('click', function() {
                    toggleMobileMenu();
                });
            }

            // Prune dropdown functionality
            if (pruneLink && pruneDropdown) {
                pruneLink.addEventListener('click', function(e) {
                    if (isMobile) {
                        e.preventDefault();
                        pruneDropdown.classList.toggle('show');
                    }
                });
            }

            // Project dropdown functionality
            if (projectLink && projectDropdown) {
                projectLink.addEventListener('click', function(e) {
                    if (isMobile) {
                        e.preventDefault();
                        projectDropdown.classList.toggle('show');
                    }
                });
            }

            // Hamburger menu functionality
            if (hamburger && sidebarNav && logoutContainer) {
                hamburger.addEventListener('click', function(e) {
                    e.stopPropagation();
                    toggleMobileMenu();
                });
                
                hamburger.addEventListener('keypress', function(e) { 
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        toggleMobileMenu();
                    }
                });
            }

            // Close dropdowns when clicking outside on mobile
            document.addEventListener('click', function(e) {
                if (isMobile) {
                    if (!pruneLink.contains(e.target) && !pruneDropdown.contains(e.target)) {
                        pruneDropdown.classList.remove('show');
                    }
                    if (!projectLink.contains(e.target) && !projectDropdown.contains(e.target)) {
                        projectDropdown.classList.remove('show');
                    }
                }
            });

            // Staff Search
            const searchInput = document.getElementById('staffSearch');
            const staffCards = document.querySelectorAll('.staff-card');
            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    const term = this.value.toLowerCase();
                    staffCards.forEach(card => {
                        const text = card.textContent.toLowerCase();
                        card.style.display = text.includes(term) ? '' : 'none';
                    });
                });
            }

            // Confirmation dialogs
            document.querySelectorAll('form').forEach(form => {
                form.addEventListener('submit', async function(e) {
                    const action = this.querySelector('[name="action"]')?.value;
                    const pending = this.querySelector('[name="pending_action"]')?.value;

                    if (['activate', 'deactivate', 'assign', 'remove', 'reactivate', 'accept_staff', 'reject_staff'].includes(action || pending)) {
                        e.preventDefault();
                        const result = await Swal.fire({
                            title: 'Are you sure?',
                            text: 'This action cannot be undone.',
                            icon: 'warning',
                            showCancelButton: true,
                            confirmButtonColor: '#3085d6',
                            cancelButtonColor: '#d33'
                        });
                        if (result.isConfirmed) this.submit();
                    }
                });
            });

            // Handle window resize
            window.addEventListener('resize', function() {
                if (window.innerWidth >= 992) {
                    // On desktop, ensure mobile menu is closed
                    sidebarNav.classList.remove('mobile-show');
                    logoutContainer.classList.remove('mobile-show');
                    mobileOverlay.classList.remove('show');
                    document.body.style.overflow = '';
                }
            });
        });
    </script>
</body>
</html>