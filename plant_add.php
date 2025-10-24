<?php
// Enable error reporting for development
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
include 'database-connection.php';
include 'notifications.php';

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

// Fetch categories for dropdown
$categories = [];
$category_sql = "SELECT id, category_name FROM categories ORDER BY category_name ASC";
$category_result = $conn->query($category_sql);
if ($category_result) {
    while ($row = $category_result->fetch_assoc()) {
        $categories[] = $row;
    }
}

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $errors = [];
    
    // Validate and sanitize inputs
    $plant_name = $_POST['plant_name'];
    $description = $_POST['description'];
    $category_id = $_POST['category_id'];
    $price = $_POST['price'];
    $stock = $_POST['stock'];
    
    // Validate plant name
    if (empty($plant_name)) {
        $errors[] = "Plant name is required.";
    } elseif (strlen($plant_name) < 3) {
        $errors[] = "Plant name must be at least 3 characters long.";
    }
    
    // Validate description
    if (empty($description)) {
        $errors[] = "Description is required.";
    }
    
    // Validate category
    if (empty($category_id)) {
        $errors[] = "Please select a category.";
    }
    
    // Validate price
    if (empty($price) || !is_numeric($price) || $price <= 0) {
        $errors[] = "Please enter a valid price.";
    }
    
    // Validate stock
    if (empty($stock) || !is_numeric($stock) || $stock < 0) {
        $errors[] = "Please enter a valid stock quantity.";
    }
    
    // Handle image upload
    if (isset($_FILES['plant_image']) && $_FILES['plant_image']['error'] == 0) {
        $imageValidation = validateImage($_FILES['plant_image']);
        if ($imageValidation !== true) {
            $errors[] = $imageValidation;
        }
    } else {
        $errors[] = "Please select an image for the plant.";
    }
    
    // If no errors, proceed with upload and database insertion
    if (empty($errors)) {
        $target_dir = "uploads/plants/";
        if (!file_exists($target_dir)) {
            if (!mkdir($target_dir, 0777, true)) {
                $errors[] = "Failed to create upload directory.";
            }
        }
        
        if (empty($errors)) {
            // Generate unique filename
            $image_name = time() . '_' . uniqid() . '_' . basename($_FILES["plant_image"]["name"]);
            $target_file = $target_dir . $image_name;
            
            if (move_uploaded_file($_FILES["plant_image"]["tmp_name"], $target_file)) {
                // Insert into database using prepared statement
                $sql = "INSERT INTO plants (plant_name, description, category_id, price, stock, image_path, created_at) 
                        VALUES (?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)";
                
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("ssidss", $plant_name, $description, $category_id, $price, $stock, $image_name);
                
                if ($stmt->execute()) {
                    $_SESSION['success_message'] = "Plant has been successfully added!";
                    header("Location: plant_add.php");
                    exit();
                } else {
                    $errors[] = "Database error: " . $stmt->error;
                    // Remove uploaded file if database insertion fails
                    unlink($target_file);
                }
                $stmt->close();
            } else {
                $errors[] = "Sorry, there was an error uploading your file.";
            }
        }
    }
    
    // If there are errors, store them in session
    if (!empty($errors)) {
        $_SESSION['error_message'] = implode("<br>", $errors);
        header("Location: plant_add.php");
        exit();
    }
}

// Show success/error messages from session
if (isset($_SESSION['success_message'])) {
    echo showNotification($_SESSION['success_message'], 'success');
    unset($_SESSION['success_message']);
}

