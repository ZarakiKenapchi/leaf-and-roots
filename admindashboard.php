<?php
session_start();
include 'database-connection.php';

// Session validation
if (!isset($_SESSION['login_id'])) {
    header("Location: login.php");
    exit();
}

// Get admin details from tbl_login and tbl_admin
$admin_id = $_SESSION['login_id'];

// Define default profile picture as Base64
$default_profile = "data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxMDAiIGhlaWdodD0iMTAwIiB2aWV3Qm94PSIwIDAgMTAwIDEwMCI+CiAgPGNpcmNsZSBjeD0iNTAiIGN5PSI1MCIgcj0iNTAiIGZpbGw9IiNlOGY1ZTkiLz4KICA8Y2lyY2xlIGN4PSI1MCIgY3k9IjM1IiByPSIyMCIgZmlsbD0iIzAwYTg1OSIvPgogIDxwYXRoIGQ9Ik04NSw4NWMwLTE5LjMzLTE1LjY3LTM1LTM1LTM1UzE1LDY1LjY3LDE1LDg1IiBmaWxsPSIjMDBhODU5Ii8+Cjwvc3ZnPg==";

$stmt = $conn->prepare("SELECT a.*, l.email, l.is_active, 
                       COALESCE(a.profile_image, ?) as profile_image 
                       FROM tbl_login l 
                       JOIN tbl_admin a ON l.login_id = a.login_id 
                       WHERE l.login_id = ? AND l.user_type = 'admin'");
$stmt->bind_param("si", $default_profile, $admin_id);
$stmt->execute();
$result = $stmt->get_result();
$admin_details = $result->fetch_assoc();
$stmt->close();

// If not an admin or invalid session, redirect to login
if (!$admin_details) {
    session_destroy();
    header("Location: login.php");
    exit();
}

// Check if current admin is authorized to send admin invites (only alanvarghese954@gmail.com)
$is_authorized_admin = ($admin_details['email'] === 'alanvarghese954@gmail.com');

// Create admin invites table if it doesn't exist
$create_table_sql = "CREATE TABLE IF NOT EXISTS tbl_admin_invites (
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
    $_SESSION['error_message'] = "Error creating admin invites table: " . $conn->error;
}

// Email sending function
function sendEmailNotification($to, $subject, $message) {
    require 'vendor/autoload.php';
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    
    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'leafandroots743@gmail.com';
        $mail->Password = 'ygie luik mzyu aqgf';
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = 587;
        $mail->setFrom('leafandroots743@gmail.com', 'Leaf and Roots');
        $mail->addAddress($to);
        $mail->addReplyTo('leafandroots743@gmail.com', 'Information');
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $message;
        $mail->send();
        error_log("Email sent successfully to: " . $to);
        return true;
    } catch (Exception $e) {
        error_log("Email sending failed with exception: " . $e->getMessage());
        error_log("PHPMailer Error Info: " . $mail->ErrorInfo);
        return false;
    }
}

// Handle admin invite
if (isset($_POST['invite_admin']) && $is_authorized_admin) {
    $email = filter_var($_POST['admin_email'], FILTER_SANITIZE_EMAIL);
    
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
            $sql = "INSERT INTO tbl_admin_invites (email, token, expires_at, created_by_admin_id) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssi", $email, $token, $expires_at, $_SESSION['login_id']);
            
            if ($stmt->execute()) {
                // Generate signup URL
                $signup_url = "http://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']) . "/admin_signup.php?token=" . $token;
                
                // Prepare email content
                $subject = "Admin Account Invitation - Leaf and Roots";
                $email_message = "
                <html>
                <head>
                    <style>
                        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                        .header { background-color: #00a859; color: white; padding: 20px; text-align: center; }
                        .content { padding: 20px; background-color: #f8f9fa; }
                        .button { display: inline-block; padding: 12px 24px; background-color: #00a859; color: white; text-decoration: none; border-radius: 5px; margin: 20px 0; }
                        .footer { text-align: center; padding: 20px; font-size: 12px; color: #666; }
                    </style>
                </head>
                <body>
                    <div class='container'>
                        <div class='header'>
                            <h2>Leaf and Roots</h2>
                        </div>
                        <div class='content'>
                            <h3>Admin Account Invitation</h3>
                            <p>Hello,</p>
                            <p>You have been invited to join Leaf and Roots as an administrator.</p>
                            <p>Click the button below to create your admin account (valid for 24 hours):</p>
                            <p style='text-align: center;'>
                                <a href='" . $signup_url . "' class='button'>Create Admin Account</a>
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
                    $_SESSION['success_message'] = "Admin invitation sent successfully to " . $email;
                } else {
                    $_SESSION['error_message'] = "Error sending invitation email. Please check the error logs for details.";
                }
            } else {
                $_SESSION['error_message'] = "Error creating invitation: " . $stmt->error;
            }
            $stmt->close();
        }
    } else {
        $_SESSION['error_message'] = "Please enter a valid email address.";
    }
    
    header("Location: admindashboard.php");
    exit();
}

