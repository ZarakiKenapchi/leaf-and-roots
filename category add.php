<?php
// Enable error reporting for development
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_save_path(__DIR__ . '/sessions'); // Ensure session directory is writable
session_start();

// Check for included files
if (!file_exists('database-connection.php')) {
    die('Error: database-connection.php not found.');
}
if (!file_exists('notifications.php')) {
    die('Error: notifications.php not found.');
}

include 'database-connection.php';
// include 'notifications.php';

if (!isset($_SESSION['staff_id'])) 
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

// Add this after the session_start() and before the HTML
if (isset($_POST['check_category'])) {
    $category_name = sanitizeInput($_POST['category_name']);
    $check_sql = "SELECT category_name FROM categories WHERE category_name = ?";
    $stmt = $conn->prepare($check_sql);
    $stmt->bind_param("s", $category_name);
    $stmt->execute();
    $result = $stmt->get_result();
    
    echo json_encode(['exists' => $result->num_rows > 0]);
    exit();
}

// Function to sanitize input
function sanitizeInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

// Function to validate image
function validateImage($file) {
    $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif'];
    $maxSize = 5 * 1024 * 1024; // 5MB
    
    if (!in_array($file['type'], $allowedTypes)) {
        return "Invalid file type. Only JPG, JPEG, PNG & GIF files are allowed.";
    }
    
    if ($file['size'] > $maxSize) {
        return "File size must be less than 5MB.";
    }
    
    if (!getimagesize($file['tmp_name'])) {
        return "File is not a valid image.";
    }
    
    return true;
}

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $errors = [];
    
    // Validate and sanitize inputs
    $category_name = sanitizeInput($_POST['category_name']);
    $description = sanitizeInput($_POST['description']);
    
    // Validate category name
    if (empty($category_name)) {
        $errors[] = "Category name is required.";
    } elseif (strlen($category_name) < 3) {
        $errors[] = "Category name must be at least 3 characters long.";
    }
    
    // Validate description
    if (empty($description)) {
        $errors[] = "Description is required.";
    }
    
    // Check for duplicate category name
    $check_sql = "SELECT category_name FROM categories WHERE category_name = ?";
    $stmt = $conn->prepare($check_sql);
    $stmt->bind_param("s", $category_name);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $errors[] = "Category already exists.";
    }
    
    // Handle image upload
    if (isset($_FILES['category_image']) && $_FILES['category_image']['error'] == 0) {
        $imageValidation = validateImage($_FILES['category_image']);
        if ($imageValidation !== true) {
            $errors[] = $imageValidation;
        }
    } else {
        $errors[] = "Please select an image for the category.";
    }
    
    // If no errors, proceed with upload and database insertion
    if (empty($errors)) {
        $target_dir = "uploads/categories/";
        if (!file_exists($target_dir)) {
            if (!mkdir($target_dir, 0777, true)) {
                $errors[] = "Failed to create upload directory.";
            }
        }
        
        if (empty($errors)) {
            // Generate unique filename
            $image_name = time() . '_' . uniqid() . '_' . basename($_FILES["category_image"]["name"]);
            $target_file = $target_dir . $image_name;
            
            if (move_uploaded_file($_FILES["category_image"]["tmp_name"], $target_file)) {
                // Insert into database using prepared statement
                $sql = "INSERT INTO categories (category_name, description, image_path, created_at) 
                        VALUES (?, ?, ?, CURRENT_TIMESTAMP)";
                
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("sss", $category_name, $description, $image_name);
                
                if ($stmt->execute()) {
                    $_SESSION['success_message'] = "Category has been successfully added!";
                    header("Location: category_add.php");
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
        header("Location: category_add.php");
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
    <title>Add New Category - Leaf and Roots</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #8B5E3C; /* Earthy Brown */
            --secondary-color: #F5E9D4; /* Warm Cream */
            --accent-color: #4A7043; /* Olive Green */
            --highlight-color: #E3A857; /* Golden Amber */
        }
        html, body {
            height: 100%;
            margin: 0;
            padding: 0;
            overflow-x: hidden;
        }
        body {
            font-family: 'Nunito', sans-serif;
            background: var(--secondary-color);
            min-height: 100vh;
            margin: 0 !important;
            padding: 0 !important;
        }
        /* Reset margins for common elements */
        h1, h2, h3, h4, h5, h6, p {
            margin: 0;
        }
        .main-content {
            margin-left: 260px;
            padding: 1rem 2rem 2rem 2rem;
            min-height: 100vh;
            background: var(--secondary-color);
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
        }
        .main-content > *:first-child {
            margin-top: 0 !important;
        }
        .main-content > *:last-child {
            margin-bottom: 0 !important;
        }
        .welcome-card-wrapper {
            margin-top: 0 !important;
            padding-top: 0 !important;
        }
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: var(--primary-color);
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: opacity 0.4s ease;
        }
        .loading-spinner {
            width: 40px;
            height: 40px;
            border: 4px solid var(--secondary-color);
            border-top-color: var(--highlight-color);
            border-radius: 50%;
            animation: spin 0.7s linear infinite;
        }
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        .card {
            background: #fff;
            border-radius: 1rem;
            box-shadow: 5px 5px 15px rgba(0, 0, 0, 0.1), -5px -5px 15px rgba(255, 255, 255, 0.8);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        .card:hover {
            transform: translateY(-3px);
            box-shadow: 8px 8px 20px rgba(0, 0, 0, 0.12), -8px -8px 20px rgba(255, 255, 255, 0.9);
        }
        .welcome-card {
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            color: #fff;
            border-radius: 1rem;
            position: relative;
            overflow: hidden;
        }
        .welcome-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><path d="M20 20c2-2 5-2 7 0l5 5 5-5c2-2 5-2 7 0s2 5 0 7l-5 5 5 5c2 2 2 5 0 7s-5 2-7 0l-5-5-5 5c-2 2-5 2-7 0s-2-5 0-7l5-5-5-5c-2-2-2-5 0-7z" fill="rgba(255,255,255,0.1)"/></svg>');
            background-size: 50px 50px;
            opacity: 0.15;
        }
        .icon-wrapper {
            width: 48px;
            height: 48px;
            border-radius: 0.75rem;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--accent-color);
            transition: transform 0.3s ease;
        }
        .icon-wrapper i {
            font-size: 1.4rem;
            color: #fff;
        }
        .card:hover .icon-wrapper {
            transform: rotate(360deg);
        }
        .action-btn {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border-radius: 0.5rem;
            position: relative;
            overflow: hidden;
        }
        .action-btn:hover {
            background: #f5c16c !important;
            color: #fff;
            transform: scale(1.04) translateY(-2px);
            box-shadow: 0 6px 24px rgba(227, 168, 87, 0.25);
        }
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(227, 168, 87, 0.7); }
            70% { box-shadow: 0 0 0 10px rgba(227, 168, 87, 0); }
            100% { box-shadow: 0 0 0 0 rgba(227, 168, 87, 0); }
        }
        .action-btn:active {
            animation: pulse 0.4s;
            transform: scale(0.97);
        }
        .activity-item {
            border-radius: 0.5rem;
            padding: 0.75rem;
            transition: all 0.3s ease;
        }
        .activity-item:hover {
            background: var(--secondary-color);
            transform: translateX(3px);
        }
        .badge {
            padding: 0.3rem 0.6rem;
            border-radius: 0.75rem;
            font-size: 0.75rem;
            font-weight: 600;
        }
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 1rem;
            }
        }
        .quick-actions-card {
            background: #fff !important;
            color: inherit !important;
            border: none;
            box-shadow: 5px 5px 15px rgba(0, 0, 0, 0.1), -5px -5px 15px rgba(255, 255, 255, 0.8);
        }
    </style>
