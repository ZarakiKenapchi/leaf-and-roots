<?php
session_start();
include 'database-connection.php';

// Check if user is logged in and is an admin
if (!isset($_SESSION['login_id']) || $_SESSION['user_type'] !== 'admin') {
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

// Get count of pending queries
$query_count_sql = "SELECT COUNT(*) as pending_count FROM user_queries WHERE status = 'pending'";
$query_count_result = $conn->query($query_count_sql);
$pending_queries = 0;
if ($query_count_result && $row = $query_count_result->fetch_assoc()) {
    $pending_queries = $row['pending_count'];
}

// Handle project deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_project']) && isset($_POST['project_id'])) {
    $project_id = $_POST['project_id'];
    
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("DELETE FROM project_images WHERE project_id = ?");
        $stmt->bind_param("i", $project_id);
        $stmt->execute();
        
        $stmt = $conn->prepare("DELETE FROM project_videos WHERE project_id = ?");
        $stmt->bind_param("i", $project_id);
        $stmt->execute();
        
        $stmt = $conn->prepare("DELETE FROM projects WHERE id = ?");
        $stmt->bind_param("i", $project_id);
        $stmt->execute();
        
        $conn->commit();
        $_SESSION['success_message'] = "Project deleted successfully!";
        header("Location: manage_project.php");
        exit();
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error_message'] = "Error deleting project: " . $e->getMessage();
        header("Location: manage_project.php");
        exit();
    }
}

// Get filter value
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';

$sql = "SELECT * FROM projects";
if ($filter === 'featured') {
    $sql .= " WHERE featured = 1";
} elseif ($filter === 'completed') {
    $sql .= " WHERE end_date <= CURRENT_DATE";
} elseif ($filter === 'ongoing') {
    $sql .= " WHERE end_date > CURRENT_DATE";
}
$sql .= " ORDER BY created_at DESC";

