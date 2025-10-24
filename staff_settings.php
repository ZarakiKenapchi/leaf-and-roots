<?php
session_start();
include 'database-connection.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;

require 'vendor/autoload.php';

if (!isset($_SESSION['staff_id'])) {
    header("Location: login.php");
    exit();
}

$staff_id = $_SESSION['staff_id'];
$success_message = '';
$error_message = '';

// Fetch current staff information
$stmt = $conn->prepare("SELECT s.*, l.email FROM tbl_staff s 
                        LEFT JOIN tbl_login l ON s.login_id = l.login_id 
                        WHERE s.staff_id = ?");
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$staff_data = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profile'])) {
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $phone_number = trim($_POST['phone_number'] ?? '');
        $email = trim($_POST['email'] ?? '');
        
        $updates = [];
        $errors = [];
        
        // Validate first name if provided
        if ($first_name !== '') {
            if (!preg_match('/^[a-zA-Z\s]{2,50}$/', $first_name)) {
                $errors[] = "First name should be 2-50 characters with only letters and spaces";
            } else {
                $updates['first_name'] = $first_name;
            }
        }
        
        // Validate last name if provided
        if ($last_name !== '') {
            if (!preg_match('/^[a-zA-Z\s]{2,50}$/', $last_name)) {
                $errors[] = "Last name should be 2-50 characters with only letters and spaces";
            } else {
                $updates['last_name'] = $last_name;
            }
        }
        
        // Validate email if provided
        if ($email !== '') {
            $allowedDomains = ['gmail.com', 'yahoo.com', 'mca.ajce.in'];
            $emailRegex = '/^[^\s@]+@[^\s@]+\.[^\s@]+$/';
            
            if (!preg_match($emailRegex, $email)) {
                $errors[] = "Please enter a valid email format";
            } else {
                $domain = explode('@', $email)[1];
                if (!in_array($domain, $allowedDomains)) {
                    $errors[] = "Email domain must be gmail.com, yahoo.com, or mca.ajce.in";
                } else {
                    $updates['email'] = $email;
                }
            }
        }
        
        // Validate phone if provided
        if ($phone_number !== '') {
            $phone_number = preg_replace('/\s/', '', $phone_number);
            if (!preg_match('/^[6-9]\d{9}$/', $phone_number)) {
                $errors[] = "Phone number should be 10 digits starting with 6-9";
            } else {
                $updates['phone_number'] = $phone_number;
            }
        }
        
        // Check if at least one field is being updated
        if (empty($updates)) {
            $error_message = "Please provide at least one field to update";
        } elseif (!empty($errors)) {
            $error_message = implode(", ", $errors);
        } else {
            
            // Update staff information
            if (isset($updates['first_name']) || isset($updates['last_name']) || isset($updates['phone_number'])) {
                $staffUpdateFields = [];
                $staffUpdateValues = [];
                $staffUpdateTypes = "";
                
                if (isset($updates['first_name'])) {
                    $staffUpdateFields[] = "first_name = ?";
                    $staffUpdateValues[] = $updates['first_name'];
                    $staffUpdateTypes .= "s";
                }
                if (isset($updates['last_name'])) {
                    $staffUpdateFields[] = "last_name = ?";
                    $staffUpdateValues[] = $updates['last_name'];
                    $staffUpdateTypes .= "s";
                }
                if (isset($updates['phone_number'])) {
                    $staffUpdateFields[] = "phone_number = ?";
                    $staffUpdateValues[] = $updates['phone_number'];
                    $staffUpdateTypes .= "s";
                }
                
                $staffUpdateValues[] = $staff_id;
                $staffUpdateTypes .= "i";
                
                $updateQuery = "UPDATE tbl_staff SET " . implode(", ", $staffUpdateFields) . " WHERE staff_id = ?";
                
                $stmt = $conn->prepare($updateQuery);
                $stmt->bind_param($staffUpdateTypes, ...$staffUpdateValues);
                
                if ($stmt->execute()) {
                    // Update session name if first or last name changed
                    if (isset($updates['first_name']) || isset($updates['last_name'])) {
                        $newFirstName = $updates['first_name'] ?? $staff_data['first_name'];
                        $newLastName = $updates['last_name'] ?? $staff_data['last_name'];
                        $_SESSION['staff_name'] = $newFirstName . ' ' . $newLastName;
                    }
                } else {
                    $error_message = "Failed to update profile. Error: " . $stmt->error;
                }
                $stmt->close();
            }
            
            // Update email if provided
            if (isset($updates['email'])) {
                $stmt2 = $conn->prepare("UPDATE tbl_login SET email = ? WHERE login_id = ?");
                $stmt2->bind_param("si", $updates['email'], $staff_data['login_id']);
                if (!$stmt2->execute()) {
                    $error_message = "Failed to update email. Error: " . $stmt2->error;
                }
                $stmt2->close();
            }
            
            if (empty($error_message)) {
                $success_message = "Profile updated!";
                
                // Refresh staff data
                $stmt3 = $conn->prepare("SELECT s.*, l.email FROM tbl_staff s 
                                        LEFT JOIN tbl_login l ON s.login_id = l.login_id 
                                        WHERE s.staff_id = ?");
                $stmt3->bind_param("i", $staff_id);
                $stmt3->execute();
                $staff_data = $stmt3->get_result()->fetch_assoc();
                $stmt3->close();
            }
        }
    }
    
    // Step 1: Request OTP
    if (isset($_POST['request_password_otp'])) {
        $otp = rand(1000, 9999);
        $_SESSION['otp_for_password_change'] = $otp;
        $_SESSION['otp_expiry_password_change'] = time() + 300; // 5-minute expiry
        $_SESSION['otp_verified_for_password_change'] = false;

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = 'smtp.gmail.com';
            $mail->SMTPAuth = true;
            $mail->Username = 'leafandroots743@gmail.com';
            $mail->Password = 'ygie luik mzyu aqgf';
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = 587;
            $mail->setFrom('flexihire369@gmail.com', 'Leaf & Root');
            $mail->addAddress($staff_data['email'], $staff_data['first_name'] . ' ' . $staff_data['last_name']);
            $mail->addReplyTo('flexihire369@gmail.com', 'Information');
            $mail->isHTML(true);
            $mail->Subject = 'Your OTP for Password Change';
            $mail->Body    = "<p>Dear " . $staff_data['first_name'] . ",</p><p>Your 4-digit OTP to change your password is: <b>$otp</b>.</p><p>This OTP is valid for 5 minutes.</p><p>If you did not request this, please ignore this email.</p>";
            $mail->AltBody = "Your 4-digit OTP to change your password is: $otp. It is valid for 5 minutes.";
            $mail->send();
            $success_message = 'An OTP has been sent to your email address.';
            $_SESSION['show_otp_form'] = true;
        } catch (Exception $e) {
            $error_message = "OTP could not be sent. Please contact support.";
            error_log("PHPMailer Error for staff " . $staff_id . ": " . $mail->ErrorInfo);
        }
    }
    // Step 2: Verify OTP
    elseif (isset($_POST['verify_otp_for_password_change'])) {
        $submitted_otp = $_POST['otp'];
        if (isset($_SESSION['otp_for_password_change'], $_SESSION['otp_expiry_password_change'])) {
            if ($_SESSION['otp_expiry_password_change'] < time()) {
                $error_message = "OTP has expired. Please try again.";
                unset($_SESSION['otp_for_password_change'], $_SESSION['otp_expiry_password_change'], $_SESSION['show_otp_form']);
            } elseif ($submitted_otp == $_SESSION['otp_for_password_change']) {
                $_SESSION['otp_verified_for_password_change'] = true;
                unset($_SESSION['show_otp_form']);
                $success_message = "OTP verified. You can now change your password.";
            } else {
                $error_message = "Invalid OTP entered.";
                $_SESSION['show_otp_form'] = true;
            }
        } else {
            $error_message = "An error occurred. Please try again.";
            unset($_SESSION['show_otp_form']);
        }
    }
    // Step 3: Change password (only if OTP verified)
    elseif (isset($_POST['change_password']) && !empty($_SESSION['otp_verified_for_password_change'])) {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        $stmt = $conn->prepare("SELECT password FROM tbl_login WHERE login_id = ?");
        $stmt->bind_param("i", $staff_data['login_id']);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($result && password_verify($current_password, $result['password'])) {
            if ($new_password === $confirm_password) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE tbl_login SET password = ? WHERE login_id = ?");
                $stmt->bind_param("si", $hashed_password, $staff_data['login_id']);
                if ($stmt->execute()) {
                    $success_message = "Password changed successfully!";
                    unset($_SESSION['otp_verified_for_password_change']);
                } else {
                    $error_message = "Failed to change password. Please try again.";
                }
                $stmt->close();
            } else {
                $error_message = "New passwords do not match.";
            }
        } else {
            $error_message = "Current password is incorrect.";
        }
    }

    if (isset($_POST['update_picture'])) {
        if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] == 0) {
            $allowed_types = ['image/jpeg', 'image/png', 'image/jpg'];
            $file_type = $_FILES['profile_picture']['type'];
            
            if (in_array($file_type, $allowed_types)) {
                $upload_dir = 'uploads/staff/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }

                $old_picture = $staff_data['profilepicture'];

                $file_ext = pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION);
                $new_filename = 'staff_' . $staff_id . '_' . time() . '.' . $file_ext;
                $target_file = $upload_dir . $new_filename;

                if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $target_file)) {
                    $stmt = $conn->prepare("UPDATE tbl_staff SET profilepicture = ? WHERE staff_id = ?");
                    $stmt->bind_param("si", $new_filename, $staff_id);
                    
                    if ($stmt->execute()) {
                        // Delete old picture if it's not the default one
                        if ($old_picture != 'default.png' && file_exists($upload_dir . $old_picture)) {
                            @unlink($upload_dir . $old_picture);
                        }
                        
                        $success_message = "Profile picture updated!";
                        
                        // Refresh staff data
                        $stmt3 = $conn->prepare("SELECT s.*, l.email FROM tbl_staff s 
                                                LEFT JOIN tbl_login l ON s.login_id = l.login_id 
                                                WHERE s.staff_id = ?");
                        $stmt3->bind_param("i", $staff_id);
                        $stmt3->execute();
                        $staff_data = $stmt3->get_result()->fetch_assoc();
                        $stmt3->close();
                    } else {
                        $error_message = "Failed to update database.";
                    }
                    $stmt->close();
                } else {
                    $error_message = "Failed to upload file.";
                }
            } else {
                $error_message = "Invalid file type. Only JPG, PNG, and JPEG are allowed.";
            }
        } else {
            $error_message = "Please select a file to upload.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Settings - Leaf & Roots</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #8B5E3C; /* Earthy Brown */
            --secondary-color: #F5E9D4; /* Warm Cream */
            --accent-color: #4A7043; /* Olive Green */
            --highlight-color: #E3A857; /* Golden Amber */
        }
        html, body {
            height: 100%;
            margin: 0;
            padding: 0;
            overflow-x: hidden;
        }
        body {
            font-family: 'Nunito', sans-serif;
            background: var(--secondary-color);
            min-height: 100vh;
            margin: 0 !important;
            padding: 0 !important;
        }
        .main-content {
            margin-left: 260px;
            padding: 1rem 2rem 2rem 2rem;
            min-height: 100vh;
            background: var(--secondary-color);
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            opacity: 0;
            transition: opacity 0.4s ease;
        }
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: var(--primary-color);
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: opacity 0.4s ease;
        }
        .loading-spinner {
            width: 40px;
            height: 40px;
            border: 4px solid var(--secondary-color);
            border-top-color: var(--highlight-color);
            border-radius: 50%;
            animation: spin 0.7s linear infinite;
        }
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        .settings-card {
            background: #fff;
            border-radius: 1rem;
            box-shadow: 5px 5px 15px rgba(0, 0, 0, 0.1), -5px -5px 15px rgba(255, 255, 255, 0.8);
            margin-bottom: 25px;
            overflow: hidden;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        .settings-card:hover {
            transform: translateY(-3px);
            box-shadow: 8px 8px 20px rgba(0, 0, 0, 0.12), -8px -8px 20px rgba(255, 255, 255, 0.9);
        }
        .settings-section {
            padding: 30px;
            border-bottom: 1px solid rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
        }
        .settings-section:hover {
            background-color: rgba(139, 94, 60, 0.02);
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
            transition: width 0.3s ease;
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
            transition: all 0.3s ease;
            font-size: 0.95rem;
            width: 100%;
            height: auto;
            min-height: 48px;
            box-sizing: border-box;
        }
        .form-control:hover {
            border-color: #b0b0b0;
        }
        .form-control:focus {
            border-color: var(--accent-color);
            box-shadow: 0 0 0 3px rgba(74, 112, 67, 0.1);
            outline: none;
        }
        .form-control.border-green-500 {
            border-color: #10b981;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.1);
        }
        .form-control.border-red-500 {
            border-color: #ef4444;
            box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.1);
        }
        .text-red-500 {
            color: #ef4444;
        }
        .text-green-500 {
            color: #10b981;
        }
        .hidden {
            display: none;
        }
        .block {
            display: block;
        }
        .form-control-plaintext {
            padding: 12px 15px;
            font-size: 0.95rem;
            color: #2c3e50;
            background: transparent;
            border: none;
            width: 100%;
            min-height: 48px;
            display: flex;
            align-items: center;
        }
        .input-group {
            position: relative;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: stretch;
            width: 100%;
        }
        .input-group .form-control {
            padding-left: 2.5rem;
            flex: 1;
        }
        .input-group-text {
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 2.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            background: none;
            border: none;
            color: var(--accent-color);
            z-index: 10;
            font-size: 1rem;
        }
        .btn-save {
            background: var(--accent-color);
            border: none;
            padding: 12px 30px;
            border-radius: 8px;
            color: white;
            font-weight: 500;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        .btn-save:hover {
            background: var(--primary-color);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(139, 94, 60, 0.2);
        }
        .profile-picture-container {
            position: relative;
            width: 120px;
            height: 120px;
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
        .profile-picture-upload-overlay {
            position: absolute;
            bottom: 5px;
            right: 5px;
            background: rgba(0, 0, 0, 0.6);
            color: white;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            opacity: 0;
            transition: opacity 0.3s ease;
            border: 2px solid white;
        }
        .profile-picture-container:hover .profile-picture-upload-overlay {
            opacity: 1;
        }
        .default-profile-icon {
            font-size: 64px;
            color: #aaaaaa;
        }
        .alert-float {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            min-width: 300px;
            border-radius: 10px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
        }
        .alert-float .message-content {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .security-status {
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .password-toggle {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #6c757d;
            z-index: 10;
        }
        .badge {
            padding: 0.3rem 0.6rem;
            border-radius: 0.75rem;
            font-size: 0.75rem;
            font-weight: 600;
        }
        .btn-outline-primary {
            border-color: var(--accent-color);
            color: var(--accent-color);
            transition: all 0.3s ease;
        }
        .btn-outline-primary:hover {
            background: var(--accent-color);
            border-color: var(--accent-color);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(74, 112, 67, 0.2);
        }
        .btn-outline-info {
            border-color: var(--highlight-color);
            color: var(--highlight-color);
            transition: all 0.3s ease;
        }
        .btn-outline-info:hover {
            background: var(--highlight-color);
            border-color: var(--highlight-color);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(227, 168, 87, 0.2);
        }
        .btn-outline-danger {
            border-color: #dc3545;
            color: #dc3545;
            transition: all 0.3s ease;
        }
        .btn-outline-danger:hover {
            background: #dc3545;
            border-color: #dc3545;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(220, 53, 69, 0.2);
        }
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 1rem;
            }
        }
    </style>
</head>
<body>
    <!-- Loading Overlay -->
    <div class="loading-overlay">
        <div class="loading-spinner"></div>
    </div>

    <!-- Sidebar -->
    <?php include 'sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Loading Indicator -->
        <div class="loading-indicator"></div>

        <div class="p-4">
            <!-- Alert Messages -->
            <?php if (!empty($success_message)): ?>
                <div class="alert-float bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded">
                    <div class="flex items-center">
                        <div class="message-content">
                            <i class="fas fa-check-circle"></i>
                            <span><?php echo htmlspecialchars($success_message); ?></span>
                        </div>
                        <button type="button" class="ml-auto text-green-700 hover:text-green-900" onclick="this.parentElement.parentElement.remove()">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($error_message)): ?>
                <div class="alert-float bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded">
                    <div class="flex items-center">
                        <div class="message-content">
                            <i class="fas fa-exclamation-circle"></i>
                            <span><?php echo htmlspecialchars($error_message); ?></span>
                        </div>
                        <button type="button" class="ml-auto text-red-700 hover:text-red-900" onclick="this.parentElement.parentElement.remove()">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
            <?php endif; ?>

            <div class="settings-card">
                <div class="settings-section text-center">
                    <form method="POST" action="" enctype="multipart/form-data" id="pictureForm">
                        <div class="profile-picture-container">
                            <?php
                            $profile_pic_path = 'uploads/staff/' . ($staff_data['profilepicture'] ?? 'default.png');
                            if (!empty($staff_data['profilepicture']) && $staff_data['profilepicture'] != 'default.png' && file_exists($profile_pic_path)) {
                                echo '<img src="' . htmlspecialchars($profile_pic_path) . '?t=' . time() . '" alt="Profile Picture" class="profile-picture" id="profilePicturePreview">';
                            } else {
                                echo '<i class="fas fa-user default-profile-icon"></i>';
                                // Add an empty img tag for the preview to work
                                echo '<img src="" alt="Profile Picture" class="profile-picture hidden" id="profilePicturePreview">';
                            }
                            ?>
                            <label for="profile_picture_input" class="profile-picture-upload-overlay">
                                <i class="fas fa-camera"></i>
                            </label>
                            <input type="file" name="profile_picture" id="profile_picture_input" class="hidden" accept="image/png, image/jpeg, image/jpg">
                        </div>
                        <button type="submit" name="update_picture" id="updatePictureBtn" class="btn-save mt-3 hidden">
                            <i class="fas fa-save mr-2"></i>Save Picture
                        </button>
                    </form>
                    <small class="text-gray-500 block mt-2">Member since: <?php echo isset($staff_data['created_at']) ? date('F j, Y', strtotime($staff_data['created_at'])) : 'N/A'; ?></small>
                </div>

                <div class="settings-section">
                    <div class="flex justify-between items-center mb-4">
                        <h5 class="settings-title mb-0">
                            <i class="fas fa-user-circle mr-2"></i>
                            Profile Settings
                        </h5>
                        <span class="badge bg-green-500 text-white">Active</span>
                    </div>
                    <form method="POST" action="" id="profileForm">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                            <div>
                                <label class="form-label">First Name</label>
                                <div class="input-group">
                                    <span class="input-group-text">
                                        <i class="fas fa-user"></i>
                                    </span>
                                    <input type="text" class="form-control" name="first_name" id="first_name"
                                           value="<?php echo htmlspecialchars($staff_data['first_name'] ?? ''); ?>" required>
                                </div>
                                <div id="first_name_error" class="text-red-500 text-sm mt-1 hidden"></div>
                            </div>
                            <div>
                                <label class="form-label">Last Name</label>
                                <div class="input-group">
                                    <span class="input-group-text">
                                        <i class="fas fa-user"></i>
                                    </span>
                                    <input type="text" class="form-control" name="last_name" id="last_name"
                                           value="<?php echo htmlspecialchars($staff_data['last_name'] ?? ''); ?>" required>
                                </div>
                                <div id="last_name_error" class="text-red-500 text-sm mt-1 hidden"></div>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                            <div>
                                <label class="form-label">Email</label>
                                <div class="input-group">
                                    <span class="input-group-text">
                                        <i class="fas fa-envelope"></i>
                                    </span>
                                    <input type="email" class="form-control" name="email" id="email"
                                           value="<?php echo htmlspecialchars($staff_data['email'] ?? ''); ?>" required>
                                </div>
                                <div id="email_error" class="text-red-500 text-sm mt-1 hidden"></div>
                            </div>
                            <div>
                                <label class="form-label">Phone Number</label>
                                <div class="input-group">
                                    <span class="input-group-text">
                                        <i class="fas fa-phone"></i>
                                    </span>
                                    <input type="tel" class="form-control" name="phone_number" id="phone_number"
                                           value="<?php echo htmlspecialchars($staff_data['phone_number'] ?? ''); ?>">
                                </div>
                                <div id="phone_number_error" class="text-red-500 text-sm mt-1 hidden"></div>
                            </div>
                        </div>
                        <button type="submit" name="update_profile" class="btn-save">
                            <i class="fas fa-save mr-2"></i>Save Changes
                        </button>
                    </form>
                </div>

                <div class="settings-section">
                    <div class="flex justify-between items-center mb-4">
                        <h5 class="settings-title mb-0">
                            <i class="fas fa-shield-alt mr-2"></i>
                            Security Settings
                        </h5>
                        <div class="security-status">
                            <i class="fas fa-check-circle text-green-500 mr-2"></i>
                            <span class="text-green-500">Protected</span>
                        </div>
                    </div>

                    <div class="mt-4">
                        <?php if (empty($_SESSION['otp_verified_for_password_change']) && empty($_SESSION['show_otp_form'])): ?>
                            <form method="POST" action="">
                                <button type="submit" name="request_password_otp" class="btn-save">
                                    <i class="fas fa-shield-alt mr-2"></i>Verify Identity via OTP
                                </button>
                            </form>
                        <?php elseif (!empty($_SESSION['show_otp_form'])): ?>
                            <h6 class="mb-3">Enter Verification Code</h6>
                            <form method="POST" action="" id="otpForm" autocomplete="off">
                                <div style="display: flex; flex-direction: column; align-items: center; justify-content: center;">
                                    <label class="form-label" style="margin-bottom: 0.5rem;">Please enter the 4-digit code sent to your email</label>
                                    <div style="display: flex; gap: 0.5rem; margin-bottom: 0.5rem;">
                                        <input type="text" maxlength="1" pattern="\d" inputmode="numeric" class="otp-input" name="otp1" style="width: 40px; height: 40px; text-align: center; font-size: 1.5rem; border: 1px solid #ccc;" required>
                                        <input type="text" maxlength="1" pattern="\d" inputmode="numeric" class="otp-input" name="otp2" style="width: 40px; height: 40px; text-align: center; font-size: 1.5rem; border: 1px solid #ccc;" required>
                                        <input type="text" maxlength="1" pattern="\d" inputmode="numeric" class="otp-input" name="otp3" style="width: 40px; height: 40px; text-align: center; font-size: 1.5rem; border: 1px solid #ccc;" required>
                                        <input type="text" maxlength="1" pattern="\d" inputmode="numeric" class="otp-input" name="otp4" style="width: 40px; height: 40px; text-align: center; font-size: 1.5rem; border: 1px solid #ccc;" required>
                                    </div>
                                    <div id="otp-timer" style="margin-bottom: 1rem;">Code expires in <span id="otp-seconds">300</span> seconds</div>
                                    <button type="submit" name="verify_otp_for_password_change" class="btn-save" style="display: flex; align-items: center; justify-content: center;">
                                        <i class="fas fa-check-circle mr-2"></i>Verify Code
                                    </button>
                                </div>
                                <input type="hidden" name="otp" id="otp-hidden">
                            </form>
                            <script>
                                // OTP input auto-focus and move
                                const otpInputs = document.querySelectorAll('.otp-input');
                                otpInputs.forEach((input, idx) => {
                                    input.addEventListener('input', function() {
                                        if (this.value.length === 1 && idx < otpInputs.length - 1) {
                                            otpInputs[idx + 1].focus();
                                        }
                                    });
                                    input.addEventListener('keydown', function(e) {
                                        if (e.key === 'Backspace' && this.value === '' && idx > 0) {
                                            otpInputs[idx - 1].focus();
                                        }
                                    });
                                });
                                // On submit, combine values into hidden field
                                document.getElementById('otpForm').addEventListener('submit', function(e) {
                                    let otp = '';
                                    otpInputs.forEach(input => { otp += input.value; });
                                    document.getElementById('otp-hidden').value = otp;
                                });
                                // Timer
                                let seconds = Math.max(0, Math.floor((<?php echo isset($_SESSION['otp_expiry_password_change']) ? $_SESSION['otp_expiry_password_change'] : '0'; ?> - Date.now()/1000)));
                                const timerSpan = document.getElementById('otp-seconds');
                                function updateTimer() {
                                    if (seconds > 0) {
                                        timerSpan.textContent = seconds;
                                        seconds--;
                                        setTimeout(updateTimer, 1000);
                                    } else {
                                        timerSpan.textContent = '0';
                                    }
                                }
                                updateTimer();
                            </script>
                        <?php elseif (!empty($_SESSION['otp_verified_for_password_change'])): ?>
                            <h6 class="mb-3">Change Password</h6>
                            <form method="POST" action="" id="passwordForm">
                                <div class="mb-4">
                                    <div>
                                        <label class="form-label">Current Password</label>
                                        <div class="input-group">
                                            <span class="input-group-text">
                                                <i class="fas fa-lock"></i>
                                            </span>
                                            <input type="password" class="form-control" name="current_password" id="current_password" required>
                                            <span class="password-toggle" onclick="togglePassword('current_password')">
                                                <i class="fas fa-eye"></i>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                    <div>
                                        <label class="form-label">New Password</label>
                                        <div class="input-group">
                                            <span class="input-group-text">
                                                <i class="fas fa-key"></i>
                                            </span>
                                            <input type="password" class="form-control" name="new_password" id="new_password" required minlength="6">
                                            <span class="password-toggle" onclick="togglePassword('new_password')">
                                                <i class="fas fa-eye"></i>
                                            </span>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="form-label">Confirm New Password</label>
                                        <div class="input-group">
                                            <span class="input-group-text">
                                                <i class="fas fa-key"></i>
                                            </span>
                                            <input type="password" class="form-control" name="confirm_password" id="confirm_password" required minlength="6">
                                            <span class="password-toggle" onclick="togglePassword('confirm_password')">
                                                <i class="fas fa-eye"></i>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <button type="submit" name="change_password" class="btn-save">
                                    <i class="fas fa-key mr-2"></i>Change Password
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="settings-section">
                    <div class="flex justify-between items-center mb-4">
                        <h5 class="settings-title mb-0">
                            <i class="fas fa-info-circle mr-2"></i>
                            Account Information
                        </h5>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="mb-3">
                            <label class="form-label text-gray-500">Staff ID</label>
                            <div class="form-control-plaintext"><?php echo htmlspecialchars($staff_data['staff_id'] ?? 'N/A'); ?></div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-gray-500">Role</label>
                            <div class="form-control-plaintext">Staff Member</div>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="mb-3">
                            <label class="form-label text-gray-500">Member Since</label>
                            <div class="form-control-plaintext"><?php echo isset($staff_data['created_at']) ? date('F j, Y', strtotime($staff_data['created_at'])) : 'N/A'; ?></div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-gray-500">Status</label>
                            <div class="form-control-plaintext">
                                <span class="badge bg-green-500 text-white">Active</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="settings-section">
                    <div class="flex justify-between items-center mb-4">
                        <h5 class="settings-title mb-0">
                            <i class="fas fa-tools mr-2"></i>
                            Quick Actions
                        </h5>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <a href="staffdashboard.php" class="btn-outline-primary block w-full text-center py-3 px-4 rounded-lg mb-2">
                                <i class="fas fa-home mr-2"></i>Back to Dashboard
                            </a>
                        </div>
                        <div>
                            <!-- <a href="notifications.php" class="btn-outline-info block w-full text-center py-3 px-4 rounded-lg mb-2">
                                <i class="fas fa-bell mr-2"></i>Notifications
                            </a> -->
                        </div>
                        <div>
                            <a href="logout.php" class="btn-outline-danger block w-full text-center py-3 px-4 rounded-lg mb-2">
                                <i class="fas fa-sign-out-alt mr-2"></i>Logout
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        window.addEventListener('load', function() {
            const loadingOverlay = document.querySelector('.loading-overlay');
            const mainContent = document.querySelector('.main-content');
            loadingOverlay.style.opacity = '0';
            setTimeout(() => {
                loadingOverlay.style.display = 'none';
                mainContent.style.opacity = '1';
            }, 400);
        });

        document.addEventListener('DOMContentLoaded', function() {
            const profilePicInput = document.getElementById('profile_picture_input');
            const profilePicPreview = document.getElementById('profilePicturePreview');
            const updatePicBtn = document.getElementById('updatePictureBtn');
            const defaultIcon = document.querySelector('.default-profile-icon');

            if (profilePicInput) {
                profilePicInput.addEventListener('change', function(event) {
                    if (event.target.files && event.target.files[0]) {
                        const reader = new FileReader();
                        
                        reader.onload = function(e) {
                            if (profilePicPreview) {
                                profilePicPreview.src = e.target.result;
                                profilePicPreview.classList.remove('hidden');
                            }
                            if(defaultIcon) {
                                defaultIcon.classList.add('hidden');
                            }
                        }
                        
                        reader.readAsDataURL(event.target.files[0]);
                        
                        if (updatePicBtn) {
                            updatePicBtn.classList.remove('hidden');
                        }
                    }
                });
            }

            const firstNameField = document.getElementById('first_name');
            const lastNameField = document.getElementById('last_name');
            const emailField = document.getElementById('email');
            const phoneField = document.getElementById('phone_number');

            // First Name validation
            firstNameField.addEventListener('input', function() {
                validateField('first_name', validateFirstName, 'First name should be 2-50 characters with only letters and spaces');
            });

            // Last Name validation
            lastNameField.addEventListener('input', function() {
                validateField('last_name', validateLastName, 'Last name should be 2-50 characters with only letters and spaces');
            });

            // Email validation
            emailField.addEventListener('input', function() {
                validateField('email', validateEmail, 'Please enter a valid email from gmail.com, yahoo.com, or mca.ajce.in');
            });

            // Phone validation
            phoneField.addEventListener('input', function() {
                validateField('phone_number', validatePhone, 'Phone number should be 10 digits starting with 6-9');
            });
        });

        // Validation functions
        function validateFirstName(value) {
            const regex = /^[a-zA-Z\s]{2,50}$/;
            return regex.test(value.trim());
        }

        function validateLastName(value) {
            const regex = /^[a-zA-Z\s]{2,50}$/;
            return regex.test(value.trim());
        }

        function validateEmail(value) {
            const allowedDomains = ['gmail.com', 'yahoo.com', 'mca.ajce.in'];
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            
            if (!emailRegex.test(value)) {
                return false;
            }
            
            const domain = value.split('@')[1];
            return allowedDomains.includes(domain);
        }

        function validatePhone(value) {
            const regex = /^[6-9]\d{9}$/;
            return regex.test(value.replace(/\s/g, ''));
        }

        // Live validation functions
        function validateField(fieldId, validationFunction, errorMessage) {
            const field = document.getElementById(fieldId);
            const errorDiv = document.getElementById(fieldId + '_error');
            const value = field.value.trim();
            
            if (value === '') {
                hideError(fieldId);
                return true; // Allow empty for optional fields
            }
            
            if (validationFunction(value)) {
                hideError(fieldId);
                field.classList.remove('border-red-500');
                field.classList.add('border-green-500');
                return true;
            } else {
                showError(fieldId, errorMessage);
                field.classList.remove('border-green-500');
                field.classList.add('border-red-500');
                return false;
            }
        }

        function showError(fieldId, message) {
            const errorDiv = document.getElementById(fieldId + '_error');
            if (errorDiv) {
                errorDiv.textContent = message;
                errorDiv.classList.remove('hidden');
                errorDiv.classList.add('block');
            }
        }

        function hideError(fieldId) {
            const errorDiv = document.getElementById(fieldId + '_error');
            if (errorDiv) {
                errorDiv.classList.add('hidden');
                errorDiv.classList.remove('block');
            }
        }

        function togglePassword(inputId) {
            const input = document.getElementById(inputId);
            const icon = input.nextElementSibling.querySelector('i');
            
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }

        // Password confirmation validation
        document.getElementById('confirm_password').addEventListener('input', function() {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = this.value;
            
            if (newPassword !== confirmPassword) {
                this.setCustomValidity('Passwords do not match');
            } else {
                this.setCustomValidity('');
            }
        });

        document.getElementById('new_password').addEventListener('input', function() {
            const confirmPassword = document.getElementById('confirm_password');
            if (confirmPassword.value) {
                if (this.value !== confirmPassword.value) {
                    confirmPassword.setCustomValidity('Passwords do not match');
                } else {
                    confirmPassword.setCustomValidity('');
                }
            }
        });

        // Form submission validation
        document.getElementById('profileForm').addEventListener('submit', function(e) {
            // Remove preventDefault to allow form submission
            // e.preventDefault();
            
            const firstName = document.getElementById('first_name').value.trim();
            const lastName = document.getElementById('last_name').value.trim();
            const email = document.getElementById('email').value.trim();
            const phone_number = document.getElementById('phone_number').value.trim();
            
            let isValid = true;
            
            // Validate required fields only
            if (!firstName) {
                showError('first_name', 'First name is required');
                isValid = false;
            } else if (!validateFirstName(firstName)) {
                showError('first_name', 'First name should be 2-50 characters with only letters and spaces');
                isValid = false;
            }
            
            if (!lastName) {
                showError('last_name', 'Last name is required');
                isValid = false;
            } else if (!validateLastName(lastName)) {
                showError('last_name', 'Last name should be 2-50 characters with only letters and spaces');
                isValid = false;
            }
            
            if (!email) {
                showError('email', 'Email is required');
                isValid = false;
            } else if (!validateEmail(email)) {
                showError('email', 'Email should be from gmail.com, yahoo.com, or mca.ajce.in');
                isValid = false;
            }
            
            // Phone is optional, only validate if provided
            if (phone_number && !validatePhone(phone_number)) {
                showError('phone_number', 'Phone number should be 10 digits starting with 6-9');
                isValid = false;
            }
            
            // If validation fails, prevent submission
            if (!isValid) {
                e.preventDefault();
            }
            // If validation passes, allow form to submit normally
        });
    </script>
</body>
</html>
