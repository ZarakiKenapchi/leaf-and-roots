<?php
    session_start();
    date_default_timezone_set('Asia/Kolkata'); // Set to Indian timezone
    include 'database-connection.php';

    // Function to clean and format data for CSV
    function cleanData($str) {
        $str = str_replace(array("\r", "\n"), ' ', $str);
        if (strstr($str, '"')) $str = '"' . str_replace('"', '""', $str) . '"';
        return $str;
    }

    // Download report if requested
    if (isset($_POST['download_report'])) {
        $format = $_POST['format'];
        $filter = $_POST['filter'] ?? 'all';
        $date_range = $_POST['date_range'] ?? '7days';

        // Modify the date range conditions
        switch ($date_range) {
            case '24hours':
                $date_condition = "AND l.created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
                break;
            case '7days':
                $date_condition = "AND l.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
                break;
            case '30days':
                $date_condition = "AND l.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
                break;
            case 'all':
                $date_condition = "";
                break;
        }

        // Build the base query with proper conditions
        $sql = "SELECT l.*, a.full_name as admin_name 
                FROM tbl_admin_log l
                INNER JOIN tbl_admin a ON l.admin_id = a.admin_id
                WHERE 1=1 ";  // Start with WHERE clause

        // Add date condition
        $sql .= $date_condition;

        // Add filter condition if specified
        if ($filter !== 'all') {
            $sql .= " AND l.action_type LIKE '%" . $conn->real_escape_string($filter) . "%'";
        }

        // Add final ordering
        $sql .= " ORDER BY l.created_at DESC";

        // For debugging
        error_log("Generated SQL: " . $sql);

        // Get activities
        $result = $conn->query($sql);

        if (!$result) {
            error_log("Query Error: " . $conn->error);
            die("Error executing query");
        } else {
            error_log("Number of rows returned: " . $result->num_rows);
            if ($result->num_rows > 0) {
                $first_row = $result->fetch_assoc();
                error_log("Sample row data: " . print_r($first_row, true));
                // Move pointer back to beginning
                $result->data_seek(0);
            }
        }

        if ($format === 'csv') {
            // Set headers for CSV download
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="admin_activities_report_' . date('Y-m-d_h-i_A') . '.csv"');
            
            // Create output stream
            $output = fopen('php://output', 'w');
            
            // Add BOM for Excel
            fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
            
            // Add headers
            fputcsv($output, array('Date & Time', 'Admin Name', 'Activity Type', 'Details'));
            
            // Add data
            while ($row = $result->fetch_assoc()) {
                $line = array(
                    date('Y-m-d h:i A', strtotime($row['created_at'])),
                    $row['admin_name'],
                    $row['action_type'],
                    substr(strip_tags($row['action_details']), 0, 50)
                );
                fputcsv($output, array_map('cleanData', $line));
            }
            
            fclose($output);
            exit();
        } elseif ($format === 'pdf') {
            // Store the current content in session to return to it
            $_SESSION['return_to_reports'] = true;
            
            // Get count of pending queries
            $query_count_sql = "SELECT COUNT(*) as pending_count FROM user_queries WHERE status = 'pending'";
            $query_count_result = $conn->query($query_count_sql);
            $pending_queries = 0;
            if ($query_count_result && $row = $query_count_result->fetch_assoc()) {
                $pending_queries = $row['pending_count'];
            }
            
            ob_start();
            ?>
            <!DOCTYPE html>
            <html lang="en">
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <title>Reports - Leaf and Roots</title>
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
                    .card-header {
                        background: none !important;
                        color: var(--primary-color) !important;
                        border-radius: 15px 15px 0 0 !important;
                        font-weight: 700;
                        font-size: 1.5rem;
                        border-bottom: 1px solid #e0e0e0;
                        padding: 1.5rem 2rem 1rem 2rem;
                        display: flex;
                        align-items: center;
                        gap: 0.5rem;
                    }
                    .card-header i {
                        color: var(--primary-color);
                    }
                    .card-body {
                        padding: 2rem 2rem 1.5rem 2rem;
                        background: #fff;
                        border-radius: 0 0 15px 15px;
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
                    .report-card {
                        background: white;
                        border-radius: 15px;
                        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
                        margin-bottom: 25px;
                        overflow: hidden;
                    }
                    .report-card .card-header {
                        padding: 1.5rem;
                        border-bottom: 1px solid rgba(0, 0, 0, 0.08);
                    }
                    .report-card .form-select {
                        border: 2px solid #e0e0e0;
                        border-radius: 8px;
                        padding: 0.5rem;
                        transition: all 0.3s ease;
                    }
                    .report-card .form-select:focus {
                        border-color: var(--primary-color);
                        box-shadow: 0 0 0 0.2rem rgba(0, 168, 89, 0.25);
                    }
                    .report-card .btn-primary {
                        background: var(--primary-color);
                        border: none;
                        padding: 0.5rem 1rem;
                        border-radius: 8px;
                        transition: all 0.3s ease;
                        height: 38px;
                    }
                    .report-card .btn-primary:hover {
                        transform: translateY(-2px);
                        box-shadow: 0 4px 15px rgba(0, 168, 89, 0.2);
                    }
                    .report-card .table {
                        margin: 0;
                    }
                    .report-card .table th {
                        background: rgba(0, 168, 89, 0.05);
                        font-weight: 600;
                        border-bottom: 2px solid rgba(0, 168, 89, 0.1);
                    }
                    .report-card .table td {
                        vertical-align: middle;
                    }
                    .report-card .table tbody tr {
                        transition: all 0.3s ease;
                    }
                    .report-card .table tbody tr:hover {
                        background-color: rgba(0, 168, 89, 0.02);
                    }
                    .form-label {
                        font-weight: 500;
                        color: #2c3e50;
                        margin-bottom: 0.5rem;
                    }
                    @media print {
                        .sidebar, .no-print {
                            display: none !important;
                        }
                        .main-content {
                            margin-left: 0 !important;
                            padding: 0 !important;
                        }
                        .pdf-content {
                            box-shadow: none !important;
                        }
                        @page {
                            margin: 2cm;
                        }
                    }
                    .pdf-preview-header {
                        background: #fff;
                        padding: 1rem;
                        border-radius: 10px;
                        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
                        margin-bottom: 1rem;
                        display: flex;
                        justify-content: space-between;
                        align-items: center;
                    }
                    .pdf-content {
                        background: white;
                        padding: 2rem;
                        border-radius: 10px;
                        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
                    }
                    .pdf-header {
                        text-align: center;
                        margin-bottom: 2rem;
                    }
                    .pdf-title {
                        font-size: 24px;
                        color: #00a859;
                        margin-bottom: 0.5rem;
                        font-weight: 600;
                    }
                    .pdf-subtitle {
                        color: #666;
                    }
                    .pdf-table {
                        width: 100%;
                        border-collapse: collapse;
                        margin: 1rem 0;
                    }
                    .pdf-table th {
                        background-color: #e8f5e9;
                        color: #00a859;
                        padding: 12px;
                        text-align: left;
                        border: 1px solid #ddd;
                        font-weight: 600;
                    }
                    .pdf-table td {
                        padding: 10px;
                        border: 1px solid #ddd;
                    }
                    .pdf-table tr:nth-child(even) {
                        background-color: #f9f9f9;
                    }
                    .pdf-footer {
                        text-align: center;
                        font-size: 12px;
                        color: #666;
                        margin-top: 2rem;
                        padding-top: 1rem;
                        border-top: 1px solid #eee;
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
                                        <a class="nav-link active" href="#"><i class="fas fa-chart-bar me-2"></i>Reports</a>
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
                                <!-- PDF Preview Header -->
                                <div class="pdf-preview-header no-print">
                                    <div>
                                        <h5 class="mb-0"><i class="fas fa-file-pdf me-2"></i>PDF Preview</h5>
                                        <p class="text-muted mb-0">Preview your report before printing</p>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <button onclick="window.print()" class="btn btn-primary">
                                            <i class="fas fa-print me-2"></i>Print Report
                                        </button>
                                        <a href="reports.php" class="btn btn-secondary">
                                            <i class="fas fa-arrow-left me-2"></i>Back to Reports
                                        </a>
                                    </div>
                                </div>

                                <!-- PDF Content -->
                                <div class="pdf-content">
                                    <div class="text-center mb-4">
                                        <h2 class="mb-3">Admin Activity Report</h2>
                                        <p class="text-muted">Generated on: <?php echo date('Y-m-d h:i A'); ?></p>
                                    </div>
                                    
                                    <table class="pdf-table">
                                        <thead>
                                            <tr>
                                                <th>Date & Time</th>
                                                <th>Admin Name</th>
                                                <th>Activity Type</th>
                                                <th>Details</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php while ($row = $result->fetch_assoc()): ?>
                                                <tr>
                                                    <td><?php echo date('d M Y h:i A', strtotime($row['created_at'])); ?></td>
                                                    <td><?php echo htmlspecialchars($row['admin_name']); ?></td>
                                                    <td><?php echo htmlspecialchars($row['action_type']); ?></td>
                                                    <td><?php echo htmlspecialchars(substr($row['action_details'], 0, 50)); ?></td>
                                                </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                    
                                    <div class="pdf-footer">
                                        Leaf and Roots Admin System - Activity Report
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
                <script>
                    document.addEventListener('DOMContentLoaded', function() {
                        const pruneLink = document.getElementById('pruneManagerLink');
                        const pruneDropdown = document.getElementById('pruneDropdownMenu');

                        if (pruneLink && pruneDropdown) {
                            pruneLink.addEventListener('click', function(e) {
                                e.preventDefault();
                                e.stopPropagation();
                                pruneDropdown.classList.toggle('show');
                            });
                        }

                        const projectLink = document.getElementById('projectManagerLink');
                        const projectDropdown = document.getElementById('projectDropdownMenu');
                        const projectParent = document.querySelector('.project-dropdown-parent');

                        if (projectLink && projectDropdown && projectParent) {
                            projectLink.addEventListener('click', function(e) {
                                e.preventDefault();
                                e.stopPropagation();
                                projectParent.classList.toggle('open');
                                projectDropdown.classList.toggle('show');
                            });
                        }

                        document.addEventListener('click', function(e) {
                            if (pruneDropdown && !pruneLink.contains(e.target) && !pruneDropdown.contains(e.target)) {
                                pruneDropdown.classList.remove('show');
                            }
                            if (projectDropdown && !projectParent.contains(e.target)) {
                                projectParent.classList.remove('open');
                                projectDropdown.classList.remove('show');
                            }
                        });
                    });
                </script>
            </body>
            </html>
            <?php
            $html = ob_get_clean();
            echo $html;
            exit();
        }
    }

    // Check if user is logged in and is an admin
    if (!isset($_SESSION['login_id']) || $_SESSION['user_type'] !== 'admin') 
    {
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

    // Get admin details
    $admin_id = $_SESSION['login_id'];
    $stmt = $conn->prepare("SELECT * FROM tbl_admin WHERE admin_id = ?");
    $stmt->bind_param("i", $admin_id);
    $stmt->execute();
    $admin_details = $stmt->get_result()->fetch_assoc();
    $stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Leaf and Roots</title>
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
        .card-header {
            background: none !important;
            color: var(--primary-color) !important;
            border-radius: 15px 15px 0 0 !important;
            font-weight: 700;
            font-size: 1.5rem;
            border-bottom: 1px solid #e0e0e0;
            padding: 1.5rem 2rem 1rem 2rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .card-header i {
            color: var(--primary-color);
        }
        .card-body {
            padding: 2rem 2rem 1.5rem 2rem;
            background: #fff;
            border-radius: 0 0 15px 15px;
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
        .report-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            margin-bottom: 25px;
            overflow: hidden;
        }
        .report-card .card-header {
            padding: 1.5rem;
            border-bottom: 1px solid rgba(0, 0, 0, 0.08);
        }
        .report-card .form-select {
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            padding: 0.5rem;
            transition: all 0.3s ease;
        }
        .report-card .form-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.2rem rgba(0, 168, 89, 0.25);
        }
        .report-card .btn-primary {
            background: var(--primary-color);
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            transition: all 0.3s ease;
            height: 38px;
        }
        .report-card .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0, 168, 89, 0.2);
        }
        .report-card .table {
            margin: 0;
        }
        .report-card .table th {
            background: rgba(0, 168, 89, 0.05);
            font-weight: 600;
            border-bottom: 2px solid rgba(0, 168, 89, 0.1);
        }
        .report-card .table td {
            vertical-align: middle;
        }
        .report-card .table tbody tr {
            transition: all 0.3s ease;
        }
        .report-card .table tbody tr:hover {
            background-color: rgba(0, 168, 89, 0.02);
        }
        .form-label {
            font-weight: 500;
            color: #2c3e50;
            margin-bottom: 0.5rem;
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
                            <a class="nav-link active" href="#"><i class="fas fa-chart-bar me-2"></i>Reports</a>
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
                    <div class="report-card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="fas fa-history me-2"></i>Admin Activity Report</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" class="mb-4">
                                <div class="row g-3 align-items-end">
                                    <div class="col-md-3">
                                        <label class="form-label">Date Range</label>
                                        <select name="date_range" class="form-select">
                                            <option value="24hours">Last 24 Hours</option>
                                            <option value="7days" selected>Last 7 Days</option>
                                            <option value="30days">Last 30 Days</option>
                                            <option value="all">All Time</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Activity Type</label>
                                        <select name="filter" class="form-select">
                                            <option value="all">All Activities</option>
                                            <option value="login">Login Activities</option>
                                            <option value="profile">Profile Updates</option>
                                            <option value="security">Security Events</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Download Format</label>
                                        <select name="format" class="form-select">
                                            <option value="csv">CSV Format</option>
                                            <option value="pdf">PDF Format</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <button type="submit" name="download_report" class="btn btn-primary w-100">
                                            <i class="fas fa-download me-2"></i>Download Report
                                        </button>
                                    </div>
                                </div>
                            </form>

                            <div class="table-responsive mt-4">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Date & Time</th>
                                            <th>Admin</th>
                                            <th>Activity Type</th>
                                            <th>Details</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $preview_sql = "SELECT l.*, a.full_name as admin_name 
                                                       FROM tbl_admin_log l
                                                       INNER JOIN tbl_admin a ON l.admin_id = a.admin_id
                                                       ORDER BY l.created_at DESC 
                                                       LIMIT 10";
                                        $preview_result = $conn->query($preview_sql);

                                        if ($preview_result->num_rows > 0) {
                                            while ($activity = $preview_result->fetch_assoc()) {
                                                $activity_class = '';
                                                if (strpos(strtolower($activity['action_type']), 'failed') !== false) {
                                                    $activity_class = 'table-danger';
                                                } elseif (strpos(strtolower($activity['action_type']), 'success') !== false) {
                                                    $activity_class = 'table-success';
                                                }
                                                ?>
                                                <tr class="<?php echo $activity_class; ?>">
                                                    <td><?php echo date('d M Y h:i A', strtotime($activity['created_at'])); ?></td>
                                                    <td>
                                                        <span class="fw-medium">
                                                            <?php echo htmlspecialchars($activity['admin_name']); ?>
                                                            <?php if ($activity['admin_id'] == $admin_id) echo ' (You)'; ?>
                                                        </span>
                                                    </td>
                                                    <td><?php echo htmlspecialchars($activity['action_type']); ?></td>
                                                    <td><?php echo htmlspecialchars(substr($activity['action_details'], 0, 50)); ?></td>
                                                </tr>
                                                <?php
                                            }
                                        } else {
                                            ?>
                                            <tr>
                                                <td colspan="5" class="text-center text-muted">No activities found</td>
                                            </tr>
                                            <?php
                                        }
                                        ?>
                                    </tbody>
                                </table>
                            </div>
                            <div class="text-muted mt-3">
                                <small>* Showing last 10 activities. Download the report to view all activities.</small>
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
            const pruneLink = document.getElementById('pruneManagerLink');
            const pruneDropdown = document.getElementById('pruneDropdownMenu');

            if (pruneLink && pruneDropdown) {
                pruneLink.addEventListener('click', function(e) 
                {
                    e.preventDefault();
                    e.stopPropagation();
                    pruneDropdown.classList.toggle('show');
                });
            }

            const projectLink = document.getElementById('projectManagerLink');
            const projectDropdown = document.getElementById('projectDropdownMenu');
            const projectParent = document.querySelector('.project-dropdown-parent');

            if (projectLink && projectDropdown && projectParent) {
                projectLink.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    projectParent.classList.toggle('open');
                    projectDropdown.classList.toggle('show');
                });
            }

                document.addEventListener('click', function(e) {
                if (pruneDropdown && !pruneLink.contains(e.target) && !pruneDropdown.contains(e.target)) {
                    pruneDropdown.classList.remove('show');
                }
                if (projectDropdown && !projectParent.contains(e.target)) {
                        projectParent.classList.remove('open');
                    projectDropdown.classList.remove('show');
                    }
                });
        });
    </script>
</body>
</html>