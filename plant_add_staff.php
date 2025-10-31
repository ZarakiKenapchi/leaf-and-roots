<?php
// Enable error reporting for development
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
include 'database-connection.php';
include 'notifications.php';

// Staff session validation
if (!isset($_SESSION['staff_id'])) {
    header("Location: login.php");
    exit();
}

// Fetch categories for dropdown
$categories = [];
$category_sql = "SELECT id, category_name FROM categories WHERE status = 'active' ORDER BY category_name ASC";
$category_result = $conn->query($category_sql);
if ($category_result) {
    while ($row = $category_result->fetch_assoc()) {
        $categories[] = $row;
    }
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
    $plant_name = trim($_POST['plant_name']);
    $description = trim($_POST['description']);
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
            $image_name = time() . '_' . uniqid() . '_' . basename($_FILES["plant_image"]["name"]);
            $target_file = $target_dir . $image_name;
            if (move_uploaded_file($_FILES["plant_image"]["tmp_name"], $target_file)) {
                $staff_id = $_SESSION['staff_id'];
                $sql = "INSERT INTO plants (plant_name, description, category_id, price, stock, image_path, staff_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("ssidssi", $plant_name, $description, $category_id, $price, $stock, $image_name, $staff_id);
                if ($stmt->execute()) {
                    $_SESSION['success_message'] = "Plant has been added successfully!";
                    header("Location: plant_add_staff.php");
                    exit();
                } else {
                    $errors[] = "Database error: " . $stmt->error;
                    unlink($target_file);
                }
                $stmt->close();
            } else {
                $errors[] = "Sorry, there was an error uploading your file.";
            }
        }
    }
    if (!empty($errors)) {
        $_SESSION['error_message'] = implode("<br>", $errors);
        header("Location: plant_add_staff.php");
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Plant - Leaf & Roots</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #8B5E3C;
            --secondary-color: #F5E9D4;
            --accent-color: #4A7043;
            --highlight-color: #E3A857;
            --error-color: #dc3545;
        }
        html, body { height: 100%; margin: 0; padding: 0; overflow-x: hidden; }
        body { font-family: 'Nunito', sans-serif; background: var(--secondary-color); min-height: 100vh; margin: 0 !important; padding: 0 !important; }
        h1, h2, h3, h4, h5, h6, p { margin: 0; }
        .main-content {
            margin-left: 260px;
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
        @keyframes spin { to { transform: rotate(360deg); } }
        .card { background: #fff; border-radius: 1rem; box-shadow: 5px 5px 15px rgba(0, 0, 0, 0.1), -5px -5px 15px rgba(255, 255, 255, 0.8); transition: transform 0.3s ease, box-shadow 0.3s ease; }
        .card:hover { transform: translateY(-3px); box-shadow: 8px 8px 20px rgba(0, 0, 0, 0.12), -8px -8px 20px rgba(255, 255, 255, 0.9); }
        .welcome-card { background: linear-gradient(135deg, var(--primary-color), var(--accent-color)); color: #fff; border-radius: 1rem; position: relative; overflow: hidden; }
        .welcome-card::before { content: ''; position: absolute; top: 0; left: 0; right: 0; bottom: 0; background: url('data:image/svg+xml,<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 100 100\"><path d=\"M20 20c2-2 5-2 7 0l5 5 5-5c2-2 5-2 7 0s2 5 0 7l-5 5 5 5c2 2 2 5 0 7s-5 2-7 0l-5-5-5 5c-2 2-5 2-7 0s-2-5 0-7l5-5-5-5c-2-2-2-5 0-7z\" fill=\"rgba(255,255,255,0.1)\"/></svg>'); background-size: 50px 50px; opacity: 0.15; }
        .form-group { margin-bottom: 1.5rem; }
        .form-label { font-weight: 600; color: var(--accent-color); margin-bottom: 0.5rem; display: block; }
        .form-control { width: 100%; padding: 0.75rem 1rem; border-radius: 0.5rem; border: 1px solid #ccc; font-size: 1rem; }
        .form-control:focus { outline: none; border-color: var(--primary-color); }
        .invalid-feedback { color: #dc3545; font-size: 0.95rem; margin-top: 0.25rem; }
        .preview-image { max-width: 180px; max-height: 120px; display: none; border-radius: 0.5rem; margin-top: 0.5rem; }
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
        
        /* Validation Error Styles */
        .error-message {
            color: var(--error-color);
            font-size: 0.875rem;
            margin-top: 0.25rem;
            display: none;
        }
        
        .form-control.is-invalid {
            border-color: var(--error-color);
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 12' width='12' height='12' fill='none' stroke='%23dc3545'%3e%3ccircle cx='6' cy='6' r='4.5'/%3e%3cpath stroke-linejoin='round' d='M5.8 3.6h.4L6 6.5z'/%3e%3ccircle cx='6' cy='8.2' r='.6' fill='%23dc3545' stroke='none'/%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right calc(0.375em + 0.1875rem) center;
            background-size: calc(0.75em + 0.375rem) calc(0.75em + 0.375rem);
        }

        .form-control.is-invalid:focus {
            border-color: var(--error-color);
            box-shadow: 0 0 0 0.25rem rgba(220, 53, 69, 0.25);
        }

        /* Override Bootstrap's default styles */
        .text-danger {
            color: var(--error-color) !important;
        }

        /* Notification Styles */
        .custom-notification {
            position: relative;
            padding-right: 2.5rem;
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
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            animation: slideIn 0.5s ease-out;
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
            opacity: 0.8;
            transition: opacity 0.2s;
        }
        .close-notification:hover {
            opacity: 1;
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
    </style>
</head>
<body>
    <div class="loading-overlay">
        <div class="loading-spinner"></div>
    </div>
    <?php include 'sidebar.php'; ?>
    <?php
    if (isset($_SESSION['success_message'])) {
        echo showNotification($_SESSION['success_message'], 'success');
        unset($_SESSION['success_message']);
    } elseif (isset($_SESSION['error_message'])) {
        echo showNotification($_SESSION['error_message'], 'error');
        unset($_SESSION['error_message']);
    }
    ?>
    <div class="main-content">
        <div class="welcome-card-wrapper mb-6 w-full max-w-2xl mx-auto">
            <div class="card welcome-card" data-aos="zoom-in">
                <div class="p-6 relative">
                    <h2 class="text-2xl font-bold tracking-tight">Add a New Plant 🌱</h2>
                    <p class="text-gray-100">Create and manage your plants</p>
                </div>
            </div>
        </div>
        <div class="card w-full max-w-2xl mx-auto" style="box-shadow: 5px 5px 15px rgba(0,0,0,0.1), -5px -5px 15px rgba(255,255,255,0.8);">
            <div class="p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-3">Plant Details</h3>
                <form method="POST" action="" enctype="multipart/form-data" class="needs-validation" novalidate>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-leaf text-success me-2"></i> Plant Name <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control" id="plant_name" name="plant_name" required>
                            <div class="error-message" id="plantNameError"></div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-tag text-success me-2"></i> Category <span class="text-danger">*</span>
                            </label>
                            <select class="form-control" id="category_id" name="category_id" required>
                                <option value="">Select a category</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?php echo $category['id']; ?>"><?php echo htmlspecialchars($category['category_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="error-message" id="categoryError"></div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-dollar-sign text-success me-2"></i> Price <span class="text-danger">*</span>
                            </label>
                            <input type="number" class="form-control" id="price" name="price" step="0.01" min="0.01" required>
                            <div class="error-message" id="priceError"></div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-box text-success me-2"></i> Stock Quantity <span class="text-danger">*</span>
                            </label>
                            <input type="number" class="form-control" id="stock" name="stock" min="0" required>
                            <div class="error-message" id="stockError"></div>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-align-left text-success me-2"></i> Description <span class="text-danger">*</span>
                        </label>
                        <textarea class="form-control" id="description" name="description" rows="4" required></textarea>
                        <div class="error-message" id="descriptionError"></div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-image text-success me-2"></i> Plant Image <span class="text-danger">*</span>
                        </label>
                        <input type="file" class="form-control" id="plant_image" name="plant_image" accept="image/jpeg,image/jpg,image/png,image/webp" required>
                        <div class="error-message" id="fileError"></div>
                        <small class="text-muted d-block mt-1">Allowed formats: JPG, JPEG, PNG, WEBP. Maximum size: 5MB</small>
                        <img id="imagePreview" class="preview-image mt-2" src="#" alt="Preview">
                    </div>
                    
                    <div class="text-center mt-4">
                        <button type="submit" class="custom-btn">
                            <i class="fas fa-plus-circle me-2"></i> Add Plant
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        window.addEventListener('load', function() {
            const loadingOverlay = document.querySelector('.loading-overlay');
            loadingOverlay.style.opacity = '0';
            setTimeout(() => {
                loadingOverlay.style.display = 'none';
            }, 400);
        });

        // Live validation for plant name
        const plantName = document.getElementById('plant_name');
        const plantNameError = document.getElementById('plantNameError');
        
        plantName.addEventListener('input', function() {
            const nameRegex = /^[A-Za-z\s]+$/;
            if (!nameRegex.test(this.value)) {
                this.classList.add('is-invalid');
                plantNameError.style.display = 'block';
                plantNameError.textContent = 'Only letters and spaces are allowed.';
            } else if (this.value.length < 3) {
                this.classList.add('is-invalid');
                plantNameError.style.display = 'block';
                plantNameError.textContent = 'Name must be at least 3 characters long.';
            } else {
                this.classList.remove('is-invalid');
                plantNameError.style.display = 'none';
                this.classList.add('is-valid');
            }
        });

        // Live validation for description
        const description = document.getElementById('description');
        const descriptionError = document.getElementById('descriptionError');
        
        description.addEventListener('input', function() {
            const descRegex = /^[A-Za-z\s\.,]+$/;
            if (!descRegex.test(this.value)) {
                this.classList.add('is-invalid');
                descriptionError.style.display = 'block';
                descriptionError.textContent = 'Only letters, spaces, and basic punctuation are allowed.';
            } else if (this.value.trim().length === 0) {
                this.classList.add('is-invalid');
                descriptionError.style.display = 'block';
                descriptionError.textContent = 'Description is required.';
            } else {
                this.classList.remove('is-invalid');
                descriptionError.style.display = 'none';
                this.classList.add('is-valid');
            }
        });

        // Live validation for price
        const price = document.getElementById('price');
        const priceError = document.getElementById('priceError');
        
        price.addEventListener('input', function() {
            const value = parseFloat(this.value);
            if (isNaN(value) || value <= 0) {
                this.classList.add('is-invalid');
                priceError.style.display = 'block';
                priceError.textContent = 'Price must be greater than 0.';
            } else {
                this.classList.remove('is-invalid');
                priceError.style.display = 'none';
                this.classList.add('is-valid');
            }
        });

        // Live validation for stock
        const stock = document.getElementById('stock');
        const stockError = document.getElementById('stockError');
        
        stock.addEventListener('input', function() {
            const value = parseInt(this.value);
            if (isNaN(value) || value < 0 || !Number.isInteger(value)) {
                this.classList.add('is-invalid');
                stockError.style.display = 'block';
                stockError.textContent = 'Stock must be a positive whole number.';
            } else {
                this.classList.remove('is-invalid');
                stockError.style.display = 'none';
                this.classList.add('is-valid');
            }
        });

        // Category validation
        const category = document.getElementById('category_id');
        const categoryError = document.getElementById('categoryError');
        
        category.addEventListener('change', function() {
            if (this.value === '') {
                this.classList.add('is-invalid');
                categoryError.style.display = 'block';
                categoryError.textContent = 'Please select a category.';
            } else {
                this.classList.remove('is-invalid');
                categoryError.style.display = 'none';
                this.classList.add('is-valid');
            }
        });

        // Image validation and preview
        const fileInput = document.getElementById('plant_image');
        const fileError = document.getElementById('fileError');
        const preview = document.getElementById('imagePreview');

        fileInput.addEventListener('change', function(e) {
            const file = e.target.files[0];
            const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
            
            preview.style.display = 'none';
            fileError.style.display = 'none';
            this.classList.remove('is-invalid');
            
            if (file) {
                if (!allowedTypes.includes(file.type)) {
                    this.classList.add('is-invalid');
                    fileError.style.display = 'block';
                    fileError.textContent = 'Only JPG, JPEG, PNG & WEBP files are allowed.';
                    return;
                }

                if (file.size > 5 * 1024 * 1024) {
                    this.classList.add('is-invalid');
                    fileError.style.display = 'block';
                    fileError.textContent = 'File size must be less than 5MB.';
                    return;
                }

                this.classList.add('is-valid');
                
                // Show preview
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                }
                reader.readAsDataURL(file);
            }
        });

        // Form submission
        document.querySelector('form').addEventListener('submit', function(event) {
            event.preventDefault();
            
            let isValid = true;
            const requiredFields = this.querySelectorAll('[required]');
            
            requiredFields.forEach(field => {
                if (!field.value) {
                    const errorElement = document.getElementById(field.id + 'Error');
                    if (errorElement) {
                        field.classList.add('is-invalid');
                        errorElement.style.display = 'block';
                        errorElement.textContent = `Please ${field.tagName === 'SELECT' ? 'select a' : 'enter'} ${field.name}.`;
                    }
                    isValid = false;
                }
            });
            
            if (isValid) {
                this.submit();
            }
        });

        // Handle notification close buttons
        document.addEventListener('DOMContentLoaded', function() {
            const closeButtons = document.querySelectorAll('.close-notification');
            closeButtons.forEach(button => {
                button.addEventListener('click', function() {
                    const notification = this.closest('.notification-container');
                    if (notification) {
                        notification.style.animation = 'slideOut 0.5s ease-in forwards';
                        setTimeout(() => {
                            notification.remove();
                        }, 500);
                    }
                });
            });

            // Auto-hide notifications after 5 seconds
            const notifications = document.querySelectorAll('.notification-container');
            notifications.forEach(notification => {
                setTimeout(() => {
                    if (notification) {
                        notification.style.animation = 'slideOut 0.5s ease-in forwards';
                        setTimeout(() => {
                            notification.remove();
                        }, 500);
                    }
                }, 5000);
            });
        });

        // Add slideOut animation
        const style = document.createElement('style');
        style.textContent = `
            @keyframes slideOut {
                from {
                    transform: translateX(0);
                    opacity: 1;
                }
                to {
                    transform: translateX(100%);
                    opacity: 0;
                }
            }
        `;
        document.head.appendChild(style);
    </script>
</body>
</html>
