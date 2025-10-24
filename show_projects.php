<?php
session_start();
include 'database-connection.php';

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$category_filter = isset($_GET['category']) ? $_GET['category'] : '';

// Fetch featured projects (up to 3)
$featured_query = "SELECT * FROM projects WHERE featured = 1";
$featured_params = [];
$featured_types = '';
if ($search) {
    $featured_query .= " AND (title LIKE ? OR content LIKE ? OR location LIKE ? OR category LIKE ?)";
    $search_param = "%$search%";
    $featured_params = array_merge($featured_params, [$search_param, $search_param, $search_param, $search_param]);
    $featured_types .= 'ssss';
}
if ($category_filter) {
    $featured_query .= " AND category = ?";
    $featured_params[] = $category_filter;
    $featured_types .= 's';
}
$featured_query .= " ORDER BY created_at DESC LIMIT 3";
if (!empty($featured_params)) {
    $featured_stmt = $conn->prepare($featured_query);
    $featured_stmt->bind_param($featured_types, ...$featured_params);
    $featured_stmt->execute();
    $featured_result = $featured_stmt->get_result();
} else {
    $featured_result = $conn->query($featured_query);
}
$featured_projects = [];
if ($featured_result && $featured_result->num_rows > 0) {
    while ($row = $featured_result->fetch_assoc()) {
        $featured_projects[] = $row;
    }
}

// Fetch all non-featured projects
$projects_query = "SELECT * FROM projects WHERE (featured IS NULL OR featured = 0) ORDER BY created_at DESC";
$projects_result = $conn->query($projects_query);

// Fetch all categories for filter
$categories_query = "SELECT DISTINCT category FROM projects ORDER BY category";
$categories_result = $conn->query($categories_query);

