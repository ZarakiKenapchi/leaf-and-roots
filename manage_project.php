<?php
    session_start();
    include 'database-connection.php';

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

// Handle project deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_project']) && isset($_POST['project_id'])) {
    $project_id = $_POST['project_id'];
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Delete project images
        $stmt = $conn->prepare("DELETE FROM project_images WHERE project_id = ?");
        $stmt->bind_param("i", $project_id);
        $stmt->execute();
        
        // Delete project videos
        $stmt = $conn->prepare("DELETE FROM project_videos WHERE project_id = ?");
        $stmt->bind_param("i", $project_id);
        $stmt->execute();
        
        // Delete project
        $stmt = $conn->prepare("DELETE FROM projects WHERE id = ?");
        $stmt->bind_param("i", $project_id);
        $stmt->execute();
        
        $conn->commit();
        
        // Redirect to prevent form resubmission
        header("Location: manage_project.php");
        exit();
    } catch (Exception $e) {
        $conn->rollback();
        header("Location: manage_project.php");
        exit();
    }
}

// Get filter value from URL parameter
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';

// Modify the query based on filter
$sql = "SELECT * FROM projects";
if ($filter === 'featured') {
    $sql .= " WHERE featured = 1";
} elseif ($filter === 'completed') {
    $sql .= " WHERE end_date <= CURRENT_DATE";
} elseif ($filter === 'ongoing') {
    $sql .= " WHERE end_date > CURRENT_DATE";
}
$sql .= " ORDER BY created_at DESC";

