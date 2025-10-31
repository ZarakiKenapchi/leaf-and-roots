<?php
session_start();
include 'database-connection.php';

if (!isset($_SESSION['login_id'])) 
{
    header("Location: login.php");
    exit();
}

// Handle query response
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['query_id']) && isset($_POST['response'])) {
    $query_id = $_POST['query_id'];
    $response = trim($_POST['response']);
    
    if (!empty($response)) {
        $stmt = $conn->prepare("UPDATE user_queries SET response = ?, status = 'Resolved', responded_at = CURRENT_TIMESTAMP WHERE query_id = ?");
        $stmt->bind_param("si", $response, $query_id);
        
        if ($stmt->execute()) {
            $_SESSION['success'] = "Response sent successfully!";
        } else {
            $_SESSION['error'] = "Failed to send response. Please try again.";
        }
        $stmt->close();
    }
}

// Get filter value from URL parameter
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';

// Modify the query based on filter
$sql = "SELECT * FROM user_queries";
if ($filter === 'pending') {
    $sql .= " WHERE status = 'Pending'";
} elseif ($filter === 'resolved') {
    $sql .= " WHERE status = 'Resolved'";
}
$sql .= " ORDER BY created_at DESC";

// Get all queries
$queries = [];
$stmt = $conn->prepare($sql);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $queries[] = $row;
}
$stmt->close();

// Get pending queries count for sidebar badge
$pending_count = 0;
$count_stmt = $conn->prepare("SELECT COUNT(*) as count FROM user_queries WHERE status = 'Pending'");
$count_stmt->execute();
$count_result = $count_stmt->get_result();
if ($row = $count_result->fetch_assoc()) {
    $pending_count = $row['count'];
}
$count_stmt->close();

// Update the sidebar user queries link HTML
$user_queries_link = '<a class="nav-link active" href="query_manager.php">
    <i class="fas fa-message me-2"></i>User queries';
