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
    <!-- SweetAlert2 CSS -->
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
        }
        .sidebar .nav-link {
            color: var(--dark-color);
            margin: 8px 0;
            border-radius: 10px;
            transition: all 0.3s ease;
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
            }
            .main-content {
                margin-left: 0;
            }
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
            padding: 1.5rem 1.5rem 1.25rem 1.5rem;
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
            0% {
                box-shadow: 0 0 0 0 rgba(220, 53, 69, 0.4);
            }
            70% {
                box-shadow: 0 0 0 10px rgba(220, 53, 69, 0);
            }
            100% {
                box-shadow: 0 0 0 0 rgba(220, 53, 69, 0);
            }
        }

        .nav-link .notification-badge {
            transition: all 0.3s ease;
        }

        .nav-link:hover .notification-badge {
            transform: scale(1.1);
        }

        /* SweetAlert2 styles */
        .my-swal-popup {
            font-family: 'Poppins', sans-serif;
            border-radius: 15px;
        }
        .my-swal-title {
            font-weight: 600;
            font-size: 1.5rem;
        }
        .my-swal-content {
            font-size: 1.1rem;
        }
        .my-swal-confirm-button, .my-swal-cancel-button {
            padding: 12px 25px;
            font-size: 1rem;
            font-weight: 500;
            border-radius: 8px;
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

        /* Staff Assignment Section Styles */
        .staff-assignment-section .card {
            border: 1px solid #e0e0e0;
            border-radius: 14px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
            background: #fff;
        }

        .staff-assignment-section .card-title {
            color: var(--primary-color);
            font-weight: 600;
            font-size: 1.1rem;
            margin-bottom: 1rem;
        }

        .staff-info {
            background: #f8f9fa;
            padding: 12px 16px;
            border-radius: 8px;
            border-left: 3px solid var(--primary-color);
        }

        .staff-name {
            font-weight: 600;
            color: #2c3e50;
            font-size: 1.05rem;
            display: block;
            margin-bottom: 4px;
        }

        .staff-info small {
            display: block;
            color: #6c757d;
            margin-top: 4px;
        }

        .staff-info small i {
            width: 16px;
            color: #adb5bd;
        }

        .staff-assignment-form select.form-select {
            border-radius: 8px;
            border: 1.5px solid #e0e0e0;
            padding: 10px 14px;
            font-size: 0.95rem;
        }

        .staff-assignment-form select.form-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 2px 8px rgba(25, 135, 84, 0.10);
        }

        .staff-assignment-form label {
            color: #2c3e50;
            font-weight: 500;
            font-size: 0.95rem;
            margin-bottom: 8px;
        }

        @media (max-width: 991.98px) {
            .staff-assignment-section .row {
                gap: 1rem;
            }
            .staff-assignment-section .col-md-4 {
                width: 100%;
            }
        }

        /* Query Management History Styles */
        .table {
            margin-bottom: 0;
        }

        .table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #2c3e50;
            padding: 1rem;
        }

        .table td {
            padding: 1rem;
        }

        .table tbody tr {
            transition: all 0.3s ease;
        }

        .table tbody tr:hover {
            background-color: rgba(40, 167, 69, 0.05);
        }

        .table .badge {
            padding: 0.5em 0.8em;
            font-weight: 500;
            letter-spacing: 0.3px;
        }

        .table .btn-sm {
            padding: 0.4rem 0.8rem;
            font-size: 0.875rem;
            border-radius: 6px;
            transition: all 0.3s ease;
        }

        .table .btn-sm i {
            font-size: 0.8rem;
        }

        .table .btn-sm:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }

        .table-responsive {
            border-radius: 8px;
            border: 1px solid #e0e0e0;
        }

        .fw-medium {
            font-weight: 500;
        }

        @media (max-width: 768px) {
            .table td, .table th {
                white-space: nowrap;
            }
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 px-0 sidebar">
                <div class="p-4">
                    <div class="mb-4 d-flex align-items-center justify-content-center">
                        <div style="background:#fff; border-radius:12px; box-shadow:0 2px 8px rgba(0,0,0,0.08); padding:12px 18px; display:flex; flex-direction:column; align-items:center; min-width:90px;">
                            <span style="font-size:1.5rem; font-weight:700; color:var(--primary-color); line-height:1;">leaf</span>
                            <span style="font-size:1.1rem; font-weight:700; color:var(--primary-color); line-height:1;">
                                <span style="font-size:0.9rem; font-weight:600;">&amp;</span> root
                            </span>
                        </div>
                    </div>
                    <h4 class="mb-0 text-center" style="font-weight:700; color:var(--primary-color); letter-spacing:1px;">Leaf and Roots</h4>
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="admindashboard.php"><i class="fas fa-home me-2"></i>Dashboard</a>
                        </li>
                        <!-- <li class="nav-item">
                            <a class="nav-link" href="plant_add.php"><i class="fas fa-seedling me-2"></i>Plants</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="category add.php"><i class="fas fa-tag me-2"></i>Category</a>
                        </li> -->
                        <li class="nav-item prune-dropdown-parent">
                            <a class="nav-link active" href="#" id="pruneManagerLink" aria-haspopup="true" aria-expanded="false" tabindex="0">
                                <i class="fas fa-scissors me-2"></i>Prune Manager
                            </a>
                            <div class="sidebar-dropdown-menu" id="pruneDropdownMenu">
                                <a href="prune_manager.php?section=plant" class="dropdown-item" role="menuitem" tabindex="0">
                                    <i class="fas fa-seedling me-2"></i>Plant Management
                                </a>
                                <a href="prune_manager.php?section=category" class="dropdown-item" role="menuitem" tabindex="0">
                                    <i class="fas fa-tag me-2"></i>Category Management
                                </a>
                                <a href="staff_management.php?section=staff" class="dropdown-item active" role="menuitem" tabindex="0">
                                    <i class="fas fa-user-friends me-2"></i>Staff Management
                                </a>
                            </div>
                        </li>
                        <li class="nav-item project-dropdown-parent">
                            <a class="nav-link" href="#" id="projectManagerLink" aria-haspopup="true" aria-expanded="false" tabindex="0">
                                <i class="fas fa-project-diagram me-2"></i>Projects
                            </a>
                            <div class="sidebar-dropdown-menu" id="projectDropdownMenu" role="menu" aria-label="Project Submenu">
                                <!-- <a href="add_blog.php" class="dropdown-item" role="menuitem" tabindex="0">
                                    <i class="fas fa-plus me-2"></i>Add Project
                                </a> -->
                                <a href="manage_project.php" class="dropdown-item" role="menuitem" tabindex="0">
                                    <i class="fas fa-tasks me-2"></i>Manage Projects
                                </a>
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
                    <div class="logout-container">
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
                    <!-- Top Bar -->
                    <div class="mb-4"></div>
                    <div class="text-center mb-4">
                        <h2 style="font-weight:700; color:var(--primary-color); font-size:2.2rem; letter-spacing:0.5px; text-shadow:0 2px 8px rgba(0,168,89,0.08); display:inline-flex; align-items:center; gap:0.5rem;">
                            <i class="fas fa-users"></i> Staff Management
                        </h2>
                        <div style="width:80px; height:4px; background:linear-gradient(90deg, var(--primary-color), #81c784); border-radius:2px; margin:16px auto 0 auto;"></div>
                    </div>

                    <!-- Form Container -->
                    <div class="row justify-content-center">
                        <div class="form-container">
                            <?php if (isset($_SESSION['success_message'])): ?>
                                <div class="alert alert-success alert-dismissible fade show" role="alert">
                                    <?php 
                                    echo $_SESSION['success_message'];
                                    unset($_SESSION['success_message']);
                                    ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>
                            <?php endif; ?>

                            <?php if (isset($_SESSION['error_message'])): ?>
                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                    <?php 
                                    echo $_SESSION['error_message'];
                                    unset($_SESSION['error_message']);
                                    ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>
                            <?php endif; ?>

                            <!-- Invite Form -->
                            <div class="card mb-4">
                                <div class="card-header">
                                    <h5 class="mb-0"><i class="fas fa-user-plus me-2"></i>Invite New Staff Member</h5>
                                </div>
                                <div class="card-body">
                                    <form method="POST" class="row g-3 align-items-end">
                                        <div class="col-md-8">
                                            <label for="email" class="form-label">Email Address</label>
                                            <input type="email" class="form-control" id="email" name="email" 
                                                   placeholder="Enter staff member's email address" required>
                                        </div>
                                        <div class="col-md-4">
                                            <button type="submit" name="invite_staff" class="btn btn-success w-100">
                                                <i class="fas fa-paper-plane me-2"></i>
                                                Send Invitation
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
                                            <div class="invite-item" style="background: #f8f9fa; border-radius: 10px; padding: 1rem 1.2rem; margin-bottom: 1rem; box-shadow: 0 2px 8px rgba(25,135,84,0.06);">
                                                <div class="d-flex justify-content-between align-items-center">
                                                    <div>
                                                        <div class="invite-email mb-1">
                                                            <i class="fas fa-envelope text-success me-2"></i>
                                                            <span style="font-weight: 500; color: var(--primary-color);">Email sent to:</span>
                                                            <span class="text-dark" style="font-weight: 600; letter-spacing: 0.5px;"> <?php echo htmlspecialchars($invite['email']); ?></span>
                                                        </div>
                                                        <div class="invite-expiry">
                                                            <i class="fas fa-clock text-warning me-2"></i>
                                                            <span style="color: #6c757d;">Expires:</span> <?php echo date('M d, Y H:i', strtotime($invite['expires_at'])); ?>
                                                        </div>
                                                    </div>
                                                    <span class="badge bg-warning" style="font-size: 0.95rem; padding: 0.5em 1.1em; border-radius: 20px;">Pending</span>
                                                </div>
                                            </div>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <div class="text-center text-muted py-3">
                                            No pending invitations
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Pending Staff Accounts -->
                            <div class="card mb-4">
                                <div class="card-header">
                                    <h5 class="mb-0"><i class="fas fa-user-clock me-2"></i>Pending Staff Accounts</h5>
                                </div>
                                <div class="card-body">
                                    <?php if ($pending_result->num_rows > 0): ?>
                                        <?php while ($pending_staff = $pending_result->fetch_assoc()): ?>
                                            <div class="staff-item" style="background: #fff8e1; border-radius: 10px; padding: 1.2rem; margin-bottom: 1rem; box-shadow: 0 2px 8px rgba(0,0,0,0.06);">
                                                <div class="d-flex justify-content-between align-items-center">
                                                    <div>
                                                        <h6 class="mb-2"><?php echo htmlspecialchars($pending_staff['first_name'] . ' ' . $pending_staff['last_name']); ?></h6>
                                                        <p class="mb-1"><i class="fas fa-envelope text-success me-2"></i><?php echo htmlspecialchars($pending_staff['email']); ?></p>
                                                        <p class="mb-1"><i class="fas fa-phone text-success me-2"></i><?php echo htmlspecialchars($pending_staff['phone_number']); ?></p>
                                                        <p class="mb-0"><i class="fas fa-calendar text-success me-2"></i>Applied: <?php echo date('M d, Y', strtotime($pending_staff['created_at'])); ?></p>
                                                    </div>
                                                    <div class="d-flex flex-column align-items-end">
                                                        <span class="badge bg-warning mb-2" style="font-size: 0.95rem; padding: 0.5em 1.1em; border-radius: 20px;">Pending Review</span>
                                                        <div class="btn-group">
                                                            <form method="POST" class="me-2">
                                                                <input type="hidden" name="pending_staff_id" value="<?php echo $pending_staff['login_id']; ?>">
                                                                <input type="hidden" name="pending_action" value="accept_staff">
                                                                <button type="submit" class="btn btn-success">
                                                                    <i class="fas fa-check-circle me-1"></i>Accept
                                                                </button>
                                                            </form>
                                                            <form method="POST">
                                                                <input type="hidden" name="pending_staff_id" value="<?php echo $pending_staff['login_id']; ?>">
                                                                <input type="hidden" name="pending_action" value="reject_staff">
                                                                <button type="submit" class="btn btn-danger">
                                                                    <i class="fas fa-times-circle me-1"></i>Reject
                                                                </button>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <div class="text-center text-muted py-3">
                                            No pending staff accounts for review
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Staff Assignment Section -->
                            <?php
                            // Get current assigned staff
                            $stmt = $conn->prepare("SELECT s.staff_id, CONCAT(s.first_name, ' ', s.last_name) as first_name, l.email, sqm.assigned_at 
                                              FROM staff_query_manager sqm 
                                              JOIN tbl_staff s ON sqm.staff_id = s.staff_id 
                                              JOIN tbl_login l ON s.login_id = l.login_id
                                              WHERE sqm.is_active = 1 
                                              ORDER BY sqm.assigned_at DESC LIMIT 1");
                            $stmt->execute();
                            $current_staff = $stmt->get_result()->fetch_assoc();

                            // Get all staff members
                            $stmt = $conn->prepare("SELECT s.login_id, s.staff_id, CONCAT(s.first_name, ' ', s.last_name) as first_name, l.email 
                                              FROM tbl_staff s 
                                              JOIN tbl_login l ON s.login_id = l.login_id 
                                              WHERE s.status = 'accepted' AND l.is_active = 1");
                            $stmt->execute();
                            $all_staff = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

                            // Debug: Print staff members found
                            error_log("Number of staff members found: " . count($all_staff));
                            foreach ($all_staff as $staff) {
                                error_log("Staff member: login_id=" . $staff['login_id'] . ", staff_id=" . $staff['staff_id'] . ", name=" . $staff['first_name']);
                            }
                            ?>

                            <div class="staff-assignment-section mb-4">
                                <div class="card">
                                    <div class="card-body">
                                        <h5 class="card-title mb-3">
                                            <i class="fas fa-user-tie me-2"></i>Query Management Staff
                                        </h5>
                                        <div class="current-staff mb-3">
                                            <?php if ($current_staff): ?>
                                                <p class="mb-2"><strong>Currently Assigned:</strong></p>
                                                <div class="d-flex align-items-center justify-content-between">
                                                    <div class="staff-info">
                                                        <span class="staff-name"><?php echo htmlspecialchars($current_staff['first_name']); ?></span>
                                                        <small class="text-muted d-block">
                                                            <i class="fas fa-envelope me-1"></i><?php echo htmlspecialchars($current_staff['email']); ?>
                                                        </small>
                                                        <small class="text-muted d-block">
                                                            <i class="fas fa-clock me-1"></i>Assigned since: <?php echo date('M d, Y H:i', strtotime($current_staff['assigned_at'])); ?>
                                                        </small>
                                                    </div>
                                                    <form action="staff_management.php" method="POST" class="ms-3">
                                                        <input type="hidden" name="action" value="remove">
                                                        <input type="hidden" name="staff_id" value="<?php echo $current_staff['staff_id']; ?>">
                                                        <button type="submit" class="btn btn-danger remove-staff-btn">
                                                            <i class="fas fa-user-minus"></i> Remove Staff
                                                        </button>
                                                    </form>
                                                </div>
                                            <?php else: ?>
                                                <p class="text-muted mb-2">No staff currently assigned to manage queries.</p>
                                            <?php endif; ?>
                                        </div>

                                        <form action="staff_management.php" method="POST" class="staff-assignment-form">
                                            <div class="row align-items-end">
                                                <div class="col-md-8">
                                                    <label for="staff_id" class="form-label">Assign New Staff Member</label>
                                                    <select name="staff_id" id="staff_id" class="form-select" required>
                                                        <option value="">Select Staff Member</option>
                                                        <?php foreach ($all_staff as $staff): ?>
                                                            <option value="<?php echo $staff['login_id']; ?>"
                                                                <?php echo ($current_staff && $current_staff['staff_id'] == $staff['staff_id']) ? 'selected' : ''; ?>>
                                                                <?php echo htmlspecialchars($staff['first_name']); ?> (<?php echo htmlspecialchars($staff['email']); ?>)
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div class="col-md-4">
                                                    <input type="hidden" name="action" value="assign">
                                                    <button type="submit" class="btn btn-primary w-100">
                                                        <i class="fas fa-user-plus me-2"></i>Assign Staff
                                                    </button>
                                                </div>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>

                            <?php
                            // Fetch all staff query management history
                            $query_history_sql = "SELECT 
                                sqm.staff_id,
                                sqm.assigned_at,
                                sqm.is_active,
                                s.first_name,
                                s.last_name,
                                s.login_id,
                                l.email,
                                CONCAT(a.full_name) as assigned_by
                                FROM staff_query_manager sqm
                                LEFT JOIN tbl_staff s ON sqm.staff_id = s.staff_id
                                LEFT JOIN tbl_login l ON s.login_id = l.login_id
                                LEFT JOIN tbl_admin a ON sqm.assigned_by_admin_id = a.admin_id
                                ORDER BY sqm.assigned_at DESC";
                            $query_history_result = $conn->query($query_history_sql);
                            ?>

                            <!-- Query Management History -->
                            <div class="card mb-4">
                                <div class="card-header">
                                    <h5 class="mb-0">
                                        <i class="fas fa-history me-2"></i>Query Management History
                                    </h5>
                                </div>
                                <div class="card-body">
                                    <?php if ($query_history_result && $query_history_result->num_rows > 0): ?>
                                        <div class="table-responsive">
                                            <table class="table table-hover align-middle">
                                                <thead>
                                                    <tr>
                                                        <th>Staff Name</th>
                                                        <th>Email</th>
                                                        <th>Assigned By</th>
                                                        <th>Assigned Date</th>
                                                        <th>Status</th>
                                                        <th>Actions</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php while ($history = $query_history_result->fetch_assoc()): ?>
                                                        <tr>
                                                            <td>
                                                                <div class="d-flex align-items-center">
                                                                    <div class="staff-avatar-sm bg-light rounded-circle me-2 d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                                                                        <i class="fas fa-user-circle text-secondary"></i>
                                                                    </div>
                                                                    <span class="fw-medium">
                                                                        <?php echo htmlspecialchars($history['first_name'] . ' ' . $history['last_name']); ?>
                                                                    </span>
                                                                </div>
                                                            </td>
                                                            <td><?php echo htmlspecialchars($history['email']); ?></td>
                                                            <td><?php echo htmlspecialchars($history['assigned_by']); ?></td>
                                                            <td><?php echo date('M d, Y H:i', strtotime($history['assigned_at'])); ?></td>
                                                            <td>
                                                                <span class="badge <?php echo $history['is_active'] ? 'bg-success' : 'bg-secondary'; ?>">
                                                                    <?php echo $history['is_active'] ? 'Active' : 'Inactive'; ?>
                                                                </span>
                                                            </td>
                                                            <td>
                                                                <?php if ($history['is_active']): ?>
                                                                    <form action="staff_management.php" method="POST" class="d-inline-block">
                                                                        <input type="hidden" name="action" value="remove">
                                                                        <input type="hidden" name="staff_id" value="<?php echo $history['staff_id']; ?>">
                                                                        <button type="submit" class="btn btn-sm btn-danger">
                                                                            <i class="fas fa-user-minus me-1"></i>Remove
                                                                        </button>
                                                                    </form>
                                                                <?php else: ?>
                                                                    <form action="staff_management.php" method="POST" class="d-inline-block">
                                                                        <input type="hidden" name="action" value="reactivate">
                                                                        <input type="hidden" name="staff_id" value="<?php echo $history['staff_id']; ?>">
                                                                        <button type="submit" class="btn btn-sm btn-success">
                                                                            <i class="fas fa-user-plus me-1"></i>Reactivate
                                                                        </button>
                                                                    </form>
                                                                <?php endif; ?>
                                                            </td>
                                                        </tr>
                                                    <?php endwhile; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    <?php else: ?>
                                        <div class="text-center py-4">
                                            <i class="fas fa-history fa-3x text-muted mb-3"></i>
                                            <h5>No Query Management History</h5>
                                            <p class="text-muted">No staff members have been assigned to manage queries yet.</p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Staff List -->
                            <div class="card">
                                <div class="card-header d-flex justify-content-between align-items-center">
                                    <h5 class="mb-0"><i class="fas fa-users me-2"></i>Staff Members</h5>
                                    <div class="search-box" style="width: 300px;">
                                        <input type="text" class="form-control" id="searchInput" placeholder="Search staff members...">
                                    </div>
                                </div>
                                <div class="card-body">
                                    <div class="row" id="staffList">
                                        <?php if ($result->num_rows > 0): ?>
                                            <?php while ($staff = $result->fetch_assoc()): ?>
                                                <?php
                                                $is_active = $staff['is_active'];
                                                $status_class = ($is_active == 1) ? 'status-active' : 'status-inactive';
                                                $status_text = ($is_active == 1) ? 'Active' : 'Inactive';
                                                $action_text = ($is_active == 1) ? 'Deactivate' : 'Activate';
                                                $action_class = ($is_active == 1) ? 'btn-danger' : 'btn-success';
                                                $action_value = ($is_active == 1) ? 'deactivate' : 'activate';
                                                ?>
                                                <div class="col-md-6 col-lg-4 staff-item mb-4">
                                                    <div class="card h-100">
                                                        <div class="card-body">
                                                            <div class="d-flex justify-content-between align-items-start mb-3">
                                                                <div class="d-flex align-items-center">
                                                                    <div class="staff-avatar">
                                                                        <i class="fas fa-user"></i>
                                                                    </div>
                                                                    <div class="ms-3">
                                                                        <h5 class="staff-name mb-1"><?php echo htmlspecialchars($staff['first_name'] . ' ' . $staff['last_name']); ?></h5>
                                                                        <span class="status-badge <?php echo $status_class; ?>">
                                                                            <i class="fas <?php echo ($is_active == 1) ? 'fa-circle-check' : 'fa-circle-xmark'; ?> me-1"></i>
                                                                            <?php echo $status_text; ?>
                                                                        </span>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="staff-details">
                                                                <div class="staff-info-item">
                                                                    <i class="fas fa-envelope text-success"></i>
                                                                    <span><?php echo htmlspecialchars($staff['email']); ?></span>
                                                                </div>
                                                                <div class="staff-info-item">
                                                                    <i class="fas fa-phone text-success"></i>
                                                                    <span><?php echo htmlspecialchars($staff['phone_number']); ?></span>
                                                                </div>
                                                                <div class="staff-info-item">
                                                                    <i class="fas fa-calendar text-success"></i>
                                                                    <span>Joined: <?php echo date('M d, Y', strtotime($staff['created_at'])); ?></span>
                                                                </div>
                                                            </div>
                                                            <div class="text-center mt-3">
                                                                <form method="POST">
                                                                    <input type="hidden" name="staff_id" value="<?php echo $staff['login_id']; ?>">
                                                                    <input type="hidden" name="action" value="<?php echo $action_value; ?>">
                                                                    <button type="submit" class="btn <?php echo $action_class; ?> w-100">
                                                                        <i class="fas <?php echo ($is_active == 1) ? 'fa-user-slash' : 'fa-user-check'; ?> me-2"></i>
                                                                        <?php echo $action_text; ?>
                                                                    </button>
                                                                </form>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endwhile; ?>
                                        <?php else: ?>
                                            <div class="col-12">
                                                <div class="empty-state text-center py-5">
                                                    <i class="fas fa-users fa-3x text-muted mb-3"></i>
                                                    <h4>No Staff Members Found</h4>
                                                    <p class="text-muted">Start by inviting new staff members to your team.</p>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- SweetAlert2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Prune Manager dropdown logic
            const pruneLink = document.getElementById('pruneManagerLink');
            const pruneDropdown = document.getElementById('pruneDropdownMenu');

            if (pruneLink && pruneDropdown) {
                pruneLink.addEventListener('click', function(e) {
                    e.preventDefault();
                    pruneDropdown.classList.toggle('show');
                });
                
                // Close dropdown when clicking outside
                document.addEventListener('click', function(e) {
                    if (!pruneLink.contains(e.target) && !pruneDropdown.contains(e.target)) {
                        pruneDropdown.classList.remove('show');
                    }
                });
            }

            // Project dropdown logic
            const projectParent = document.querySelector('.project-dropdown-parent');
            const projectLink = document.getElementById('projectManagerLink');
            const projectDropdown = document.getElementById('projectDropdownMenu');

            if (projectParent && projectLink && projectDropdown) {
                projectLink.addEventListener('click', function(e) {
                    e.preventDefault();
                    projectParent.classList.toggle('open');
                    projectDropdown.classList.toggle('show');
                });
                
                document.addEventListener('click', function(e) {
                    if (!projectParent.contains(e.target)) {
                        projectParent.classList.remove('open');
                        projectDropdown.classList.remove('show');
                    }
                });
            }

            // Add confirmation logic for form submissions
            document.querySelectorAll('form').forEach(form => {
                form.addEventListener('submit', async function(e) {
                    const action = this.querySelector('input[name="action"]')?.value;
                    const pendingAction = this.querySelector('input[name="pending_action"]')?.value;
                    
                    if (action === 'deactivate' || action === 'activate' || action === 'remove' ||
                        pendingAction === 'accept_staff' || pendingAction === 'reject_staff') {
                        e.preventDefault();
                        
                        let title, text, icon, confirmButtonText, showCancelButton = true;
                        let confirmButtonColor = '#3085d6', cancelButtonColor = '#d33';
                        
                        if (action === 'deactivate') {
                            title = 'Deactivate Staff Account?';
                            text = 'This will prevent the staff member from accessing their account. They will be notified via email.';
                            icon = 'warning';
                            confirmButtonText = 'Yes, deactivate';
                            confirmButtonColor = '#d33';
                        } else if (action === 'activate') {
                            title = 'Activate Staff Account?';
                            text = 'This will grant the staff member access to their account.';
                            icon = 'question';
                            confirmButtonText = 'Yes, activate';
                            confirmButtonColor = '#28a745';
                        } else if (action === 'remove') {
                            title = 'Remove Query Manager?';
                            text = 'This will remove the staff member from query management duties.';
                            icon = 'warning';
                            confirmButtonText = 'Yes, remove';
                            confirmButtonColor = '#d33';
                        } else if (pendingAction === 'accept_staff') {
                            title = 'Accept Staff Application?';
                            text = 'This will approve their account and grant them access to the system.';
                            icon = 'question';
                            confirmButtonText = 'Yes, accept';
                            confirmButtonColor = '#28a745';
                        } else if (pendingAction === 'reject_staff') {
                            title = 'Reject Staff Application?';
                            text = 'This action cannot be undone. The applicant will be notified.';
                            icon = 'warning';
                            confirmButtonText = 'Yes, reject';
                            confirmButtonColor = '#d33';
                        }

                        const result = await Swal.fire({
                            title: title,
                            text: text,
                            icon: icon,
                            showCancelButton: true,
                            confirmButtonColor: confirmButtonColor,
                            cancelButtonColor: cancelButtonColor,
                            confirmButtonText: confirmButtonText,
                            cancelButtonText: 'Cancel',
                            reverseButtons: true,
                            focusCancel: true,
                            customClass: {
                                container: 'my-swal',
                                popup: 'my-swal-popup',
                                title: 'my-swal-title',
                                content: 'my-swal-content',
                                confirmButton: 'my-swal-confirm-button',
                                cancelButton: 'my-swal-cancel-button'
                            }
                        });

                        if (result.isConfirmed) {
                            this.submit();
                        }
                    }
                });
            });

            // Search functionality
            const searchInput = document.getElementById('searchInput');
            const staffList = document.getElementById('staffList');
            const staffItems = staffList.getElementsByClassName('staff-item');
            const clearButton = document.createElement('button');
            
            // Add clear button to search input
            clearButton.innerHTML = '<i class="fas fa-times"></i>';
            clearButton.className = 'btn btn-link position-absolute end-0 top-50 translate-middle-y text-muted';
            clearButton.style.display = 'none';
            searchInput.parentElement.style.position = 'relative';
            searchInput.parentElement.appendChild(clearButton);

            // Style the search input and clear button
            searchInput.style.paddingRight = '35px';
            clearButton.style.zIndex = '5';
            clearButton.style.border = 'none';
            clearButton.style.background = 'none';
            clearButton.style.padding = '0.375rem 0.75rem';

            // Add event listeners
            searchInput.addEventListener('input', handleSearch);
            clearButton.addEventListener('click', clearSearch);

            function handleSearch() {
                const searchTerm = searchInput.value.toLowerCase();
                clearButton.style.display = searchTerm ? 'block' : 'none';
                
                let hasResults = false;
                
                Array.from(staffItems).forEach(item => {
                    const staffName = item.querySelector('.staff-name').textContent.toLowerCase();
                    const staffEmail = item.querySelector('.staff-info-item:nth-child(1)').textContent.toLowerCase();
                    const staffPhone = item.querySelector('.staff-info-item:nth-child(2)').textContent.toLowerCase();
                    
                    if (staffName.includes(searchTerm) || 
                        staffEmail.includes(searchTerm) || 
                        staffPhone.includes(searchTerm)) {
                        item.style.display = '';
                        hasResults = true;
                    } else {
                        item.style.display = 'none';
                    }
                });

                // Show/hide no results message
                const noResultsMsg = document.querySelector('.no-results-message');
                if (!hasResults) {
                    if (!noResultsMsg) {
                        const message = document.createElement('div');
                        message.className = 'col-12 no-results-message text-center py-4';
                        message.innerHTML = `
                            <div class="text-muted">
                                <i class="fas fa-search fa-2x mb-3"></i>
                                <h5>No matching staff members found</h5>
                                <p>Try adjusting your search terms</p>
                            </div>
                        `;
                        staffList.appendChild(message);
                    }
                } else if (noResultsMsg) {
                    noResultsMsg.remove();
                }
            }

            function clearSearch() {
                searchInput.value = '';
                clearButton.style.display = 'none';
                Array.from(staffItems).forEach(item => item.style.display = '');
                const noResultsMsg = document.querySelector('.no-results-message');
                if (noResultsMsg) {
                    noResultsMsg.remove();
                }
                searchInput.focus();
            }
        });
    </script>
</body>
</html>