if ($search || $category_filter) {
    $where = [];
    $params = [];
    $types = '';
    if ($search) {
        $where[] = "(title LIKE ? OR content LIKE ? OR location LIKE ? OR category LIKE ?)";
        $search_param = "%$search%";
        $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
        $types .= 'ssss';
    }
    if ($category_filter) {
        $where[] = "category = ?";
        $params[] = $category_filter;
        $types .= 's';
    }
    $sql = "SELECT * FROM projects WHERE (featured IS NULL OR featured = 0)";
    if (!empty($where)) {
        $sql .= " AND " . implode(' AND ', $where);
    }
    $sql .= " ORDER BY created_at DESC";
    $stmt = $conn->prepare($sql);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $projects_result = $stmt->get_result();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Our Projects - Leaf and Roots</title>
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

        .navbar {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            box-shadow: 0 2px 20px rgba(0, 0, 0, 0.1);
        }

        .navbar-brand {
            font-weight: 700;
            font-size: 1.8rem;
            color: var(--primary-color) !important;
        }

        .hero-section {
            background: linear-gradient(135deg, var(--primary-color) 0%, #20c997 100%);
            color: white;
            padding: 80px 0;
            position: relative;
            overflow: hidden;
        }

        .hero-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('pic4.webp') center/cover;
            opacity: 0.1;
            z-index: 0;
        }

        .hero-content {
            position: relative;
            z-index: 1;
        }

        .search-section {
            background: white;
            padding: 30px 0;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }

        .search-card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--card-shadow);
            padding: 25px;
            margin-bottom: 30px;
        }

        .form-control {
            border-radius: 8px;
            border: 2px solid #e0e0e0;
            padding: 12px 15px;
            transition: all var(--transition-speed) ease;
        }
        .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(0, 168, 89, 0.1);
        }

        .btn-primary {
            background: linear-gradient(145deg, var(--primary-color), #20c997);
            border: none;
            padding: 12px 25px;
            border-radius: 50px;
            font-weight: 500;
            transition: all var(--transition-speed) ease;
        }

        .btn-primary:hover {
            background: #007bff;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0, 123, 255, 0.3);
        }

        .project-card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--card-shadow);
            overflow: hidden;
            transition: all var(--transition-speed) ease;
            height: 100%;
            margin-bottom: 30px;
        }

        .project-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.15);
        }

        .main-image {
            width: 100%;
            height: 220px;
            object-fit: cover;
            border-radius: var(--border-radius) var(--border-radius) 0 0;
            background: #eee;
        }

        .project-thumbs {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin: 10px 0;
        }

        .project-thumbs img, .project-thumbs video {
            border-radius: 8px;
            max-width: 70px;
            max-height: 70px;
            object-fit: cover;
            background: #eee;
        }

        .category-badge {
            position: absolute;
            top: 15px;
            left: 15px;
            background: rgba(255, 255, 255, 0.9);
            color: var(--primary-color);
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            backdrop-filter: blur(10px);
        }

        .project-info {
            padding: 20px;
        }

        .project-title {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--dark-color);
            margin-bottom: 10px;
        }

        .project-description {
            color: #6c757d;
            font-size: 0.9rem;
            line-height: 1.5;
            margin-bottom: 15px;
        }

        .project-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 10px 30px;
            font-size: 0.95rem;
            color: #6c757d;
            margin-bottom: 8px;
        }

        .project-details-table {
            width: 100%;
            font-size: 0.95rem;
            margin-bottom: 0;
        }

        .project-details-table td {
            padding: 3px 8px 3px 0;
            border: none;
            color: #333;
        }

        .no-projects {
            text-align: center;
            padding: 60px 20px;
            color: #6c757d;
        }

        .no-projects i {
            font-size: 4rem;
            color: #dee2e6;
            margin-bottom: 20px;
        }

        .filter-badge {
            background: var(--secondary-color);
            color: var(--primary-color);
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            margin: 5px;
            display: inline-block;
        }

        .filter-badge.active {
            background: var(--primary-color);
            color: white;
        }
        
        .horizontal-scroll-row {
            display: flex;
            flex-direction: row;
            overflow-x: auto;
            gap: 24px;
            padding-bottom: 16px;
            scrollbar-width: thin;
            scrollbar-color: #00a859 #e8f5e9;
            scroll-snap-type: x mandatory;
            scroll-behavior: smooth;
            position: relative;
        }
        .horizontal-scroll-row::-webkit-scrollbar {
            height: 10px;
        }
        .horizontal-scroll-row::-webkit-scrollbar-thumb {
            background: #00a859;
            border-radius: 8px;
        }
        .horizontal-scroll-row::-webkit-scrollbar-track {
            background: #e8f5e9;
            border-radius: 8px;
        }
        .project-card {
            scroll-snap-align: start;
        }
        .scroll-arrow {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            z-index: 10;
            background: rgba(255,255,255,0.85);
            border: none;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 8px rgba(0,0,0,0.12);
            cursor: pointer;
            transition: background 0.2s;
        }
        .scroll-arrow:hover {
            background: #e8f5e9;
        }
        .scroll-arrow.left { left: 0; }
        .scroll-arrow.right { right: 0; }
        .scroll-arrow i { font-size: 1.3rem; color: #00a859; }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg fixed-top">
        <div class="container">
            <a class="navbar-brand" href="homepage.php">
                <i class="fas fa-leaf me-2"></i>Leaf & Roots
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item"><a class="nav-link" href="homepage.php">Home</a></li>
                    <li class="nav-item"><a class="nav-link" href="show_plants.php">Plants</a></li>
                    <li class="nav-item"><a class="nav-link active" href="show_projects.php">Projects</a></li>
                    <li class="nav-item"><a class="nav-link" href="homepage.php#services">Services</a></li>
                    <li class="nav-item"><a class="nav-link" href="homepage.php#about">About</a></li>
                    <li class="nav-item"><a class="nav-link" href="homepage.php#contact">Contact</a></li>
                    <li class="nav-item"><a class="btn btn-primary ms-2" href="login.php">Login</a></li>
                </ul>
            </div>
        </div>
    </nav>
    
    <!-- Hero Section -->
    <section class="hero-section">
        <div class="container">
            <div class="row">
                <div class="col-lg-8 mx-auto text-center hero-content">
                    <h1 class="display-4 fw-bold mb-4">Our Projects</h1>
                    <p class="lead mb-0">Discover the stunning transformations we've accomplished for our clients.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Search and Filter Section -->
    <section class="search-section">
        <div class="container">
            <div class="search-card">
                <form method="GET" action="" class="row g-3">
                    <div class="col-md-6">
                        <label for="search" class="form-label">Search Projects</label>
                        <input type="text" class="form-control" id="search" name="search" placeholder="Search by title, location, category..." value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                    <div class="col-md-4">
                        <label for="category" class="form-label">Filter by Category</label>
                        <select class="form-control" id="category" name="category">
                            <option value="">All Categories</option>
                            <?php if ($categories_result->num_rows > 0): ?>
                                <?php while ($category = $categories_result->fetch_assoc()): ?>
                                    <option value="<?php echo htmlspecialchars($category['category']); ?>" <?php echo ($category_filter == $category['category']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($category['category']); ?>
                                    </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                         <button type="submit" class="btn btn-primary w-100">
                            <i class="fas fa-search me-2"></i>Search
                        </button>
                    </div>
                </form>
                 <?php if ($search || $category_filter): ?>
                    <div class="mt-3">
                        <small class="text-muted">Active filters:</small>
                        <?php if ($search): ?>
                            <span class="filter-badge active">
                                Search: "<?php echo htmlspecialchars($search); ?>"
                                <a href="?<?php echo http_build_query(array_filter(['category' => $category_filter])); ?>" 
                                   class="text-white text-decoration-none ms-2">×</a>
                            </span>
                        <?php endif; ?>
                        <?php if ($category_filter): ?>
                             <span class="filter-badge active">
                                 Category: <?php echo htmlspecialchars($category_filter); ?>
                                 <a href="?search=<?php echo urlencode($search); ?>" class="text-white text-decoration-none ms-2">×</a>
                             </span>
                        <?php endif; ?>
                        <a href="show_projects.php" class="btn btn-outline-secondary btn-sm ms-2">Clear All</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    
     <!-- Projects Section -->
    <section class="py-5">
        <div class="container">
            <?php if ($search || $category_filter): ?>
                <div class="horizontal-scroll-row mb-4">
                    <?php
                    // Merge featured and regular projects for filtered view
                    $all_projects = [];
                    // Get filtered featured
                    if (!empty($featured_projects)) {
                        foreach ($featured_projects as $p) $all_projects[] = $p;
                    }
                    // Get filtered regular
                    if ($projects_result && $projects_result->num_rows > 0) {
                        while ($p = $projects_result->fetch_assoc()) $all_projects[] = $p;
                    }
                    if (!empty($all_projects)):
                        foreach ($all_projects as $project):
                    ?>
                        <div class="project-card position-relative h-100 mx-2" style="min-width:320px; max-width:340px; display:inline-block;">
                            <a href="se_project.php?id=<?php echo $project['id']; ?>" style="text-decoration:none;color:inherit;">
                            <div class="category-badge"><?php echo htmlspecialchars($project['category']); ?></div>
                            <?php
                            $imgq = $conn->query("SELECT image_path FROM project_images WHERE project_id = " . (int)$project['id'] . " ORDER BY id ASC LIMIT 1");
                            $main_img = ($imgq && $imgq->num_rows > 0) ? $imgq->fetch_assoc()['image_path'] : null;
                            ?>
                            <?php if ($main_img): ?>
                                <img src="<?php echo htmlspecialchars($main_img); ?>" class="main-image mb-2" alt="Project Main Image">
                            <?php else: ?>
                                <div class="main-image mb-2 d-flex align-items-center justify-content-center" style="background: #eee; color: #aaa; font-size: 2rem;">No Image</div>
                            <?php endif; ?>
                            <div class="project-info">
                                <h5 class="project-title"><?php echo htmlspecialchars($project['title']); ?></h5>
                                <p class="project-description"><?php echo htmlspecialchars(mb_strimwidth($project['content'], 0, 90, '...')); ?></p>
                                <div class="project-meta">
                                    <span><i class="fas fa-calendar-check me-1"></i><?php echo date('M Y', strtotime($project['end_date'])); ?></span>
                                    <span><i class="fas fa-location-dot me-1"></i><?php echo htmlspecialchars($project['location']); ?></span>
                                </div>
                            </div>
                            </a>
                        </div>
                    <?php endforeach; else: ?>
                        <div class="no-projects">
                            <i class="fas fa-hard-hat"></i>
                            <h4>No projects found</h4>
                            <p>No projects match your search criteria. Try adjusting your filters.</p>
                            <a href="show_projects.php" class="btn btn-primary mt-3">Clear Filters</a>
                        </div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
            <!-- Default: show featured and regular separately -->
            <div class="mb-5 position-relative">
                <h2 class="text-success mb-4"><i class="fas fa-star me-2"></i>Featured Projects</h2>
                <button class="scroll-arrow left" type="button" onclick="scrollRow('featured-row', -1)"><i class="fas fa-chevron-left"></i></button>
                <button class="scroll-arrow right" type="button" onclick="scrollRow('featured-row', 1)"><i class="fas fa-chevron-right"></i></button>
                <div class="horizontal-scroll-row mb-4" id="featured-row">
                    <?php foreach ($featured_projects as $project): ?>
                    <div class="project-card position-relative h-100 border border-success mx-2" style="min-width:320px; max-width:340px; display:inline-block;">
                        <a href="se_project.php?id=<?php echo $project['id']; ?>" style="text-decoration:none;color:inherit;">
                        <div class="category-badge"><?php echo htmlspecialchars($project['category']); ?></div>
                        <span class="badge bg-success position-absolute top-0 end-0 m-2"><i class="fas fa-star"></i> Featured</span>
                        <?php
                        $imgq = $conn->query("SELECT image_path FROM project_images WHERE project_id = " . (int)$project['id'] . " ORDER BY id ASC LIMIT 1");
                        $main_img = ($imgq && $imgq->num_rows > 0) ? $imgq->fetch_assoc()['image_path'] : null;
                        ?>
                        <?php if ($main_img): ?>
                            <img src="<?php echo htmlspecialchars($main_img); ?>" class="main-image mb-2" alt="Project Main Image">
                        <?php else: ?>
                            <div class="main-image mb-2 d-flex align-items-center justify-content-center" style="background: #eee; color: #aaa; font-size: 2rem;">No Image</div>
                        <?php endif; ?>
                        <div class="project-info">
                            <h5 class="project-title text-success"><?php echo htmlspecialchars($project['title']); ?></h5>
                            <p class="project-description"><?php echo htmlspecialchars(mb_strimwidth($project['content'], 0, 90, '...')); ?></p>
                            <div class="project-meta">
                                <span><i class="fas fa-calendar-check me-1"></i><?php echo date('M Y', strtotime($project['end_date'])); ?></span>
                                <span><i class="fas fa-location-dot me-1"></i><?php echo htmlspecialchars($project['location']); ?></span>
                            </div>
                        </div>
                        </a>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="position-relative">
                <button class="scroll-arrow left" type="button" onclick="scrollRow('regular-row', -1)"><i class="fas fa-chevron-left"></i></button>
                <button class="scroll-arrow right" type="button" onclick="scrollRow('regular-row', 1)"><i class="fas fa-chevron-right"></i></button>
                <div class="horizontal-scroll-row" id="regular-row">
                    <?php if ($projects_result && $projects_result->num_rows > 0): ?>
                        <?php while ($project = $projects_result->fetch_assoc()): ?>
                            <div class="project-card position-relative h-100 mx-2" style="min-width:320px; max-width:340px; display:inline-block;">
                                <a href="se_project.php?id=<?php echo $project['id']; ?>" style="text-decoration:none;color:inherit;">
                                <div class="category-badge"><?php echo htmlspecialchars($project['category']); ?></div>
                                <?php
                                $imgq = $conn->query("SELECT image_path FROM project_images WHERE project_id = " . (int)$project['id'] . " ORDER BY id ASC LIMIT 1");
                                $main_img = ($imgq && $imgq->num_rows > 0) ? $imgq->fetch_assoc()['image_path'] : null;
                                ?>
                                <?php if ($main_img): ?>
                                    <img src="<?php echo htmlspecialchars($main_img); ?>" class="main-image mb-2" alt="Project Main Image">
                                <?php else: ?>
                                    <div class="main-image mb-2 d-flex align-items-center justify-content-center" style="background: #eee; color: #aaa; font-size: 2rem;">No Image</div>
                                <?php endif; ?>
                                <div class="project-info">
                                    <h5 class="project-title"><?php echo htmlspecialchars($project['title']); ?></h5>
                                    <p class="project-description"><?php echo htmlspecialchars(mb_strimwidth($project['content'], 0, 90, '...')); ?></p>
                                    <div class="project-meta">
                                        <span><i class="fas fa-calendar-check me-1"></i><?php echo date('M Y', strtotime($project['end_date'])); ?></span>
                                        <span><i class="fas fa-location-dot me-1"></i><?php echo htmlspecialchars($project['location']); ?></span>
                                    </div>
                                </div>
                                </a>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="no-projects">
                            <i class="fas fa-hard-hat"></i>
                            <h4>No projects found</h4>
                            <p>No projects match your search criteria. Try adjusting your filters.</p>
                            <a href="show_projects.php" class="btn btn-primary mt-3">Clear Filters</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </section>
    

    <!-- Footer -->
    <footer class="bg-dark text-light py-4 mt-5">
        <div class="container">
            <div class="row">
                <div class="col-md-6">
                    <h5>Leaf and Roots</h5>
                    <p class="mb-0">Connecting people with nature through beautiful projects.</p>
                </div>
                <div class="col-md-6 text-md-end">
                    <p class="mb-0">&copy; <?php echo date('Y'); ?> Leaf & Roots. All rights reserved.</p>
                </div>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('category').addEventListener('change', function() {
            this.form.submit();
        });
        function scrollRow(rowId, direction) {
            const row = document.getElementById(rowId);
            if (!row) return;
            const card = row.querySelector('.project-card');
            if (!card) return;
            const scrollAmount = card.offsetWidth + 24; // card width + gap
            row.scrollBy({ left: direction * scrollAmount, behavior: 'smooth' });
        }
    </script>
</body>
</html>
