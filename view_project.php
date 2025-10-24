<?php
    include 'database-connection.php';
    session_start();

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

    if (!isset($_GET['id'])) {
        header("Location: add_blog.php");
        exit();
    }

    $project_id = intval($_GET['id']);

    // Fetch project details
    $sql = "SELECT * FROM projects WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $project_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $project = $result->fetch_assoc();

    if (!$project) {
        header("Location: add_blog.php");
        exit();
    }

    // Fetch project images
    $sql = "SELECT * FROM project_images WHERE project_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $project_id);
    $stmt->execute();
    $images = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Fetch project videos
    $sql = "SELECT * FROM project_videos WHERE project_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $project_id);
    $stmt->execute();
    $videos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Format dates
    $start_date = date('F d, Y', strtotime($project['start_date']));
    $end_date = date('F d, Y', strtotime($project['end_date']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($project['title']); ?> - Leaf and Roots</title>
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
        .project-header {
            background: linear-gradient(120deg, rgba(32,201,151,0.85) 0%, rgba(25,135,84,0.92) 100%);
            color: #fff;
            padding: 3.5rem 0 2.5rem 0;
            margin-bottom: 2.5rem;
            box-shadow: 0 8px 32px rgba(32,201,151,0.10), 0 2px 8px rgba(0,0,0,0.08);
            border-radius: 0 0 2rem 2rem;
            position: relative;
            overflow: hidden;
            backdrop-filter: blur(8px);
        }
        .project-header .container {
            position: relative;
            z-index: 3;
        }
        .project-header .display-4 {
            color: #fff;
            text-shadow: 0 2px 8px rgba(32,201,151,0.10);
            margin-bottom: 0.5rem;
        }
        .project-header .meta-info {
            font-size: 1.1rem;
            font-weight: 400;
            color: rgba(255,255,255,0.92);
            margin-bottom: 0.5rem;
        }
        .project-header .meta-info .tag {
            background: rgba(255,255,255,0.18);
            color: #fff;
            font-weight: 400;
            border: 1px solid rgba(255,255,255,0.18);
        }
        .project-header .featured-badge {
            background: #ffc107;
            color: #000;
            font-weight: 500;
            margin-left: 1rem;
            box-shadow: 0 2px 8px rgba(255, 193, 7, 0.18);
        }
        .project-content {
            background: white;
            border-radius: 15px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            padding: 2.5rem;
            margin-bottom: 2rem;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        .project-content:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.12);
        }
        .project-content h3 {
            color: var(--primary-color);
            font-weight: 500;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid var(--secondary-color);
        }
        .project-image {
            border-radius: 12px;
            overflow: hidden;
            margin-bottom: 1.5rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }
        .project-image img {
            width: 100%;
            height: 300px;
            object-fit: cover;
            transition: transform 0.5s ease;
        }
        .project-image:hover img {
            transform: scale(1.05);
        }
        .project-video {
            border-radius: 12px;
            overflow: hidden;
            margin-bottom: 1.5rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }
        .project-video video {
            width: 100%;
            border-radius: 12px;
        }
        .info-card {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 1.8rem;
            margin-bottom: 1.5rem;
            border: 1px solid rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
        }
        .info-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
        }
        .info-card h5 {
            color: var(--primary-color);
            font-weight: 500;
            margin-bottom: 1.2rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .info-card h5 i {
            font-size: 1.1rem;
        }
        .info-card p {
            margin-bottom: 0.8rem;
            color: #495057;
            font-size: 0.95rem;
            line-height: 1.6;
        }
        .info-card p:last-child {
            margin-bottom: 0;
        }
        .tag {
            background: var(--secondary-color);
            color: var(--primary-color);
            padding: 0.4rem 1rem;
            border-radius: 25px;
            margin-right: 0.5rem;
            margin-bottom: 0.5rem;
            display: inline-block;
            font-size: 0.9rem;
            font-weight: 400;
            transition: all 0.3s ease;
        }
        .tag:hover {
            background: var(--primary-color);
            color: white;
            transform: translateY(-2px);
        }
        .featured-badge {
            background: #ffc107;
            color: #000;
            padding: 0.4rem 1.2rem;
            border-radius: 25px;
            font-size: 0.9rem;
            margin-left: 1rem;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 400;
            box-shadow: 0 2px 8px rgba(255, 193, 7, 0.3);
        }
        .project-description {
            color: #495057;
            line-height: 1.8;
            font-size: 1rem;
            font-weight: 400;
        }
        .project-description p {
            margin-bottom: 1.2rem;
        }
        .project-description p:last-child {
            margin-bottom: 0;
        }
        .btn-light {
            background: white;
            color: var(--primary-color);
            border: none;
            padding: 0.8rem 1.5rem;
            border-radius: 25px;
            font-weight: 400;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }
        .btn-light:hover {
            background: var(--primary-color);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.15);
        }
        .display-4 {
            font-weight: 500;
            letter-spacing: -0.5px;
        }
        .lead {
            font-size: 1.1rem;
            font-weight: 400;
        }
        .lead i {
            color: rgba(255, 255, 255, 0.9);
        }
        @media (max-width: 768px) {
            .project-header {
                padding: 2rem 0 1.5rem 0;
                border-radius: 0 0 1.2rem 1.2rem;
            }
            .project-header .display-4 {
                font-size: 2rem;
            }
            .project-content {
                padding: 1.5rem;
            }
            .info-card {
                padding: 1.2rem;
            }
            .project-image img {
                height: 200px;
            }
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
        @keyframes pulse {
            0% { box-shadow: 0 4px 15px rgba(220, 53, 69, 0.2); }
            50% { box-shadow: 0 4px 25px rgba(220, 53, 69, 0.4); }
            100% { box-shadow: 0 4px 15px rgba(220, 53, 69, 0.2); }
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
                <div class="project-header">
                    <div class="container">
                        <div class="row align-items-center">
                            <div class="col-lg-8">
                                <h1 class="display-4">
                                    <?php echo htmlspecialchars($project['title']); ?>
                                    <?php if ($project['featured']): ?>
                                        <span class="featured-badge"><i class="fas fa-star"></i> Featured</span>
                                    <?php endif; ?>
                                </h1>
                                <div class="meta-info d-flex flex-wrap align-items-center mb-2">
                                    <span class="me-3"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($project['location']); ?></span>
                                    <span class="me-3"><i class="fas fa-tag"></i> <?php echo htmlspecialchars($project['category']); ?></span>
                                    <?php if ($project['tags']): ?>
                                    <span class="d-flex align-items-center">
                                        <i class="fas fa-tags me-1"></i>
                                        <?php foreach (explode(',', $project['tags']) as $tag): ?>
                                            <span class="tag me-1 mb-0"><?php echo htmlspecialchars(trim($tag)); ?></span>
                                        <?php endforeach; ?>
                                    </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <!-- <div class="col-lg-4 text-lg-end mt-3 mt-lg-0">
                                <a href="add_blog.php" class="btn btn-light">
                                    <i class="fas fa-plus me-2"></i>Add New Project
                                </a>
                            </div> -->
                        </div>
                    </div>
                </div>

                <div class="container">
                    <div class="row">
                        <!-- Main Content -->
                        <div class="col-lg-8">
                            <!-- Project Overview Card -->
                            <div class="project-content mb-4">
                                <h3><i class="fas fa-clipboard-check me-2"></i>Project Overview</h3>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <div class="info-card mb-0">
                                            <h5><i class="fas fa-user"></i>Client</h5>
                                            <p><span style="font-weight:500">Name:</span> <?php echo htmlspecialchars($project['owner_name']); ?></p>
                                            <?php if ($project['contact_number']): ?>
                                            <p><span style="font-weight:500">Contact:</span> <?php echo htmlspecialchars($project['contact_number']); ?></p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="info-card mb-0">
                                            <h5><i class="fas fa-calendar"></i>Timeline</h5>
                                            <p><span style="font-weight:500">Start:</span> <?php echo $start_date; ?></p>
                                            <p><span style="font-weight:500">End:</span> <?php echo $end_date; ?></p>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="info-card mb-0">
                                            <h5><i class="fas fa-money-bill-wave"></i>Budget</h5>
                                            <p><span style="font-weight:500">Estimated:</span> ₹<?php echo number_format($project['estimated_budget'], 2); ?></p>
                                            <?php if ($project['actual_budget']): ?>
                                            <p><span style="font-weight:500">Actual:</span> ₹<?php echo number_format($project['actual_budget'], 2); ?></p>
                                            <?php endif; ?>
                                            <?php if ($project['budget_notes']): ?>
                                            <p class="mt-2"><small class="text-muted"><i class="fas fa-info-circle me-1"></i><?php echo htmlspecialchars($project['budget_notes']); ?></small></p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="info-card mb-0">
                                            <h5><i class="fas fa-info-circle"></i>Status</h5>
                                            <p><span style="font-weight:500">Category:</span> <?php echo htmlspecialchars($project['category']); ?></p>
                                            <?php if ($project['tags']): ?>
                                            <div class="tags mt-2">
                                                <?php foreach (explode(',', $project['tags']) as $tag): ?>
                                                <span class="tag"><?php echo htmlspecialchars(trim($tag)); ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Project Images -->
                            <?php if (!empty($images)): ?>
                            <div class="project-content">
                                <h3><i class="fas fa-images me-2"></i>Project Gallery</h3>
                                <div class="row">
                                    <?php foreach ($images as $image): ?>
                                    <div class="col-md-6 mb-4">
                                        <div class="project-image">
                                            <img src="<?php echo htmlspecialchars($image['image_path']); ?>" 
                                                 alt="Project Image" class="img-fluid">
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>

                            <!-- Project Videos -->
                            <?php if (!empty($videos)): ?>
                            <div class="project-content">
                                <h3><i class="fas fa-video me-2"></i>Project Videos</h3>
                                <div class="row">
                                    <?php foreach ($videos as $video): ?>
                                    <div class="col-md-6 mb-4">
                                        <div class="project-video">
                                            <video controls class="img-fluid">
                                                <source src="<?php echo htmlspecialchars($video['video_path']); ?>" type="video/mp4">
                                                Your browser does not support the video tag.
                                            </video>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>

                            <!-- Project Description -->
                            <div class="project-content">
                                <h3><i class="fas fa-info-circle me-2"></i>Project Description</h3>
                                <div class="project-description">
                                    <?php 
                                    $paragraphs = explode("\n", $project['content']);
                                    foreach ($paragraphs as $paragraph) {
                                        if (trim($paragraph) !== '') {
                                            echo '<p>' . htmlspecialchars($paragraph) . '</p>';
                                        }
                                    }
                                    ?>
                                </div>
                            </div>
                        </div>

                        <!-- Sidebar -->
                        <div class="col-lg-4">
                            <!-- At a Glance Card -->
                            <div class="project-content mb-4">
                                <h3><i class="fas fa-eye me-2"></i>At a Glance</h3>
                                <ul class="list-unstyled mb-0">
                                    <li class="mb-2"><i class="fas fa-user me-2"></i><span style="font-weight:500">Client:</span> <?php echo htmlspecialchars($project['owner_name']); ?></li>
                                    <li class="mb-2"><i class="fas fa-calendar me-2"></i><span style="font-weight:500">Start:</span> <?php echo $start_date; ?></li>
                                    <li class="mb-2"><i class="fas fa-calendar-check me-2"></i><span style="font-weight:500">End:</span> <?php echo $end_date; ?></li>
                                    <li class="mb-2"><i class="fas fa-map-marker-alt me-2"></i><span style="font-weight:500">Location:</span> <?php echo htmlspecialchars($project['location']); ?></li>
                                    <li class="mb-2"><i class="fas fa-tag me-2"></i><span style="font-weight:500">Category:</span> <?php echo htmlspecialchars($project['category']); ?></li>
                                    <li class="mb-2"><i class="fas fa-money-bill-wave me-2"></i><span style="font-weight:500">Budget:</span> ₹<?php echo number_format($project['estimated_budget'], 2); ?></li>
                                    <?php if ($project['featured']): ?>
                                    <li class="mb-2"><i class="fas fa-star me-2"></i><span class="featured-badge">Featured</span></li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Sidebar dropdown and active state logic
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