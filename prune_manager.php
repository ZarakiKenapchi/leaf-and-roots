<?php
    session_start();
    include 'database-connection.php';

    if (!isset($_SESSION['login_id'])) 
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

    // Common pagination settings
    $rows_per_page = 5;  // Same count for both plants and categories

    // Plants pagination
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $offset = ($page - 1) * $rows_per_page;

    // Get total number of plants
    $total_query = "SELECT COUNT(*) as total FROM plants";
    $total_result = mysqli_query($conn, $total_query);
    $total_rows = mysqli_fetch_assoc($total_result)['total'];
    $total_pages = ceil($total_rows / $rows_per_page);

    // Fetch plants with pagination and staff information
    $sql = "SELECT plants.*, categories.category_name, 
            CONCAT(staff.first_name, ' ', staff.last_name) as added_by_staff
            FROM plants 
            LEFT JOIN categories ON plants.category_id = categories.id 
            LEFT JOIN tbl_staff staff ON plants.staff_id = staff.staff_id
            ORDER BY plants.id DESC
            LIMIT $rows_per_page OFFSET $offset";
    $result = mysqli_query($conn, $sql);

    // Categories pagination
    $cat_page = isset($_GET['cat_page']) ? (int)$_GET['cat_page'] : 1;
    $cat_offset = ($cat_page - 1) * $rows_per_page;

    // Get total number of categories
    $cat_total_query = "SELECT COUNT(*) as total FROM categories";
    $cat_total_result = mysqli_query($conn, $cat_total_query);
    $cat_total_rows = mysqli_fetch_assoc($cat_total_result)['total'];
    $cat_total_pages = ceil($cat_total_rows / $rows_per_page);

    // Fetch categories with pagination and staff information
    $categories_sql = "SELECT categories.*, 
                      CONCAT(staff.first_name, ' ', staff.last_name) as added_by_staff
                      FROM categories 
                      LEFT JOIN tbl_staff staff ON categories.staff_id = staff.staff_id
                      ORDER BY category_name ASC 
                      LIMIT $rows_per_page OFFSET $cat_offset";
    $categories_result = mysqli_query($conn, $categories_sql);

    // Determine active sidebar item
    $current_page = basename($_SERVER['PHP_SELF']);
    $section = isset($_GET['section']) ? $_GET['section'] : '';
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
    <title>Prune Manager - Leaf and Roots</title>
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
                        <div class="hamburger" id="pruneHamburger" aria-label="Toggle navigation" tabindex="0">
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
                    <ul class="nav flex-column" id="pruneSidebarNav">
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
                            <a class="nav-link<?php echo ($current_page == 'prune_manager.php') ? ' active' : ''; ?>" href="prune_manager.php" id="pruneManagerLink" aria-haspopup="true" aria-expanded="false" tabindex="0">
                                <i class="fas fa-scissors me-2"></i>Prune Manager
                            </a>
                            <div class="sidebar-dropdown-menu" id="pruneDropdownMenu">
                                <a href="prune_manager.php?section=plant" class="dropdown-item<?php echo ($section == 'plant') ? ' active' : ''; ?>" role="menuitem" tabindex="0"><i class="fas fa-seedling me-2"></i>Plant Management</a>
                                <a href="prune_manager.php?section=category" class="dropdown-item<?php echo ($section == 'category') ? ' active' : ''; ?>" role="menuitem" tabindex="0"><i class="fas fa-tag me-2"></i>Category Management</a>
                                <a href="staff_management.php?section=staff" class="dropdown-item<?php echo ($section == 'staff') ? ' active' : ''; ?>" role="menuitem" tabindex="0"><i class="fas fa-user-friends me-2"></i>Staff Management</a>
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
                            <a class="nav-link" href="settings.php"><i class="fas fa-cog me-2"></i>Settings</a>
                        </li>
                    </ul>
                    <div class="logout-container" id="pruneLogoutContainer">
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
        <?php
        // Display success message
        if(isset($_SESSION['success_message'])) {
            echo '<div class="alert alert-success alert-dismissible fade show" role="alert">
                    ' . $_SESSION['success_message'] . '
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                  </div>';
            unset($_SESSION['success_message']);
        }

        // Display error message
        if(isset($_SESSION['error_message'])) {
            echo '<div class="alert alert-danger alert-dismissible fade show" role="alert">
                    ' . $_SESSION['error_message'] . '
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                  </div>';
            unset($_SESSION['error_message']);
        }
        ?>
        <div class="row">
            <!-- Plants Management -->
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0" style="color: white;"><i class="fas fa-seedling" style="color: #2D9B63;"></i> <span style="color: #2D9B63;">Plant Management</span></h5>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addPlantModal">
                            <!-- <i class="fas fa-plus me-2"></i><a href="plant_add.php" style="color: white;text-decoration: none;">Add New Plant</a> -->
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="search-box">
                            <i class="fas fa-search"></i>
                            <input type="text" class="form-control" id="plantSearchInput" placeholder="Search plants, categories, or staff...">
                        </div>
                        <div class="table-responsive">
                            <table class="table" id="plantsTable">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Name</th>
                                        <th>Category</th>
                                        <th>Stock</th>
                                        <th>Last Pruned</th>
                                        <th>Status</th>
                                        <th>Added By</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    if (mysqli_num_rows($result) > 0) {
                                        while($row = mysqli_fetch_assoc($result)) {
                                            $post_date = date('Y-m-d', strtotime($row['created_at']));
                                    ?>
                                        <tr>
                                            <td><?php echo $row['id']; ?></td>
                                            <td><?php echo $row['plant_name']; ?></td>
                                            <td><?php echo $row['category_name']; ?></td>
                                            <td><span class="stock-badge"><?php echo $row['stock']; ?></span></td>
                                            <td><?php echo $post_date; ?></td>
                                            <td>
                                                <?php 
                                                if(strtolower($row['status']) === 'active'): ?>
                                                    <span class="badge bg-success">Active</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger">Inactive</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo $row['added_by_staff'] ? $row['added_by_staff'] : 'Admin'; ?></td>
                                            <td class="action-buttons">
                                                <?php if(strtolower($row['status']) === 'active'): ?>
                                                    <button class="btn btn-sm btn-danger"><a href="delete_plant.php?id=<?php echo $row['id']; ?>" style="color: white;"><i class="fas fa-trash"></i></a></button>
                                                <?php else: ?>
                                                    <button class="btn btn-sm btn-success"><a href="restore_plant.php?id=<?php echo $row['id']; ?>" style="color: white;"><i class="fas fa-undo"></i></a></button>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php 
                                        }
                                    } else {
                                    ?>
                                        <tr>
                                            <td colspan="8" class="text-center">No active plants found</td>
                                        </tr>
                                    <?php 
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                        <nav aria-label="Page navigation">
                            <ul class="pagination justify-content-center">
                                <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $page - 1; ?>" <?php echo ($page <= 1) ? 'tabindex="-1" aria-disabled="true"' : ''; ?>>Previous</a>
                                </li>
                                <?php
                                // Calculate range of page numbers to show
                                $start_page = max(1, $page - 2);
                                $end_page = min($total_pages, $page + 2);

                                // Show first page if we're not starting at 1
                                if ($start_page > 1) {
                                    echo '<li class="page-item"><a class="page-link" href="?page=1">1</a></li>';
                                    if ($start_page > 2) {
                                        echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                    }
                                }

                                // Show page numbers
                                for ($i = $start_page; $i <= $end_page; $i++) {
                                    echo '<li class="page-item ' . ($page == $i ? 'active' : '') . '">
                                            <a class="page-link" href="?page=' . $i . '">' . $i . '</a>
                                          </li>';
                                }

                                // Show last page if we're not ending at total_pages
                                if ($end_page < $total_pages) {
                                    if ($end_page < $total_pages - 1) {
                                        echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                    }
                                    echo '<li class="page-item"><a class="page-link" href="?page=' . $total_pages . '">' . $total_pages . '</a></li>';
                                }
                                ?>
                                <li class="page-item <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $page + 1; ?>" <?php echo ($page >= $total_pages) ? 'tabindex="-1" aria-disabled="true"' : ''; ?>>Next</a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                </div>
            </div>

            <!-- Categories Management -->
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0" style="color: white;"><i class="fas fa-tags" style="color: #2D9B63;"></i> <span style="color: #2D9B63;">Categories</span></h5>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
                            <!-- <i class="fas fa-plus me-2"></i><a href="category add.php" style="color: white;text-decoration: none;">Add Category</a> -->
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="search-box">
                            <i class="fas fa-search"></i>
                            <input type="text" class="form-control" id="categorySearchInput" placeholder="Search categories or staff...">
                        </div>
                        <div class="table-responsive">
                            <table class="table" id="categoriesTable">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Category Name</th>
                                        <th>Status</th>
                                        <th>Added By</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    if (mysqli_num_rows($categories_result) > 0) {
                                        while($category = mysqli_fetch_assoc($categories_result)) {
                                    ?>
                                        <tr>
                                            <td><?php echo $category['id']; ?></td>
                                            <td><?php echo $category['category_name']; ?></td>
                                            <td>
                                                <?php if(strtolower($category['status']) === 'active'): ?>
                                                    <span class="badge bg-success">Active</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger">Inactive</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo $category['added_by_staff'] ? $category['added_by_staff'] : 'Admin'; ?></td>
                                            <td class="action-buttons">
                                                <?php if(strtolower($category['status']) === 'active'): ?>
                                                    <button class="btn btn-sm btn-danger"><a href="deactivate_category.php?id=<?php echo $category['id']; ?>" style="color: white;"><i class="fas fa-trash"></i></a></button>
                                                <?php else: ?>
                                                    <button class="btn btn-sm btn-success"><a href="activate_category.php?id=<?php echo $category['id']; ?>" style="color: white;"><i class="fas fa-undo"></i></a></button>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php 
                                        }
                                    } else {
                                    ?>
                                        <tr>
                                            <td colspan="5" class="text-center">No categories found</td>
                                        </tr>
                                    <?php 
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if($cat_total_rows > 0): ?>
                        <nav aria-label="Category Page navigation">
                            <ul class="pagination justify-content-center">
                                <li class="page-item <?php echo ($cat_page <= 1) ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $page; ?>&cat_page=<?php echo max(1, $cat_page - 1); ?>" <?php echo ($cat_page <= 1) ? 'tabindex="-1" aria-disabled="true"' : ''; ?>>Previous</a>
                                </li>
                                <?php
                                // Calculate range of page numbers to show
                                $cat_start_page = max(1, $cat_page - 2);
                                $cat_end_page = min($cat_total_pages, $cat_page + 2);

                                // Show first page if we're not starting at 1
                                if ($cat_start_page > 1) {
                                    echo '<li class="page-item"><a class="page-link" href="?page=' . $page . '&cat_page=1">1</a></li>';
                                    if ($cat_start_page > 2) {
                                        echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                    }
                                }

                                // Show page numbers
                                for ($i = $cat_start_page; $i <= $cat_end_page; $i++) {
                                    echo '<li class="page-item ' . ($cat_page == $i ? 'active' : '') . '">
                                            <a class="page-link" href="?page=' . $page . '&cat_page=' . $i . '">' . $i . '</a>
                                          </li>';
                                }

                                // Show last page if we're not ending at total_pages
                                if ($cat_end_page < $cat_total_pages) {
                                    if ($cat_end_page < $cat_total_pages - 1) {
                                        echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                    }
                                    echo '<li class="page-item"><a class="page-link" href="?page=' . $page . '&cat_page=' . $cat_total_pages . '">' . $cat_total_pages . '</a></li>';
                                }
                                ?>
                                <li class="page-item <?php echo ($cat_page >= $cat_total_pages) ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $page; ?>&cat_page=<?php echo min($cat_total_pages, $cat_page + 1); ?>" <?php echo ($cat_page >= $cat_total_pages) ? 'tabindex="-1" aria-disabled="true"' : ''; ?>>Next</a>
                                </li>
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
    </div>
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const pruneLink = document.getElementById('pruneManagerLink');
            const pruneDropdown = document.getElementById('pruneDropdownMenu');
            const projectLink = document.getElementById('projectManagerLink');
            const projectDropdown = document.getElementById('projectDropdownMenu');
            const hamburger = document.getElementById('pruneHamburger');
            const sidebarNav = document.getElementById('pruneSidebarNav');
            const logoutContainer = document.getElementById('pruneLogoutContainer');
            const mobileOverlay = document.getElementById('mobileMenuOverlay');
            const isMobile = window.innerWidth < 992;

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

            // Plants search functionality
            const plantSearchInput = document.getElementById('plantSearchInput');
            const plantTableRows = document.querySelectorAll('#plantsTable tbody tr');

            if (plantSearchInput) {
                plantSearchInput.addEventListener('input', function() {
                    const searchTerm = this.value.toLowerCase();
                    let hasVisiblePlants = false;

                    plantTableRows.forEach(row => {
                        const plantName = row.querySelector('td:nth-child(2)')?.textContent.toLowerCase();
                        const category = row.querySelector('td:nth-child(3)')?.textContent.toLowerCase();
                        const addedBy = row.querySelector('td:nth-child(7)')?.textContent.toLowerCase();
                        
                        if (!row.classList.contains('no-results') && (plantName?.includes(searchTerm) || category?.includes(searchTerm) || addedBy?.includes(searchTerm))) {
                            row.style.display = '';
                            hasVisiblePlants = true;
                        } else if (!row.classList.contains('no-results')) {
                            row.style.display = 'none';
                        }
                    });

                    // Handle no matches message for plants
                    const noMatchesRow = document.getElementById('noPlantMatches');
                    if (!hasVisiblePlants) {
                        if (!noMatchesRow) {
                            const tbody = document.querySelector('#plantsTable tbody');
                            const newRow = document.createElement('tr');
                            newRow.id = 'noPlantMatches';
                            newRow.classList.add('no-results');
                            newRow.innerHTML = '<td colspan="8" class="text-center">No matches found</td>';
                            tbody.appendChild(newRow);
                        }
                    } else if (noMatchesRow) {
                        noMatchesRow.remove();
                    }
                });
            }

            // Categories search functionality
            const categorySearchInput = document.getElementById('categorySearchInput');
            const categoryTableRows = document.querySelectorAll('#categoriesTable tbody tr');

            if (categorySearchInput) {
                categorySearchInput.addEventListener('input', function() {
                    const searchTerm = this.value.toLowerCase();
                    let hasVisibleCategories = false;

                    categoryTableRows.forEach(row => {
                        const categoryName = row.querySelector('td:nth-child(2)')?.textContent.toLowerCase();
                        const addedBy = row.querySelector('td:nth-child(4)')?.textContent.toLowerCase();
                        
                        if (!row.classList.contains('no-results') && (categoryName?.includes(searchTerm) || addedBy?.includes(searchTerm))) {
                            row.style.display = '';
                            hasVisibleCategories = true;
                        } else if (!row.classList.contains('no-results')) {
                            row.style.display = 'none';
                        }
                    });

                    // Handle no matches message for categories
                    const noMatchesRow = document.getElementById('noCategoryMatches');
                    if (!hasVisibleCategories) {
                        if (!noMatchesRow) {
                            const tbody = document.querySelector('#categoriesTable tbody');
                            const newRow = document.createElement('tr');
                            newRow.id = 'noCategoryMatches';
                            newRow.classList.add('no-results');
                            newRow.innerHTML = '<td colspan="5" class="text-center">No matches found</td>';
                            tbody.appendChild(newRow);
                        }
                    } else if (noMatchesRow) {
                        noMatchesRow.remove();
                    }
                });
            }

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

        // Initialize tooltips
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl)
        });
    </script>
</body>
</html>