// Get all projects
$projects = [];
$stmt = $conn->prepare($sql);
$stmt->execute();
$result = $stmt->get_result();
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
            position: relative;
            background: #fff;
            border-radius: 10px;
            z-index: 2000;
            padding: 0.5rem 0;
            margin: 0;
            border: 1px solid #e0e0e0;
            box-shadow: 0 4px 16px rgba(0,0,0,0.10);
        }
        .prune-dropdown-parent.open > .sidebar-dropdown-menu,
        .project-dropdown-parent.open > .sidebar-dropdown-menu {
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
        /* Additional styles for project cards, filter, etc. */
        .container {
            padding: 2rem;
            margin-top: 1rem;
        }
        .page-header {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            margin-bottom: 30px;
        }
        .page-title {
            color: #198754;
            font-weight: 600;
            margin: 0;
            font-size: 1.8rem;
        }
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 15px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            transition: transform 0.3s ease;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .stat-title {
            color: #6c757d;
            font-size: 0.9rem;
            margin-bottom: 10px;
        }
        .stat-value {
            color: #198754;
            font-size: 2rem;
            font-weight: 600;
            margin-bottom: 5px;
        }
        .project-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            margin-bottom: 25px;
            transition: all 0.3s ease;
            overflow: hidden;
        }
        .project-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.12);
        }
        .project-header {
            background: linear-gradient(135deg, #198754 0%, #20c997 100%);
            color: white;
            padding: 20px;
            border-radius: 15px 15px 0 0;
        }
        .project-body {
            padding: 25px;
        }
        .project-image {
            width: 100%;
            height: 200px;
            object-fit: cover;
            border-radius: 10px;
            margin-bottom: 15px;
        }
        .project-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 20px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 12px;
        }
        .meta-item {
            display: flex;
            align-items: center;
            background: white;
            padding: 8px 15px;
            border-radius: 20px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05);
        }
        .meta-item i {
            color: #198754;
            margin-right: 8px;
        }
        .status-badge {
            padding: 8px 16px;
            border-radius: 25px;
            font-size: 0.85rem;
            font-weight: 600;
            letter-spacing: 0.5px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .status-completed {
            background: white;
            color: #198754;
            border: 1px solid rgba(25, 135, 84, 0.3);
        }
        .status-ongoing {
            background: white;
            color: #ffc107;
            border: 1px solid rgba(255, 193, 7, 0.3);
        }
        .featured-badge {
            background: white;
            color: #198754;
            border: 1px solid rgba(25, 135, 84, 0.3);
            padding: 8px 16px;
            border-radius: 25px;
            font-size: 0.85rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .filter-container {
            background: white;
            padding: 15px;
            border-radius: 15px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            margin-bottom: 30px;
        }
        .filter-select {
            padding: 10px 20px;
            border-radius: 25px;
            border: 2px solid #e0e0e0;
            background-color: white;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.95rem;
            color: #424242;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05);
            width: 200px;
        }
        .filter-select:hover {
            border-color: #198754;
            box-shadow: 0 4px 10px rgba(25, 135, 84, 0.1);
        }
        .filter-select:focus {
            outline: none;
            border-color: #198754;
            box-shadow: 0 4px 15px rgba(25, 135, 84, 0.15);
        }
        .btn-action {
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 500;
            transition: all 0.3s ease;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-edit {
            background: #198754;
            color: white;
        }
        .btn-delete {
            background: #dc3545;
            color: white;
        }
        .btn-view {
            background: #0d6efd;
            color: white;
        }
        .btn-action:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
        }
        .alert {
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            border: none;
        }
        @media (max-width: 768px) {
            .stats-container {
                grid-template-columns: 1fr;
            }
            .filter-select {
                width: 100%;
            }
            .project-meta {
                flex-direction: column;
                gap: 10px;
            }
        }
        /* Modal Styles */
        .modal-backdrop {
            backdrop-filter: blur(5px);
            background-color: rgba(0, 0, 0, 0.5) !important;
        }
        .modal-content {
            border: none;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
        }
        .modal-header {
            border-bottom: 1px solid rgba(0, 0, 0, 0.1);
            padding: 1.5rem;
        }
        .modal-body {
            padding: 1.5rem;
        }
        .modal-footer {
            border-top: 1px solid rgba(0, 0, 0, 0.1);
            padding: 1.5rem;
        }
        .modal-title {
            color: #198754;
            font-weight: 600;
        }
        .btn-close:focus {
            box-shadow: none;
        }
        .modal .btn-secondary {
            background: #6c757d;
            border: none;
            padding: 8px 20px;
            border-radius: 20px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        .modal .btn-secondary:hover {
            background: #5a6268;
            transform: translateY(-2px);
        }
        .modal .btn-danger {
            background: #dc3545;
            border: none;
            padding: 8px 20px;
            border-radius: 20px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        .modal .btn-danger:hover {
            background: #c82333;
            transform: translateY(-2px);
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
                            <a class="nav-link" href="prune_manager.php" id="pruneManagerLink" aria-haspopup="true" aria-expanded="false" tabindex="0">
                                <i class="fas fa-scissors me-2"></i>Prune Manager
                            </a>
                            <div class="sidebar-dropdown-menu" id="pruneDropdownMenu" role="menu" aria-label="Prune Manager Submenu">
                                <a href="prune_manager.php?section=plant" class="dropdown-item" role="menuitem" tabindex="0"><i class="fas fa-seedling me-2"></i>Plant Management</a>
                                <a href="prune_manager.php?section=category" class="dropdown-item" role="menuitem" tabindex="0"><i class="fas fa-tag me-2"></i>Category Management</a>
                                <a href="prune_manager.php?section=staff" class="dropdown-item" role="menuitem" tabindex="0"><i class="fas fa-user-friends me-2"></i>Staff Management</a>
                            </div>
                        </li>
                        <li class="nav-item project-dropdown-parent">
                            <a class="nav-link" href="#" id="projectManagerLink" aria-haspopup="true" aria-expanded="false" tabindex="0">
                                <i class="fas fa-project-diagram me-2"></i>Projects
                            </a>
                            <div class="sidebar-dropdown-menu" id="projectDropdownMenu" role="menu" aria-label="Project Submenu">
                                <!-- <a href="add_blog.php" class="dropdown-item" id="addProjectLink" role="menuitem" tabindex="0"><i class="fas fa-plus me-2"></i>Add Project</a> -->
                                <a href="manage_project.php" class="dropdown-item" id="manageProjectLink" role="menuitem" tabindex="0"><i class="fas fa-tasks me-2"></i>Manage Projects</a>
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
                <div class="container mt-4">
                    <!-- Page Header -->
                    <div class="page-header d-flex justify-content-between align-items-center">
                        <h2 class="page-title">Manage Projects</h2>
                        <div class="filter-container">
                            <select class="filter-select" onchange="window.location.href='?filter='+this.value">
                                <option value="all" <?php echo $filter === 'all' ? 'selected' : ''; ?>>All Projects</option>
                                <option value="featured" <?php echo $filter === 'featured' ? 'selected' : ''; ?>>Featured</option>
                                <option value="completed" <?php echo $filter === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                <option value="ongoing" <?php echo $filter === 'ongoing' ? 'selected' : ''; ?>>Ongoing</option>
                            </select>
                        </div>
                    </div>
                    <!-- Stats Cards -->
                    <div class="stats-container">
                        <div class="stat-card">
                            <div class="stat-title">Total Projects</div>
                            <div class="stat-value"><?php echo count($projects); ?></div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-title">Featured Projects</div>
                            <div class="stat-value"><?php echo count(array_filter($projects, function($p) { return $p['featured'] == 1; })); ?></div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-title">Completed Projects</div>
                            <div class="stat-value"><?php echo count(array_filter($projects, function($p) { return strtotime($p['end_date']) <= time(); })); ?></div>
                        </div>
                    </div>
                    <?php if (empty($projects)): ?>
                        <div class="alert alert-info">
                            No projects found.
                        </div>
                    <?php else: ?>
                        <div class="row">
                            <?php foreach ($projects as $project): ?>
                                <div class="col-md-6 col-lg-4">
                                    <div class="project-card">
                                        <div class="project-header">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <h5 class="mb-0"><?php echo htmlspecialchars($project['title']); ?></h5>
                                                <?php if ($project['featured']): ?>
                                                    <span class="featured-badge">
                                                        <i class="fas fa-star"></i> Featured
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="project-body">
                                            <?php
                                            // Get first project image
                                            $stmt = $conn->prepare("SELECT image_path FROM project_images WHERE project_id = ? LIMIT 1");
                                            $stmt->bind_param("i", $project['id']);
                                            $stmt->execute();
                                            $image = $stmt->get_result()->fetch_assoc();
                                            ?>
                                            <?php if ($image): ?>
                                                <img src="<?php echo htmlspecialchars($image['image_path']); ?>" 
                                                     alt="Project Image" class="project-image">
                                            <?php endif; ?>
                                            <div class="project-meta">
                                                <div class="meta-item">
                                                    <i class="fas fa-user"></i>
                                                    <span><?php echo htmlspecialchars($project['owner_name']); ?></span>
                                                </div>
                                                <div class="meta-item">
                                                    <i class="fas fa-map-marker-alt"></i>
                                                    <span><?php echo htmlspecialchars($project['location']); ?></span>
                                                </div>
                                                <div class="meta-item">
                                                    <i class="fas fa-calendar"></i>
                                                    <span><?php echo date('M d, Y', strtotime($project['start_date'])); ?></span>
                                                </div>
                                            </div>
                                            <div class="d-flex justify-content-between align-items-center mb-3">
                                                <span class="status-badge <?php echo strtotime($project['end_date']) <= time() ? 'status-completed' : 'status-ongoing'; ?>">
                                                    <i class="fas <?php echo strtotime($project['end_date']) <= time() ? 'fa-check-circle' : 'fa-clock'; ?>"></i>
                                                    <?php echo strtotime($project['end_date']) <= time() ? 'Completed' : 'Ongoing'; ?>
                                                </span>
                                                <span class="text-muted">
                                                    <i class="fas fa-tag"></i> <?php echo htmlspecialchars($project['category']); ?>
                                                </span>
                                            </div>
                                            <div class="d-flex gap-2">
                                                <a href="view_project.php?id=<?php echo $project['id']; ?>" class="btn btn-action btn-view">
                                                    <i class="fas fa-eye"></i> View
                                                </a>
                                                <button type="button" class="btn btn-action btn-delete" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#deleteModal" 
                                                        data-project-id="<?php echo $project['id']; ?>"
                                                        data-project-title="<?php echo htmlspecialchars($project['title']); ?>">
                                                    <i class="fas fa-trash"></i> Delete
                                                </button>
                                            </div>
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
    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteModalLabel">Confirm Delete</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete the project "<span id="projectTitle"></span>"?</p>
                    <p class="text-danger mb-0"><i class="fas fa-exclamation-triangle"></i> This action cannot be undone.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <form method="POST" id="deleteForm">
                        <input type="hidden" name="project_id" id="projectId">
                        <button type="submit" name="delete_project" class="btn btn-danger">
                            <i class="fas fa-trash"></i> Delete Project
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Handle delete modal
        document.addEventListener('DOMContentLoaded', function() {
            const deleteModal = document.getElementById('deleteModal');
            if (deleteModal) {
                deleteModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    const projectId = button.getAttribute('data-project-id');
                    const projectTitle = button.getAttribute('data-project-title');
                    document.getElementById('projectId').value = projectId;
                    document.getElementById('projectTitle').textContent = projectTitle;
                });
            }
        });
        // Sidebar dropdown and active state logic (from add_blog.php)
        document.addEventListener('DOMContentLoaded', function() {
            const pruneParent = document.querySelector('.prune-dropdown-parent');
            const pruneLink = document.getElementById('pruneManagerLink');
            if (pruneParent && pruneLink) {
                pruneLink.addEventListener('click', function(e) {
                    e.preventDefault();
                    pruneParent.classList.toggle('open');
                });
                document.addEventListener('click', function(e) {
                    if (!pruneParent.contains(e.target)) {
                        pruneParent.classList.remove('open');
                    }
                });
            }
            const projectParent = document.querySelector('.project-dropdown-parent');
            const projectLink = document.getElementById('projectManagerLink');
            const addProjectLink = document.getElementById('addProjectLink');
            const manageProjectLink = document.getElementById('manageProjectLink');
            if (projectParent && projectLink) {
                projectLink.addEventListener('click', function(e) {
                    e.preventDefault();
                    projectParent.classList.toggle('open');
                });
                document.addEventListener('click', function(e) {
                    if (!projectParent.contains(e.target)) {
                        projectParent.classList.remove('open');
                    }
                });
            }
            // Set active class for Projects dropdown
            const path = window.location.pathname;
            if (path.endsWith('add_blog.php')) {
                projectLink.classList.add('active');
                addProjectLink.classList.add('active');
            } else if (path.endsWith('manage_project.php')) {
                projectLink.classList.add('active');
                manageProjectLink.classList.add('active');
            }
        });
    </script>
</body>
</html>