</head>
<body>
    <!-- Loading Overlay -->
    <div class="loading-overlay">
        <div class="loading-spinner"></div>
    </div>

    <!-- Sidebar -->
    <?php include 'sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Welcome Card -->
        <div class="welcome-card-wrapper mb-6">
            <div class="card welcome-card" data-aos="zoom-in">
                <div class="p-6 relative">
                    <h2 class="text-2xl font-bold tracking-tight">Add a New Category 🌿</h2>
                    <p class="text-gray-100">Create and manage your product categories</p>
                </div>
            </div>
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div class="lg:col-span-2">
                <div class="card" data-aos="fade-left">
                    <div class="p-6">
                        <h3 class="text-lg font-semibold text-gray-800 mb-3">Category Details</h3>
                        <form method="POST" action="" enctype="multipart/form-data" class="needs-validation" novalidate>
                            <div class="form-group mb-3">
                                <label for="category_name" class="form-label">
                                    <i class="fas fa-tag text-success me-2"></i>
                                    Category Name
                                </label>
                                <input type="text" class="form-control" id="category_name" name="category_name" required minlength="3" value="<?php echo isset($_POST['category_name']) ? htmlspecialchars($_POST['category_name']) : ''; ?>">
                                <div id="categoryNameError" class="invalid-feedback">Please enter a valid category name (minimum 3 characters).</div>
                            </div>
                            <div class="form-group mb-3">
                                <label for="description" class="form-label">
                                    <i class="fas fa-align-left text-success me-2"></i>
                                    Description
                                </label>
                                <textarea class="form-control" id="description" name="description" rows="4" required><?php echo isset($_POST['description']) ? htmlspecialchars($_POST['description']) : ''; ?></textarea>
                                <div id="descriptionError" class="invalid-feedback">Please enter a description.</div>
                            </div>
                            <div class="form-group mb-3">
                                <label for="category_image" class="form-label">
                                    <i class="fas fa-image text-success me-2"></i>
                                    Category Image <span class="text-danger">*</span>
                                </label>
                                <input type="file" class="form-control" id="category_image" name="category_image" accept="image/jpeg,image/jpg,image/png,image/webp" required>
                                <div class="error-message" id="fileError"></div>
                                <small class="text-muted">Allowed formats: JPG, JPEG, PNG, WEBP. Maximum size: 5MB</small>
                                <img id="imagePreview" class="preview-image mt-2" src="#" alt="Preview">
                            </div>
                            <div class="text-center mt-4">
                                <button type="submit" class="btn btn-success btn-lg">
                                    <i class="fas fa-plus-circle me-2"></i>
                                    Add Category
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <div class="card quick-actions-card" data-aos="fade-right">
                <div class="p-6">
                    <h3 class="text-lg font-semibold mb-3" style="color:var(--accent-color);">Quick Actions</h3>
                    <div class="space-y-2">
                        <a href="staff_dashboard.php" class="action-btn block w-full px-4 py-2 text-white text-center" style="background: var(--accent-color);">Back to Dashboard</a>
                        <a href="category_add.php" class="action-btn block w-full px-4 py-2 text-white text-center" style="background: var(--highlight-color);">Add Category</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <script>
        AOS.init({
            duration: 500,
            easing: 'ease-in-out',
            once: true,
            offset: 0
        });

        window.addEventListener('load', function() {
            const loadingOverlay = document.querySelector('.loading-overlay');
            loadingOverlay.style.opacity = '0';
            setTimeout(() => {
                loadingOverlay.style.display = 'none';
            }, 400);

            // Hamburger menu toggle for mobile
            const hamburger = document.querySelector('.hamburger');
            const sidebarNav = document.querySelector('.sidebar-nav');
            if (hamburger && sidebarNav) {
                hamburger.addEventListener('click', () => {
                    sidebarNav.classList.toggle('active');
                });
            }
        });

        // Live validation for category name
        const categoryName = document.getElementById('category_name');
        const categoryNameError = document.getElementById('categoryNameError');
        let validationTimeout;
        
        categoryName.addEventListener('input', function() {
            clearTimeout(validationTimeout);
            const nameRegex = /^[A-Za-z0-9\s]+$/;
            
            // Reset states
            this.classList.remove('is-valid', 'is-invalid');
            
            if (!this.value.trim()) {
                this.classList.add('is-invalid');
                categoryNameError.textContent = 'Category name is required';
                return;
            }
            
            if (!nameRegex.test(this.value)) {
                this.classList.add('is-invalid');
                categoryNameError.textContent = 'Only letters, numbers, and spaces are allowed';
                return;
            }
            
            if (this.value.length < 3) {
                this.classList.add('is-invalid');
                categoryNameError.textContent = 'Name must be at least 3 characters long';
                return;
            }
            
            // Add debounce to prevent too many requests
            validationTimeout = setTimeout(() => {
                // Check if category exists in database
                fetch('category_add.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'check_category=1&category_name=' + encodeURIComponent(this.value)
                })
                .then(response => response.json())
                .then(data => {
                    if (data.exists) {
                        this.classList.add('is-invalid');
                        this.classList.remove('is-valid');
                        categoryNameError.textContent = 'Category already exists';
                    } else {
                        this.classList.remove('is-invalid');
                        this.classList.add('is-valid');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                });
            }, 500); // 500ms delay
        });

        // Live validation for description
        const description = document.getElementById('description');
        const descriptionError = document.getElementById('descriptionError');
        
        description.addEventListener('input', function() {
            const descRegex = /^[A-Za-z0-9\s\.,!?-]+$/;
            if (!descRegex.test(this.value)) {
                this.classList.add('is-invalid');
                this.classList.remove('is-valid');
                descriptionError.textContent = 'Only letters, numbers, spaces, and basic punctuation (.,!?-) are allowed';
            } else if (this.value.trim().length === 0) {
                this.classList.add('is-invalid');
                this.classList.remove('is-valid');
                descriptionError.textContent = 'Description is required';
            } else {
                this.classList.remove('is-invalid');
                this.classList.add('is-valid');
            }
        });

        // Image preview and validation
        const fileInput = document.getElementById('category_image');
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
        });

        // Form validation
        (function () {
            'use strict'
            var forms = document.querySelectorAll('.needs-validation')
            Array.prototype.slice.call(forms)
                .forEach(function (form) {
                    form.addEventListener('submit', function (event) {
                        if (!form.checkValidity()) {
                            event.preventDefault()
                            event.stopPropagation()
                        }
                        form.classList.add('was-validated')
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