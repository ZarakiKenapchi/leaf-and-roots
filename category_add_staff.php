<?php
// Enable error reporting for development
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

if (!file_exists('database-connection.php')) {
    die('Error: database-connection.php not found.');
}
if (!file_exists('notifications.php')) {
    die('Error: notifications.php not found.');
}

include 'database-connection.php';
include 'notifications.php';

if (!isset($_SESSION['staff_id'])) {
    header("Location: login.php");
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
    $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif', 'image/webp'];
    $maxSize = 5 * 1024 * 1024; // 5MB
    if (!in_array($file['type'], $allowedTypes)) {
        return "Invalid file type. Only JPG, JPEG, PNG, GIF & WEBP files are allowed.";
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
        $target_dir = "Uploads/categories/";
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
                $staff_id = $_SESSION['staff_id'];
                $sql = "INSERT INTO categories (category_name, description, image_path, staff_id, created_at) 
                        VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("sssi", $category_name, $description, $image_name, $staff_id);
                if ($stmt->execute()) {
                    $_SESSION['success_message'] = "Category added successfully!";
                    header("Location: category_add_staff.php");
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
        header("Location: category_add_staff.php");
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Category - Leaf & Roots</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #8B5E3C;
            --secondary-color: #F5E9D4;
            --accent-color: #4A7043;
            --highlight-color: #E3A857;
        }
        html, body { height: 100%; margin: 0; padding: 0; overflow-x: hidden; }
        body { font-family: 'Nunito', sans-serif; background: var(--secondary-color); min-height: 100vh; margin: 0 !important; padding: 0 !important; }
        h1, h2, h3, h4, h5, h6, p { margin: 0; }
        .main-content {
            margin-left: 260px; /* Offset for sidebar */
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            background: var(--secondary-color);
            padding: 1rem 2rem 2rem 2rem;
        }
        .main-content > *:first-child { margin-top: 0 !important; }
        .main-content > *:last-child { margin-bottom: 0 !important; }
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
        /* Mobile responsiveness to mirror staffdashboard */
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 1rem;
                padding-top: 70px;
            }
            [data-aos] {
                opacity: 1 !important;
                transform: none !important;
            }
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
        .card { background: #fff; border-radius: 1rem; box-shadow: 5px 5px 15px rgba(0, 0, 0, 0.1), -5px -5px 15px rgba(255, 255, 255, 0.8); transition: transform 0.3s ease, box-shadow 0.3s ease; }
        .card:hover { transform: translateY(-3px); box-shadow: 8px 8px 20px rgba(0, 0, 0, 0.12), -8px -8px 20px rgba(255, 255, 255, 0.9); }
        .welcome-card { background: linear-gradient(135deg, var(--primary-color), var(--accent-color)); color: #fff; border-radius: 1rem; position: relative; overflow: hidden; }
        .welcome-card::before { content: ''; position: absolute; top: 0; left: 0; right: 0; bottom: 0; background: url('data:image/svg+xml,<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 100 100\"><path d=\"M20 20c2-2 5-2 7 0l5 5 5-5c2-2 5-2 7 0s2 5 0 7l-5 5 5 5c2 2 2 5 0 7s-5 2-7 0l-5-5-5 5c-2 2-5 2-7 0s-2-5 0-7l5-5-5-5c-2-2-2-5 0-7z\" fill=\"rgba(255,255,255,0.1)\"/></svg>'); background-size: 50px 50px; opacity: 0.15; }
        .icon-wrapper { width: 48px; height: 48px; border-radius: 0.75rem; display: flex; align-items: center; justify-content: center; background: var(--accent-color); transition: transform 0.3s ease; }
        .icon-wrapper i { font-size: 1.4rem; color: #fff; }
        .card:hover .icon-wrapper { transform: rotate(360deg); }
        .action-btn { transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); border-radius: 0.5rem; position: relative; overflow: hidden; }
        .action-btn:hover { background: #f5c16c !important; color: #fff; transform: scale(1.04) translateY(-2px); box-shadow: 0 6px 24px rgba(227, 168, 87, 0.25); }
        @keyframes pulse { 0% { box-shadow: 0 0 0 0 rgba(227, 168, 87, 0.7); } 70% { box-shadow: 0 0 0 10px rgba(227, 168, 87, 0); } 100% { box-shadow: 0 0 0 0 rgba(227, 168, 87, 0); } }
        .action-btn:active { animation: pulse 0.4s; transform: scale(0.97); }
        .form-group { margin-bottom: 1.5rem; }
        .form-label { font-weight: 600; color: var(--accent-color); margin-bottom: 0.5rem; display: block; }
        .form-control { width: 100%; padding: 0.75rem 1rem; border-radius: 0.5rem; border: 1px solid #ccc; font-size: 1rem; }
        .form-control:focus { outline: none; border-color: var(--primary-color); }
        .invalid-feedback { color: #dc3545; font-size: 0.95rem; margin-top: 0.25rem; }
        .preview-image { max-width: 180px; max-height: 120px; display: none; border-radius: 0.5rem; margin-top: 0.5rem; }
        .quick-actions-card { background: #fff !important; color: inherit !important; border: none; box-shadow: 5px 5px 15px rgba(0, 0, 0, 0.1), -5px -5px 15px rgba(255, 255, 255, 0.8); }
        .custom-btn {
            background: linear-gradient(90deg, #8B5E3C 60%, #E3A857 100%);
            color: #fff;
            font-weight: 700;
            padding: 0.85rem 2.5rem;
            border: none;
            border-radius: 0.7rem;
            font-size: 1.15rem;
            box-shadow: 0 4px 16px rgba(139, 94, 60, 0.10);
            transition: background 0.3s, box-shadow 0.3s, transform 0.2s;
            cursor: pointer;
            outline: none;
            letter-spacing: 0.03em;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        .custom-btn:hover, .custom-btn:focus {
            background: linear-gradient(90deg, #E3A857 60%, #8B5E3C 100%);
            box-shadow: 0 8px 24px rgba(227, 168, 87, 0.18);
            transform: translateY(-2px) scale(1.03);
            color: #fff;
        }
        .custom-notification {
            position: relative;
            padding-right: 2.5rem;
        }
        .close-notification {
            background: none;
            border: none;
            cursor: pointer;
            font-size: 1.5rem;
            line-height: 1;
            position: absolute;
            top: 0.5rem;
            right: 1rem;
            color: inherit;
        }
        .notification-container {
            position: fixed;
            top: 1.5rem;
            right: 1.5rem;
            z-index: 9999;
            min-width: 320px;
            max-width: 90vw;
        }
        .notification {
            background: #4A7043 !important;
            color: #fff !important;
            padding: 1rem;
            border-radius: 0.5rem;
            margin-bottom: 1rem;
            box-shadow: none;
        }
        .notification-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .close-notification {
            background: none;
            border: none;
            color: white;
            font-size: 1.5rem;
            cursor: pointer;
            padding: 0;
            margin-left: 1rem;
        }
    </style>
</head>
<body>
    <div class="loading-overlay">
        <div class="loading-spinner"></div>
    </div>
    <?php
    if (isset($_SESSION['success_message'])) {
        echo showNotification($_SESSION['success_message'], 'success');
        unset($_SESSION['success_message']);
    } elseif (isset($_SESSION['error_message'])) {
        echo showNotification($_SESSION['error_message'], 'error');
        unset($_SESSION['error_message']);
    }
    ?>
    <!-- Sidebar -->
    <?php include 'sidebar.php'; ?>
    <!-- Main Content -->
    <div class="main-content">
        <div class="welcome-card-wrapper mb-6 w-full max-w-2xl mx-auto">
            <div class="card welcome-card" data-aos="zoom-in">
                <div class="p-6 relative">
                    <h2 class="text-2xl font-bold tracking-tight">Add a New Category 🌿</h2>
                    <p class="text-gray-100">Create and manage your product categories</p>
                </div>
            </div>
        </div>
        <div class="card w-full max-w-2xl mx-auto" style="box-shadow: 5px 5px 15px rgba(0,0,0,0.1), -5px -5px 15px rgba(255,255,255,0.8);">
            <div class="p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-3">Category Details</h3>
                <form method="POST" action="" enctype="multipart/form-data" class="needs-validation" novalidate>
                    <div class="form-group">
                        <label for="category_name" class="form-label">
                            <i class="fas fa-tag text-success me-2"></i>
                            Category Name
                        </label>
                        <input type="text" class="form-control" id="category_name" name="category_name" required minlength="3" value="<?php echo isset($_POST['category_name']) ? htmlspecialchars($_POST['category_name']) : ''; ?>">
                        <div class="invalid-feedback" id="categoryNameError">Category name is required.</div>
                    </div>
                    <div class="form-group">
                        <label for="description" class="form-label">
                            <i class="fas fa-align-left text-success me-2"></i>
                            Description
                        </label>
                        <textarea class="form-control" id="description" name="description" rows="4" required></textarea>
                        <div class="invalid-feedback" id="descriptionError">Please enter a description.</div>
                    </div>
                    <div class="form-group">
                        <label for="category_image" class="form-label">
                            <i class="fas fa-image text-success me-2"></i>
                            Category Image <span class="text-danger">*</span>
                        </label>
                        <input type="file" class="form-control" id="category_image" name="category_image" accept="image/jpeg,image/jpg,image/png,image/webp" required>
                        <div class="invalid-feedback" id="fileError">Please select an image for the category.</div>
                        <small class="text-muted">Allowed formats: JPG, JPEG, PNG, WEBP. Maximum size: 5MB</small>
                        <img id="imagePreview" class="preview-image mt-2" src="#" alt="Preview">
                    </div>
                    <div class="text-center mt-4">
                        <button type="submit" class="custom-btn">
                            <i class="fas fa-plus-circle me-2"></i>
                            Add Category
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    window.addEventListener('DOMContentLoaded', function() {
        // Category Name Validation
        const categoryName = document.getElementById('category_name');
        const categoryNameError = document.getElementById('categoryNameError');
        categoryName.addEventListener('input', function() {
            const value = this.value.trim();
            const regex = /^[A-Za-z0-9 ]+$/;
            if (!value) {
                this.classList.remove('is-valid');
                this.classList.add('is-invalid');
                categoryNameError.textContent = 'Category name is required.';
                categoryNameError.style.display = 'block';
            } else if (!regex.test(value)) {
                this.classList.remove('is-valid');
                this.classList.add('is-invalid');
                categoryNameError.textContent = 'Only letters, numbers, and spaces are allowed.';
                categoryNameError.style.display = 'block';
            } else if (value.length < 3) {
                this.classList.remove('is-valid');
                this.classList.add('is-invalid');
                categoryNameError.textContent = 'Category name must be at least 3 characters long.';
                categoryNameError.style.display = 'block';
            } else {
                this.classList.remove('is-invalid');
                this.classList.add('is-valid');
                categoryNameError.style.display = 'none';
            }
        });

        // Description Validation
        const description = document.getElementById('description');
        const descriptionError = document.getElementById('descriptionError');
        description.addEventListener('input', function() {
            const value = this.value.trim();
            // Allow only letters, numbers, spaces, and basic punctuation
            const regex = /^[A-Za-z0-9 .,!?\-]+$/;
            if (!value) {
                this.classList.remove('is-valid');
                this.classList.add('is-invalid');
                descriptionError.textContent = 'Description is required.';
                descriptionError.style.display = 'block';
            } else if (!regex.test(value)) {
                this.classList.remove('is-valid');
                this.classList.add('is-invalid');
                descriptionError.textContent = 'Special characters are not allowed.';
                descriptionError.style.display = 'block';
            } else {
                this.classList.remove('is-invalid');
                this.classList.add('is-valid');
                descriptionError.style.display = 'none';
            }
        });

        // File Upload Validation
        const fileInput = document.getElementById('category_image');
        const fileError = document.getElementById('fileError');
        fileInput.addEventListener('change', function(e) {
            const file = e.target.files[0];
            const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
            if (!file) {
                fileInput.classList.remove('is-valid');
                fileInput.classList.add('is-invalid');
                fileError.textContent = 'Please select an image for the category.';
                fileError.style.display = 'block';
            } else if (!allowedTypes.includes(file.type)) {
                fileInput.classList.remove('is-valid');
                fileInput.classList.add('is-invalid');
                fileError.textContent = 'Only JPG, JPEG, PNG, WEBP files are allowed.';
                fileError.style.display = 'block';
            } else if (file.size > 5 * 1024 * 1024) {
                fileInput.classList.remove('is-valid');
                fileInput.classList.add('is-invalid');
                fileError.textContent = 'File size must be less than 5MB.';
                fileError.style.display = 'block';
            } else {
                fileInput.classList.remove('is-invalid');
                fileInput.classList.add('is-valid');
                fileError.style.display = 'none';
            }
        });

        const closeButtons = document.querySelectorAll('.close-notification');
        closeButtons.forEach(button => {
            button.addEventListener('click', function() {
                const notification = this.closest('.notification-container');
                if (notification) {
                    notification.remove();
                }
            });
        });

        var toastEl = document.querySelector('.toast');
        if (toastEl) {
            var toast = new bootstrap.Toast(toastEl, { delay: 4000 });
            toast.show();
        }
    });

    window.addEventListener('load', function() {
        const loadingOverlay = document.querySelector('.loading-overlay');
        loadingOverlay.style.opacity = '0';
        setTimeout(() => {
            loadingOverlay.style.display = 'none';
        }, 400);
    });
    </script>
</body>
</html>