<?php
session_start();

// Set timezone to IST (Asia/Kolkata)
date_default_timezone_set('Asia/Kolkata');

include 'database-connection.php';

// Add PHPMailer includes at the top
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;
require 'vendor/autoload.php';

$error = '';

// Function to get location details using IP address
function getLocationDetails($ip_address) {
    // Check for loopback IPs
    if ($ip_address === '::1' || $ip_address === '127.0.0.1') {
        return 'Localhost (Development Environment)';
    }

    // Check for private IP ranges
    if (filter_var($ip_address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        if (
            preg_match('/^10\./', $ip_address) || // 10.0.0.0/8
            preg_match('/^172\.(1[6-9]|2[0-9]|3[0-1])\./', $ip_address) || // 172.16.0.0/12
            preg_match('/^192\.168\./', $ip_address) // 192.168.0.0/16
        ) {
            return 'Private Network (Location not available)';
        }
    }

    $location_info = 'Unknown';
    $attempted_apis = [];

    // Try ip-api.com first
    try {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, "http://ip-api.com/json/{$ip_address}?fields=status,city,country,regionName,lat,lon,isp,query");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        
        $ip_data = curl_exec($ch);
        
        if (curl_errno($ch)) {
            throw new Exception('cURL error: ' . curl_error($ch));
        }
        
        curl_close($ch);
        
        error_log("IP-API raw response for IP {$ip_address}: " . $ip_data);
        
        $ip_info = json_decode($ip_data, true);
        
        if ($ip_info && isset($ip_info['status']) && $ip_info['status'] === 'success') {
            $location_info = sprintf(
                '%s, %s, %s (Lat: %s, Lon: %s, ISP: %s)',
                $ip_info['city'] ?? 'Unknown City',
                $ip_info['regionName'] ?? 'Unknown Region',
                $ip_info['country'] ?? 'Unknown Country',
                $ip_info['lat'] ?? 'N/A',
                $ip_info['lon'] ?? 'N/A',
                $ip_info['isp'] ?? 'Unknown ISP'
            );
            return $location_info; // Success, return early
        } else {
            throw new Exception('IP-API response failed: ' . ($ip_info['message'] ?? 'No data returned'));
        }
    } catch (Exception $e) {
        error_log("Error getting location from ip-api.com for IP {$ip_address}: " . $e->getMessage());
        $attempted_apis[] = 'ip-api.com';
    }

    // Fallback to ipinfo.io if ip-api.com fails
    try {
        $ch = curl_init();
        // Replace YOUR_IPINFO_TOKEN with your actual ipinfo.io token
        curl_setopt($ch, CURLOPT_URL, "http://ipinfo.io/{$ip_address}/json?token=YOUR_IPINFO_TOKEN");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        
        $ip_data = curl_exec($ch);
        
        if (curl_errno($ch)) {
            throw new Exception('cURL error: ' . curl_error($ch));
        }
        
        curl_close($ch);
        
        error_log("IPInfo raw response for IP {$ip_address}: " . $ip_data);
        
        $ip_info = json_decode($ip_data, true);
        
        if ($ip_info && isset($ip_info['city'], $ip_info['country'])) {
            $location_info = sprintf(
                '%s, %s (Lat: %s, Lon: %s, ISP: %s)',
                $ip_info['city'] ?? 'Unknown City',
                $ip_info['country'] ?? 'Unknown Country',
                $ip_info['loc'] ? explode(',', $ip_info['loc'])[0] : 'N/A', // Latitude
                $ip_info['loc'] ? explode(',', $ip_info['loc'])[1] : 'N/A', // Longitude
                $ip_info['org'] ?? 'Unknown ISP'
            );
            return $location_info;
        } else {
            throw new Exception('IPInfo response failed: No valid data returned');
        }
    } catch (Exception $e) {
        error_log("Error getting location from ipinfo.io for IP {$ip_address}: " . $e->getMessage());
        $attempted_apis[] = 'ipinfo.io';
    }

    // If both APIs fail, return a generic message
    return 'Unknown (Could not retrieve location data at this time)';
}

// Function to send security alert email
function sendSecurityAlert($email, $ip_address, $reason) {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'leafandroots743@gmail.com';
        $mail->Password = 'xvwo agbs leef czdj';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = 587;

        $mail->setFrom('leafandroots743@gmail.com', 'Leaf and Roots Security');
        $mail->addAddress($email);

        // Get location details
        $location_info = getLocationDetails($ip_address);

        $mail->isHTML(true);
        $mail->Subject = 'Security Alert - Failed Login Attempt';
        $mail->Body = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                <h2 style='color: #dc3545;'>⚠️ Security Alert</h2>
                <p>A failed login attempt was detected on your Leaf and Roots admin account.</p>
                <div style='background: #f8f9fa; padding: 15px; border-radius: 5px; margin: 20px 0;'>
                    <p><strong>Details:</strong></p>
                    <ul>
                        <li>Time: " . date('Y-m-d H:i:s') . "</li>
                        <li>IP Address: {$ip_address}</li>
                        <li>Location: {$location_info}</li>
                        <li>Reason: {$reason}</li>
                    </ul>
                </div>
                <p>If this wasn't you, we recommend:</p>
                <ol>
                    <li>Change your password immediately</li>
                    <li>Contact support if you notice any suspicious activity</li>
                </ol>
                <p style='color: #6c757d; font-size: 0.9em;'>This is an automated security alert. Please do not reply to this email.</p>
            </div>";

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Failed to send security alert email: " . $mail->ErrorInfo);
        return false;
    }
}

