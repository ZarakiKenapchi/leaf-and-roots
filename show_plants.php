<?php
session_start();
include 'database-connection.php';

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Check database connection
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

// Get all plants with category information
$plants_query = "
    SELECT p.*, c.category_name,
           CASE 
               WHEN p.staff_id IS NOT NULL THEN s.first_name
               ELSE 'Admin'
           END as added_by
    FROM plants p
    LEFT JOIN categories c ON p.category_id = c.id
    LEFT JOIN tbl_staff s ON p.staff_id = s.staff_id
    WHERE p.status = 'Active'
    ORDER BY p.created_at DESC
";

$plants_result = $conn->query($plants_query);

// Check for query error
if ($plants_result === false) {
    die("Plants query failed: " . $conn->error);
}

// Get all categories for filter
$categories_query = "SELECT id, category_name FROM categories WHERE status = 'Active' ORDER BY category_name";
$categories_result = $conn->query($categories_query);

if ($categories_result === false) {
    die("Categories query failed: " . $conn->error);
}

// Handle search and filtering
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$category_filter = isset($_GET['category']) ? (int)$_GET['category'] : '';

if ($search || $category_filter) {
    $where_conditions = [];
    $params = [];
    $types = '';
    
    if ($search) {
        $where_conditions[] = "(p.plant_name LIKE ? OR p.description LIKE ? OR c.category_name LIKE ?)";
        $search_param = "%$search%";
        $params[] = $search_param;
        $params[] = $search_param;
        $params[] = $search_param;
        $types .= 'sss';
    }
    
    if ($category_filter) {
        $where_conditions[] = "p.category_id = ?";
        $params[] = $category_filter;
        $types .= 'i';
    }
    
    if (!empty($where_conditions)) {
        $plants_query = "
            SELECT p.*, c.category_name,
                   CASE 
                       WHEN p.staff_id IS NOT NULL THEN s.first_name
                       ELSE 'Admin'
                   END as added_by
            FROM plants p
            LEFT JOIN categories c ON p.category_id = c.id
            LEFT JOIN tbl_staff s ON p.staff_id = s.staff_id
            WHERE p.status = 'Active' AND " . implode(' AND ', $where_conditions) . "
            ORDER BY p.created_at DESC
        ";
        
        $stmt = $conn->prepare($plants_query);
        if ($stmt === false) {
            die("Prepare failed: " . $conn->error);
        }
        
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        
        if (!$stmt->execute()) {
            die("Execute failed: " . $stmt->error);
        }
        
        $plants_result = $stmt->get_result();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Our Plants - Leaf and Roots</title>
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

        .plant-card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--card-shadow);
            overflow: hidden;
            transition: all var(--transition-speed) ease;
            height: 100%;
        }

        .plant-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.15);
        }

        .plant-image {
            height: 250px;
            background-size: cover;
            background-position: center;
            position: relative;
        }

        .plant-image::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(to bottom, transparent 0%, rgba(0, 0, 0, 0.3) 100%);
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

        .plant-info {
            padding: 20px;
        }

        .plant-title {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--dark-color);
            margin-bottom: 10px;
        }

        .plant-description {
            color: #6c757d;
            font-size: 0.9rem;
            line-height: 1.5;
            margin-bottom: 15px;
        }

        .plant-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.8rem;
            color: #6c757d;
        }

        .added-by {
            color: var(--primary-color);
            font-weight: 500;
        }

        .no-plants {
            text-align: center;
            padding: 60px 20px;
            color: #6c757d;
        }

        .no-plants i {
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

        .pagination {
            gap: 5px;
        }
        
        .pagination .page-link {
            border: none;
            padding: 8px 16px;
            color: #6c757d;
            background-color: #fff;
            border-radius: 8px;
            transition: all 0.3s ease;
            font-weight: 500;
        }
        
        .pagination .page-link:hover {
            color: var(--primary-color);
            background-color: var(--secondary-color);
            transform: translateY(-2px);
        }
        
        .pagination .page-item.active .page-link {
            background-color: var(--primary-color);
            color: white;
        }

        /* Responsive Styles */
        /* Section title for mobile */
        .section-title {
            font-size: 1.8rem;
            margin-bottom: 1.5rem;
        }

        /* Filter controls */
        .filter-container {
            margin-bottom: 1.5rem;
        }

        .filter-select {
            margin-bottom: 1rem;
        }

        @media (max-width: 1199.98px) {
            .plant-card {
                margin-bottom: 1.5rem;
            }
        }

        @media (max-width: 991.98px) {
            .section-title {
                font-size: 1.6rem;
                margin-bottom: 1.25rem;
            }

            .plant-card {
                margin-bottom: 1.25rem;
            }
            
            .plant-image {
                height: 220px;
            }
            
            .plant-title {
                font-size: 1.1rem;
            }
            
            .plant-description {
                font-size: 0.85rem;
                margin-bottom: 12px;
                display: -webkit-box;
                -webkit-line-clamp: 3;
                -webkit-box-orient: vertical;
                overflow: hidden;
            }
            
            .plant-meta {
                font-size: 0.75rem;
            }

            .filter-container {
                display: flex;
                flex-direction: column;
            }

            .filter-select {
                width: 100%;
                margin-bottom: 0.75rem;
            }
        }

        @media (max-width: 767.98px) {
            .plant-collection {
                padding: 1.5rem 0;
            }

            .section-title {
                font-size: 1.5rem;
                text-align: center;
                margin-bottom: 1.25rem;
            }

            .filter-container {
                padding: 0 1rem;
            }

            .filter-select {
                width: 100%;
                margin-bottom: 0.75rem;
            }

            .plant-card {
                margin-bottom: 1.25rem;
                box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
                border-radius: 10px;
                overflow: hidden;
            }
            
            .plant-image {
                height: 180px;
                object-fit: cover;
            }
            
            .plant-info {
                padding: 12px 15px;
            }
            
            .plant-title {
                font-size: 1.1rem;
                margin-bottom: 8px;
                line-height: 1.3;
            }
            
            .plant-description {
                font-size: 0.82rem;
                line-height: 1.4;
                margin-bottom: 10px;
                display: -webkit-box;
                -webkit-line-clamp: 2;
                -webkit-box-orient: vertical;
                overflow: hidden;
                color: #555;
            }
            
            .plant-meta {
                display: flex;
                flex-wrap: wrap;
                gap: 8px;
                font-size: 0.8rem;
            }
            
            .plant-meta > span {
                flex: 1 0 45%;
                margin-bottom: 4px;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }

            .plant-meta i {
                width: 16px;
                text-align: center;
                margin-right: 4px;
            }
        }

        @media (max-width: 575.98px) {
            .plant-collection {
                padding: 1.25rem 0;

    .section-title {
        font-size: 1.4rem;
        margin-bottom: 1rem;
    }

    .plant-card {
        margin-bottom: 1rem;
    }
    
    .plant-image {
        height: 160px;
    }
    
    .plant-info {
        padding: 12px 10px;
    }
    
    .plant-title {
        font-size: 1.05rem;
        margin-bottom: 6px;
    }
    
    .plant-description {
        font-size: 0.8rem;
        margin-bottom: 8px;
        -webkit-line-clamp: 2;
    }
    
    .plant-meta {
        font-size: 0.75rem;
        gap: 6px;
    }
    
    .plant-meta > span {
        flex: 1 0 100%;
    }
    
    .category-badge {
        font-size: 0.7rem;
        padding: 3px 8px;
        top: 8px;
        left: 8px;
    }

    .filter-container {
        padding: 0 0.75rem;
    }
}

@media (max-width: 400px) {
    .plant-image {
        height: 160px;
    }
    
    .plant-info {
        padding: 10px;
    }
    
    .plant-meta > span {
        flex: 1 0 100%;
    }
}

@media (max-width: 768px) {
    .hero-section {
        padding: 60px 0;
    }
    
    .search-card {
        padding: 20px;
    }
    
    .plant-image {
        height: 200px;
    }
    
    section.py-5 {
        padding: 1.5rem 0 !important;
    }
    
    section.py-5 h4 {
        font-size: 1.5rem;
        text-align: center;
        margin-bottom: 1.5rem;
        color: var(--primary-color);
    }
    
    .plant-card {
        margin-bottom: 1.5rem;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
        border-radius: 10px;
        overflow: hidden;
    }
    
    .plant-image {
        height: 200px;
        object-fit: cover;
    }
    
    .plant-info {
        padding: 15px;
    }
    
    .plant-title {
        font-size: 1.1rem;
        margin-bottom: 8px;
        line-height: 1.3;
        color: var(--dark-color);
    }
    
    .plant-description {
        font-size: 0.85rem;
        line-height: 1.5;
        margin-bottom: 12px;
        color: #555;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }
    
    .plant-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        font-size: 0.85rem;
        color: #666;
    }
    
    .plant-meta > span {
        flex: 1 0 45%;
        margin-bottom: 4px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    
    .plant-meta i {
        width: 16px;
        text-align: center;
        margin-right: 6px;
        color: var(--primary-color);
    }
}

@media (max-width: 400px) {
    section.py-5 h4 {
        font-size: 1.3rem;
    }
    
    .plant-image {
        height: 160px;
    }
    
    .plant-info {
        padding: 12px 10px;
    }
    
    .plant-meta > span {
        flex: 1 0 100%;
        font-size: 0.8rem;
    }
    
    .plant-meta i {
        width: 14px;
        margin-right: 4px;
    }
}
</style>
                padding: 60px 0;
            }
            
            .search-card {
                padding: 20px;
            }
            
            .plant-image {
                height: 200px;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg fixed-top">
        <div class="container">
            <a class="navbar-brand" href="#">
                <i class="fas fa-leaf me-2"></i>Leaf & Roots
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="homepage.php">Home</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="show_plants.php">Plants</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="show_projects.php">Projects</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#services">Services</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#about">About</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#contact">Contact</a>
                    </li>
                    <li class="nav-item">
                        <a class="btn btn-primary ms-2" href="login.php">Login</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero-section">
        <div class="container">
            <div class="row">
                <div class="col-lg-8 mx-auto text-center hero-content">
                    <h1 class="display-4 fw-bold mb-4">Discover Our Plant Collection</h1>
                    <p class="lead mb-0">Explore our diverse collection of carefully curated plants, each with its own unique story and beauty.</p>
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
                        <label for="search" class="form-label">Search Plants</label>
                        <input type="text" class="form-control" id="search" name="search" 
                               placeholder="Search by plant name, description, or category..." 
                               value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                    <div class="col-md-4">
                        <label for="category" class="form-label">Filter by Category</label>
                        <select class="form-control" id="category" name="category">
                            <option value="">All Categories</option>
                            <?php while ($category = $categories_result->fetch_assoc()): ?>
                                <option value="<?php echo $category['id']; ?>" 
                                        <?php echo ($category_filter == $category['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($category['category_name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label"> </label>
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
                            <?php 
                            $categories_result->data_seek(0);
                            while ($cat = $categories_result->fetch_assoc()) {
                                if ($cat['id'] == $category_filter) {
                                    echo '<span class="filter-badge active">';
                                    echo 'Category: ' . htmlspecialchars($cat['category_name']);
                                    echo '<a href="?search=' . urlencode($search) . '" class="text-white text-decoration-none ms-2">×</a>';
                                    echo '</span>';
                                    break;
                                }
                            }
                            ?>
                        <?php endif; ?>
                        <a href="show_plants.php" class="btn btn-outline-secondary btn-sm ms-2">Clear All</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- Plants Section -->
    <section class="py-5">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <!-- <h3>Debug Information:</h3>
                    <p>Total plants found: <?php echo $plants_result->num_rows; ?></p>
                    <p>Search term: '<?php echo htmlspecialchars($search); ?>'</p>
                    <p>Category filter: <?php echo $category_filter ? $category_filter : 'None'; ?></p> -->
                    <h4>Plants</h4>
                    <?php
                    // Debug: Show first few plants and their image paths
                    // if ($plants_result->num_rows > 0) {
                    //     
                    //     $plants_result->data_seek(0);
                    //     $count = 0;
                    //     while (($plant = $plants_result->fetch_assoc()) && $count < 3) {
                    //         echo "<p>Plant ID: {$plant['id']}, Name: {$plant['plant_name']}, Image Path: {$plant['image_path']}</p>";
                    //         $count++;
                    //     }
                    //     $plants_result->data_seek(0); // Reset pointer
                    // }
                    ?>
                </div>
            </div>
            <?php if ($plants_result && $plants_result->num_rows > 0): ?>
                <div class="row g-4">
                    <?php while ($plant = $plants_result->fetch_assoc()): ?>
                        <div class="col-lg-4 col-md-6">
                            <div class="plant-card">
                                <?php 
                                $image_path = $plant['image_path'];
                                $full_image_path = '';
                                $image_style = '';
                                
                                if (!empty($image_path)) {
                                    // Check if the path already includes uploads/
                                    if (strpos($image_path, 'uploads/') === 0) {
                                        $full_image_path = $image_path;
                                    } else {
                                        $full_image_path = 'uploads/plants/' . $image_path;
                                    }
                                    
                                    // Check if the file actually exists
                                    if (file_exists($full_image_path)) {
                                        $image_style = "background-image: url('" . htmlspecialchars($full_image_path) . "');";
                                    } else {
                                        // Use a CSS gradient as fallback when image doesn't exist
                                        $image_style = "background: linear-gradient(135deg, #00a859 0%, #20c997 100%);";
                                    }
                                } else {
                                    // Use a CSS gradient as fallback when no image path
                                    $image_style = "background: linear-gradient(135deg, #00a859 0%, #20c997 100%);";
                                }
                                
                                // Debug info
                                echo "<!-- Debug: Plant ID: {$plant['id']}, Image Path: {$image_path}, Full Path: {$full_image_path}, File Exists: " . (file_exists($full_image_path) ? 'Yes' : 'No') . " -->";
                                ?>
                                <div class="plant-image" style="<?php echo $image_style; ?>">
                                    <?php if (empty($image_path) || !file_exists($full_image_path)): ?>
                                        <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); color: white; font-size: 3rem; opacity: 0.7;">
                                            <i class="fas fa-seedling"></i>
                                        </div>
                                    <?php endif; ?>
                                    <div class="category-badge">
                                        <?php echo htmlspecialchars($plant['category_name'] ?? 'Uncategorized'); ?>
                                    </div>
                                </div>
                                <div class="plant-info">
                                    <h5 class="plant-title"><?php echo htmlspecialchars($plant['plant_name']); ?></h5>
                                    <p class="plant-description">
                                        <?php 
                                        $description = $plant['description'];
                                        echo strlen($description) > 100 ? substr($description, 0, 100) . '...' : $description;
                                        ?>
                                    </p>
                                    <div class="plant-meta">
                                        <!-- <span class="added-by">
                                            <i class="fas fa-user me-1"></i>Added by <?php echo htmlspecialchars($plant['added_by']); ?>
                                        </span> -->
                                        <span>
                                            <i class="fas fa-calendar me-1"></i>
                                            <?php echo date('M j, Y', strtotime($plant['created_at'])); ?>
                                        </span>
                                    </div>
                                    <div class="plant-meta mt-2">
                                        <span>
                                            <i class="fas fa-rupee-sign me-1"></i>Price: ₹<?php echo number_format($plant['price'], 2); ?>
                                        </span>
                                        <span>
                                            <i class="fas fa-box me-1"></i>Stock: <?php echo $plant['stock']; ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>
            <?php else: ?>
                <div class="no-plants">
                    <i class="fas fa-seedling"></i>
                    <h4>No plants found</h4>
                    <p>
                        <?php if ($search || $category_filter): ?>
                            No plants match your search criteria. Try adjusting your filters.
                        <?php else: ?>
                            No plants are currently available. Please check back later.
                        <?php endif; ?>
                    </p>
                    <?php if ($search || $category_filter): ?>
                        <a href="show_plants.php" class="btn btn-primary">View All Plants</a>
                    <?php endif; ?>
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
                    <p class="mb-0">Connecting people with nature through beautiful plants.</p>
                </div>
                <div class="col-md-6 text-md-end">
                    <p class="mb-0">© 2025 Leaf and Roots. All rights reserved.</p>
                </div>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-submit form when category changes
        document.getElementById('category').addEventListener('change', function() {
            this.form.submit();
        });

        // Add smooth scrolling for navigation links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });
    </script>
</body>
</html>