<?php
    session_start();
    include 'database-connection.php';
    use PHPMailer\PHPMailer\PHPMailer;
    use PHPMailer\PHPMailer\SMTP;
    use PHPMailer\PHPMailer\Exception;
    require 'vendor/autoload.php';

    // Get count of pending queries
    $query_count_sql = "SELECT COUNT(*) as pending_count FROM user_queries WHERE status = 'pending'";
    $query_count_result = $conn->query($query_count_sql);
    $pending_queries = 0;
    if ($query_count_result && $row = $query_count_result->fetch_assoc()) {
        $pending_queries = $row['pending_count'];
    }

    // Check database connection
    if ($conn->connect_error) {
        error_log("Database connection failed: " . $conn->connect_error);
        die("Connection failed. Please try again later.");
    }

    // Check if user is logged in and is an admin
    if (!isset($_SESSION['login_id']) || $_SESSION['user_type'] !== 'admin') {
        header("Location: login.php");
        exit();
    }

    // Get admin details from database including email from tbl_login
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

    // Store the actual admin_id from tbl_admin
    $actual_admin_id = $admin_details['admin_id'];
    error_log("Actual admin_id: $actual_admin_id");

    // Check if 2FA is enabled for this admin
    $two_step_enabled = false;
    $check_2fa_stmt = $conn->prepare("SELECT two_step_status FROM admin_two_step_settings WHERE admin_id = ?");
    $check_2fa_stmt->bind_param("i", $actual_admin_id);
    $check_2fa_stmt->execute();
    $two_step_result = $check_2fa_stmt->get_result();
    if ($row = $two_step_result->fetch_assoc()) {
        $two_step_enabled = ($row['two_step_status'] === 'enabled');
    }
    $check_2fa_stmt->close();

    // Check if security alerts are enabled for this admin
    $alerts_enabled = false;
    $check_alerts_stmt = $conn->prepare("SELECT alert_status, alerts_enabled FROM admin_security_alert_settings WHERE admin_id = ?");
    $check_alerts_stmt->bind_param("i", $actual_admin_id);
    $check_alerts_stmt->execute();
    $alerts_result = $check_alerts_stmt->get_result();
    if ($row = $alerts_result->fetch_assoc()) {
        $alerts_enabled = ($row['alerts_enabled'] == 0);
    }
    $check_alerts_stmt->close();

    // Check if query notifications are enabled for this admin
    $query_notifications_enabled = false;
    $check_query_stmt = $conn->prepare("SELECT status, query_notifications_enabled FROM admin_query_notification_settings WHERE admin_id = ?");
    $check_query_stmt->bind_param("i", $actual_admin_id);
    $check_query_stmt->execute();
    $query_result = $check_query_stmt->get_result();
    if ($row = $query_result->fetch_assoc()) {
        $query_notifications_enabled = ($row['query_notifications_enabled'] == 0);
    }
    $check_query_stmt->close();

    // Handle 2FA toggle
    if (isset($_POST['toggle_2fa'])) {
        $enable = $_POST['enable'] === 'true';
        $admin_name = $admin_details['full_name'];
        $status = $enable ? 'enabled' : 'disabled';
        
        // Check if record exists
        $check_exists = $conn->prepare("SELECT admin_id FROM admin_two_step_settings WHERE admin_id = ?");
        $check_exists->bind_param("i", $actual_admin_id);
        $check_exists->execute();
        $exists = $check_exists->get_result()->num_rows > 0;
        $check_exists->close();
        
        if ($exists) {
            // Update existing record
            $update_stmt = $conn->prepare("UPDATE admin_two_step_settings SET two_step_status = ?, admin_name = ? WHERE admin_id = ?");
            $update_stmt->bind_param("ssi", $status, $admin_name, $actual_admin_id);
            if ($update_stmt->execute()) {
                $_SESSION['success_message'] = "Two-factor authentication " . ($enable ? "enabled" : "disabled") . " successfully for $admin_name!";
                $two_step_enabled = $enable;
            } else {
                $_SESSION['error_message'] = "Error updating two-factor authentication status.";
                error_log("Error updating 2FA status: " . $update_stmt->error);
            }
            $update_stmt->close();
        } else {
            // Insert new record
            $insert_stmt = $conn->prepare("INSERT INTO admin_two_step_settings (admin_id, admin_name, two_step_status) VALUES (?, ?, ?)");
            $insert_stmt->bind_param("iss", $actual_admin_id, $admin_name, $status);
            if ($insert_stmt->execute()) {
                $_SESSION['success_message'] = "Two-factor authentication " . ($enable ? "enabled" : "disabled") . " successfully for $admin_name!";
                $two_step_enabled = $enable;
            } else {
                $_SESSION['error_message'] = "Error setting up two-factor authentication.";
                error_log("Error inserting 2FA status: " . $insert_stmt->error);
            }
            $insert_stmt->close();
        }
        
        header("Location: settings.php");
        exit();
    }

    // Handle security alerts toggle
    if (isset($_POST['toggle_alerts'])) {
        $enable = $_POST['enable'] === 'true';
        $admin_name = $admin_details['full_name'];
        $status = $enable ? 'enabled' : 'disabled';
        $alerts_enabled_val = $enable ? 0 : 1; // 0 for enabled, 1 for disabled
        
        // Check if record exists
        $check_exists = $conn->prepare("SELECT admin_id FROM admin_security_alert_settings WHERE admin_id = ?");
        $check_exists->bind_param("i", $actual_admin_id);
        $check_exists->execute();
        $exists = $check_exists->get_result()->num_rows > 0;
        $check_exists->close();
        
        if ($exists) {
            // Update existing record
            $update_stmt = $conn->prepare("UPDATE admin_security_alert_settings SET alert_status = ?, admin_name = ?, alerts_enabled = ?, updated_at = CURRENT_TIMESTAMP WHERE admin_id = ?");
            $update_stmt->bind_param("ssii", $status, $admin_name, $alerts_enabled_val, $actual_admin_id);
            if ($update_stmt->execute()) {
                $_SESSION['success_message'] = "Security alerts " . ($enable ? "enabled" : "disabled") . " successfully";
                $alerts_enabled = $enable;
            } else {
                $_SESSION['error_message'] = "Error updating security alerts status.";
                error_log("Error updating alerts status: " . $update_stmt->error);
            }
            $update_stmt->close();
        } else {
            // Insert new record
            $insert_stmt = $conn->prepare("INSERT INTO admin_security_alert_settings (admin_id, admin_name, alerts_enabled, alert_status) VALUES (?, ?, ?, ?)");
            $insert_stmt->bind_param("isis", $actual_admin_id, $admin_name, $alerts_enabled_val, $status);
            if ($insert_stmt->execute()) {
                $_SESSION['success_message'] = "Security alerts " . ($enable ? "enabled" : "disabled") . " successfully";
                $alerts_enabled = $enable;
            } else {
                $_SESSION['error_message'] = "Error setting up security alerts.";
                error_log("Error inserting alerts status: " . $insert_stmt->error);
            }
            $insert_stmt->close();
        }
        
        header("Location: settings.php");
        exit();
    }

    // Handle query notifications toggle
    if (isset($_POST['toggle_query_notifications'])) {
        $enable = $_POST['enable'] === 'true';
        $admin_name = $admin_details['full_name'];
        $status = $enable ? 'active' : 'inactive';
        $query_enabled_val = $enable ? 0 : 1; // 0 for enabled, 1 for disabled
        
        // Check if record exists
        $check_exists = $conn->prepare("SELECT admin_id FROM admin_query_notification_settings WHERE admin_id = ?");
        $check_exists->bind_param("i", $actual_admin_id);
        $check_exists->execute();
        $exists = $check_exists->get_result()->num_rows > 0;
        $check_exists->close();
        
        if ($exists) {
            // Update existing record
            $update_stmt = $conn->prepare("UPDATE admin_query_notification_settings SET status = ?, admin_name = ?, query_notifications_enabled = ?, updated_at = CURRENT_TIMESTAMP WHERE admin_id = ?");
            $update_stmt->bind_param("ssii", $status, $admin_name, $query_enabled_val, $actual_admin_id);
            if ($update_stmt->execute()) {
                $_SESSION['success_message'] = "Query notifications " . ($enable ? "enabled" : "disabled") . " successfully";
                $query_notifications_enabled = $enable;
            } else {
                $_SESSION['error_message'] = "Error updating query notifications status.";
                error_log("Error updating query notifications status: " . $update_stmt->error);
            }
            $update_stmt->close();
        } else {
            // Insert new record
            $insert_stmt = $conn->prepare("INSERT INTO admin_query_notification_settings (admin_id, admin_name, query_notifications_enabled, status) VALUES (?, ?, ?, ?)");
            $insert_stmt->bind_param("isis", $actual_admin_id, $admin_name, $query_enabled_val, $status);
            if ($insert_stmt->execute()) {
                $_SESSION['success_message'] = "Query notifications " . ($enable ? "enabled" : "disabled") . " successfully";
                $query_notifications_enabled = $enable;
            } else {
                $_SESSION['error_message'] = "Error setting up query notifications.";
                error_log("Error inserting query notifications status: " . $insert_stmt->error);
            }
            $insert_stmt->close();
        }
        
        header("Location: settings.php");
        exit();
    }

    // Add this function after database connection
    function generateRandomOTP($length = 4) 
    {
        $otp = str_pad(rand(0, pow(10, $length) - 1), $length, '0', STR_PAD_LEFT);
        $_SESSION['verification_code'] = $otp;
        $_SESSION['otp_expiry'] = time() + 60; // OTP expires after 1 minute
        error_log("Generated OTP: $otp for session: " . session_id());
        return $otp;
    }

    function sendOTPEmail($email, $otp) {
        error_log("Attempting to send OTP email to: $email");
        
        $mail = new PHPMailer(true);
        try {
            // Enable debug output
            $mail->SMTPDebug = 0; // Set to 2 for detailed debug output
            $mail->Debugoutput = function($str, $level) {
                error_log("PHPMailer Debug: $str");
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
            $mail->addAddress($email);
            $mail->addReplyTo('leafandroots743@gmail.com', 'Information');

            $mail->isHTML(true);
            $mail->Subject = 'Password Change Verification Code';
            $mail->Body = 'Your verification code for password change is: <strong>' . $otp . '</strong>';
            $mail->AltBody = 'Your verification code is: ' . $otp;

            error_log("Sending email with OTP: $otp");
            $result = $mail->send();
            error_log("Email sent successfully to: $email");
            return true;
        } catch (Exception $e) {
            error_log("Email sending failed: " . $mail->ErrorInfo);
            error_log("Exception details: " . $e->getMessage());
            return false;
        }
    }

    // Add this after the 2FA status check
    if (isset($_POST['send_password_otp'])) {
        error_log("OTP request received for admin_id: $actual_admin_id");
        error_log("Admin email: " . $admin_details['email']);
        
        if (empty($admin_details['email'])) {
            $_SESSION['error_message'] = "No email address found for your account. Please update your profile first.";
            error_log("No email address found for admin_id: $actual_admin_id");
        } else {
            $otp = generateRandomOTP();
            if (sendOTPEmail($admin_details['email'], $otp)) {
                $_SESSION['password_otp_sent'] = true;
                $_SESSION['success_message'] = "Verification code sent to " . $admin_details['email'];
                error_log("OTP sent successfully to: " . $admin_details['email']);
            } else {
                $_SESSION['error_message'] = "Failed to send verification code. Please check your email address and try again.";
                error_log("Failed to send OTP to: " . $admin_details['email']);
            }
        }
        header("Location: settings.php");
        exit();
    }

    if (isset($_POST['verify_password_otp'])) {
        $entered_otp = implode("", $_POST['otp']);
        if (!isset($_SESSION['verification_code']) || !isset($_SESSION['otp_expiry'])) {
            $_SESSION['error_message'] = "Verification code has expired. Please try again.";
        } else if (time() > $_SESSION['otp_expiry']) {
            $_SESSION['error_message'] = "Verification code has expired. Please try again.";
            unset($_SESSION['verification_code']);
            unset($_SESSION['otp_expiry']);
        } else if ($entered_otp !== $_SESSION['verification_code']) {
            $_SESSION['error_message'] = "Invalid verification code.";
        } else {
            $_SESSION['otp_verified'] = true;
            $_SESSION['success_message'] = "Verification successful. You can now update your password.";
            unset($_SESSION['verification_code']);
            unset($_SESSION['otp_expiry']);
        }
        header("Location: settings.php");
        exit();
    }

    // Add this near the top of your PHP code, after session_start()
    if (isset($_POST['clear_otp_session'])) {
        // Clear OTP-related session variables
        unset($_SESSION['password_otp_sent']);
        unset($_SESSION['verification_code']);
        unset($_SESSION['otp_expiry']);
        exit();
    }

    // Handle form submissions
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['update_profile'])) {
            $full_name = trim($_POST['full_name']);
            $phone_number = trim($_POST['phone_number'] ?? '');
            $email = trim($_POST['email']);
            
            // Validate inputs
            $errors = [];
            if (empty($full_name)) {
                $errors[] = "Full name is required.";
            }
            if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "Valid email is required.";
            }
            if (!empty($phone_number) && !preg_match('/^[0-9+\-\(\) ]{0,20}$/', $phone_number)) {
                $errors[] = "Invalid phone number format.";
            }

            if (!empty($errors)) {
                $_SESSION['error_message'] = implode(" ", $errors);
                header("Location: settings.php");
                exit();
            }

            $updates_needed = false;
            $profile_image = $admin_details['profile_image']; // Keep existing image by default

            // Check for changes
            $email_changed = $email !== trim($admin_details['email']);
            if ($full_name !== trim($admin_details['full_name'])) {
                $updates_needed = true;
                error_log("Full name changed from '{$admin_details['full_name']}' to '$full_name'");
            }
            if ($phone_number !== trim($admin_details['phone_number'] ?? '')) {
                $updates_needed = true;
                error_log("Phone number changed from '{$admin_details['phone_number']}' to '$phone_number'");
            }
            if ($email_changed) {
                error_log("Email changed from '{$admin_details['email']}' to '$email'");
            }

            // Handle profile image upload
            if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
                error_log("Processing profile image upload");
                $upload_dir = 'uploads/admin/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $file_extension = strtolower(pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION));
                $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
                
                if (in_array($file_extension, $allowed_extensions)) {
                    $new_filename = 'admin_' . $actual_admin_id . '_' . time() . '.' . $file_extension;
                    $upload_path = $upload_dir . $new_filename;
                    
                    if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $upload_path)) {
                        $profile_image = $upload_path;
                        $updates_needed = true;
                        error_log("Profile image uploaded successfully to: $upload_path");
                        
                        // Delete old profile image if it exists and is not the default
                        if ($admin_details['profile_image'] !== 'default_admin.jpg' && file_exists($admin_details['profile_image'])) {
                            unlink($admin_details['profile_image']);
                            error_log("Deleted old profile image: {$admin_details['profile_image']}");
                        }
                    } else {
                        error_log("Failed to move uploaded file to: $upload_path");
                        $_SESSION['error_message'] = "Failed to upload profile image.";
                        header("Location: settings.php");
                        exit();
                    }
                } else {
                    error_log("Invalid file extension: $file_extension");
                    $_SESSION['error_message'] = "Invalid image format. Use jpg, jpeg, png, or gif.";
                    header("Location: settings.php");
                    exit();
                }
            }

            // Proceed only if changes are detected
            if ($updates_needed || $email_changed) {
                try {
                    $conn->begin_transaction();
                    
                    // Update email in tbl_login
                    if ($email_changed) {
                        $stmt = $conn->prepare("UPDATE tbl_login SET email = ? WHERE login_id = ?");
                        if (!$stmt) {
                            throw new Exception("Email update prepare failed: " . $conn->error);
                        }
                        $stmt->bind_param("si", $email, $admin_id);
                        if (!$stmt->execute()) {
                            throw new Exception("Email update execute failed: " . $stmt->error);
                        }
                        $stmt->close();
                        error_log("Email updated successfully");
                    }

                    // Update admin details in tbl_admin
                    if ($updates_needed) {
                        $stmt = $conn->prepare("UPDATE tbl_admin SET full_name = ?, phone_number = ?, profile_image = ?, updated_at = CURRENT_TIMESTAMP WHERE login_id = ?");
                        if (!$stmt) {
                            throw new Exception("Admin update prepare failed: " . $conn->error);
                        }
                        $stmt->bind_param("sssi", $full_name, $phone_number, $profile_image, $admin_id);
                        if (!$stmt->execute()) {
                            throw new Exception("Admin update execute failed: " . $stmt->error);
                        }
                        $affected_rows = $stmt->affected_rows;
                        $stmt->close();
                        error_log("Admin details updated successfully. Affected rows: $affected_rows");
                    }

                    $conn->commit();
                    $_SESSION['success_message'] = "Profile updated successfully";
                    error_log("Transaction committed successfully");
                } catch (Exception $e) {
                    $conn->rollback();
                    error_log("Error in profile update: " . $e->getMessage());
                    $_SESSION['error_message'] = "Error updating profile: " . $e->getMessage();
                }
            } else {
                $_SESSION['info_message'] = "No changes were made.";
                error_log("No changes detected");
            }
            
            header("Location: settings.php");
            exit();
        }

        if (isset($_POST['update_password'])) {
            $current_password = $_POST['current_password'];
            $new_password = $_POST['new_password'];
            $confirm_password = $_POST['confirm_password'];

            // Validate inputs
            if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
                $_SESSION['error_message'] = "All password fields are required.";
                header("Location: settings.php");
                exit();
            }

            // Verify current password
            $stmt = $conn->prepare("SELECT password FROM tbl_login WHERE login_id = ?");
            if (!$stmt) {
                error_log("Password select prepare failed: " . $conn->error);
                $_SESSION['error_message'] = "Error verifying password.";
                header("Location: settings.php");
                exit();
            }
            $stmt->bind_param("i", $admin_id);
            $stmt->execute();
            $result = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (password_verify($current_password, $result['password'])) {
                if ($new_password === $confirm_password) {
                    // For 2FA enabled accounts, verify OTP verification was completed
                    if ($two_step_enabled && !isset($_SESSION['otp_verified'])) {
                        $_SESSION['error_message'] = "Please complete the verification process first.";
                        header("Location: settings.php");
                        exit();
                    }

                    // Update password
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $update_stmt = $conn->prepare("UPDATE tbl_login SET password = ? WHERE login_id = ?");
                    $update_stmt->bind_param("si", $hashed_password, $admin_id);
                    if ($update_stmt->execute()) {
                        $_SESSION['success_message'] = "Password updated successfully";
                        // Clear any remaining OTP sessions
                        unset($_SESSION['otp_verified']);
                        unset($_SESSION['password_otp_sent']);
                    } else {
                        $_SESSION['error_message'] = "Error updating password.";
                    }
                    $update_stmt->close();
                } else {
                    $_SESSION['error_message'] = "New passwords do not match.";
                }
            } else {
                $_SESSION['error_message'] = "Current password is incorrect.";
            }
            header("Location: settings.php");
            exit();
        }

        // Placeholder for notification preferences
        if (isset($_POST['update_notifications'])) {
            $_SESSION['success_message'] = "Notification preferences updated successfully";
            error_log("Notification preferences update requested");
            header("Location: settings.php");
            exit();
        }
    }

    // Add this function at the top of the file after database connection
    function getActivityDescription($action_type, $table_name, $action_details) {
        $action_type = strtolower($action_type);
        
        switch ($action_type) {
            case 'login_success':
                return '<span class="text-success"><i class="fas fa-sign-in-alt me-1"></i> Successful login</span>';
            case 'login_failed':
                return '<span class="text-danger"><i class="fas fa-exclamation-circle me-1"></i> Failed login attempt</span>';
            case 'login_attempt':
                return '<span class="text-warning"><i class="fas fa-user-shield me-1"></i> Login attempt (Deactivated account)</span>';
            case 'profile_update':
                return '<span class="text-primary"><i class="fas fa-user-edit me-1"></i> Profile updated</span>';
            case 'password_change':
                return '<span class="text-info"><i class="fas fa-key me-1"></i> Password changed</span>';
            case 'security_update':
                return '<span class="text-success"><i class="fas fa-shield-alt me-1"></i> Security settings updated</span>';
            default:
                return '<span class="text-secondary"><i class="fas fa-info-circle me-1"></i> ' . ucfirst(str_replace('_', ' ', $action_type)) . '</span>';
        }
    }

    // Add session duration calculation function after database connection
    function calculateSessionDuration($conn, $admin_id, $login_time) {
        // Find the next logout after this login time
        $sql = "SELECT created_at 
                FROM tbl_admin_log 
                WHERE admin_id = ? 
                AND LOWER(action_type) = 'logout'
                AND created_at > ?
                ORDER BY created_at ASC
                LIMIT 1";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("is", $admin_id, $login_time);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            $logout_time = strtotime($row['created_at']);
            $login_timestamp = strtotime($login_time);
            $duration = $logout_time - $login_timestamp;
            
            if ($duration > 0) {
                // If duration is less than a minute
                if ($duration < 60) {
                    return $duration . ' sec';
                }
                // If duration is less than an hour
                else if ($duration < 3600) {
                    $minutes = floor($duration / 60);
                    $seconds = $duration % 60;
                    return $minutes . 'm ' . ($seconds > 0 ? $seconds . 's' : '');
                }
                // If duration is less than a day
                else if ($duration < 86400) {
                    $hours = floor($duration / 3600);
                    $minutes = floor(($duration % 3600) / 60);
                    $seconds = $duration % 60;
                    return $hours . 'h ' . 
                           ($minutes > 0 ? $minutes . 'm ' : '') . 
                           ($seconds > 0 ? $seconds . 's' : '');
                }
                // If duration is more than a day
                else {
                    $days = floor($duration / 86400);
                    $hours = floor(($duration % 86400) / 3600);
                    $minutes = floor(($duration % 3600) / 60);
                    $seconds = $duration % 60;
                    return $days . 'd ' . 
                           ($hours > 0 ? $hours . 'h ' : '') . 
                           ($minutes > 0 ? $minutes . 'm ' : '') . 
                           ($seconds > 0 ? $seconds . 's' : '');
                }
            }
        }
        
        // If no logout found or invalid duration
        if (strtotime($login_time) < time() - 300) { // If login was more than 5 minutes ago
            return 'Session ended';
        }
        
        // For active sessions, show elapsed time
        $elapsed = time() - strtotime($login_time);
        if ($elapsed < 60) {
            return '<span class="badge bg-success">Active (' . $elapsed . 's)</span>';
        } else if ($elapsed < 3600) {
            $minutes = floor($elapsed / 60);
            $seconds = $elapsed % 60;
            return '<span class="badge bg-success">Active (' . $minutes . 'm ' . $seconds . 's)</span>';
        } else {
            $hours = floor($elapsed / 3600);
            $minutes = floor(($elapsed % 3600) / 60);
            $seconds = $elapsed % 60;
            return '<span class="badge bg-success">Active (' . $hours . 'h ' . $minutes . 'm ' . $seconds . 's)</span>';
        }
    }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - Leaf and Roots</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #00a859;
            --secondary-color: #e8f5e9;
            --dark-color: #1a1a1a;
            --light-color: #f8f9fa;
            --success-color: #00a859;
            --warning-color: #ff9800;
            --danger-color: #f44336;
            --transition-speed: 0.3s;
            --border-radius: 10px;
            --card-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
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
        .settings-card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--card-shadow);
            margin-bottom: 25px;
            overflow: hidden;
            transition: all var(--transition-speed) cubic-bezier(0.4, 0, 0.2, 1);
        }
        .settings-section {
            padding: 30px;
            border-bottom: 1px solid rgba(0, 0, 0, 0.08);
            transition: all var(--transition-speed) ease;
        }
        .settings-section:hover {
            background-color: rgba(0, 168, 89, 0.02);
        }
        .settings-section:last-child {
            border-bottom: none;
        }
        .settings-title {
            color: var(--primary-color);
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            position: relative;
            padding-bottom: 5px;
        }
        .settings-title:after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 0;
            height: 2px;
            background: var(--primary-color);
            transition: width var(--transition-speed) ease;
        }
        .settings-section:hover .settings-title:after {
            width: 100%;
        }
        .form-label {
            font-weight: 500;
            color: #2c3e50;
        }
        .form-control {
            border-radius: 8px;
            border: 2px solid #e0e0e0;
            padding: 12px 15px;
            transition: all var(--transition-speed) ease;
            font-size: 0.95rem;
        }
        .form-control:hover {
            border-color: #b0b0b0;
        }
        .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(0, 168, 89, 0.1);
        }
        .btn-save {
            background: linear-gradient(145deg, var(--primary-color), #20c997);
            border: none;
            padding: 12px 30px;
            border-radius: 8px;
            color: white;
            font-weight: 500;
            transition: all var(--transition-speed) cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }
        .btn-save:before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(145deg, rgba(255,255,255,0.1), rgba(255,255,255,0));
            transform: translateX(-100%);
            transition: transform var(--transition-speed) ease;
        }
        .btn-save:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0, 168, 89, 0.2);
        }
        .btn-save:hover:before {
            transform: translateX(100%);
        }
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
        @keyframes pulse {
            0% { box-shadow: 0 4px 15px rgba(220, 53, 69, 0.2); }
            50% { box-shadow: 0 4px 25px rgba(220, 53, 69, 0.4); }
            100% { box-shadow: 0 4px 15px rgba(220, 53, 69, 0.2); }
        }
        .logout-btn:active {
            transform: scale(0.95);
            animation: pulse 0.3s ease-in-out;
        }
        .alert-float {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1050;
            min-width: 300px;
            max-width: 500px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            border-radius: 10px;
            animation: slideInRight var(--transition-speed) ease-out;
            border: none;
            padding: 12px 15px;
            display: flex;
            align-items: center;
        }

        .alert-float .d-flex {
            display: flex;
            align-items: center;
            width: 100%;
            gap: 8px;
        }

        .alert-float .message-content {
            display: flex;
            align-items: center;
            gap: 8px;
            flex: 1;
        }

        .alert-float .btn-close {
            background: transparent url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='%23000'%3e%3cpath d='M.293.293a1 1 0 011.414 0L8 6.586 14.293.293a1 1 0 111.414 1.414L9.414 8l6.293 6.293a1 1 0 01-1.414 1.414L8 9.414l-6.293 6.293a1 1 0 01-1.414-1.414L6.586 8 .293 1.707a1 1 0 010-1.414z'/%3e%3c/svg%3e") center/1em auto no-repeat;
            border: 0;
            border-radius: 0.25rem;
            opacity: 0.5;
            padding: 0.5rem 0.5rem;
            margin: -0.125rem -0.125rem -0.125rem auto;
            height: 1rem;
            width: 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: opacity 0.15s ease-in-out;
        }

        .alert-float .btn-close:hover {
            opacity: 1;
        }

        .alert-float i {
            font-size: 16px;
            display: flex;
            align-items: center;
        }

        .alert-float span {
            line-height: 1.2;
        }

        @keyframes slideInRight {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
        .profile-picture-container {
            position: relative;
            width: 150px;
            height: 150px;
            margin: 0 auto 20px;
            border-radius: 50%;
            background: #f5f5f5;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }
        .profile-picture {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
        }
        .default-profile-icon {
            font-size: 64px;
            color: #aaaaaa;
        }
        .profile-picture-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            border-radius: 50%;
            opacity: 0;
            transition: all var(--transition-speed) ease;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        .profile-picture-container:hover .profile-picture-overlay {
            opacity: 1;
        }
        .profile-picture-overlay i {
            color: white;
            font-size: 24px;
        }
        .upload-btn-wrapper {
            position: relative;
            overflow: hidden;
            display: inline-block;
        }
        .upload-btn {
            border: 2px solid var(--primary-color);
            color: var(--primary-color);
            background-color: white;
            padding: 8px 20px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
        }
        .upload-btn-wrapper input[type=file] {
            font-size: 100px;
            position: absolute;
            left: 0;
            top: 0;
            opacity: 0;
        }
        .password-toggle {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #6c757d;
        }
        .password-strength {
            height: 5px;
            margin-top: 10px;
            border-radius: 2px;
            transition: all 0.3s ease;
        }
        .strength-weak { background-color: #dc3545; width: 33%; }
        .strength-medium { background-color: #ffc107; width: 66%; }
        .strength-strong { background-color: #28a745; width: 100%; }
        .two-factor-toggle, .query-notifications-toggle, .security-alerts-toggle {
            width: 60px;
            height: 30px;
        }
        .form-switch .form-check-input {
            width: 50px;
            height: 25px;
            border-radius: 25px;
            background-image: none;
            border: none;
            background-color: #e0e0e0;
            transition: all var(--transition-speed) ease;
        }
        .form-switch .form-check-input:checked {
            background-color: var(--primary-color);
        }
        .form-switch .form-check-input:focus {
            box-shadow: 0 0 0 3px rgba(0, 168, 89, 0.1);
        }
        .table {
            border-radius: var(--border-radius);
            overflow: hidden;
            margin: 0;
        }
        .table thead th {
            background-color: rgba(0, 168, 89, 0.05);
            border-bottom: 2px solid rgba(0, 168, 89, 0.1);
            padding: 15px;
            font-weight: 600;
            color: var(--dark-color);
        }
        .table tbody td {
            padding: 15px;
            vertical-align: middle;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            transition: all var(--transition-speed) ease;
        }
        .table tbody tr:hover td {
            background-color: rgba(0, 168, 89, 0.02);
        }
        .loading-indicator {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 3px;
            background: linear-gradient(90deg, var(--primary-color), #20c997);
            z-index: 9999;
            animation: loading 1.5s infinite ease-in-out;
        }
        @keyframes loading {
            0% { transform: translateX(-100%); }
            100% { transform: translateX(100%); }
        }
        .requirement i.fa-times-circle { color: #dc3545; }
        .requirement i.fa-check-circle { color: #198754; }
        .requirement { margin-bottom: 2px; }
        .password-match-message.match {
            color: #198754;
        }
        .password-match-message.mismatch {
            color: #dc3545;
        }
        .password-requirements {
            color: #6c757d;
            transition: all 0.3s ease;
        }
        .password-requirements.d-none {
            opacity: 0;
            height: 0;
            overflow: hidden;
            margin: 0;
        }
        .otp-container {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .otp-inputs input {
            width: 50px;
            height: 50px;
            font-size: 24px;
            padding: 0;
            text-align: center;
            border: 2px solid #dee2e6;
            border-radius: 8px;
            background: white;
            transition: all 0.3s ease;
        }
        
        .otp-inputs input:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(0, 168, 89, 0.1);
        }
        
        .otp-inputs input::-webkit-outer-spin-button,
        .otp-inputs input::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        
        .otp-inputs input[type=number] {
            -moz-appearance: textfield;
        }
        .feedback {
            font-size: 0.875rem;
            margin-top: 0.25rem;
            display: none;
        }

        .input-group {
            position: relative;
            margin-bottom: 0.5rem;
        }

        .input-group .form-control {
            padding-left: 2.5rem;
        }

        .input-group-text {
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 40px;
            background: transparent;
            border: none;
            color: #6c757d;
            z-index: 4;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .form-control.is-valid {
            border-color: #198754;
            background-color: #f8fff9;
        }

        .form-control.is-invalid {
            border-color: #dc3545;
            background-color: #fff8f8;
        }

        .form-control:focus {
            box-shadow: none;
        }

        .form-control.is-valid:focus {
            box-shadow: 0 0 0 0.2rem rgba(25, 135, 84, 0.25);
        }

        .form-control.is-invalid:focus {
            box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.25);
        }

        .table td {
            vertical-align: middle;
        }

        .table tr[data-activity-type] {
            transition: background-color 0.2s;
        }

        .table-hover tbody tr:hover {
            background-color: rgba(0, 168, 89, 0.05);
        }

        .btn-link {
            color: #6c757d;
            text-decoration: none;
        }

        .btn-link:hover {
            color: var(--primary-color);
        }

        .dropdown-item.active {
            background-color: var(--primary-color);
            color: white;
        }

        .dropdown-item:hover {
            background-color: rgba(0, 168, 89, 0.1);
            color: var(--primary-color);
        }

        .table td button[data-bs-toggle="tooltip"] {
            transition: transform 0.2s;
        }

        .table td button[data-bs-toggle="tooltip"]:hover {
            transform: scale(1.2);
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

        /* Pagination Styles */
        .pagination {
            gap: 5px;
        }
        
        .pagination .page-link {
            border: none;
            padding: 8px 16px;
            color: #6c757d;
            background-color: #fff;
            border-radius: 8px;
            transition: all 0.3s ease;
            font-weight: 500;
            box-shadow: 0 2px 6px rgba(0,0,0,0.05);
        }
        
        .pagination .page-link:hover {
            color: var(--primary-color);
            background-color: var(--secondary-color);
            transform: translateY(-2px);
        }
        
        .pagination .page-item.active .page-link {
            background-color: var(--primary-color);
            color: white;
            box-shadow: 0 4px 10px rgba(0, 168, 89, 0.2);
        }
        
        .pagination .page-item.disabled .page-link {
            background-color: #f8f9fa;
            color: #adb5bd;
            cursor: not-allowed;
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
                                <span style="font-size:0.9rem; font-weight:600;">&</span> root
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
                            <a class="nav-link" href="#" id="pruneManagerLink" aria-haspopup="true" aria-expanded="false" tabindex="0">
                                <i class="fas fa-scissors me-2"></i>Prune Manager
                            </a>
                            <div class="sidebar-dropdown-menu" id="pruneDropdownMenu" role="menu" aria-label="Prune Manager Submenu">
                                <a href="prune_manager.php?section=plant" class="dropdown-item" role="menuitem" tabindex="0"><i class="fas fa-seedling me-2"></i>Plant Management</a>
                                <a href="prune_manager.php?section=category" class="dropdown-item" role="menuitem" tabindex="0"><i class="fas fa-tag me-2"></i>Category Management</a>
                                <a href="staff_management.php?section=staff" class="dropdown-item" role="menuitem" tabindex="0"><i class="fas fa-user-friends me-2"></i>Staff Management</a>
                            </div>
                        </li>
                        <li class="nav-item project-dropdown-parent">
                            <a class="nav-link" href="#" id="projectManagerLink" aria-haspopup="true" aria-expanded="false" tabindex="0">
                                <i class="fas fa-project-diagram me-2"></i>Projects
                            </a>
                            <div class="sidebar-dropdown-menu" id="projectDropdownMenu" role="menu" aria-label="Project Submenu">
                                <!-- <a href="add_blog.php" class="dropdown-item" role="menuitem" tabindex="0"><i class="fas fa-plus me-2"></i>Add Project</a> -->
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
                            <a class="nav-link active" href="settings.php"><i class="fas fa-cog me-2"></i>Settings</a>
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
                <!-- Loading Indicator -->
                <div class="loading-indicator"></div>

                <div class="p-4">
                    <?php
                    if (isset($_SESSION['success_message'])): ?>
                        <div class="alert alert-success alert-float alert-dismissible fade show">
                            <div class="d-flex">
                                <div class="message-content">
                                    <i class="fas fa-check-circle"></i>
                                    <span><?php echo htmlspecialchars($_SESSION['success_message']); ?></span>
                                </div>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        </div>
                        <?php unset($_SESSION['success_message']); ?>
                    <?php endif; ?>
                    <?php if (isset($_SESSION['info_message'])): ?>
                        <div class="alert alert-info alert-float alert-dismissible fade show">
                            <div class="d-flex">
                                <div class="message-content">
                                    <i class="fas fa-info-circle"></i>
                                    <span><?php echo htmlspecialchars($_SESSION['info_message']); ?></span>
                                </div>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        </div>
                        <?php unset($_SESSION['info_message']); ?>
                    <?php endif; ?>
                    <?php if (isset($_SESSION['error_message'])): ?>
                        <div class="alert alert-danger alert-float alert-dismissible fade show">
                            <div class="d-flex">
                                <div class="message-content">
                                    <i class="fas fa-exclamation-circle"></i>
                                    <span><?php echo htmlspecialchars($_SESSION['error_message']); ?></span>
                                </div>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        </div>
                        <?php unset($_SESSION['error_message']); ?>
                    <?php endif; ?>
                    <div class="settings-card">
                        <div class="settings-section text-center">
                            <div class="profile-picture-container">
                                <?php 
                                    $profile_image = $admin_details['profile_image'] ?? 'default_admin.jpg';
                                    $image_path = file_exists($profile_image) ? $profile_image : 'default_admin.jpg';
                                ?>
                                <?php if ($image_path !== 'default_admin.jpg'): ?>
                                    <img src="<?php echo htmlspecialchars($image_path); ?>" 
                                         alt="Profile Picture" class="profile-picture">
                                <?php else: ?>
                                    <i class="fas fa-user default-profile-icon"></i>
                                <?php endif; ?>
                                <div class="profile-picture-overlay">
                                    <i class="fas fa-camera"></i>
                                </div>
                                <input type="file" name="profile_image" accept="image/*" hidden id="profilePictureInput"/>
                            </div>
                            <small class="text-muted d-block mt-2">Member since: <?php echo date('F j, Y', strtotime($admin_details['created_at'])); ?></small>
                        </div>

                        <div class="settings-section">
                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <h5 class="settings-title mb-0">
                                    <i class="fas fa-user-circle me-2"></i>
                                Profile Settings
                            </h5>
                                <span class="badge bg-success">Active</span>
                            </div>
                            <form method="POST" action="" id="profileForm" enctype="multipart/form-data">
                                <div class="row mb-3">
                                    <div class="col-md-4">
                                        <label class="form-label">Full Name</label>
                                        <div class="input-group">
                                            <span class="input-group-text">
                                                <i class="fas fa-user"></i>
                                            </span>
                                            <input type="text" class="form-control" name="full_name" id="fullName"
                                               value="<?php echo htmlspecialchars($admin_details['full_name'] ?? ''); ?>" required>
                                        </div>
                                        <div class="feedback" id="fullNameFeedback"></div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Email</label>
                                        <div class="input-group">
                                            <span class="input-group-text">
                                                <i class="fas fa-envelope"></i>
                                            </span>
                                            <input type="email" class="form-control" name="email" id="email"
                                               value="<?php echo htmlspecialchars($admin_details['email'] ?? ''); ?>" required>
                                        </div>
                                        <div class="feedback" id="emailFeedback"></div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Phone Number</label>
                                        <div class="input-group">
                                            <span class="input-group-text">
                                                <i class="fas fa-phone"></i>
                                            </span>
                                            <input type="tel" class="form-control" name="phone_number" id="phoneNumber"
                                               value="<?php echo htmlspecialchars($admin_details['phone_number'] ?? ''); ?>">
                                        </div>
                                        <div class="feedback" id="phoneFeedback"></div>
                                </div>
                                </div>
                                <div class="row mb-3">
                                    <div class="col-12">
                                        <label class="form-label text-muted">Last Updated: 
                                            <?php echo date('F j, Y g:i A', strtotime($admin_details['updated_at'])); ?>
                                        </label>
                                    </div>
                                </div>
                                <input type="file" name="profile_image" id="actualFileInput" hidden accept="image/*">
                                <button type="submit" name="update_profile" class="btn btn-save">Save Changes</button>
                            </form>
                        </div>

                        <div class="settings-section">
                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <h5 class="settings-title mb-0">
                                    <i class="fas fa-shield-alt me-2"></i>
                                Security Settings
                            </h5>
                                <div class="security-status">
                                    <i class="fas fa-check-circle text-success me-2"></i>
                                    <span class="text-success">Protected</span>
                                </div>
                            </div>

                            <!-- Two-Factor Authentication Toggle Section -->
                            <div class="mb-4 pb-3 border-bottom">
                                <label class="form-label d-flex align-items-center">
                                    <span class="me-3">Two-Factor Authentication</span>
                                    <div class="form-check form-switch">
                                        <input class="form-check-input two-factor-toggle" type="checkbox" 
                                               id="twoFactorToggle" <?php echo $two_step_enabled ? 'checked' : ''; ?>>
                                    </div>
                                </label>
                                <small class="text-muted d-block mb-2">Enable two-factor authentication for enhanced security</small>
                                <?php 
                                    $status_stmt = $conn->prepare("SELECT two_step_status, last_updated FROM admin_two_step_settings WHERE admin_id = ?");
                                    $status_stmt->bind_param("i", $actual_admin_id);
                                    $status_stmt->execute();
                                    $status_result = $status_stmt->get_result();
                                    if ($status_row = $status_result->fetch_assoc()):
                                        $status = $status_row['two_step_status'];
                                        $alert_class = $status === 'enabled' ? 'alert-success' : 'alert-warning';
                                        $icon_class = $status === 'enabled' ? 'fa-shield-alt' : 'fa-shield-alt';
                                ?>
                                    <div class="alert <?php echo $alert_class; ?> mt-2">
                                        <i class="fas <?php echo $icon_class; ?> me-2"></i>
                                        Two-factor authentication is currently <strong><?php echo htmlspecialchars($status); ?></strong> 
                                        for <?php echo htmlspecialchars($admin_details['full_name']); ?>
                                        <div class="small text-muted mt-1">
                                            Last updated: <?php echo date('F j, Y g:i A', strtotime($status_row['last_updated'])); ?>
                                        </div>
                                    </div>
                                <?php 
                                    endif;
                                    $status_stmt->close();
                                ?>
                            </div>

                            <!-- Password Update Section -->
                            <div class="mt-4">
                                <h6 class="mb-3">Change Password</h6>
                                
                                <!-- Email Test Link -->
                                <div class="alert alert-info mb-3">
                                    <i class="fas fa-info-circle me-2"></i>
                                    <strong>Email Troubleshooting:</strong> If you're having issues with OTP emails, 
                                    <a href="test_email.php" class="alert-link" target="_blank">click here to test email functionality</a> or 
                                    <a href="check_email_config.php" class="alert-link" target="_blank">check email configuration</a>.
                                </div>
                                
                                <?php if ($two_step_enabled): ?>
                                    <?php if (!isset($_SESSION['otp_verified'])): ?>
                                        <?php if (!isset($_SESSION['password_otp_sent'])): ?>
                                            <!-- Step 1: Show Send OTP button -->
                                            <div class="alert alert-info">
                                                <i class="fas fa-info-circle me-2"></i>
                                                Two-factor authentication is enabled. Please verify your identity to change password.
                                            </div>
                                            <form method="POST" action="">
                                                <button type="submit" name="send_password_otp" class="btn btn-save">
                                                    <i class="fas fa-paper-plane me-2"></i>Send Verification Code
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <!-- Step 2: Show OTP Input -->
                                            <form method="POST" action="" class="mb-4">
                                                <div class="otp-container">
                                                    <label class="form-label">Enter Verification Code</label>
                                                    <p class="text-muted small">Please enter the 4-digit code sent to your email</p>
                                                    <div class="otp-inputs d-flex gap-2 justify-content-center">
                                                        <input type="text" name="otp[]" class="form-control text-center" maxlength="1" inputmode="numeric" required>
                                                        <input type="text" name="otp[]" class="form-control text-center" maxlength="1" inputmode="numeric" required>
                                                        <input type="text" name="otp[]" class="form-control text-center" maxlength="1" inputmode="numeric" required>
                                                        <input type="text" name="otp[]" class="form-control text-center" maxlength="1" inputmode="numeric" required>
                                                    </div>
                                                    <div class="text-center mt-2">
                                                        <small class="text-muted">Code expires in <span id="otpTimer">60</span> seconds</small>
                                                    </div>
                                                    <div class="mt-3 text-center">
                                                        <button type="submit" name="verify_password_otp" class="btn btn-save">
                                                            <i class="fas fa-check-circle me-2"></i>Verify Code
                                                        </button>
                                                    </div>
                                                </div>
                                            </form>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <!-- Step 3: Show Password Update Form -->
                                        <form method="POST" action="">
                                <div class="row mb-3">
                                                <div class="col-md-4">
                                        <label class="form-label">Current Password</label>
                                                    <div class="position-relative">
                                                        <input type="password" class="form-control" name="current_password" required>
                                                        <i class="fas fa-eye password-toggle"></i>
                                    </div>
                                                </div>
                                                <div class="col-md-4">
                                        <label class="form-label">New Password</label>
                                                    <div class="position-relative">
                                                        <input type="password" class="form-control" name="new_password" 
                                                               id="new_password" required minlength="6">
                                                        <i class="fas fa-eye password-toggle"></i>
                                    </div>
                                                    <div class="password-requirements mt-2 small d-none">
                                                        <div class="requirement" data-requirement="length">
                                                            <i class="fas fa-times-circle text-danger"></i> At least 6 characters
                                </div>
                                                        <div class="requirement" data-requirement="number">
                                                            <i class="fas fa-times-circle text-danger"></i> Contains a number
                                                        </div>
                                                        <div class="requirement" data-requirement="letter">
                                                            <i class="fas fa-times-circle text-danger"></i> Contains a letter
                                                        </div>
                                                        <div class="requirement" data-requirement="special">
                                                            <i class="fas fa-times-circle text-danger"></i> Contains a special character
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label">Confirm New Password</label>
                                                    <div class="position-relative">
                                                        <input type="password" class="form-control" name="confirm_password" 
                                                               id="confirm_password" required>
                                                        <i class="fas fa-eye password-toggle"></i>
                                                    </div>
                                                    <div class="password-match-message mt-2 small"></div>
                                                </div>
                                            </div>
                                            <button type="submit" name="update_password" class="btn btn-save" id="updatePasswordBtn">
                                                Update Password
                                            </button>
                            </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <!-- No 2FA: Show direct password update form -->
                                    <form method="POST" action="">
                                        <div class="row mb-3">
                                            <div class="col-md-4">
                                                <label class="form-label">Current Password</label>
                                                <div class="position-relative">
                                                    <input type="password" class="form-control" name="current_password" required>
                                                    <i class="fas fa-eye password-toggle"></i>
                        </div>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">New Password</label>
                                                <div class="position-relative">
                                                    <input type="password" class="form-control" name="new_password" 
                                                           id="new_password" required minlength="6">
                                                    <i class="fas fa-eye password-toggle"></i>
                                                </div>
                                                <div class="password-requirements mt-2 small d-none">
                                                    <div class="requirement" data-requirement="length">
                                                        <i class="fas fa-times-circle text-danger"></i> At least 6 characters
                                                    </div>
                                                    <div class="requirement" data-requirement="number">
                                                        <i class="fas fa-times-circle text-danger"></i> Contains a number
                                                    </div>
                                                    <div class="requirement" data-requirement="letter">
                                                        <i class="fas fa-times-circle text-danger"></i> Contains a letter
                                                    </div>
                                                    <div class="requirement" data-requirement="special">
                                                        <i class="fas fa-times-circle text-danger"></i> Contains a special character
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">Confirm New Password</label>
                                                <div class="position-relative">
                                                    <input type="password" class="form-control" name="confirm_password" 
                                                           id="confirm_password" required>
                                                    <i class="fas fa-eye password-toggle"></i>
                                                </div>
                                                <div class="password-match-message mt-2 small"></div>
                                            </div>
                                        </div>
                                        <button type="submit" name="update_password" class="btn btn-save" id="updatePasswordBtn">
                                            Update Password
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="settings-section">
                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <h5 class="settings-title mb-0">
                                    <i class="fas fa-bell me-2"></i>
                                    Notification Preferences
                            </h5>
                            </div>
                            <form method="POST" action="">
                                <div class="mb-3">
                                    <!-- <div class="form-check form-switch mb-3">
                                        <input class="form-check-input query-notifications-toggle" type="checkbox" id="queryNotif" 
                                               <?php echo $query_notifications_enabled ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="queryNotif">
                                            New Query Notifications
                                        </label>
                                        <small class="d-block text-muted">Get notified when users submit new queries</small>
                                        <?php 
                                            $status_stmt = $conn->prepare("SELECT status, updated_at FROM admin_query_notification_settings WHERE admin_id = ?");
                                            $status_stmt->bind_param("i", $actual_admin_id);
                                            $status_stmt->execute();
                                            $status_result = $status_stmt->get_result();
                                            if ($status_row = $status_result->fetch_assoc()):
                                                $status = $status_row['status'];
                                                $alert_class = $status === 'active' ? 'alert-success' : 'alert-warning';
                                                $icon_class = $status === 'active' ? 'fa-bell' : 'fa-bell-slash';
                                        ?>
                                            <div class="alert <?php echo $alert_class; ?> mt-2">
                                                <i class="fas <?php echo $icon_class; ?> me-2"></i>
                                                Query notifications are currently <strong><?php echo htmlspecialchars($status); ?></strong>
                                                <div class="small text-muted mt-1">
                                                    Last updated: <?php echo date('F j, Y g:i A', strtotime($status_row['updated_at'])); ?>
                                    </div>
                                            </div>
                                        <?php 
                                            endif;
                                            $status_stmt->close();
                                        ?>
                                    </div> -->
                                    <div class="form-check form-switch mb-3">
                                        <input class="form-check-input security-alerts-toggle" type="checkbox" id="securityAlerts" 
                                               <?php echo $alerts_enabled ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="securityAlerts">
                                            Security Alerts
                                        </label>
                                        <small class="d-block text-muted">Receive alerts about security-related activities</small>
                                    <?php 
                                        $status_stmt = $conn->prepare("SELECT alert_status, updated_at FROM admin_security_alert_settings WHERE admin_id = ?");
                                        $status_stmt->bind_param("i", $actual_admin_id);
                                        $status_stmt->execute();
                                        $status_result = $status_stmt->get_result();
                                        if ($status_row = $status_result->fetch_assoc()):
                                            $status = $status_row['alert_status'];
                                            $alert_class = $status === 'enabled' ? 'alert-success' : 'alert-warning';
                                            $icon_class = $status === 'enabled' ? 'fa-bell' : 'fa-bell-slash';
                                    ?>
                                        <div class="alert <?php echo $alert_class; ?> mt-2">
                                            <i class="fas <?php echo $icon_class; ?> me-2"></i>
                                            Security alerts are currently <strong><?php echo htmlspecialchars($status); ?></strong>
                                            <div class="small text-muted mt-1">
                                                Last updated: <?php echo date('F j, Y g:i A', strtotime($status_row['updated_at'])); ?>
                                            </div>
                                        </div>
                                    <?php 
                                        endif;
                                        $status_stmt->close();
                                    ?>
                                </div>
                                </div>
                                <!-- <button type="submit" name="update_notifications" class="btn btn-save">Save Preferences</button> -->
                            </form>
                        </div>

                        <div class="settings-section">
                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <h5 class="settings-title mb-0">
                                    <i class="fas fa-history me-2"></i>
                                    Recent Activity
                                </h5>
                                <div class="dropdown">
                                    <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" id="filterDropdown" data-bs-toggle="dropdown">
                                        <i class="fas fa-filter me-2"></i>Filter
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li><a class="dropdown-item active" href="#" data-filter="all">All Activity</a></li>
                                        <li><a class="dropdown-item" href="#" data-filter="login">Login Activity</a></li>
                                        <li><a class="dropdown-item" href="#" data-filter="security">Security Events</a></li>
                                        <li><a class="dropdown-item" href="#" data-filter="profile">Profile Updates</a></li>
                                    </ul>
                    </div>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Date & Time</th>
                                            <th>Admin</th>
                                            <th>Activity</th>
                                            <th>Session Duration</th>
                                            <th>Details</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        // Number of records per page
                                        $records_per_page = 10;
                                        
                                        // Get current page
                                        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
                                        $offset = ($page - 1) * $records_per_page;

                                        // Get total number of records
                                        $total_records_sql = "SELECT COUNT(*) as count FROM tbl_admin_log l
                                                            JOIN tbl_admin a ON l.admin_id = a.admin_id";
                                        $total_records_result = $conn->query($total_records_sql);
                                        $total_records = $total_records_result->fetch_assoc()['count'];
                                        $total_pages = ceil($total_records / $records_per_page);

                                        // Get records for current page
                                        $activity_sql = "SELECT l.*, a.full_name as admin_name 
                                                       FROM tbl_admin_log l
                                                       JOIN tbl_admin a ON l.admin_id = a.admin_id
                                                       ORDER BY l.created_at DESC 
                                                       LIMIT ? OFFSET ?";
                                        $stmt = $conn->prepare($activity_sql);
                                        $stmt->bind_param("ii", $records_per_page, $offset);
                                        $stmt->execute();
                                        $activity_result = $stmt->get_result();

                                        if ($activity_result->num_rows > 0) {
                                            while ($activity = $activity_result->fetch_assoc()) {
                                                $activity_class = '';
                                                if (strpos(strtolower($activity['action_type']), 'failed') !== false) {
                                                    $activity_class = 'table-danger';
                                                } elseif (strpos(strtolower($activity['action_type']), 'success') !== false) {
                                                    $activity_class = 'table-success';
                                                }

                                                // Get session duration for login activities
                                                $session_duration = '';
                                                $action_type_lower = strtolower($activity['action_type']);
                                                if ($action_type_lower == 'login' || $action_type_lower == 'login_success') {
                                                    $session_duration = calculateSessionDuration($conn, $activity['admin_id'], $activity['created_at']);
                                                }

                                                // Clean up action details by removing IP address
                                                $details = $activity['action_details'];
                                                $details = preg_replace('/IP: [\d\.]+\s*/', '', $details);
                                                $details = preg_replace('/Location: [^)]+\)?\s*/', '', $details);
                                                ?>
                                                <tr class="<?php echo $activity_class; ?>" data-activity-type="<?php echo $action_type_lower; ?>">
                                                    <td><?php echo date('M j, Y g:i A', strtotime($activity['created_at'])); ?></td>
                                                    <td>
                                                        <span class="fw-medium <?php echo ($activity['admin_id'] == $actual_admin_id) ? 'text-primary' : ''; ?>">
                                                            <?php echo htmlspecialchars($activity['admin_name']); ?>
                                                            <?php if ($activity['admin_id'] == $actual_admin_id) echo ' (You)'; ?>
                                                        </span>
                                                    </td>
                                                    <td><?php echo getActivityDescription($activity['action_type'], $activity['table_name'], $activity['action_details']); ?></td>
                                                    <td>
                                                        <?php if ($session_duration): ?>
                                                            <span class="text-muted">
                                                                <i class="fas fa-clock me-1"></i>
                                                                <?php 
                                                                if ($session_duration === 'Active') {
                                                                    echo '<span class="badge bg-success">Active</span>';
                                                                } else {
                                                                    echo $session_duration;
                                                                }
                                                                ?>
                                                            </span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if (!empty($details)): ?>
                                                        <button type="button" class="btn btn-link btn-sm p-0" 
                                                                data-bs-toggle="tooltip" 
                                                                data-bs-placement="left" 
                                                                title="<?php echo htmlspecialchars($details); ?>">
                                                            <i class="fas fa-info-circle"></i>
                                                        </button>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                                <?php
                                            }
                                        } else {
                                            ?>
                                            <tr>
                                                <td colspan="5" class="text-center text-muted">No recent activity found</td>
                                        </tr>
                                            <?php
                                        }
                                        $stmt->close();
                                        ?>
                                    </tbody>
                                </table>
                                <?php if ($total_pages > 1): ?>
                                <nav aria-label="Activity navigation" class="mt-3">
                                    <ul class="pagination justify-content-center">
                                        <?php if ($page > 1): ?>
                                            <li class="page-item">
                                                <a class="page-link" href="?page=<?php echo ($page - 1); ?>" aria-label="Previous">
                                                    <span aria-hidden="true">Previous</span>
                                                </a>
                                            </li>
                                        <?php endif; ?>

                                        <?php
                                        // Show current page and adjacent pages
                                        for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                                            <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                                <a class="page-link" href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                                            </li>
                                        <?php endfor; ?>

                                        <?php if ($page < $total_pages): ?>
                                            <li class="page-item">
                                                <a class="page-link" href="?page=<?php echo ($page + 1); ?>" aria-label="Next">
                                                    <span aria-hidden="true">Next</span>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                    </ul>
                                </nav>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Profile picture upload preview
            const profilePictureContainer = document.querySelector('.profile-picture-container');
            const actualFileInput = document.getElementById('actualFileInput');
            
            if (profilePictureContainer && actualFileInput) {
                profilePictureContainer.addEventListener('click', () => {
                    actualFileInput.click();
                });
                
                actualFileInput.addEventListener('change', function(e) {
                    if (this.files && this.files[0]) {
                        const reader = new FileReader();
                        reader.onload = function(e) {
                            const container = document.querySelector('.profile-picture-container');
                            container.innerHTML = `
                                <img src="${e.target.result}" alt="Profile Picture" class="profile-picture">
                                <div class="profile-picture-overlay">
                                    <i class="fas fa-camera"></i>
                                </div>
                                <input type="file" name="profile_image" accept="image/*" hidden id="profilePictureInput"/>
                            `;
                            // Reattach event listener to new overlay
                            container.querySelector('.profile-picture-overlay').addEventListener('click', () => {
                                actualFileInput.click();
                            });
                        };
                        reader.readAsDataURL(this.files[0]);
                    }
                });
            }

            // Password strength indicator
            const passwordInput = document.getElementById('new_password');
            const strengthMeter = document.querySelector('.password-strength');
            
            if (passwordInput && strengthMeter) {
                passwordInput.addEventListener('input', function() {
                    const password = this.value;
                    let strength = 0;
                    
                    if (password.length >= 8) strength++;
                    if (password.match(/[a-z]/) && password.match(/[A-Z]/)) strength++;
                    if (password.match(/\d/)) strength++;
                    if (password.match(/[^a-zA-Z\d]/)) strength++;

                    strengthMeter.className = 'password-strength';
                    if (strength <= 2) {
                        strengthMeter.classList.add('strength-weak');
                    } else if (strength === 3) {
                        strengthMeter.classList.add('strength-medium');
                    } else {
                        strengthMeter.classList.add('strength-strong');
                    }
                });
            }

            // Password visibility toggle
            document.querySelectorAll('.password-toggle').forEach(toggle => {
                toggle.addEventListener('click', function() {
                    const input = this.previousElementSibling;
                    const type = input.getAttribute('type') === 'password' ? 'text' : 'password';
                    input.setAttribute('type', type);
                    this.classList.toggle('fa-eye');
                    this.classList.toggle('fa-eye-slash');
                });
            });

            // Two-factor authentication toggle
            const twoFactorToggle = document.getElementById('twoFactorToggle');
            if (twoFactorToggle) {
                twoFactorToggle.addEventListener('change', function() {
                    const formData = new FormData();
                    formData.append('toggle_2fa', '1');
                    formData.append('enable', this.checked.toString());

                    fetch('settings.php', {
                        method: 'POST',
                        body: formData
                    }).then(response => {
                        if (!response.ok) {
                            throw new Error('Network response was not ok');
                        }
                        window.location.reload();
                    }).catch(error => {
                        console.error('Error:', error);
                        alert('Error updating two-factor authentication status');
                        this.checked = !this.checked; // Revert the toggle
                    });
                });
            }

            // Query notifications toggle
            const queryNotificationsToggle = document.querySelector('.query-notifications-toggle');
            if (queryNotificationsToggle) {
                queryNotificationsToggle.addEventListener('change', function() {
                    const formData = new FormData();
                    formData.append('toggle_query_notifications', '1');
                    formData.append('enable', this.checked.toString());

                    fetch('settings.php', {
                        method: 'POST',
                        body: formData
                    }).then(response => {
                        if (!response.ok) {
                            throw new Error('Network response was not ok');
                        }
                        window.location.reload();
                    }).catch(error => {
                        console.error('Error:', error);
                        alert('Error updating query notifications status');
                        this.checked = !this.checked; // Revert the toggle
                    });
                });
            }

            // Security alerts toggle
            const securityAlertsToggle = document.querySelector('.security-alerts-toggle');
            if (securityAlertsToggle) {
                securityAlertsToggle.addEventListener('change', function() {
                    const formData = new FormData();
                    formData.append('toggle_alerts', '1');
                    formData.append('enable', this.checked.toString());

                    fetch('settings.php', {
                        method: 'POST',
                        body: formData
                    }).then(response => {
                        if (!response.ok) {
                            throw new Error('Network response was not ok');
                        }
                        window.location.reload();
                    }).catch(error => {
                        console.error('Error:', error);
                        alert('Error updating security alerts status');
                        this.checked = !this.checked; // Revert the toggle
                    });
                });
            }

            // Activity filtering
            const filterDropdown = document.querySelector('.dropdown-menu');
            if (filterDropdown) {
                filterDropdown.querySelectorAll('.dropdown-item').forEach(item => {
                    item.addEventListener('click', function(e) {
                    e.preventDefault();
                        const filterType = this.dataset.filter;
                        
                        // Update dropdown button text
                        document.querySelector('#filterDropdown').innerHTML = `
                            <i class="fas fa-filter me-2"></i>${this.textContent}
                        `;
                        
                        // Update active state
                        filterDropdown.querySelectorAll('.dropdown-item').forEach(el => {
                            el.classList.remove('active');
                        });
                        this.classList.add('active');
                        
                        // Filter table rows
                        const rows = document.querySelectorAll('tbody tr');
                        rows.forEach(row => {
                            const activityType = row.dataset.activityType;
                            if (filterType === 'all') {
                                row.style.display = '';
                            } else {
                                row.style.display = activityType.includes(filterType.toLowerCase()) ? '' : 'none';
                            }
                        });
                    });
                });
            }

            // Initialize tooltips
            const tooltips = document.querySelectorAll('[data-bs-toggle="tooltip"]');
            tooltips.forEach(tooltip => new bootstrap.Tooltip(tooltip));

            // Password validation
            const newPassword = document.getElementById('new_password');
            const confirmPassword = document.getElementById('confirm_password');
            const requirements = document.querySelector('.password-requirements');
            const requirementItems = document.querySelectorAll('.requirement');
            const matchMessage = document.querySelector('.password-match-message');
            const submitButton = document.getElementById('updatePasswordBtn');

            function validatePassword(password) {
                const validations = {
                    length: password.length >= 6,
                    number: /\d/.test(password),
                    letter: /[a-zA-Z]/.test(password),
                    special: /[!@#$%^&*(),.?":{}|<>]/.test(password)
                };

                let allValid = true;
                requirementItems.forEach(req => {
                    const type = req.dataset.requirement;
                    const icon = req.querySelector('i');
                    if (validations[type]) {
                        icon.classList.remove('fa-times-circle', 'text-danger');
                        icon.classList.add('fa-check-circle', 'text-success');
                    } else {
                        allValid = false;
                        icon.classList.remove('fa-check-circle', 'text-success');
                        icon.classList.add('fa-times-circle', 'text-danger');
                    }
                });

                // Show/hide requirements based on validation state
                if (password.length === 0) {
                    requirements.classList.add('d-none');
                } else if (!allValid) {
                    requirements.classList.remove('d-none');
                } else {
                    setTimeout(() => requirements.classList.add('d-none'), 1000); // Hide after 1 second if all valid
                }

                return allValid;
            }

            function checkPasswordMatch() {
                const password = newPassword.value;
                const confirmValue = confirmPassword.value;

                if (confirmValue === '') {
                    matchMessage.textContent = '';
                    matchMessage.className = 'password-match-message mt-2 small';
                    return false;
                } else if (password === confirmValue) {
                    matchMessage.textContent = '✓ Passwords match';
                    matchMessage.className = 'password-match-message mt-2 small match';
                    return true;
                } else {
                    matchMessage.textContent = '✗ Passwords do not match';
                    matchMessage.className = 'password-match-message mt-2 small mismatch';
                    return false;
                }
            }

            // Enable submit button when all validations pass
            function updateSubmitButton() {
                const currentPassword = document.querySelector('input[name="current_password"]').value;
                const isPasswordValid = validatePassword(newPassword.value);
                const doPasswordsMatch = checkPasswordMatch();
                
                submitButton.disabled = !(currentPassword && isPasswordValid && doPasswordsMatch);
            }

            // Show requirements when password field is focused
            if (newPassword) {
                newPassword.addEventListener('focus', function() {
                    if (this.value.length > 0) {
                        requirements.classList.remove('d-none');
                    }
                });

                // Add input event listeners
                newPassword.addEventListener('input', updateSubmitButton);
                confirmPassword.addEventListener('input', updateSubmitButton);
                document.querySelector('input[name="current_password"]').addEventListener('input', updateSubmitButton);
            }

            // OTP Input Handling
            const otpInputs = document.querySelectorAll('.otp-inputs input');
            
            if (otpInputs.length > 0) {
                // Focus the first input on load
                otpInputs[0].focus();

                // Start OTP Timer
                const timerElement = document.getElementById('otpTimer');
                if (timerElement) {
                    let timeLeft = 60;
                    const timer = setInterval(() => {
                        timeLeft--;
                        timerElement.textContent = timeLeft;
                        
                        if (timeLeft <= 0) {
                            clearInterval(timer);
                            
                            // Disable all OTP inputs
                            otpInputs.forEach(input => {
                                input.disabled = true;
                            });

                            // Change verify button state
                            const verifyButton = document.querySelector('button[name="verify_password_otp"]');
                            if (verifyButton) {
                                verifyButton.disabled = true;
                                verifyButton.innerHTML = '<i class="fas fa-times-circle me-2"></i>Code Expired';
                                verifyButton.classList.remove('btn-save');
                                verifyButton.classList.add('btn-danger');
                            }

                            // Show expiration message
                            const otpContainer = document.querySelector('.otp-container');
                            if (otpContainer) {
                                const expirationAlert = document.createElement('div');
                                expirationAlert.className = 'alert alert-danger mt-3';
                                expirationAlert.innerHTML = '<i class="fas fa-exclamation-circle me-2"></i>Verification code has expired. Redirecting to request new code...';
                                otpContainer.appendChild(expirationAlert);

                                // Send a POST request to clear the session variables
                                fetch('settings.php', {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/x-www-form-urlencoded',
                                    },
                                    body: 'clear_otp_session=1'
                                }).then(() => {
                                    // Redirect back to settings page after 2 seconds
                                    setTimeout(() => {
                                        window.location.href = 'settings.php';
                                    }, 2000);
                                });
                            }
                        }
                    }, 1000);
                }

                otpInputs.forEach((input, index) => {
                    // Restrict to numbers only on keypress
                    input.addEventListener('keypress', function(e) {
                        if (e.key < '0' || e.key > '9') {
                    e.preventDefault();
                        }
                    });

                    // Handle input and auto-advance
                    input.addEventListener('input', function(e) {
                        // Remove non-numeric characters
                        this.value = this.value.replace(/[^0-9]/g, '');

                        // Move to next input if a digit is entered
                        if (this.value.length === 1 && index < otpInputs.length - 1) {
                            otpInputs[index + 1].focus();
                        }
                    });

                    // Handle backspace and move to previous
                    input.addEventListener('keydown', function(e) {
                        if (e.key === 'Backspace' && this.value === '' && index > 0) {
                            otpInputs[index - 1].focus();
                            e.preventDefault();
                        }
                    });
                });

                // Handle paste
                document.querySelector('.otp-inputs').addEventListener('paste', function(e) {
                    e.preventDefault();
                    const pasteData = e.clipboardData.getData('text').replace(/[^0-9]/g, '').slice(0, 4);
                    
                    if (pasteData) {
                        otpInputs.forEach((input, index) => {
                            if (pasteData[index]) {
                                input.value = pasteData[index];
                                if (index < otpInputs.length - 1) {
                                    otpInputs[index + 1].focus();
                                }
                            } else {
                                input.value = ''; // Clear remaining fields
                            }
                        });
                    }
                });
            }

            // Form validation functions
            function validateFullName(name) {
                // Name should be 2-50 characters, only letters, spaces, and hyphens
                const nameRegex = /^[A-Za-z\s-]{2,50}$/;
                if (!name) {
                    return { isValid: false, message: 'Full name is required' };
                }
                if (!nameRegex.test(name)) {
                    return { isValid: false, message: 'Name should contain only letters, spaces, and hyphens (2-50 characters)' };
                }
                return { isValid: true, message: 'Valid name' };
            }

            function validateEmail(email) {
                // Basic email validation
                const emailRegex = /^[a-zA-Z0-9._-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/;
                const allowedDomains = ['gmail.com', 'hotmail.com', 'yahoo.com', 'outlook.com', 'icloud.com'];
                
                if (!email) {
                    return { isValid: false, message: 'Email is required' };
                }
                if (!emailRegex.test(email)) {
                    return { isValid: false, message: 'Invalid email format' };
                }
                
                const domain = email.split('@')[1];
                if (!allowedDomains.includes(domain)) {
                    return { isValid: false, message: 'Please use a valid email domain (gmail.com, hotmail.com, etc.)' };
                }
                
                return { isValid: true, message: 'Valid email' };
            }

            function validatePhone(phone) {
                // Phone number should be 10 digits, optionally with country code
                const phoneRegex = /^(\+\d{1,3}[-\s]?)?\d{10}$/;
                if (!phone) {
                    return { isValid: true, message: '' }; // Phone is optional
                }
                if (!phoneRegex.test(phone.replace(/[\s()-]/g, ''))) {
                    return { isValid: false, message: 'Invalid phone number format (10 digits, optional country code)' };
                }
                return { isValid: true, message: 'Valid phone number' };
            }

            function setupFieldValidation(inputId, validationFunction, feedbackId) {
                const input = document.getElementById(inputId);
                const feedback = document.getElementById(feedbackId);
                
                if (input && feedback) {
                    input.addEventListener('input', function() {
                        const result = validationFunction(this.value.trim());
                        
                        // Remove all existing classes
                        this.classList.remove('is-valid', 'is-invalid');
                        
                        // Add appropriate class based on validation
                        if (this.value.trim()) {
                            this.classList.add(result.isValid ? 'is-valid' : 'is-invalid');
                        }
                        
                        // Update feedback message
                        feedback.textContent = result.message;
                        feedback.style.color = result.isValid ? '#198754' : '#dc3545';
                        feedback.style.display = this.value.trim() ? 'block' : 'none';
                    });
                }
            }

            // Setup validation for each field
            setupFieldValidation('fullName', validateFullName, 'fullNameFeedback');
            setupFieldValidation('email', validateEmail, 'emailFeedback');
            setupFieldValidation('phoneNumber', validatePhone, 'phoneFeedback');

            // Form submission validation
            const profileForm = document.getElementById('profileForm');
            if (profileForm) {
                profileForm.addEventListener('submit', function(e) {
                    const fullName = document.getElementById('fullName').value.trim();
                    const email = document.getElementById('email').value.trim();
                    const phone = document.getElementById('phoneNumber').value.trim();
                    
                    const nameValidation = validateFullName(fullName);
                    const emailValidation = validateEmail(email);
                    const phoneValidation = validatePhone(phone);
                    
                    if (!nameValidation.isValid || !emailValidation.isValid || !phoneValidation.isValid) {
                        e.preventDefault();
                        
                        if (!nameValidation.isValid) {
                            document.getElementById('fullName').classList.add('is-invalid');
                        }
                        if (!emailValidation.isValid) {
                            document.getElementById('email').classList.add('is-invalid');
                        }
                        if (!phoneValidation.isValid) {
                            document.getElementById('phoneNumber').classList.add('is-invalid');
                        }
                    }
                });
            }
        });

        document.addEventListener('DOMContentLoaded', function() {
            const pruneLink = document.getElementById('pruneManagerLink');
            const pruneDropdown = document.getElementById('pruneDropdownMenu');

            if (pruneLink && pruneDropdown) {
                pruneLink.addEventListener('click', function(e) {
                    e.preventDefault();
                    pruneDropdown.classList.toggle('show');
                });

                // Optional: close dropdown when clicking outside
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
        });
    </script>
</body>
</html>