// Get statistics
$stats = [];

// Total plants
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM plants");
$stmt->execute();
$result = $stmt->get_result();
$stats['total_plants'] = $result->fetch_assoc()['count'];
$stmt->close();

// Get pending queries count
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM user_queries WHERE status = 'pending'");
$stmt->execute();
$result = $stmt->get_result();
$pending_queries = $result->fetch_assoc()['count'];
$stats['pending_queries'] = $pending_queries;
$stmt->close();

// Total categories
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM categories");
$stmt->execute();
$result = $stmt->get_result();
$stats['total_categories'] = $result->fetch_assoc()['count'];
$stmt->close();

// Get plants added in last 30 days
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM plants WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
$stmt->execute();
$result = $stmt->get_result();
$stats['new_plants'] = $result->fetch_assoc()['count'];
$stmt->close();

// Calculate growth percentage for plants
$stats['plant_growth'] = $stats['total_plants'] > 0 ? 
    round(($stats['new_plants'] / $stats['total_plants']) * 100, 1) : 0;

// Total projects
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM projects");
$stmt->execute();
$result = $stmt->get_result();
$stats['total_projects'] = $result->fetch_assoc()['count'];
$stmt->close();

// Total staff count
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM tbl_staff");
$stmt->execute();
$result = $stmt->get_result();
$stats['total_staff'] = $result->fetch_assoc()['count'];
$stmt->close();

// Active staff count
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM tbl_staff s 
                       JOIN tbl_login l ON s.login_id = l.login_id 
                       WHERE l.is_active = 1");
$stmt->execute();
$result = $stmt->get_result();
$stats['active_staff'] = $result->fetch_assoc()['count'];
$stmt->close();

// Total user queries
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM user_queries");
$stmt->execute();
$result = $stmt->get_result();
$stats['total_queries'] = $result->fetch_assoc()['count'];
$stmt->close();

// Recent staff activity
$recent_staff = [];
$stmt = $conn->prepare("SELECT l.*, s.first_name, s.last_name, l.email, s.phone_number, l.is_active 
                       FROM tbl_login l 
                       JOIN tbl_staff s ON l.login_id = s.login_id 
                       WHERE l.user_type = 'staff' 
                       ORDER BY l.created_at DESC LIMIT 5");
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $recent_staff[] = $row;
}
$stmt->close();