// Function to log admin actions
function logAdminAction($conn, $admin_id, $action_type, $table_name = null, $record_id = null, $action_details) {
    try {
        $stmt = $conn->prepare("INSERT INTO tbl_admin_log (admin_id, action_type, table_name, record_id, action_details) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("issss", $admin_id, $action_type, $table_name, $record_id, $action_details);
        $stmt->execute();
        return true;
    } catch (Exception $e) {
        error_log("Error logging admin action: " . $e->getMessage());
        return false;
    }
}

// Function to generate login OTP (UPDATED: 1 minute expiry)
function generateLoginOTP($conn, $admin_id) {
    // Generate 6-digit OTP
    $otp = str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
    $expires_at = date('Y-m-d H:i:s', strtotime('+1 minute')); // OTP valid for 1 minute
    
    // Clear any existing OTPs for this admin
    $clear_stmt = $conn->prepare("DELETE FROM admin_login_otp WHERE admin_id = ? AND used = FALSE");
    $clear_stmt->bind_param("i", $admin_id);
    $clear_stmt->execute();
    $clear_stmt->close();
    
    // Insert new OTP
    $insert_stmt = $conn->prepare("INSERT INTO admin_login_otp (admin_id, otp_code, expires_at, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)");
    $insert_stmt->bind_param("issss", $admin_id, $otp, $expires_at, $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']);
    $insert_stmt->execute();
    $insert_stmt->close();
    
    error_log("Generated login OTP for admin_id $admin_id: $otp (expires at: $expires_at)");
    return $otp;
}

// Function to send login OTP email
function sendLoginOTPEmail($email, $otp, $admin_name) {
    error_log("Attempting to send login OTP email to: $email");
    
    $mail = new PHPMailer(true);
    try {
        $mail->SMTPDebug = 0;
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
        $mail->Timeout = 30;
        $mail->SMTPKeepAlive = true;

        $mail->setFrom('leafandroots743@gmail.com', 'Leaf and Roots Admin');
        $mail->addAddress($email);
        $mail->addReplyTo('leafandroots743@gmail.com', 'Information');

        $mail->isHTML(true);
        $mail->Subject = 'Login Verification Code - Leaf and Roots';
        $mail->Body = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                <h2 style='color: #00a859;'>Leaf and Roots Admin Login</h2>
                <p>Hello <strong>$admin_name</strong>,</p>
                <p>Your verification code for admin login is:</p>
                <div style='background: #f8f9fa; padding: 20px; text-align: center; font-size: 32px; font-weight: bold; letter-spacing: 5px; color: #00a859; border-radius: 8px; margin: 20px 0;'>
                    $otp
                </div>
                <p><strong style='color: #dc3545;'>This code will expire in 1 minute.</strong></p>
                <p>If you didn't request this code, please ignore this email or contact support immediately as someone may be trying to access your account.</p>
                <hr>
                <p style='color: #666; font-size: 12px;'>This is an automated message from Leaf and Roots Admin System.</p>
            </div>
        ";
        $mail->AltBody = "Your login verification code is: $otp. This code will expire in 1 minute. If you didn't request this, please contact support immediately as someone may be trying to access your account.";

        error_log("Sending login OTP email with code: $otp");
        $result = $mail->send();
        error_log("Login OTP email sent successfully to: $email");
        return true;
    } catch (Exception $e) {
        error_log("Login OTP email sending failed: " . $mail->ErrorInfo);
        error_log("Exception details: " . $e->getMessage());
        return false;
    }
}

// Handle OTP verification for login
if (isset($_POST['verify_otp'])) {
    $entered_otp = implode("", $_POST['otp']);
    
    if (!isset($_SESSION['pending_admin_id']) || !isset($_SESSION['pending_login_id'])) {
        $error = "Session expired. Please login again.";
    } else {
        $admin_id = $_SESSION['pending_admin_id'];
        
        // Validate OTP
        $stmt = $conn->prepare("
            SELECT otp_code, expires_at, used 
            FROM admin_login_otp 
            WHERE admin_id = ? AND used = FALSE 
            ORDER BY created_at DESC 
            LIMIT 1
        ");
        $stmt->bind_param("i", $admin_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $otp_data = $result->fetch_assoc();
            
            // Check if OTP is expired
            if (strtotime($otp_data['expires_at']) < time()) {
                $error = "Verification code has expired. Please login again.";
                
                // Send suspicious activity alert for expired OTP
                sendSecurityAlert(
                    $_SESSION['pending_email'],
                    $_SERVER['REMOTE_ADDR'],
                    'Expired OTP attempt'
                );
                
                // Clear session and redirect
                unset($_SESSION['pending_admin_id'], $_SESSION['pending_login_id'], 
                      $_SESSION['pending_full_name'], $_SESSION['pending_email']);
            } else if ($entered_otp === $otp_data['otp_code']) {
                // Mark OTP as used
                $update_stmt = $conn->prepare("UPDATE admin_login_otp SET used = TRUE WHERE admin_id = ? AND otp_code = ?");
                $update_stmt->bind_param("is", $admin_id, $entered_otp);
                $update_stmt->execute();
                $update_stmt->close();
                
                // Set session variables for successful login
                $_SESSION['login_id'] = $_SESSION['pending_login_id'];
                $_SESSION['user_type'] = 'admin';
                $_SESSION['admin_id'] = $admin_id;
                $_SESSION['full_name'] = $_SESSION['pending_full_name'];
                $_SESSION['admin_email'] = $_SESSION['pending_email'];
                
                // Update last login
                $update_sql = "UPDATE tbl_login SET last_login = NOW() WHERE login_id = ?";
                $update_stmt = $conn->prepare($update_sql);
                $update_stmt->bind_param("i", $_SESSION['pending_login_id']);
                $update_stmt->execute();
                $update_stmt->close();
                
                // Log successful OTP verification
                $location = getLocationDetails($_SERVER['REMOTE_ADDR']);
                logAdminAction(
                    $conn,
                    $admin_id,
                    'otp_verified',
                    'tbl_login',
                    $_SESSION['pending_login_id'],
                    "OTP verified successfully for login from IP: {$_SERVER['REMOTE_ADDR']}, Location: {$location}"
                );
                
                logAdminAction(
                    $conn,
                    $admin_id,
                    'login_success',
                    'tbl_login',
                    $_SESSION['pending_login_id'],
                    "Login successful with 2FA from IP: {$_SERVER['REMOTE_ADDR']}, Location: {$location}"
                );
                
                // Clear pending session
                unset($_SESSION['pending_admin_id'], $_SESSION['pending_login_id'], 
                      $_SESSION['pending_full_name'], $_SESSION['pending_email']);
                
                header("Location: admindashboard.php");
                exit();
            } else {
                $error = "Invalid verification code. Please try again.";
                
                // Log failed OTP attempt
                logAdminAction(
                    $conn,
                    $admin_id,
                    'login_failed',
                    'tbl_login',
                    $_SESSION['pending_login_id'],
                    "Invalid OTP entered for login from IP: {$_SERVER['REMOTE_ADDR']}"
                );
                
                // Send suspicious activity alert for invalid OTP
                sendSecurityAlert(
                    $_SESSION['pending_email'],
                    $_SERVER['REMOTE_ADDR'],
                    'Invalid OTP attempt'
                );
            }
        } else {
            $error = "No valid verification code found. Please login again.";
            unset($_SESSION['pending_admin_id'], $_SESSION['pending_login_id'], 
                  $_SESSION['pending_full_name'], $_SESSION['pending_email']);
        }
        
        $stmt->close();
    }
}

// Handle resend OTP
if (isset($_POST['resend_otp'])) {
    if (isset($_SESSION['pending_admin_id'])) {
        $admin_id = $_SESSION['pending_admin_id'];
        $email = $_SESSION['pending_email'];
        $full_name = $_SESSION['pending_full_name'];
        
        // Generate new OTP
        $otp = generateLoginOTP($conn, $admin_id);
        
        if (sendLoginOTPEmail($email, $otp, $full_name)) {
            $_SESSION['success_message'] = "New verification code sent to your email.";
            header("Location: login.php?otp_verification=1");
            exit();
        } else {
            $error = "Failed to send verification code. Please try again.";
        }
    } else {
        $error = "Session expired. Please login again.";
    }
}

// Handle regular login form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['verify_otp']) && !isset($_POST['resend_otp'])) {
    $email = $conn->real_escape_string($_POST['email']);
    $password = $_POST['password'];
    
    // Validate email format
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format";
    } else {
        // Check login credentials
        $sql = "SELECT l.login_id, l.email, l.password, l.user_type, l.is_active,
                       CASE 
                           WHEN l.user_type = 'admin' THEN 
                               (SELECT alerts_enabled 
                                FROM admin_security_alert_settings 
                                WHERE admin_id = (SELECT admin_id FROM tbl_admin WHERE login_id = l.login_id))
                           ELSE NULL
                       END as security_alerts_enabled,
                       CASE 
                           WHEN l.user_type = 'admin' THEN 
                               (SELECT admin_id 
                                FROM tbl_admin 
                                WHERE login_id = l.login_id)
                           ELSE NULL
                       END as admin_id,
                       CASE 
                           WHEN l.user_type = 'admin' THEN 
                               (SELECT full_name 
                                FROM tbl_admin 
                                WHERE login_id = l.login_id)
                           ELSE NULL
                       END as full_name,
                       CASE 
                           WHEN l.user_type = 'admin' THEN 
                               (SELECT login_two_step_status 
                                FROM admin_login_two_step 
                                WHERE admin_id = (SELECT admin_id FROM tbl_admin WHERE login_id = l.login_id))
                           ELSE NULL
                       END as login_2fa_status
               FROM tbl_login l
               WHERE l.email = ?";
               
        $stmt = $conn->prepare($sql);
        
        if ($stmt === false) {
            $error = "Database error: " . $conn->error;
        } else {
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $user = $result->fetch_assoc();
                
                // Check if account is active
                if ($user['is_active'] == 0) {
                    $error = "Your account has been deactivated. Please contact the administrator.";
                    
                    // Log deactivated account login attempt for admin
                    if ($user['user_type'] === 'admin') {
                        logAdminAction(
                            $conn,
                            $user['admin_id'],
                            'login_attempt',
                            'tbl_login',
                            $user['login_id'],
                            'Failed login attempt: Account deactivated'
                        );
                        
                        // Send security alert if enabled
                        if ($user['security_alerts_enabled'] == 0) {
                            sendSecurityAlert($email, $_SERVER['REMOTE_ADDR'], 'Login attempt on deactivated account');
                        }
                    }
                } else if (password_verify($password, $user['password'])) {
                    // Check if login 2FA is enabled for admin
                    if ($user['user_type'] === 'admin' && $user['login_2fa_status'] === 'enabled') {
                        // Generate and send OTP for login verification
                        $otp = generateLoginOTP($conn, $user['admin_id']);
                        
                        if (sendLoginOTPEmail($user['email'], $otp, $user['full_name'])) {
                            // Store admin info in session for OTP verification
                            $_SESSION['pending_admin_id'] = $user['admin_id'];
                            $_SESSION['pending_login_id'] = $user['login_id'];
                            $_SESSION['pending_full_name'] = $user['full_name'];
                            $_SESSION['pending_email'] = $user['email'];
                            
                            // Log OTP sent event
                            logAdminAction(
                                $conn,
                                $user['admin_id'],
                                'otp_sent',
                                'tbl_login',
                                $user['login_id'],
                                "OTP sent for login verification to " . $user['email']
                            );
                            
                            // Redirect to OTP verification page
                            header("Location: login.php?otp_verification=1");
                            exit();
                        } else {
                            $error = "Failed to send verification code. Please try again.";
                            
                            // Log failed OTP send
                            logAdminAction(
                                $conn,
                                $user['admin_id'],
                                'login_failed',
                                'tbl_login',
                                $user['login_id'],
                                'Failed to send OTP email'
                            );
                        }
                    } else {
                        // No login 2FA required, log in directly
                        $_SESSION['login_id'] = $user['login_id'];
                        $_SESSION['user_type'] = $user['user_type'];
                        
                        // Update last login
                        $update_sql = "UPDATE tbl_login SET last_login = NOW() WHERE login_id = ?";
                        $update_stmt = $conn->prepare($update_sql);
                        $update_stmt->bind_param("i", $user['login_id']);
                        $update_stmt->execute();
                        $update_stmt->close();
                        
                        if ($user['user_type'] === 'admin') {
                            $_SESSION['admin_email'] = $user['email'];
                            $_SESSION['admin_id'] = $user['admin_id'];
                            $_SESSION['full_name'] = $user['full_name'];
                            $location = getLocationDetails($_SERVER['REMOTE_ADDR']);
                            logAdminAction(
                                $conn,
                                $user['admin_id'],
                                'login_success',
                                'tbl_login',
                                $user['login_id'],
                                "Direct login without 2FA from IP: {$_SERVER['REMOTE_ADDR']}, Location: {$location}"
                            );
                            header("Location: admindashboard.php");
                        } elseif ($user['user_type'] === 'staff') {
                            // Get staff details
                            $staff_sql = "SELECT staff_id, first_name, last_name, phone_number 
                                        FROM tbl_staff 
                                        WHERE login_id = ?";
                            $staff_stmt = $conn->prepare($staff_sql);
                            $staff_stmt->bind_param("i", $user['login_id']);
                            $staff_stmt->execute();
                            $staff_result = $staff_stmt->get_result();
                            
                            if ($staff_data = $staff_result->fetch_assoc()) {
                                $_SESSION['staff_id'] = $staff_data['staff_id'];
                                $_SESSION['staff_name'] = $staff_data['first_name'] . ' ' . $staff_data['last_name'];
                                $_SESSION['staff_email'] = $user['email'];
                                $_SESSION['staff_phone'] = $staff_data['phone_number'];
                            }
                            header("Location: staffdashboard.php");
                        }
                        exit();
                    }
                } else {
                    $error = "Invalid password";
                    
                    // Log failed login attempt for admin
                    if ($user['user_type'] === 'admin') {
                        logAdminAction(
                            $conn,
                            $user['admin_id'],
                            'login_failed',
                            'tbl_login',
                            $user['login_id'],
                            "Failed login attempt: Invalid password from IP: {$_SERVER['REMOTE_ADDR']}"
                        );
                        
                        // Send security alert if enabled
                        if ($user['security_alerts_enabled'] == 0) {
                            sendSecurityAlert($email, $_SERVER['REMOTE_ADDR'], 'Invalid password attempt');
                        }
                    }
                }
            } else {
                $error = "No account found. Please check your email or create an account.";
                
                // Log unknown email login attempt
                error_log("Login attempt with unknown email: $email from IP: {$_SERVER['REMOTE_ADDR']}");
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="theme-color" content="#1b4d3e">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>Login - Leaf and Roots</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #1b4d3e;
            --secondary-color: #2d7a5e;
            --text-color: #1a1a1a;
            --light-bg: #f8f9fa;
            --glass-bg: rgba(255,255,255,0.82);
            --glass-blur: 15px;
        }

        body {
            font-family: 'Poppins', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: url('pic4.webp') no-repeat center center fixed;
            background-size: cover;
            position: relative;
        }

        body::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(to bottom, rgba(0, 0, 0, 0.3), rgba(0, 0, 0, 0.4));
            z-index: 0;
        }

        .login-wrapper {
            width: 100%;
            max-width: 420px;
            position: relative;
            z-index: 1;
        }

        .login-card {
            background: var(--glass-bg);
            border-radius: 20px;
            box-shadow: 0 8px 32px 0 rgba(0, 0, 0, 0.2);
            overflow: hidden;
            backdrop-filter: blur(var(--glass-blur));
            -webkit-backdrop-filter: blur(var(--glass-blur));
        }

        .login-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 40px 0 rgba(0, 0, 0, 0.25);
        }

        .login-header {
            background: linear-gradient(135deg, rgba(27, 77, 62, 0.97) 0%, rgba(45, 122, 94, 0.97) 100%);
            padding: 2.5rem 2rem 2rem 2rem;
            text-align: center;
            color: white;
        }

        .login-header img {
            width: 90px;
            height: 90px;
            margin-bottom: 1.2rem;
            border-radius: 50%;
            box-shadow: 0 4px 16px rgba(0,0,0,0.2);
            background: #fff;
            object-fit: cover;
            padding: 3px;
            border: 2px solid rgba(255,255,255,0.3);
        }

        .login-header h4 {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.4rem;
            text-shadow: 0 2px 4px rgba(0,0,0,0.1);
            letter-spacing: 0.5px;
        }

        .login-header p {
            font-size: 1rem;
            opacity: 0.95;
            text-shadow: 0 1px 2px rgba(0,0,0,0.1);
        }

        .login-body {
            padding: 2.2rem 2rem;
            background: rgba(255,255,255,0.9);
        }

        .form-control {
            height: 48px;
            border-radius: 12px;
            background: rgba(255,255,255,0.9);
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            border: none;
            padding: 0.75rem 1rem;
            font-size: 1rem;
            transition: all 0.3s ease;
            color: var(--text-color);
        }

        .form-control:focus {
            box-shadow: 0 0 0 3px rgba(27, 77, 62, 0.15);
            background: #fff;
            outline: none;
        }

        .form-label {
            font-weight: 600;
            color: var(--primary-color);
            font-size: 0.95rem;
            margin-bottom: 0.5rem;
            letter-spacing: 0.3px;
        }

        .input-group-text {
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 45px;
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 4;
            font-size: 1.1rem;
        }

        .password-toggle {
            position: absolute;
            right: 0;
            top: 0;
            bottom: 0;
            width: 45px;
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 4;
            font-size: 1.1rem;
            color: var(--primary-color);
            cursor: pointer;
            background: transparent;
            border: none;
            transition: color 0.2s ease;
        }

        .password-toggle:hover {
            color: var(--secondary-color);
        }

        .input-group {
            position: relative;
        }

        .btn-login {
            height: 48px;
            background: linear-gradient(90deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            border: none;
            border-radius: 12px;
            font-weight: 600;
            letter-spacing: 0.5px;
            font-size: 1.08rem;
            color: #fff;
            box-shadow: 0 4px 15px rgba(27, 77, 62, 0.2);
            transition: all 0.3s ease;
        }

        .btn-login:hover {
            background: linear-gradient(90deg, #163d32 0%, #246a51 100%);
            box-shadow: 0 6px 20px rgba(27, 77, 62, 0.3);
            transform: translateY(-2px);
        }

        .login-footer {
            text-align: center;
            padding: 0.4rem;
            background: rgba(255,255,255,0.95);
            font-size: 0.89rem;
            color: var(--primary-color);
            font-weight: 500;
        }

        .login-footer .btn {
            font-size: 0.85rem;
            padding: 0.4rem 0.8rem;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s ease;
            text-decoration: none;
        }

        .login-footer .btn-outline-primary {
            color: var(--primary-color);
            border-color: var(--primary-color);
        }

        .login-footer .btn-outline-primary:hover {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
            color: white;
            transform: translateY(-1px);
        }

        .login-footer .btn-outline-secondary {
            color: var(--secondary-color);
            border-color: var(--secondary-color);
        }

        .login-footer .btn-outline-secondary:hover {
            background-color: var(--secondary-color);
            border-color: var(--secondary-color);
            color: white;
            transform: translateY(-1px);
        }

        .forgot-password {
            color: var(--primary-color);
            text-decoration: none;
            font-weight: 600;
            transition: color 0.2s ease;
        }

        .forgot-password:hover {
            color: var(--secondary-color);
        }

        .form-check-input:checked {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }

        .form-check-label {
            color: var(--primary-color);
            font-weight: 500;
        }

        .alert {
            border-radius: 12px;
            background: rgba(255,255,255,0.95);
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            border: none;
            padding: 1rem 1.25rem;
        }

        .input-group .form-control {
            padding-left: 45px;
        }

        /* OTP Verification Styles */
        .otp-container {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .otp-inputs {
            display: flex;
            gap: 10px;
            justify-content: center;
            margin: 20px 0;
        }

        .otp-inputs input {
            width: 50px;
            height: 50px;
            text-align: center;
            font-size: 24px;
            font-weight: bold;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            transition: all 0.3s ease;
        }

        .otp-inputs input:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(27, 77, 62, 0.1);
            outline: none;
        }

        .otp-inputs input.filled {
            border-color: var(--primary-color);
            background-color: rgba(27, 77, 62, 0.05);
        }

        .timer {
            font-size: 14px;
            color: #666;
            text-align: center;
            margin: 10px 0;
        }

        @media (max-width: 576px) {
            .login-wrapper {
                padding: 0 15px;
            }
            
            .login-card {
                border-radius: 15px;
            }
            
            .login-header {
                padding: 2rem 1.5rem;
            }
            
            .login-body {
                padding: 1.8rem 1.5rem;
            }

            .otp-inputs input {
                width: 40px;
                height: 40px;
                font-size: 20px;
            }
        }

        /* Responsive Styles */
        @media (max-width: 991.98px) {
            .login-wrapper {
                width: 100%;
                max-width: 480px;
                margin: 0 15px;
            }
        }

        @media (max-width: 767.98px) {
            body {
                padding: 15px;
                background-attachment: scroll;
            }

            .login-wrapper {
                max-width: 100%;
                margin: 0 10px;
            }

            .login-card {
                border-radius: 12px;
            }

            .login-header {
                padding: 2rem 1.5rem 1.5rem;
            }

            .login-header img {
                width: 80px;
                height: 80px;
                margin-bottom: 1rem;
            }

            .login-header h4 {
                font-size: 1.3rem;
            }

            .login-header p {
                font-size: 0.95rem;
            }

            .login-body {
                padding: 1.8rem 1.5rem;
            }

            .form-control {
                height: 45px;
                font-size: 0.95rem;
            }

            .btn-login {
                height: 45px;
                font-size: 1rem;
            }
        }

        /* Mobile-first responsive styles */
        @media (max-width: 575.98px) {
            html {
                font-size: 15px;
            }
            
            body {
                padding: 10px;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                background-attachment: fixed;
            }
            
            .login-wrapper {
                width: 100%;
                max-width: 100%;
                margin: 0;
                padding: 0 10px;
            }
            
            .login-card {
                border-radius: 12px;
                margin: 0 auto;
                max-width: 100%;
            }
            
            .login-header {
                padding: 1.8rem 1.2rem 1.5rem;
            }
            
            .login-header img {
                width: 70px;
                height: 70px;
                margin-bottom: 0.8rem;
            }
            
            .login-header h4 {
                font-size: 1.4rem;
                margin-bottom: 0.3rem;
            }
            
            .login-header p {
                font-size: 0.9rem;
            }
            
            .login-body {
                padding: 1.5rem 1.2rem;
            }
            
            .form-control {
                height: 48px;
                font-size: 1rem;
                padding: 0.75rem 1rem 0.75rem 3rem;
            }
            
            .input-group-text {
                width: 40px;
                font-size: 1rem;
            }
            
            .password-toggle {
                width: 40px;
                font-size: 1rem;
            }
            
            .btn-login {
                height: 48px;
                font-size: 1rem;
                font-weight: 600;
            }
            
            .form-label {
                font-size: 0.9rem;
            }
            
            .forgot-password {
                font-size: 0.85rem;
            }
            
            .login-footer {
                padding: 1rem 0.5rem;
                font-size: 0.82rem;
            }
            
            .login-footer .btn {
                padding: 0.5rem 0.8rem;
                font-size: 0.82rem;
                margin: 0.2rem;
            }
            
            .alert {
                margin-bottom: 1.2rem;
                padding: 0.8rem 1rem;
                font-size: 0.9rem;
            }
            
            /* Ensure inputs are not zoomed on focus in iOS */
            @supports (-webkit-touch-callout: none) {
                input, textarea {
                    font-size: 16px !important;
                }
            }

            .login-wrapper {
                margin: 0 5px;
            }

            .login-card {
                border-radius: 10px;
            }

            .login-header {
                padding: 1.8rem 1.2rem 1.5rem;
            }

            .login-header img {
                width: 70px;
                height: 70px;
            }

            .login-header h4 {
                font-size: 1.2rem;
            }

            .login-body {
                padding: 1.5rem 1.2rem;
            }

            .form-label {
                font-size: 0.9rem;
            }

            .form-control {
                height: 42px;
                font-size: 0.9rem;
                padding: 0.6rem 0.9rem;
            }

            .btn-login {
                height: 42px;
                font-size: 0.95rem;
            }

            .login-footer {
                padding: 1.2rem;
                font-size: 0.85rem;
            }

            .login-footer .btn {
                font-size: 0.8rem;
                padding: 0.35rem 0.7rem;
            }

            .form-check-label {
                font-size: 0.9rem;
            }

            .forgot-password {
                font-size: 0.9rem;
            }
        }

        /* Portrait orientation on mobile */
        @media (max-height: 600px) and (orientation: landscape) {
            body {
                min-height: auto;
                padding: 20px 0;
            }

            .login-header {
                padding: 1.5rem 1.2rem;
            }

            .login-header img {
                width: 60px;
                height: 60px;
                margin-bottom: 0.8rem;
            }
            .login-body {
                padding: 1.5rem 1.2rem;
            }

            .mb-4 {
                margin-bottom: 1rem !important;
            }
        }

        /* Very small screens - stack buttons vertically */
        @media (max-width: 400px) {
            .login-footer .d-flex {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .login-footer .btn {
                width: 100%;
                margin: 0;
            }
        }

        /* High-resolution displays */
        @media (-webkit-min-device-pixel-ratio: 2), (min-resolution: 192dpi) {
            .login-card {
                box-shadow: 0 8px 32px 0 rgba(0, 0, 0, 0.15);
            }
        }

        /* Dark mode support */
        @media (prefers-color-scheme: dark) {
            .login-card {
                background: rgba(255, 255, 255, 0.9);
            }

            .login-body {
                background: rgba(255, 255, 255, 0.95);
            }

            .form-control {
                background: rgba(255, 255, 255, 0.95);
            }
        }

        /* Prevent zoom on input focus for iOS */
        @media screen and (-webkit-min-device-pixel-ratio: 0) {
            select,
            textarea,
            input {
                font-size: 16px !important;
            }
        }

        /* Support for older browsers */
        @supports not (backdrop-filter: blur()) {
            .login-card {
                background: rgba(255, 255, 255, 0.95);
            }
        }
    </style>
</head>
<body>
    <div class="login-wrapper">
        <div class="login-card" style="max-width: 100%; width: 100%;">
            <div class="login-header">
                <img src="logo.jpg" alt="Leaf and Roots Logo" class="mb-3">
                <h4 class="mb-0">
                    <?php if (isset($_GET['otp_verification'])): ?>
                        Verify Identity
                    <?php else: ?>
                        Welcome Back!
                    <?php endif; ?>
                </h4>
                <p class="mb-0">
                    <?php if (isset($_GET['otp_verification'])): ?>
                        Enter verification code
                    <?php else: ?>
                        Please login to your account
                    <?php endif; ?>
                </p>
            </div>
            
            <div class="login-body">
                <?php if (isset($_SESSION['success_message'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i><?php echo $_SESSION['success_message']; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['success_message']); ?>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <?php if (isset($_GET['otp_verification'])): ?>
                    <!-- OTP Verification Form -->
                    <div class="text-center mb-4">
                        <p class="mb-1">We sent a verification code to:</p>
                        <strong><?php echo htmlspecialchars($_SESSION['pending_email'] ?? ''); ?></strong>
                        <p class="text-muted small mt-2">Enter the 6-digit code to continue</p>
                    </div>
                    
                    <form method="POST" action="" id="otpForm">
                        <div class="otp-container">
                            <label class="form-label">Enter Verification Code</label>
                            <div class="otp-inputs">
                                <input type="text" name="otp[]" maxlength="1" inputmode="numeric" required autofocus>
                                <input type="text" name="otp[]" maxlength="1" inputmode="numeric" required>
                                <input type="text" name="otp[]" maxlength="1" inputmode="numeric" required>
                                <input type="text" name="otp[]" maxlength="1" inputmode="numeric" required>
                                <input type="text" name="otp[]" maxlength="1" inputmode="numeric" required>
                                <input type="text" name="otp[]" maxlength="1" inputmode="numeric" required>
                            </div>
                            
                            <div class="timer" id="timer">
                                Code expires in: <span id="timeLeft">01:00</span>
                            </div>
                            
                            <div class="mt-3 text-center">
                                <button type="submit" name="verify_otp" class="btn btn-login mb-2">
                                    <i class="fas fa-check-circle me-2"></i>Verify Code
                                </button>
                                
                                <div class="text-center">
                                    <form method="POST" action="" style="display: inline;">
                                        <button type="submit" name="resend_otp" class="btn btn-link text-decoration-none">
                                            <i class="fas fa-redo me-1"></i>Resend Code
                                        </button>
                                    </form>
                                    <span class="mx-2">|</span>
                                    <a href="login.php" class="text-decoration-none">
                                        <i class="fas fa-arrow-left me-1"></i>Back to Login
                                    </a>
                                </div>
                            </div>
                        </div>
                    </form>
                <?php else: ?>
                    <!-- Regular Login Form -->
                    <form method="POST" action="" id="loginForm">
                        <div class="mb-4">
                            <label class="form-label">Email Address</label>
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="fas fa-envelope"></i>
                                </span>
                                <input type="email" class="form-control" name="email" required 
                                       placeholder="Enter your email" id="emailInput">
                                <div class="validation-icon"></div>
                            </div>
                            <div class="invalid-feedback" id="emailError"></div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label">Password</label>
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="fas fa-lock"></i>
                                </span>
                                <input type="password" class="form-control" name="password" required 
                                       placeholder="Enter your password" id="password">
                                <span class="password-toggle" onclick="togglePassword()">
                                    <i class="fas fa-eye"></i>
                                </span>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" id="remember">
                                <label class="form-check-label" for="remember">Remember me</label>
                            </div>
                            <a href="forgot_password.php" class="forgot-password">Forgot Password?</a>
                        </div>

                        <button type="submit" class="btn btn-login btn-primary w-100 mb-2">
                            <i class="fas fa-sign-in-alt me-2"></i>Login
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <?php if (!isset($_GET['otp_verification'])): ?>
            <div class="login-footer">
                <div class="d-flex justify-content-center align-items-center mb-1">
                    <a href="homepage.php" class="btn btn-outline-primary btn-sm">
                        <i class="fas fa-home me-1"></i>Back to Homepage
                    </a>
                </div>
                <p class="mb-0">© 2025 Leaf and Roots. All rights reserved.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const icon = document.querySelector('.password-toggle i');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }

        // Password field eye icon visibility
        const passwordInput = document.getElementById('password');
        const passwordToggle = document.querySelector('.password-toggle');
        
        function showPasswordToggle() {
            passwordToggle.style.display = 'flex';
        }
        
        function hidePasswordToggle() {
            if (passwordInput.value === '') {
                passwordToggle.style.display = 'none';
            }
        }
        
        // Show eye icon on focus
        passwordInput.addEventListener('focus', showPasswordToggle);
        
        // Show eye icon on input
        passwordInput.addEventListener('input', showPasswordToggle);
        
        // Hide eye icon on blur if field is empty
        passwordInput.addEventListener('blur', hidePasswordToggle);
        
        // Initially hide the eye icon
        passwordToggle.style.display = 'none';

        // Email validation
        const emailInput = document.getElementById('emailInput');
        const allowedDomains = ['gmail.com', 'hotmail.com', 'yahoo.com', 'outlook.com', 'icloud.com', 'mca.ajce.in'];
        const validationIcon = emailInput.parentElement.querySelector('.validation-icon');
        const mailIcon = emailInput.parentElement.querySelector('.input-group-text');
        
        function validateEmail(email) {
            // Check if email starts with letter or number
            if (!/^[a-zA-Z0-9]/.test(email)) {
                return { isValid: false, message: 'Email must start with a letter or number' };
            }

            // Check if email contains @ symbol
            if (!email.includes('@')) {
                return { isValid: false, message: 'Email must contain @ symbol' };
            }

            // Split email into local part and domain
            const [localPart, domain] = email.split('@');

            // Check if domain is in allowed list
            if (!allowedDomains.includes(domain)) {
                return { isValid: false, message: 'Please use a valid email domain (gmail.com, hotmail.com, etc.)' };
            }

            // Check if local part contains only allowed characters
            if (!/^[a-zA-Z0-9._-]+$/.test(localPart)) {
                return { isValid: false, message: 'Email contains invalid characters' };
            }

            return { isValid: true, message: '' };
        }

        emailInput.addEventListener('input', function() {
            const email = this.value.trim();
            const emailError = document.getElementById('emailError');
            
            if (email === '') {
                this.classList.remove('is-valid', 'is-invalid');
                validationIcon.classList.remove('valid', 'invalid');
                mailIcon.classList.remove('hide');
                emailError.style.display = 'none';
                return;
            }

            const validation = validateEmail(email);
            
            if (validation.isValid) {
                this.classList.remove('is-invalid');
                this.classList.add('is-valid');
                validationIcon.classList.remove('invalid');
                validationIcon.classList.add('valid');
                mailIcon.classList.add('hide');
                emailError.style.display = 'none';
            } else {
                this.classList.remove('is-valid');
                this.classList.add('is-invalid');
                validationIcon.classList.remove('valid');
                validationIcon.classList.add('invalid');
                mailIcon.classList.add('hide');
                emailError.textContent = validation.message;
                emailError.style.display = 'block';
            }
        });

        // Update form validation
        document.getElementById('loginForm')?.addEventListener('submit', function(e) {
            const email = emailInput.value.trim();
            const password = this.querySelector('input[name="password"]').value;
            
            if (!email || !password) {
                e.preventDefault();
                alert('Please fill in all fields');
                return;
            }

            const validation = validateEmail(email);
            if (!validation.isValid) {
                e.preventDefault();
                emailInput.classList.add('is-invalid');
                validationIcon.classList.add('invalid');
                mailIcon.classList.add('hide');
                return;
            }
        });

        // OTP Input Handling with Auto-Advance - FIXED VERSION
        <?php if (isset($_GET['otp_verification'])): ?>
        document.addEventListener('DOMContentLoaded', function() {
            const otpInputs = document.querySelectorAll('.otp-inputs input');
            let timeLeft = 60; // 1 minute in seconds
            
            // Start timer - FIXED VERSION
            const timer = setInterval(() => {
                timeLeft--;
                const minutes = Math.floor(timeLeft / 60);
                const seconds = timeLeft % 60;
                document.getElementById('timeLeft').textContent = 
                    `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
                
                if (timeLeft <= 0) {
                    clearInterval(timer);
                    document.getElementById('timer').innerHTML = 
                        '<span class="text-danger">Code expired. Please request a new one.</span>';
                    otpInputs.forEach(input => input.disabled = true);
                    
                    // Disable verify button
                    const verifyButton = document.querySelector('button[name="verify_otp"]');
                    if (verifyButton) {
                        verifyButton.disabled = true;
                        verifyButton.innerHTML = '<i class="fas fa-times-circle me-2"></i>Code Expired';
                        verifyButton.classList.remove('btn-login');
                        verifyButton.classList.add('btn-danger');
                    }
                }
            }, 1000);

            // Focus the first input on load
            otpInputs[0].focus();

            // Enhanced OTP input handling with auto-advance - FIXED VERSION
            otpInputs.forEach((input, index) => {
                // Restrict to numbers only on keypress
                input.addEventListener('keypress', function(e) {
                    if (e.key < '0' || e.key > '9') {
                        e.preventDefault();
                    }
                });

                // Handle input and auto-advance - FIXED VERSION
                input.addEventListener('input', function(e) {
                    // Remove non-numeric characters
                    this.value = this.value.replace(/[^0-9]/g, '');
                    
                    // Add filled class for styling
                    if (this.value.length === 1) {
                        this.classList.add('filled');
                    } else {
                        this.classList.remove('filled');
                    }

                    // Move to next input if a digit is entered - FIXED: This was the main issue
                    if (this.value.length === 1 && index < otpInputs.length - 1) {
                        setTimeout(() => {
                            otpInputs[index + 1].focus();
                        }, 10);
                    }

                    // Auto-submit if all fields filled
                    if (index === otpInputs.length - 1 && this.value.length === 1) {
                        const allFilled = Array.from(otpInputs).every(input => input.value.length === 1);
                        if (allFilled) {
                            // Small delay to ensure all inputs are filled
                            setTimeout(() => {
                                document.getElementById('otpForm').submit();
                            }, 100);
                        }
                    }
                });

                // Handle backspace and move to previous - FIXED VERSION
                input.addEventListener('keydown', function(e) {
                    if (e.key === 'Backspace') {
                        if (this.value === '' && index > 0) {
                            // Move to previous input and clear it
                            setTimeout(() => {
                                otpInputs[index - 1].focus();
                                otpInputs[index - 1].value = '';
                                otpInputs[index - 1].classList.remove('filled');
                            }, 10);
                        } else if (this.value !== '') {
                            // Clear current input but stay focused
                            this.value = '';
                            this.classList.remove('filled');
                        }
                    }
                    
                    // Handle arrow keys for navigation
                    if (e.key === 'ArrowLeft' && index > 0) {
                        otpInputs[index - 1].focus();
                        e.preventDefault();
                    }
                    
                    if (e.key === 'ArrowRight' && index < otpInputs.length - 1) {
                        otpInputs[index + 1].focus();
                        e.preventDefault();
                    }
                });

                // Handle focus to select all text
                input.addEventListener('focus', function() {
                    this.select();
                });

                // Handle click to select all text
                input.addEventListener('click', function() {
                    this.select();
                });
            });

            // Enhanced paste handling
            document.querySelector('.otp-inputs').addEventListener('paste', function(e) {
                e.preventDefault();
                const pasteData = e.clipboardData.getData('text').replace(/[^0-9]/g, '').slice(0, 6);
                
                if (pasteData) {
                    otpInputs.forEach((input, index) => {
                        if (pasteData[index]) {
                            input.value = pasteData[index];
                            input.classList.add('filled');
                        } else {
                            input.value = '';
                            input.classList.remove('filled');
                        }
                    });
                    
                    // Focus the next empty input or the last one if all filled
                    const emptyIndex = Array.from(otpInputs).findIndex(input => input.value === '');
                    if (emptyIndex !== -1) {
                        otpInputs[emptyIndex].focus();
                    } else {
                        otpInputs[otpInputs.length - 1].focus();
                    }
                    
                    // Auto-submit if all fields filled
                    const allFilled = Array.from(otpInputs).every(input => input.value.length === 1);
                    if (allFilled) {
                        setTimeout(() => {
                            document.getElementById('otpForm').submit();
                        }, 100);
                    }
                }
            });

            // Prevent form submission on enter key in OTP fields
            otpInputs.forEach(input => {
                input.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        // Instead of submitting, try to auto-submit if all fields are filled
                        const allFilled = Array.from(otpInputs).every(input => input.value.length === 1);
                        if (allFilled) {
                            document.getElementById('otpForm').submit();
                        }
                    }
                });
            });
        });
        <?php endif; ?>
    </script>
</body>
</html>