if (isset($_SESSION['error_message'])) {
    echo showNotification($_SESSION['error_message'], 'error');
    unset($_SESSION['error_message']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add New Plant - GardenPro</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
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

        .card, .form-container {
            border: none;
            border-radius: 15px;
            box-shadow: 0 2px 15px rgba(0, 0, 0, 0.05);
            transition: transform 0.3s ease;
            background: white;
        }

        .card:hover, .form-container:hover {
            transform: translateY(-5px);
        }

        .form-container {
            padding: 2rem;
            max-width: 800px;
        }
        .form-row {
            display: flex;
            flex-wrap: wrap;
            gap: 2rem;
            margin-bottom: 1.5rem;
        }
        .form-col {
            flex: 1 1 0;
            min-width: 220px;
        }
        .form-row-full {
            display: block;
            width: 100%;
            margin-bottom: 1.5rem;
        }
        @media (max-width: 767.98px) {
            .form-row {
                flex-direction: column;
                gap: 1rem;
            }
        }
        .form-control {
            border-radius: 10px;
            padding: 0.75rem 1rem;
            border: 1px solid #e0e0e0;
            transition: all 0.3s ease;
        }

        .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.2rem rgba(0, 168, 89, 0.25);
        }

        .form-label {
            font-weight: 500;
            color: var(--dark-color);
        }

        .btn {
            border-radius: 10px;
            padding: 10px 20px;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .btn-success {
            background: linear-gradient(45deg, var(--primary-color), #00c853);
            border: none;
        }

        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0, 168, 89, 0.3);
        }

        .preview-image {
            max-width: 200px;
            border-radius: 10px;
            display: none;
            margin-top: 10px;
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

        /* Notification Styles */
        .notification-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1050;
            animation: slideIn 0.5s ease-out;
        }

        .toast {
            min-width: 300px;
            max-width: 400px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            border: none;
            border-radius: 8px;
            overflow: hidden;
        }

        @keyframes slideIn {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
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
                        <li class="nav-item">
                            <a class="nav-link active" href="plant_add.php"><i class="fas fa-seedling me-2"></i>Plants</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="category add.php"><i class="fas fa-tag me-2"></i>Category</a>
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
                            <a class="nav-link" href="#" id="projectManagerLink" aria-haspopup="true" aria-expanded="false" tabindex="0">
                                <i class="fas fa-project-diagram me-2"></i>Projects
                            </a>
                            <div class="sidebar-dropdown-menu" id="projectDropdownMenu" role="menu" aria-label="Project Submenu">
                                <a href="add_blog.php" class="dropdown-item" role="menuitem" tabindex="0"><i class="fas fa-plus me-2"></i>Add Project</a>
                                <a href="manage_project.php" class="dropdown-item" role="menuitem" tabindex="0"><i class="fas fa-tasks me-2"></i>Manage Projects</a>
                            </div>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="query_manager.php">
                                <i class="fas fa-message me-2"></i>User queries
                                <?php if ($pending_queries > 0): ?>
                                    <span class="badge rounded-pill bg-danger ms-2 notification-badge">
                                        <?php echo $pending_queries; ?>
                                    </span>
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
                <div class="p-4">
                    <!-- Top Bar -->
                    <div class="mb-4"></div>
                    <div class="text-center mb-4">
                        <h2 style="font-weight:700; color:var(--primary-color); font-size:2.2rem; letter-spacing:0.5px; text-shadow:0 2px 8px rgba(0,168,89,0.08); display:inline-flex; align-items:center; gap:0.5rem;">
                            <i class="fas fa-seedling"></i> Add Plant
                        </h2>
                        <div style="width:80px; height:4px; background:linear-gradient(90deg, var(--primary-color), #81c784); border-radius:2px; margin:16px auto 0 auto;"></div>
                    </div>

                    <!-- Form Container -->
        <div class="row justify-content-center">
            <div class="col-md-8">
                            <div class="form-container">
                                <?php
                                if (isset($_SESSION['success_message'])) {
                                    echo showNotification($_SESSION['success_message'], 'success');
                                    unset($_SESSION['success_message']);
                                }

                                if (isset($_SESSION['error_message'])) {
                                    echo showNotification($_SESSION['error_message'], 'error');
                                    unset($_SESSION['error_message']);
                                }
                                ?>

                    <form method="POST" action="" enctype="multipart/form-data" class="needs-validation" novalidate>
                                    <div class="form-row">
                                        <div class="form-col">
                                            <div class="form-group mb-0">
                            <label for="plant_name" class="form-label">
                                <i class="fas fa-leaf text-success me-2"></i>
                                                    Plant Name <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control" id="plant_name" name="plant_name" 
                                   required minlength="3" pattern="^[A-Za-z\s]+$"
                                   value="<?php echo isset($_POST['plant_name']) ? htmlspecialchars($_POST['plant_name']) : ''; ?>">
                            <div class="invalid-feedback" id="plantNameError">Please enter a valid plant name (only letters and spaces allowed).</div>
                        </div>
                        </div>
                                        <div class="form-col">
                                            <div class="form-group mb-0">
                            <label for="category_id" class="form-label">
                                <i class="fas fa-tag text-success me-2"></i>
                                                    Category <span class="text-danger">*</span>
                            </label>
                            <select class="form-control" id="category_id" name="category_id" required>
                                <option value="">Select a category</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?php echo $category['id']; ?>"><?php echo htmlspecialchars($category['category_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback" id="categoryError">Please select a category.</div>
                        </div>
                                        </div>
                                    </div>
                                    <div class="form-row">
                                        <div class="form-col">
                                            <div class="form-group mb-0">
                            <label for="price" class="form-label">
                                <i class="fas fa-dollar-sign text-success me-2"></i>
                                                    Price <span class="text-danger">*</span>
                            </label>
                            <input type="number" class="form-control" id="price" name="price" 
                                   step="0.01" min="0.01" required>
                            <div class="invalid-feedback" id="priceError">Please enter a valid price (must be greater than 0).</div>
                        </div>
                                        </div>
                                        <div class="form-col">
                                            <div class="form-group mb-0">
                            <label for="stock" class="form-label">
                                <i class="fas fa-box text-success me-2"></i>
                                                    Stock Quantity <span class="text-danger">*</span>
                            </label>
                            <input type="number" class="form-control" id="stock" name="stock" 
                                   min="1" required pattern="^[1-9][0-9]*$">
                            <div class="invalid-feedback" id="stockError">Please enter a valid stock quantity (must be a positive whole number).</div>
                        </div>
                                        </div>
                                    </div>
                                    <div class="form-row-full">
                                        <div class="form-group mb-3">
                                            <label for="description" class="form-label">
                                                <i class="fas fa-align-left text-success me-2"></i>
                                                Description <span class="text-danger">*</span>
                                            </label>
                                            <textarea class="form-control" id="description" name="description" rows="5" 
                                                required pattern="^[A-Za-z\s\.,]+$"><?php echo isset($_POST['description']) ? htmlspecialchars($_POST['description']) : ''; ?></textarea>
                                            <div class="invalid-feedback" id="descriptionError">Please enter a valid description (only letters, spaces, and basic punctuation allowed).</div>
                                        </div>
                                    </div>
                                    <div class="form-row-full">
                        <div class="form-group mb-3">
                            <label for="plant_image" class="form-label">
                                <i class="fas fa-image text-success me-2"></i>
                                                Plant Image <span class="text-danger">*</span>
                            </label>
                            <input type="file" class="form-control" id="plant_image" name="plant_image" 
                                   accept="image/jpeg,image/jpg,image/png,image/webp" required>
                            <div class="error-message" id="fileError"></div>
                            <small class="text-muted">Allowed formats: JPG, JPEG, PNG, WEBP. Maximum size: 5MB</small>
                            <img id="imagePreview" class="preview-image mt-2" src="#" alt="Preview">
                                        </div>
                        </div>

                        <div class="text-center mt-4">
                            <button type="submit" class="btn btn-success btn-lg" id="submitBtn" disabled>
                                <i class="fas fa-plus-circle me-2"></i>
                                Add Plant
                            </button>
                        </div>
                    </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Live validation for plant name
        const plantName = document.getElementById('plant_name');
        const plantNameError = document.getElementById('plantNameError');
        
        plantName.addEventListener('input', function() {
            const nameRegex = /^[A-Za-z\s]+$/;
            if (!nameRegex.test(this.value)) {
                this.classList.add('is-invalid');
                this.classList.remove('is-valid');
                plantNameError.textContent = 'Only letters and spaces are allowed';
            } else if (this.value.length < 3) {
                this.classList.add('is-invalid');
                this.classList.remove('is-valid');
                plantNameError.textContent = 'Name must be at least 3 characters long';
            } else {
                this.classList.remove('is-invalid');
                this.classList.add('is-valid');
            }
            checkAllFields();
        });

        // Live validation for description
        const description = document.getElementById('description');
        const descriptionError = document.getElementById('descriptionError');
        
        description.addEventListener('input', function() {
            const descRegex = /^[A-Za-z\s\.,]+$/;
            if (!descRegex.test(this.value)) {
                this.classList.add('is-invalid');
                this.classList.remove('is-valid');
                descriptionError.textContent = 'Only letters, spaces, and basic punctuation are allowed';
            } else if (this.value.trim().length === 0) {
                this.classList.add('is-invalid');
                this.classList.remove('is-valid');
                descriptionError.textContent = 'Description is required';
            } else {
                this.classList.remove('is-invalid');
                this.classList.add('is-valid');
            }
            checkAllFields();
        });

        // Live validation for price
        const price = document.getElementById('price');
        const priceError = document.getElementById('priceError');
        
        price.addEventListener('input', function() {
            const value = parseFloat(this.value);
            if (isNaN(value) || value <= 0) {
                this.classList.add('is-invalid');
                this.classList.remove('is-valid');
                priceError.textContent = 'Price must be greater than 0';
            } else {
                this.classList.remove('is-invalid');
                this.classList.add('is-valid');
            }
            checkAllFields();
        });

        // Live validation for stock
        const stock = document.getElementById('stock');
        const stockError = document.getElementById('stockError');
        
        stock.addEventListener('input', function() {
            const value = parseInt(this.value);
            if (isNaN(value) || value < 1 || !Number.isInteger(value)) {
                this.classList.add('is-invalid');
                this.classList.remove('is-valid');
                stockError.textContent = 'Stock must be a positive whole number';
            } else {
                this.classList.remove('is-invalid');
                this.classList.add('is-valid');
            }
            checkAllFields();
        });

        // Image preview and validation
        const fileInput = document.getElementById('plant_image');
        const fileError = document.getElementById('fileError');
        const preview = document.getElementById('imagePreview');

        fileInput.addEventListener('change', function(e) {
            const file = e.target.files[0];
            const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
            
            // Reset previous states
            fileError.style.display = 'none';
            fileInput.classList.remove('is-valid', 'is-invalid');
            preview.style.display = 'none';
            
            if (file) {
                // Check file type
                if (!allowedTypes.includes(file.type)) {
                    fileError.textContent = 'Only JPG, JPEG, PNG & WEBP files are allowed';
                    fileError.style.display = 'block';
                    fileInput.classList.add('is-invalid');
                    return;
                }

                // Check file size (5MB)
                if (file.size > 5 * 1024 * 1024) {
                    fileError.textContent = 'File size must be less than 5MB';
                    fileError.style.display = 'block';
                    fileInput.classList.add('is-invalid');
                    return;
                }

                // If all validations pass
                fileInput.classList.add('is-valid');
                
                // Show preview
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                }
                reader.readAsDataURL(file);
            }
            checkAllFields();
        });

        // Function to check if all fields are valid
        function checkAllFields() {
            const nameValid = plantName.classList.contains('is-valid');
            const descValid = description.classList.contains('is-valid');
            const categoryValid = document.getElementById('category_id').value !== '';
            const priceValid = price.classList.contains('is-valid');
            const stockValid = stock.classList.contains('is-valid');
            const imageValid = fileInput.classList.contains('is-valid');

            const submitBtn = document.getElementById('submitBtn');
            submitBtn.disabled = !(nameValid && descValid && categoryValid && priceValid && stockValid && imageValid);
        }

        // Add validation for category selection
        const category_id = document.getElementById('category_id');
        const categoryError = document.getElementById('categoryError');

        category_id.addEventListener('change', function() {
            if (this.value === '') {
                this.classList.add('is-invalid');
                this.classList.remove('is-valid');
            } else {
                this.classList.remove('is-invalid');
                this.classList.add('is-valid');
            }
            checkAllFields();
        });

        // Form validation
        (function () {
            'use strict'
            var forms = document.querySelectorAll('.needs-validation')
            Array.prototype.slice.call(forms)
                .forEach(function (form) {
                    form.addEventListener('submit', function (event) {
                        if (!form.checkValidity() || document.getElementById('submitBtn').disabled) {
                            event.preventDefault();
                            event.stopPropagation();
                            
                            // Show error messages for empty fields
                            Array.from(form.elements).forEach((element) => {
                                if (element.required && !element.value) {
                                    element.classList.add('is-invalid');
                                }
                            });
                        }
                        form.classList.add('was-validated');
                    }, false)
                })
        })()

        document.addEventListener('DOMContentLoaded', function() {
            const pruneLink = document.getElementById('pruneManagerLink');
            const pruneDropdown = document.getElementById('pruneDropdownMenu');

            if (pruneLink && pruneDropdown) {
                pruneLink.addEventListener('click', function(e) {
                    e.preventDefault();
                    pruneDropdown.classList.toggle('show');
                });

                // Optional: close dropdown when clicking outside
                document.addEventListener('click', function(e) {
                    if (!pruneLink.contains(e.target) && !pruneDropdown.contains(e.target)) {
                        pruneDropdown.classList.remove('show');
                    }
                });
            }

            // Project dropdown logic
            const projectParent = document.querySelector('.project-dropdown-parent');
            const projectLink = document.getElementById('projectManagerLink');
            const projectDropdown = document.getElementById('projectDropdownMenu');

            if (projectParent && projectLink && projectDropdown) {
                projectLink.addEventListener('click', function(e) {
                    e.preventDefault();
                    projectParent.classList.toggle('open');
                    projectDropdown.classList.toggle('show');
                });

                document.addEventListener('click', function(e) {
                    if (!projectParent.contains(e.target)) {
                        projectParent.classList.remove('open');
                        projectDropdown.classList.remove('show');
                    }
                });
            }
        });
    </script>
</body>
</html>