// Pending staff applications
$pending_staff = [];
$stmt = $conn->prepare("SELECT l.*, s.first_name, s.last_name, l.email 
                       FROM tbl_login l 
                       JOIN tbl_staff s ON l.login_id = s.login_id 
                       WHERE l.user_type = 'staff' AND s.status = 'pending' 
                       ORDER BY l.created_at DESC LIMIT 5");
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $pending_staff[] = $row;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Garden Management - Admin Dashboard</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome for icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Google Fonts -->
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
            width: 16.6667%; /* col-md-3 col-lg-2 */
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
            cursor: pointer;
        }

        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            background-color: var(--secondary-color);
            color: var(--primary-color);
        }

        .sidebar .nav-link .badge {
            padding: 0.35em 0.65em;
            font-size: 0.75em;
            font-weight: 600;
            transition: all 0.2s ease;
            margin-left: auto;
        }

        .sidebar .nav-link:hover .badge {
            transform: scale(1.1);
            box-shadow: 0 3px 6px rgba(220, 53, 69, 0.3);
        }

        .badge.bg-danger {
            background-color: #dc3545 !important;
            box-shadow: 0 2px 4px rgba(220, 53, 69, 0.2);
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

        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 2px 15px rgba(0, 0, 0, 0.05);
            transition: transform 0.3s ease;
        }

        .card:hover {
            transform: translateY(-5px);
        }

        .stat-card {
            background: linear-gradient(45deg, var(--primary-color), #00c853);
            color: white;
            border-radius: 18px;
        }

        .stat-card .icon {
            font-size: 2.1rem;
            opacity: 0.85;
        }

        /* Make stat card content wrap nicely */
        .stat-card .card-body .d-flex {
            flex-wrap: wrap;
            gap: 6px 12px;
        }
        .stat-card .card-title { line-height: 1.1; }
        .stat-card h6.card-subtitle { margin-bottom: .35rem; }
        .stat-card .card-text { margin-top: .25rem; }

        /* Mobile tuning for stats */
        @media (max-width: 575.98px) {
            .stat-card .card-body { padding: 14px; }
            .stat-card .card-title { font-size: 1.5rem; }
            .stat-card h6.card-subtitle { font-size: .95rem; }
            .stat-card .card-text { font-size: .9rem; }
            .stat-card .icon { font-size: 1.6rem; opacity: .75; }
        }

        .table {
            border-radius: 15px;
            overflow: hidden;
        }

        .table thead th {
            background-color: var(--secondary-color);
            border: none;
            font-weight: 600;
        }

        .badge {
            padding: 0.35em 0.65em;
            font-size: 0.75em;
            font-weight: 600;
            transition: all 0.2s ease;
        }

        .nav-link .badge {
            position: relative;
            top: -1px;
        }

        .btn {
            border-radius: 10px;
            padding: 10px 20px;
            font-weight: 500;
        }

        .task-item {
            background: white;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 10px;
            transition: all 0.3s ease;
        }

        .task-item:hover {
            transform: translateX(5px);
            box-shadow: 0 2px 15px rgba(0, 0, 0, 0.05);
        }

        .profile-section {
            background: white;
            border-radius: 15px;
            padding: 20px;
        }

        .search-bar {
            background: white;
            border-radius: 10px;
            padding: 10px 20px;
            box-shadow: 0 2px 15px rgba(0, 0, 0, 0.05);
        }

        .search-bar input {
            border: none;
            outline: none;
            width: 100%;
        }

        /* Topbar responsiveness */
        .topbar {
            flex-wrap: wrap;
            gap: 12px;
        }
        @media (max-width: 575.98px) {
            .topbar .profile-section { width: 100%; justify-content: space-between; }
            .topbar .search-bar { flex: 1 1 100%; }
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

        /* Remove hover behavior for desktop - only click */
        @media (min-width: 992px) {
            .prune-dropdown-parent .sidebar-dropdown-menu,
            .project-dropdown-parent .sidebar-dropdown-menu {
                display: none;
            }
            
            .prune-dropdown-parent.active .sidebar-dropdown-menu,
            .project-dropdown-parent.active .sidebar-dropdown-menu {
                display: block;
            }
        }

        /* Remove Bootstrap dropdown arrow */
        .nav-link.dropdown-toggle::after {
            display: none !important;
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

        /* Remove old badge styles that conflict */
        .sidebar .nav-link .badge {
            padding: 0.35em 0.65em;
            font-size: 0.75em;
            font-weight: 600;
            transition: all 0.2s ease;
            margin-left: auto;
        }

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
                        <div class="hamburger" id="adminHamburger" aria-label="Toggle navigation" tabindex="0">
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
                    <ul class="nav flex-column" id="adminSidebarNav">
                        <li class="nav-item">
                            <a class="nav-link active" href="admindashboard.php"><i class="fas fa-home me-2"></i>Dashboard</a>
                        </li>
                        <li class="nav-item prune-dropdown-parent">
                            <a class="nav-link" href="#" id="pruneManagerLink" aria-haspopup="true" aria-expanded="false" tabindex="0">
                                <i class="fas fa-scissors me-2"></i>Prune Manager
                            </a>
                            <div class="sidebar-dropdown-menu" id="pruneDropdownMenu">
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
                    <div class="logout-container" id="adminLogoutContainer">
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
                    <div class="d-flex justify-content-between align-items-center mb-4 topbar">
                        <div class="search-bar d-flex align-items-center">
                            <i class="fas fa-search text-muted me-2"></i>
                            <input type="text" id="searchInput" placeholder="Search..." class="form-control border-0 shadow-none">
                            <button class="btn btn-link text-muted border-0 p-0 ms-2" id="clearSearch" style="display: none;">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                        <div class="profile-section d-flex align-items-center">
                            <div class="me-3">
                                <h6 class="mb-0">Welcome back,</h6>
                                <p class="mb-0 text-success"><?php echo htmlspecialchars($admin_details['full_name']); ?></p>
                            </div>
                            <img src="<?php echo htmlspecialchars($admin_details['profile_image']); ?>" 
                                 class="rounded-circle" 
                                 alt="<?php echo htmlspecialchars($admin_details['full_name']); ?>'s Profile"
                                 style="width: 40px; height: 40px; object-fit: cover;"
                                 onerror="this.src='data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxMDAiIGhlaWdodD0iMTAwIiB2aWV3Qm94PSIwIDAgMTAwIDEwMCI+CiAgPGNpcmNsZSBjeD0iNTAiIGN5PSI1MCIgcj0iNTAiIGZpbGw9IiNlOGY1ZTkiLz4KICA8Y2lyY2xlIGN4PSI1MCIgY3k9IjM1IiByPSIyMCIgZmlsbD0iIzAwYTg1OSIvPgogIDxwYXRoIGQ9Ik04NSw4NWMwLTE5LjMzLTE1LjY3LTM1LTM1LTM1UzE1LDY1LjY3LDE1LDg1IiBmaWxsPSIjMDBhODU5Ii8+Cjwvc3ZnPg=='">
                        </div>
                    </div>

                    <!-- Statistics Cards -->
                    <div class="row g-3 mb-4 row-cols-1 row-cols-sm-2 row-cols-lg-4">
                        <div class="col">
                            <div class="card stat-card">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <h6 class="card-subtitle mb-2">Total Plants</h6>
                                            <h2 class="card-title mb-0"><?php echo $stats['total_plants']; ?></h2>
                                            <p class="card-text mb-0"><i class="fas fa-arrow-up"></i> <?php echo number_format($stats['total_plants'] / max(1, $stats['total_categories']), 1); ?> plants per category</p>
                                        </div>
                                        <div class="icon">
                                            <i class="fas fa-seedling"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col">
                            <div class="card stat-card">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <h6 class="card-subtitle mb-2">Total Categories</h6>
                                            <h2 class="card-title mb-0"><?php echo $stats['total_categories']; ?></h2>
                                            <p class="card-text mb-0"><i class="fas fa-percentage"></i> <?php echo number_format(($stats['total_categories'] / max(1, $stats['total_plants'])) * 100, 1); ?>% category ratio</p>
                                        </div>
                                        <div class="icon">
                                            <i class="fas fa-list"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col">
                            <div class="card stat-card">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <h6 class="card-subtitle mb-2">Total Staff</h6>
                                            <h2 class="card-title mb-0"><?php echo $stats['total_staff']; ?></h2>
                                            <p class="card-text mb-0">
                                                <i class="fas fa-user-check"></i> 
                                                <?php echo number_format(($stats['active_staff'] / max(1, $stats['total_staff'])) * 100, 1); ?>% active
                                            </p>
                                        </div>
                                        <div class="icon">
                                            <i class="fas fa-user-tie"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col">
                            <div class="card stat-card">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <h6 class="card-subtitle mb-2">User Queries</h6>
                                            <h2 class="card-title mb-0"><?php echo $stats['total_queries']; ?></h2>
                                            <p class="card-text mb-0">
                                                <i class="fas fa-clock"></i> 
                                                <?php echo number_format(($stats['pending_queries'] / max(1, $stats['total_queries'])) * 100, 1); ?>% pending
                                            </p>
                                        </div>
                                        <div class="icon">
                                            <i class="fas fa-question-circle"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Recent Orders and Tasks -->
                    <div class="row">
                        <div class="col-md-8">
                            <div class="card mb-4">
                                <div class="card-header bg-white">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <h5 class="card-title mb-0">Recent Staff Activity</h5>
                                        <button class="btn btn-sm btn-outline-success">View All</button>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table">
                                            <thead>
                                                <tr>
                                                    <th>Staff ID</th>
                                                    <th>Name</th>
                                                    <th>Email</th>
                                                    <th>Phone</th>
                                                    <th>Status</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($recent_staff as $staff): ?>
                                                    <tr>
                                                        <td>#<?php echo $staff['login_id']; ?></td>
                                                        <td><?php echo htmlspecialchars($staff['first_name'] . ' ' . $staff['last_name']); ?></td>
                                                        <td><?php echo htmlspecialchars($staff['email']); ?></td>
                                                        <td><?php echo htmlspecialchars($staff['phone_number']); ?></td>
                                                        <td>
                                                            <span class="badge <?php echo $staff['is_active'] ? 'bg-success' : 'bg-danger'; ?>">
                                                                <?php echo $staff['is_active'] ? 'Active' : 'Inactive'; ?>
                                                            </span>
                                                        </td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                    <div id="noMatchesMessage" class="text-center py-4" style="display: none;">
                                        <i class="fas fa-search-minus mb-2" style="font-size: 2rem; color: var(--primary-color);"></i>
                                        <p class="text-muted mb-0">No matches found</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card">
                                <div class="card-header bg-white">
                                    <h5 class="card-title mb-0">Pending Applications</h5>
                                </div>
                                <div class="card-body">
                                    <?php foreach ($pending_staff as $staff): ?>
                                    <div class="task-item">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                    <h6 class="mb-1"><?php echo htmlspecialchars($staff['first_name'] . ' ' . $staff['last_name']); ?></h6>
                                                    <small class="text-muted"><?php echo htmlspecialchars($staff['email']); ?></small>
                                            </div>
                                                <span class="badge bg-warning">Pending</span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Quick Actions -->
                    <div class="row mt-4">
                        <div class="col-12">
                            <div class="card">
                                <div class="card-header bg-white">
                                    <h5 class="card-title mb-0">Quick Actions</h5>
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-md-4">
                                            <a href="prune_manager.php?section=plant" class="btn btn-primary w-100">
                                                <i class="fas fa-plus me-2"></i>Manage Plants
                                            </a>
                                        </div>
                                        <div class="col-md-4">
                                            <a href="prune_manager.php?section=category" class="btn btn-success w-100">
                                                <i class="fas fa-folder-plus me-2"></i>Manage Categories
                                            </a>
                                        </div>
                                        <div class="col-md-4">
                                            <a href="staff_management.php" class="btn btn-info w-100">
                                                <i class="fas fa-user-plus me-2"></i>Invite Staff
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Admin Invite Section (Only for authorized admin) -->
                    <?php if ($is_authorized_admin): ?>
                    <div class="row mt-4">
                        <div class="col-12">
                            <div class="card">
                                <div class="card-header bg-white">
                                    <h5 class="card-title mb-0">
                                        <i class="fas fa-user-shield me-2"></i>Invite New Admin
                                    </h5>
                                </div>
                                <div class="card-body">
                                    <form method="POST" class="row g-3 align-items-end">
                                        <div class="col-md-8">
                                            <label for="admin_email" class="form-label">Admin Email Address</label>
                                            <input type="email" class="form-control" id="admin_email" name="admin_email" 
                                                   placeholder="Enter admin's email address" required>
                                            <div class="form-text">
                                                <i class="fas fa-info-circle me-1"></i>
                                                Only you can send admin invitations as the authorized administrator.
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <button type="submit" name="invite_admin" class="btn btn-warning w-100">
                                                <i class="fas fa-paper-plane me-2"></i>
                                                Send Admin Invitation
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Success/Error Messages -->
                    <?php if (isset($_SESSION['success_message'])): ?>
                        <div class="alert alert-success alert-dismissible fade show mt-3" role="alert">
                            <i class="fas fa-check-circle me-2"></i>
                            <?php echo $_SESSION['success_message']; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                        <?php unset($_SESSION['success_message']); ?>
                    <?php endif; ?>

                    <?php if (isset($_SESSION['error_message'])): ?>
                        <div class="alert alert-danger alert-dismissible fade show mt-3" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <?php echo $_SESSION['error_message']; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                        <?php unset($_SESSION['error_message']); ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS and dependencies -->
    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.6/dist/umd/popper.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const pruneLink = document.getElementById('pruneManagerLink');
            const pruneDropdown = document.getElementById('pruneDropdownMenu');
            const projectLink = document.getElementById('projectManagerLink');
            const projectDropdown = document.getElementById('projectDropdownMenu');
            const hamburger = document.getElementById('adminHamburger');
            const sidebarNav = document.getElementById('adminSidebarNav');
            const logoutContainer = document.getElementById('adminLogoutContainer');
            const mobileOverlay = document.getElementById('mobileMenuOverlay');
            const isMobile = window.innerWidth < 992;
            
            // Track active dropdown
            let activeDropdown = null;

            // Mobile menu toggle function
            function toggleMobileMenu() {
                const isActive = sidebarNav.classList.contains('mobile-show');
                
                if (isActive) {
                    sidebarNav.classList.remove('mobile-show');
                    logoutContainer.classList.remove('mobile-show');
                    mobileOverlay.classList.remove('show');
                    document.body.style.overflow = '';
                    // Close any open dropdowns when closing mobile menu
                    closeAllDropdowns();
                } else {
                    sidebarNav.classList.add('mobile-show');
                    logoutContainer.classList.add('mobile-show');
                    mobileOverlay.classList.add('show');
                    document.body.style.overflow = 'hidden';
                }
            }

            // Close all dropdowns
            function closeAllDropdowns() {
                if (pruneDropdown) pruneDropdown.classList.remove('show');
                if (projectDropdown) projectDropdown.classList.remove('show');
                if (pruneLink) pruneLink.parentElement.classList.remove('active');
                if (projectLink) projectLink.parentElement.classList.remove('active');
                activeDropdown = null;
            }

            // Toggle dropdown functionality
            function toggleDropdown(link, dropdown) {
                // If this dropdown is already active, close it
                if (activeDropdown === dropdown) {
                    dropdown.classList.remove('show');
                    link.parentElement.classList.remove('active');
                    activeDropdown = null;
                } else {
                    // Close any other open dropdown
                    closeAllDropdowns();
                    
                    // Open this dropdown
                    dropdown.classList.add('show');
                    link.parentElement.classList.add('active');
                    activeDropdown = dropdown;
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
                    e.preventDefault();
                    e.stopPropagation();
                    toggleDropdown(pruneLink, pruneDropdown);
                });
            }

            // Project dropdown functionality
            if (projectLink && projectDropdown) {
                projectLink.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    toggleDropdown(projectLink, projectDropdown);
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

            // Close dropdowns when clicking outside
            document.addEventListener('click', function(e) {
                // Check if click is outside any dropdown
                const isClickInsidePrune = pruneLink && (pruneLink.contains(e.target) || pruneDropdown.contains(e.target));
                const isClickInsideProject = projectLink && (projectLink.contains(e.target) || projectDropdown.contains(e.target));
                
                if (!isClickInsidePrune && !isClickInsideProject) {
                    closeAllDropdowns();
                }
            });

            // Search functionality
            const searchInput = document.getElementById('searchInput');
            const clearSearch = document.getElementById('clearSearch');
            const tableRows = document.querySelectorAll('table tbody tr');
            const taskItems = document.querySelectorAll('.task-item');
            const noMatchesMessage = document.getElementById('noMatchesMessage');

            function performSearch(searchTerm) {
                searchTerm = searchTerm.toLowerCase();
                let matchFound = false;
                
                // Search in table rows
                tableRows.forEach(row => {
                    const text = row.textContent.toLowerCase();
                    if (text.includes(searchTerm)) {
                        row.style.display = '';
                        matchFound = true;
                    } else {
                        row.style.display = 'none';
                    }
                });

                // Search in task items
                taskItems.forEach(item => {
                    const text = item.textContent.toLowerCase();
                    if (text.includes(searchTerm)) {
                        item.style.display = '';
                        matchFound = true;
                    } else {
                        item.style.display = 'none';
                    }
                });

                // Show/hide clear button and no matches message
                clearSearch.style.display = searchTerm ? 'block' : 'none';
                noMatchesMessage.style.display = searchTerm && !matchFound ? 'block' : 'none';
            }

            // Search input event
            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    performSearch(this.value);
                });
            }

            // Clear search
            if (clearSearch) {
                clearSearch.addEventListener('click', function() {
                    if (searchInput) {
                        searchInput.value = '';
                        performSearch('');
                        searchInput.focus();
                    }
                });
            }

            // Initial state
            performSearch('');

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