$stmt = $conn->prepare($sql);
$stmt->execute();
$result = $stmt->get_result();
$projects = [];
while ($row = $result->fetch_assoc()) {
    $projects[] = $row;
}
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Projects - Leaf and Roots</title>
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
            }
            .main-content {
                margin-left: 0;
            }
            .sidebar-header { display: flex; }
            .hamburger { display: block; }
            .sidebar .nav.flex-column { display: none; }
            .sidebar .nav.flex-column.active { display: flex; }
            .logout-container { 
                display: none; 
                position: static; 
                padding: 0;
                margin-top: 1rem;
            }
            .logout-container.active { 
                display: block; 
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

        /* Logout button styles */
        .logout-container {
            position: absolute;
            bottom: 20px;
            left: 0;
            right: 0;
            padding: 0 1.5rem;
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

        /* Project specific styles */
        .page-header {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }
        .page-title { color: #198754; font-weight: 600; margin: 0; font-size: 1.8rem; }
        .filter-select {
            padding: 10px 20px;
            border-radius: 25px;
            border: 2px solid #e0e0e0;
            background-color: white;
            cursor: pointer;
            font-size: 0.95rem;
            width: 200px;
        }
        .filter-select:focus { outline: none; border-color: #198754; }

        .stats-container { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-card-project { background: white; padding: 20px; border-radius: 15px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); }
        .stat-title { color: #6c757d; font-size: 0.9rem; margin-bottom: 10px; }
        .stat-value { color: #198754; font-size: 2rem; font-weight: 600; }

        .project-card { 
            background: white; 
            border-radius: 15px; 
            box-shadow: 0 4px 20px rgba(0,0,0,0.08); 
            margin-bottom: 25px; 
            overflow: hidden;
            transition: all 0.3s ease;
        }
        .project-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 30px rgba(0,0,0,0.12);
        }
        .project-header { background: linear-gradient(135deg, #198754, #20c997); color: white; padding: 20px; }
        .project-body { padding: 25px; }
        .project-image { width: 100%; height: 200px; object-fit: cover; border-radius: 10px; margin-bottom: 15px; }
        .project-meta { display: flex; flex-wrap: wrap; gap: 15px; margin-bottom: 20px; padding: 15px; background: #f8f9fa; border-radius: 12px; }
        .meta-item { display: flex; align-items: center; background: white; padding: 8px 15px; border-radius: 20px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); }
        .meta-item i { color: #198754; margin-right: 8px; }
        .status-badge { padding: 8px 16px; border-radius: 25px; font-size: 0.85rem; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; }
        .status-completed { background: white; color: #198754; border: 1px solid rgba(25,135,84,0.3); }
        .status-ongoing { background: white; color: #ffc107; border: 1px solid rgba(255,193,7,0.3); }
        .featured-badge { background: white; color: #198754; border: 1px solid rgba(25,135,84,0.3); padding: 8px 16px; border-radius: 25px; font-size: 0.85rem; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; }
        .btn-action { 
            padding: 8px 16px; 
            border-radius: 20px; 
            font-size: 0.9rem; 
            font-weight: 500; 
            border: none; 
            display: inline-flex; 
            align-items: center; 
            gap: 6px;
            transition: all 0.3s ease;
        }
        .btn-action:hover { 
            transform: translateY(-2px); 
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        .btn-view { background: #0d6efd; color: white; }
        .btn-delete { background: #dc3545; color: white; }

        /* Mobile navigation fixes */
        @media (max-width: 991.98px) {
            .sidebar .p-4 {
                padding: 1rem !important;
            }
            .nav-container {
                display: flex;
                flex-direction: column;
                height: auto;
            }
            .sidebar .nav.flex-column {
                flex: 1;
            }
            .logout-container {
                position: static;
                margin-top: auto;
            }
        }

        /* Desktop navigation */
        @media (min-width: 992px) {
            .nav-container {
                display: flex;
                flex-direction: column;
                height: calc(100vh - 200px);
            }
            .sidebar .nav.flex-column {
                flex: 1;
            }
        }

        /* Delete Modal Styles - Matching Prune Manager Design */
        .delete-modal .modal-content {
            border: none;
            border-radius: 14px;
            box-shadow: 0 8px 30px rgba(0,0,0,0.15);
            overflow: hidden;
        }
        .delete-modal .modal-header {
            background: linear-gradient(135deg, #dc3545, #e74c3c);
            color: white;
            border-bottom: none;
            padding: 1.5rem;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .delete-modal .modal-header .modal-title {
            font-weight: 600;
            font-size: 1.25rem;
        }
        .delete-modal .modal-header .btn-close {
            filter: invert(1);
            opacity: 0.8;
        }
        .delete-modal .modal-body {
            padding: 2rem;
            text-align: center;
            background: #f8f9fa;
        }
        .delete-modal .modal-body .warning-icon {
            font-size: 3rem;
            color: #dc3545;
            margin-bottom: 1rem;
        }
        .delete-modal .modal-body h5 {
            color: #2c3e50;
            font-weight: 600;
            margin-bottom: 0.5rem;
        }
        .delete-modal .modal-body p {
            color: #6c757d;
            margin-bottom: 0;
            line-height: 1.5;
        }
        .delete-modal .modal-footer {
            border-top: 1px solid #e9ecef;
            padding: 1.5rem;
            background: white;
            gap: 10px;
        }
        .delete-modal .btn-cancel {
            background: #6c757d;
            border: none;
            color: white;
            padding: 10px 25px;
            border-radius: 25px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        .delete-modal .btn-cancel:hover {
            background: #5a6268;
            transform: translateY(-1px);
        }
        .delete-modal .btn-confirm-delete {
            background: linear-gradient(135deg, #dc3545, #e74c3c);
            border: none;
            color: white;
            padding: 10px 25px;
            border-radius: 25px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        .delete-modal .btn-confirm-delete:hover {
            background: linear-gradient(135deg, #c82333, #d62c1a);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(220, 53, 69, 0.3);
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 px-0 sidebar">
                <div class="p-4 d-flex flex-column h-100">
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
                    
                    <!-- Navigation Menu -->
                    <div class="nav-container">
                        <ul class="nav flex-column" id="adminSidebarNav">
                            <li class="nav-item">
                                <a class="nav-link" href="admindashboard.php"><i class="fas fa-home me-2"></i>Dashboard</a>
                            </li>
                            <li class="nav-item prune-dropdown-parent">
                                <a class="nav-link" href="prune_manager.php" id="pruneManagerLink" aria-haspopup="true" aria-expanded="false" tabindex="0">
                                    <i class="fas fa-scissors me-2"></i>Prune Manager
                                </a>
                            </li>
                            <li class="sidebar-dropdown-menu" id="pruneDropdownMenu">
                                <a href="prune_manager.php?section=plant" class="dropdown-item" role="menuitem" tabindex="0"><i class="fas fa-seedling me-2"></i>Plant Management</a>
                                <a href="prune_manager.php?section=category" class="dropdown-item" role="menuitem" tabindex="0"><i class="fas fa-tag me-2"></i>Category Management</a>
                                <a href="staff_management.php?section=staff" class="dropdown-item" role="menuitem" tabindex="0"><i class="fas fa-user-friends me-2"></i>Staff Management</a>
                            </li>
                            <li class="nav-item project-dropdown-parent">
                                <a class="nav-link active" href="#" id="projectManagerLink" aria-haspopup="true" aria-expanded="false" tabindex="0">
                                    <i class="fas fa-project-diagram me-2"></i>Projects
                                </a>
                                <div class="sidebar-dropdown-menu" id="projectDropdownMenu" role="menu" aria-label="Project Submenu">
                                    <a href="manage_project.php" class="dropdown-item active" role="menuitem" tabindex="0"><i class="fas fa-tasks me-2"></i>Manage Projects</a>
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
                        
                        <!-- Logout Button -->
                        <div class="logout-container" id="adminLogoutContainer">
                            <a href="logout.php" class="logout-btn">
                                <i class="fas fa-sign-out-alt"></i>
                                <span class="btn-text">Logout</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 main-content">
                <div class="p-4">
                    <!-- Success/Error Messages -->
                    <?php if (isset($_SESSION['success_message'])): ?>
                        <div class="alert alert-success alert-dismissible fade show mb-4" role="alert">
                            <i class="fas fa-check-circle me-2"></i>
                            <?php echo $_SESSION['success_message']; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                        <?php unset($_SESSION['success_message']); ?>
                    <?php endif; ?>

                    <?php if (isset($_SESSION['error_message'])): ?>
                        <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <?php echo $_SESSION['error_message']; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                        <?php unset($_SESSION['error_message']); ?>
                    <?php endif; ?>

                    <!-- Top Bar -->
                    <div class="d-flex justify-content-between align-items-center mb-4 topbar">
                        <div class="search-bar d-flex align-items-center">
                            <i class="fas fa-search text-muted me-2"></i>
                            <input type="text" id="searchInput" placeholder="Search projects..." class="form-control border-0 shadow-none">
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

                    <!-- Header -->
                    <div class="page-header">
                        <h2 class="page-title">Manage Projects</h2>
                        <select class="filter-select" onchange="window.location.href='?filter='+this.value">
                            <option value="all" <?php echo $filter === 'all' ? 'selected' : ''; ?>>All Projects</option>
                            <option value="featured" <?php echo $filter === 'featured' ? 'selected' : ''; ?>>Featured</option>
                            <option value="completed" <?php echo $filter === 'completed' ? 'selected' : ''; ?>>Completed</option>
                            <option value="ongoing" <?php echo $filter === 'ongoing' ? 'selected' : ''; ?>>Ongoing</option>
                        </select>
                    </div>

                    <!-- Stats -->
                    <div class="stats-container">
                        <div class="stat-card-project">
                            <div class="stat-title">Total Projects</div>
                            <div class="stat-value"><?php echo count($projects); ?></div>
                        </div>
                        <div class="stat-card-project">
                            <div class="stat-title">Featured Projects</div>
                            <div class="stat-value"><?php echo count(array_filter($projects, fn($p) => $p['featured'] == 1)); ?></div>
                        </div>
                        <div class="stat-card-project">
                            <div class="stat-title">Completed Projects</div>
                            <div class="stat-value"><?php echo count(array_filter($projects, fn($p) => strtotime($p['end_date']) <= time())); ?></div>
                        </div>
                    </div>

                    <!-- Projects -->
                    <?php if (empty($projects)): ?>
                        <div class="alert alert-info text-center p-5">
                            <i class="fas fa-folder-open fa-3x mb-3"></i>
                            <h5>No projects found</h5>
                        </div>
                    <?php else: ?>
                        <div class="row g-4">
                            <?php foreach ($projects as $project): ?>
                                <div class="col-lg-4 col-md-6">
                                    <div class="project-card">
                                        <div class="project-header d-flex justify-content-between align-items-center">
                                            <h5 class="mb-0"><?php echo htmlspecialchars($project['title']); ?></h5>
                                            <?php if ($project['featured']): ?>
                                                <span class="featured-badge"><i class="fas fa-star"></i> Featured</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="project-body">
                                            <?php
                                            $stmt = $conn->prepare("SELECT image_path FROM project_images WHERE project_id = ? LIMIT 1");
                                            $stmt->bind_param("i", $project['id']);
                                            $stmt->execute();
                                            $image = $stmt->get_result()->fetch_assoc();
                                            ?>
                                            <?php if ($image): ?>
                                                <img src="<?php echo htmlspecialchars($image['image_path']); ?>" alt="" class="project-image">
                                            <?php endif; ?>
                                            <div class="project-meta">
                                                <div class="meta-item"><i class="fas fa-user"></i> <?php echo htmlspecialchars($project['owner_name']); ?></div>
                                                <div class="meta-item"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($project['location']); ?></div>
                                                <div class="meta-item"><i class="fas fa-calendar"></i> <?php echo date('M d, Y', strtotime($project['start_date'])); ?></div>
                                            </div>
                                            <div class="d-flex justify-content-between align-items-center mb-3">
                                                <span class="status-badge <?php echo strtotime($project['end_date']) <= time() ? 'status-completed' : 'status-ongoing'; ?>">
                                                    <i class="fas <?php echo strtotime($project['end_date']) <= time() ? 'fa-check-circle' : 'fa-clock'; ?>"></i>
                                                    <?php echo strtotime($project['end_date']) <= time() ? 'Completed' : 'Ongoing'; ?>
                                                </span>
                                                <span class="text-muted"><i class="fas fa-tag"></i> <?php echo htmlspecialchars($project['category']); ?></span>
                                            </div>
                                        </div>
                                        <div class="p-3 d-flex gap-2">
                                            <a href="view_project.php?id=<?php echo $project['id']; ?>" class="btn btn-action btn-view flex-fill">
                                                <i class="fas fa-eye"></i> View
                                            </a>
                                            <button class="btn btn-action btn-delete flex-fill" data-bs-toggle="modal" data-bs-target="#deleteModal"
                                                    data-project-id="<?php echo $project['id']; ?>" data-project-title="<?php echo htmlspecialchars($project['title']); ?>">
                                                <i class="fas fa-trash"></i> Delete
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Modal - Matching Prune Manager Design -->
    <div class="modal fade delete-modal" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <i class="fas fa-exclamation-triangle"></i>
                    <h5 class="modal-title" id="deleteModalLabel">Confirm Deletion</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="warning-icon">
                        <i class="fas fa-trash-alt"></i>
                    </div>
                    <h5>Delete Project</h5>
                    <p>Are you sure you want to delete "<strong id="projectTitle"></strong>"? This action cannot be undone and all project data will be permanently removed.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-cancel" data-bs-dismiss="modal">Cancel</button>
                    <form method="POST" id="deleteForm">
                        <input type="hidden" name="project_id" id="projectId">
                        <button type="submit" name="delete_project" class="btn btn-confirm-delete">
                            <i class="fas fa-trash me-1"></i> Delete Project
                        </button>
                    </form>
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

            // Prune dropdown functionality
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

            // Project dropdown functionality
            if (projectLink && projectDropdown) {
                projectLink.addEventListener('click', function(e) {
                    e.preventDefault();
                    projectDropdown.classList.toggle('show');
                });

                // Close dropdown when clicking outside
                document.addEventListener('click', function(e) {
                    if (!projectLink.contains(e.target) && !projectDropdown.contains(e.target)) {
                        projectDropdown.classList.remove('show');
                    }
                });
            }

            // Mobile menu toggle
            if (hamburger && sidebarNav && logoutContainer) {
                const toggleMobileMenu = () => {
                    sidebarNav.classList.toggle('active');
                    logoutContainer.classList.toggle('active');
                };
                hamburger.addEventListener('click', toggleMobileMenu);
                hamburger.addEventListener('keypress', function(e){ 
                    if (e.key === 'Enter' || e.key === ' ') toggleMobileMenu(); 
                });
            }

            // Search functionality
            const searchInput = document.getElementById('searchInput');
            const clearSearch = document.getElementById('clearSearch');
            const projectCards = document.querySelectorAll('.project-card');
            const noMatchesMessage = document.querySelector('.alert-info');

            function performSearch(searchTerm) {
                searchTerm = searchTerm.toLowerCase();
                let matchFound = false;
                
                // Search in project cards
                projectCards.forEach(card => {
                    const text = card.textContent.toLowerCase();
                    if (text.includes(searchTerm)) {
                        card.style.display = '';
                        matchFound = true;
                    } else {
                        card.style.display = 'none';
                    }
                });

                // Show/hide clear button and no matches message
                clearSearch.style.display = searchTerm ? 'block' : 'none';
                
                // Show no matches message if no results found
                if (searchTerm && !matchFound) {
                    if (noMatchesMessage) noMatchesMessage.style.display = 'block';
                } else {
                    if (noMatchesMessage) noMatchesMessage.style.display = 'none';
                }
            }

            // Search input event
            searchInput.addEventListener('input', function() {
                performSearch(this.value);
            });

            // Clear search
            clearSearch.addEventListener('click', function() {
                searchInput.value = '';
                performSearch('');
                searchInput.focus();
            });

            // Initial state
            performSearch('');

            // Delete Modal
            const deleteModal = document.getElementById('deleteModal');
            if (deleteModal) {
                deleteModal.addEventListener('show.bs.modal', function(e) {
                    const button = e.relatedTarget;
                    const id = button.getAttribute('data-project-id');
                    const title = button.getAttribute('data-project-title');
                    document.getElementById('projectId').value = id;
                    document.getElementById('projectTitle').textContent = title;
                });
            }
        });
    </script>
</body>
</html>