if ($pending_count > 0) {
    $user_queries_link .= '<span class="badge bg-danger rounded-pill ms-2 notification-badge">' . $pending_count . '</span>';
}
$user_queries_link .= '</a>';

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
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <title>Manage User Queries - Leaf and Roots</title>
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
            cursor: pointer;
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

        .main-container {
            max-width: 1200px;
            margin: 0 auto;
            background: #ffffff;
            border-radius: 20px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.08);
            padding: 2.5rem;
            position: relative;
            overflow: hidden;
        }

        .page-header {
            background: none;
            padding: 0 0 20px 0;
            border-radius: 0;
            box-shadow: none;
            margin-bottom: 20px;
            border-bottom: 2px solid #f0f2f5;
        }
        .page-title {
            color: var(--primary-color);
            font-weight: 700;
            margin: 0;
            font-size: 1.8rem;
            letter-spacing: 0.2px;
        }
        .filter-container {
            background: #fff;
            padding: 12px 20px;
            border-radius: 12px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.06);
            margin-bottom: 0;
            border: 1px solid #e8ecef;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            min-width: 220px;
        }
        .filter-select {
            padding: 10px 38px 10px 18px;
            border-radius: 25px;
            border: 1.5px solid #e0e0e0;
            background-color: #f8f9fa;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 1rem;
            color: #424242;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.04);
            width: 200px;
            appearance: none;
            background-image: url('data:image/svg+xml;utf8,<svg fill="%2300a859" height="20" viewBox="0 0 20 20" width="20" xmlns="http://www.w3.org/2000/svg"><path d="M7.293 7.293a1 1 0 011.414 0L10 8.586l1.293-1.293a1 1 0 111.414 1.414l-2 2a1 1 0 01-1.414 0l-2-2a1 1 0 010-1.414z"/></svg>');
            background-repeat: no-repeat;
            background-position: right 14px center;
            background-size: 18px 18px;
        }
        .filter-select:hover, .filter-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 4px 10px rgba(0,168,89,0.08);
            outline: none;
        }
        @media (max-width: 991.98px) {
            .filter-container {
                justify-content: flex-start;
                min-width: unset;
                padding: 12px 15px;
                margin-top: 1rem;
            }
            .filter-select {
                width: 100%;
                min-width: 0;
            }
            .page-header {
                flex-direction: column;
                align-items: flex-start !important;
            }
        }
        .stats-container {
            display: flex;
            gap: 25px;
            margin-bottom: 30px;
            justify-content: flex-start;
        }
        .stat-card {
            background: linear-gradient(135deg, #ffffff 0%, #f8f9fa 100%);
            padding: 20px;
            border-radius: 16px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            flex: 1;
            text-align: left;
            border: 1px solid #f0f0f0;
            min-width: 160px;
            max-width: 220px;
            transition: all 0.3s ease;
        }
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.08);
        }
        .stat-title {
            color: #6c757d;
            font-size: 0.95rem;
            margin-bottom: 8px;
            font-weight: 500;
        }
        .stat-value {
            color: var(--primary-color);
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0;
            letter-spacing: 0.2px;
        }
        @media (max-width: 991.98px) {
            .stats-container {
                flex-direction: column;
                gap: 15px;
            }
            .stat-card {
                max-width: 100%;
            }
        }
        .query-card {
            border: 1px solid #e8ecef;
            border-radius: 16px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            margin-bottom: 25px;
            background: #ffffff;
            overflow: hidden;
            transition: all 0.3s ease;
        }
        .query-card:hover {
            box-shadow: 0 6px 20px rgba(0,0,0,0.08);
            transform: translateY(-2px);
        }
        .query-header {
            background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
            color: var(--dark-color);
            padding: 20px 25px 15px 25px;
            border-radius: 16px 16px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 1px solid #e8ecef;
        }
        .query-title {
            font-size: 1.15rem;
            font-weight: 700;
            margin: 0;
            color: var(--dark-color);
            flex: 1;
        }
        .query-header .status-badge {
            margin-left: 16px;
            margin-top: 2px;
        }
        .query-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 20px 30px;
            margin-bottom: 15px;
            padding: 0 25px;
            background: none;
            border-radius: 0;
            border: none;
            font-size: 0.95rem;
        }
        .meta-item {
            display: flex;
            align-items: center;
            background: none;
            padding: 0;
            border-radius: 0;
            box-shadow: none;
            font-size: 0.95rem;
            color: #6c757d;
        }
        .meta-item i {
            color: var(--primary-color);
            margin-right: 8px;
            font-size: 1rem;
        }
        .meta-item span {
            color: #2c3e50;
            font-weight: 500;
        }
        .query-body {
            padding: 15px 25px 20px 25px;
            background: transparent;
        }
        .query-content {
            background: #f8f9fa;
            padding: 18px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            border-left: 4px solid var(--primary-color);
        }
        .query-content p {
            color: #2c3e50;
            line-height: 1.7;
            margin-bottom: 0;
            font-size: 0.98rem;
        }
        .query-divider {
            height: 2px;
            background: linear-gradient(90deg, transparent 0%, #e8ecef 50%, transparent 100%);
            border: none;
            margin: 20px 0 18px 0;
        }
        .response-form, .response-section {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 12px;
            margin-top: 18px;
            border: 1px solid #e8ecef;
        }
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 18px;
            border-radius: 20px;
            font-size: 0.95rem;
            font-weight: 600;
            letter-spacing: 0.2px;
            border: none;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        .status-pending {
            background: linear-gradient(135deg, #ffc107 0%, #ffb300 100%);
            color: #fff;
        }
        .status-resolved {
            background: linear-gradient(135deg, #00a859 0%, #008e4a 100%);
            color: #fff;
        }
        .response-form .form-label {
            color: #2c3e50;
            font-weight: 600;
            margin-bottom: 10px;
            font-size: 1rem;
        }
        .response-form .form-control {
            border-radius: 10px;
            border: 1.5px solid #e0e0e0;
            padding: 12px;
            transition: all 0.3s ease;
            font-size: 0.97rem;
        }
        .response-form .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 2px 12px rgba(25, 135, 84, 0.12);
        }
        .response-section h6 {
            color: var(--primary-color);
            font-weight: 700;
            margin-bottom: 12px;
            font-size: 1.05rem;
            display: flex;
            align-items: center;
        }
        .response-section h6 i {
            margin-right: 8px;
        }
        .response-section p {
            color: #2c3e50;
            line-height: 1.7;
            margin-bottom: 12px;
            font-size: 0.98rem;
        }
        .response-section small {
            color: #6c757d;
            font-size: 0.92rem;
            display: flex;
            align-items: center;
        }
        .response-section small i {
            margin-right: 6px;
        }
        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color) 0%, #20c997 100%);
            border: none !important;
            padding: 12px 28px;
            border-radius: 20px;
            font-weight: 600;
            letter-spacing: 0.3px;
            box-shadow: 0 4px 12px rgba(25, 135, 84, 0.2);
            transition: all 0.3s ease;
            font-size: 0.98rem;
            outline: none !important;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 18px rgba(25, 135, 84, 0.3);
        }
        .btn-primary:focus {
            box-shadow: 0 4px 12px rgba(25, 135, 84, 0.2);
            outline: none !important;
            border: none !important;
        }
        .btn-primary:active {
            transform: translateY(0);
            box-shadow: 0 2px 8px rgba(25, 135, 84, 0.2);
            border: none !important;
        }
        .alert {
            border-radius: 12px;
            padding: 18px;
            margin-bottom: 20px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            border: none;
            border-left: 4px solid;
        }
        .alert-success {
            border-left-color: var(--success-color);
            background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
        }
        .alert-danger {
            border-left-color: var(--danger-color);
            background: linear-gradient(135deg, #f8d7da 0%, #f1b0b7 100%);
        }
        .alert-info {
            border-left-color: #17a2b8;
            background: linear-gradient(135deg, #d1ecf1 0%, #bee5eb 100%);
        }
        @media (max-width: 991.98px) {
            .main-container {
                max-width: 100%;
                padding: 1.5rem 1rem;
            }
            .query-header, .query-body {
                padding-left: 1rem;
                padding-right: 1rem;
            }
            .query-header {
                flex-direction: column;
                align-items: flex-start;
            }
            .query-header .status-badge {
                margin-left: 0;
                margin-top: 12px;
            }
            .query-meta {
                flex-direction: column;
                gap: 12px;
            }
        }
        .sidebar-dropdown-menu {
            display: none;
            background: #fff;
            border-radius: 12px;
            z-index: 2000;
            padding: 0.5rem 0;
            margin: 0 0 10px 0;
            border: 1px solid #e8ecef;
            box-shadow: 0 6px 20px rgba(0,0,0,0.12);
            position: static;
        }
        .sidebar-dropdown-menu.show {
            display: block;
        }
        .sidebar-dropdown-menu .dropdown-item {
            display: flex;
            align-items: center;
            padding: 10px 22px;
            color: #1a1a1a;
            text-decoration: none;
            font-size: 0.95rem;
            border-radius: 0;
            transition: all 0.2s;
            background: none;
            margin: 0;
        }
        .sidebar-dropdown-menu .dropdown-item:hover {
            background: var(--secondary-color);
            color: var(--primary-color);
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

        /* Staff Assignment Section Styles */
        .staff-assignment-section .card {
            border: 1px solid #e8ecef;
            border-radius: 16px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            background: #ffffff;
            transition: all 0.3s ease;
        }
        .staff-assignment-section .card:hover {
            box-shadow: 0 6px 20px rgba(0,0,0,0.08);
        }

        .staff-assignment-section .card-title {
            color: var(--primary-color);
            font-weight: 600;
            font-size: 1.2rem;
            margin-bottom: 1.2rem;
        }

        .staff-info {
            background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
            padding: 16px 20px;
            border-radius: 12px;
            border-left: 4px solid var(--primary-color);
        }

        .staff-name {
            font-weight: 600;
            color: #2c3e50;
            font-size: 1.1rem;
            display: block;
            margin-bottom: 6px;
        }

        .staff-info small {
            display: block;
            color: #6c757d;
            margin-top: 6px;
        }

        .staff-info small i {
            width: 16px;
            color: var(--primary-color);
        }

        .staff-assignment-form select.form-select {
            border-radius: 10px;
            border: 1.5px solid #e0e0e0;
            padding: 12px 16px;
            font-size: 0.95rem;
        }

        .staff-assignment-form select.form-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 2px 12px rgba(25, 135, 84, 0.12);
        }

        .staff-assignment-form label {
            color: #2c3e50;
            font-weight: 500;
            font-size: 0.95rem;
            margin-bottom: 10px;
        }

        @media (max-width: 991.98px) {
            .staff-assignment-section .row {
                gap: 1rem;
            }
            .staff-assignment-section .col-md-8, 
            .staff-assignment-section .col-md-4 {
                width: 100%;
            }
            .current-staff .d-flex {
                flex-direction: column;
                align-items: flex-start;
            }
            .current-staff .ms-3 {
                margin-left: 0 !important;
                margin-top: 1.2rem;
            }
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
                        <div class="hamburger" id="queryHamburger" aria-label="Toggle navigation" tabindex="0">
                            <i class="fas fa-bars"></i>
                        </div>
                    </div>
                    <div class="mb-4 d-flex align-items-center justify-content-center">
                        <div style="background:#fff; border-radius:12px; box-shadow:0 2px 8px rgba(0,0,0,0.08); padding:12px 18px; display:flex; flex-direction:column; align-items:center; min-width:90px;">
                            <span style="font-size:1.5rem; font-weight:700; color:var(--primary-color); line-height:1;">leaf</span>
                            <span style="font-size:1.1rem; font-weight:700; color:var(--primary-color); line-height:1;">
                                <span style="font-size:0.9rem; font-weight:600;">&amp;</span> root
                            </span>
                        </div>
                    </div>
                    <h4 class="mb-0 text-center" style="font-weight:700; color:var(--primary-color); letter-spacing:1px;">Leaf and Roots</h4>
                    <ul class="nav flex-column" id="querySidebarNav">
                        <li class="nav-item">
                            <a class="nav-link" href="admindashboard.php"><i class="fas fa-home me-2"></i>Dashboard</a>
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
                            <?php echo $user_queries_link; ?>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="reports.php"><i class="fas fa-chart-bar me-2"></i>Reports</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="settings.php"><i class="fas fa-cog me-2"></i>Settings</a>
                        </li>
                    </ul>
                    <div class="logout-container" id="queryLogoutContainer">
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
                    <div class="main-container">
                        <div class="page-header d-flex justify-content-between align-items-center">
                            <h2 class="page-title">Manage User Queries</h2>
                            <div class="filter-container">
                                <select class="filter-select" onchange="window.location.href='?filter='+this.value">
                                    <option value="all" <?php echo $filter === 'all' ? 'selected' : ''; ?>>All Queries</option>
                                    <option value="pending" <?php echo $filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="resolved" <?php echo $filter === 'resolved' ? 'selected' : ''; ?>>Resolved</option>
                                </select>
                            </div>
                        </div>

                        <!-- Stats Cards -->
                        <div class="stats-container">
                            <div class="stat-card">
                                <div class="stat-title">Total Queries</div>
                                <div class="stat-value"><?php echo count($queries); ?></div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-title">Pending Queries</div>
                                <div class="stat-value"><?php echo count(array_filter($queries, function($q) { return $q['status'] === 'Pending'; })); ?></div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-title">Resolved Queries</div>
                                <div class="stat-value"><?php echo count(array_filter($queries, function($q) { return $q['status'] === 'Resolved'; })); ?></div>
                            </div>
                        </div>

                        <!-- Staff Assignment Section -->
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
                                                <form action="assign_staff.php" method="POST" class="ms-3">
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

                                    <form action="assign_staff.php" method="POST" class="staff-assignment-form">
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

                        <?php if (isset($_SESSION['success'])): ?>
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <?php 
                                echo $_SESSION['success'];
                                unset($_SESSION['success']);
                                ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        <?php endif; ?>

                        <?php if (isset($_SESSION['error'])): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <?php 
                                echo $_SESSION['error'];
                                unset($_SESSION['error']);
                                ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        <?php endif; ?>

                        <?php if (empty($queries)): ?>
                            <div class="alert alert-info">
                                No queries found.
                            </div>
                        <?php else: ?>
                            <?php foreach ($queries as $query): ?>
                                <div class="query-card">
                                    <div class="query-header">
                                        <h5 class="query-title"><?php echo htmlspecialchars($query['subject']); ?></h5>
                                        <span class="status-badge <?php echo $query['status'] === 'Pending' ? 'status-pending' : 'status-resolved'; ?>">
                                            <i class="fas <?php echo $query['status'] === 'Pending' ? 'fa-clock' : 'fa-check-circle'; ?>"></i>
                                            <?php echo $query['status']; ?>
                                        </span>
                                    </div>
                                    <div class="query-meta">
                                        <div class="meta-item">
                                            <i class="fas fa-user"></i>
                                            <span><?php echo htmlspecialchars($query['name']); ?></span>
                                        </div>
                                        <div class="meta-item">
                                            <i class="fas fa-envelope"></i>
                                            <span><?php echo htmlspecialchars($query['email']); ?></span>
                                        </div>
                                        <div class="meta-item">
                                            <i class="fas fa-clock"></i>
                                            <span><?php echo date('M d, Y H:i', strtotime($query['created_at'])); ?></span>
                                        </div>
                                    </div>
                                    <div class="query-body">
                                        <div class="query-content">
                                            <p><?php echo nl2br(htmlspecialchars($query['message'])); ?></p>
                                        </div>
                                        <?php if ($query['status'] === 'Resolved'): ?>
                                            <hr class="query-divider" />
                                            <div class="response-section">
                                                <h6><i class="fas fa-reply"></i>Response</h6>
                                                <p><?php echo nl2br(htmlspecialchars($query['response'])); ?></p>
                                                <small>
                                                    <i class="fas fa-clock"></i>
                                                    Responded on: <?php echo date('M d, Y H:i', strtotime($query['responded_at'])); ?>
                                                </small>
                                            </div>
                                        <?php else: ?>
                                            <hr class="query-divider" />
                                            <form method="POST" action="send_response.php" class="response-form">
                                                <input type="hidden" name="query_id" value="<?php echo $query['query_id']; ?>">
                                                <div class="form-group mb-3">
                                                    <label for="response_<?php echo $query['query_id']; ?>" class="form-label">
                                                        <i class="fas fa-reply me-2"></i>Your Response
                                                    </label>
                                                    <textarea class="form-control" id="response_<?php echo $query['query_id']; ?>" 
                                                              name="response" rows="4" required 
                                                              placeholder="Type your response here..."></textarea>
                                                </div>
                                                <button type="submit" class="btn btn-primary">
                                                    <i class="fas fa-paper-plane"></i> Send Response
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const pruneLink = document.getElementById('pruneManagerLink');
            const pruneDropdown = document.getElementById('pruneDropdownMenu');
            const projectLink = document.getElementById('projectManagerLink');
            const projectDropdown = document.getElementById('projectDropdownMenu');
            const hamburger = document.getElementById('queryHamburger');
            const sidebarNav = document.getElementById('querySidebarNav');
            const logoutContainer = document.getElementById('queryLogoutContainer');
            const mobileOverlay = document.getElementById('mobileMenuOverlay');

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

            // Prune dropdown functionality - WORKING ON BOTH MOBILE AND DESKTOP
            if (pruneLink && pruneDropdown) {
                pruneLink.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    pruneDropdown.classList.toggle('show');
                    
                    // Close project dropdown if open
                    if (projectDropdown.classList.contains('show')) {
                        projectDropdown.classList.remove('show');
                    }
                });
            }

            // Project dropdown functionality - WORKING ON BOTH MOBILE AND DESKTOP
            if (projectLink && projectDropdown) {
                projectLink.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    projectDropdown.classList.toggle('show');
                    
                    // Close prune dropdown if open
                    if (pruneDropdown.classList.contains('show')) {
                        pruneDropdown.classList.remove('show');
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

            // Close dropdowns when clicking outside - WORKING ON BOTH MOBILE AND DESKTOP
            document.addEventListener('click', function(e) {
                if (!pruneLink.contains(e.target) && !pruneDropdown.contains(e.target)) {
                    pruneDropdown.classList.remove('show');
                }
                if (!projectLink.contains(e.target) && !projectDropdown.contains(e.target)) {
                    projectDropdown.classList.remove('show');
                }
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

            // Auto-remove alerts after 3 seconds
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.classList.remove('show');
                    setTimeout(() => {
                        alert.remove();
                    }, 300);
                }, 3000);
            });

            // Handle remove staff confirmation
            document.querySelectorAll('.remove-staff-btn').forEach(button => {
                button.addEventListener('click', function(e) {
                    e.preventDefault();
                    const form = this.closest('form');
                    
                    Swal.fire({
                        title: 'Are you sure?',
                        text: "This staff member will be removed from query management.",
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#dc3545',
                        cancelButtonColor: '#6c757d',
                        confirmButtonText: 'Yes, remove staff',
                        cancelButtonText: 'Cancel'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            form.submit();
                        }
                    });
                });
            });
        });
    </script>
</body>
</html>