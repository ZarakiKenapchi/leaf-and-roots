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

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $errors = [];
    
    // Validate and sanitize inputs
    $title = trim($_POST['title']);
    $content = trim($_POST['content']);
    $owner_name = trim($_POST['owner_name']);
    $contact_number = trim($_POST['contact_number']);
    $location = trim($_POST['location']);
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $estimated_budget = $_POST['estimated_budget'];
    $actual_budget = $_POST['actual_budget'];
    $budget_notes = trim($_POST['budget_notes']);
    $category = $_POST['category'];
    $tags = trim($_POST['tags']);
    $featured = isset($_POST['featured']) ? 1 : 0;
    
    // Validation patterns
    $title_pattern = '/^[a-zA-Z\s]+$/';
    $owner_name_pattern = '/^[a-zA-Z\s]+$/';
    $contact_number_pattern = '/^[6-9]\d{9}$/';
    $location_pattern = '/^[a-zA-Z\s]+$/';
    $budget_notes_pattern = '/^[a-zA-Z0-9\s]+$/';
    $content_pattern = '/^[a-zA-Z0-9\s.,!?-]+$/';
    
    // Validate title
    if (empty($title)) {
        $errors[] = "Project title is required.";
    } elseif (!preg_match($title_pattern, $title)) {
        $errors[] = "Project title should only contain letters and spaces.";
    }
    
    // Validate content
    if (empty($content)) {
        $errors[] = "Project description is required.";
    } elseif (!preg_match($content_pattern, $content)) {
        $errors[] = "Project description cannot contain special characters.";
    }
    
    // Client Information optional: validate only provided fields; if all empty, fill placeholders
    $has_any_client_field = (!empty($owner_name) || !empty($contact_number) || !empty($location));
    if ($has_any_client_field) {
        if (!empty($owner_name) && !preg_match($owner_name_pattern, $owner_name)) {
            $errors[] = "Owner name should only contain letters and spaces.";
        }
        if (!empty($contact_number)) {
            if (!preg_match($contact_number_pattern, $contact_number)) {
                $errors[] = "Contact number must be 10 digits starting with 6,7,8,9.";
            } elseif (count(array_unique(str_split($contact_number))) === 1) {
                $errors[] = "All digits cannot be the same.";
            }
        }
        if (!empty($location) && !preg_match($location_pattern, $location)) {
            $errors[] = "Location should only contain letters and spaces.";
        }
        // For any client fields left empty, store 'N/A' to satisfy NOT NULL constraints
        if (empty($owner_name)) { $owner_name = 'N/A'; }
        if (empty($contact_number)) { $contact_number = 'N/A'; }
        if (empty($location)) { $location = 'N/A'; }
    } else {
        $owner_name = 'N/A';
        $contact_number = 'N/A';
        $location = 'N/A';
    }
    
    // Validate dates
    if (empty($start_date)) {
        $errors[] = "Project start date is required.";
    }
    if (empty($end_date)) {
        $errors[] = "Project end date is required.";
    }
    if (!empty($start_date) && !empty($end_date) && new DateTime($end_date) < new DateTime($start_date)) {
        $errors[] = "End date must be after start date.";
    }
    
    // Validate budget
    if (empty($estimated_budget) || $estimated_budget <= 0) {
        $errors[] = "Estimated budget must be greater than 0.";
    }
    if (!empty($actual_budget) && $actual_budget <= 0) {
        $errors[] = "Actual budget must be greater than 0.";
    }
    
    // Validate category
    if (empty($category)) {
        $errors[] = "Please select a category.";
    }
    
    // If no errors, proceed with upload and database insertion
    if (empty($errors)) {
        $staff_id = $_SESSION['staff_id'];
        
        // First, check if projects table exists, if not create it
        $check_table = "SHOW TABLES LIKE 'projects'";
        $table_exists = $conn->query($check_table);
        
        if ($table_exists->num_rows == 0) {
            // Create projects table (without JSON fields)
            $create_table_sql = "CREATE TABLE projects (
                id INT AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(255) NOT NULL,
                content TEXT NOT NULL,
                owner_name VARCHAR(255) NOT NULL,
                contact_number VARCHAR(15) NOT NULL,
                location VARCHAR(255) NOT NULL,
                start_date DATE NOT NULL,
                end_date DATE NOT NULL,
                estimated_budget DECIMAL(10,2) NOT NULL,
                actual_budget DECIMAL(10,2) NULL,
                budget_notes TEXT NULL,
                category VARCHAR(100) NOT NULL,
                tags VARCHAR(255) NULL,
                featured TINYINT(1) DEFAULT 0,
                staff_id INT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (staff_id) REFERENCES tbl_staff(staff_id)
            )";
            
            if (!$conn->query($create_table_sql)) {
                $errors[] = "Failed to create projects table: " . $conn->error;
            }
        }
        
        // Check if project_images table exists
        $check_images_table = "SHOW TABLES LIKE 'project_images'";
        $images_table_exists = $conn->query($check_images_table);
        
        if ($images_table_exists->num_rows == 0) {
            // Create project_images table
            $create_images_table_sql = "CREATE TABLE project_images (
                id INT AUTO_INCREMENT PRIMARY KEY,
                project_id INT NOT NULL,
                image_path VARCHAR(255) NOT NULL,
                uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
            )";
            
            if (!$conn->query($create_images_table_sql)) {
                $errors[] = "Failed to create project_images table: " . $conn->error;
            }
        }
        
        // Check if project_videos table exists
        $check_videos_table = "SHOW TABLES LIKE 'project_videos'";
        $videos_table_exists = $conn->query($check_videos_table);
        
        if ($videos_table_exists->num_rows == 0) {
            // Create project_videos table
            $create_videos_table_sql = "CREATE TABLE project_videos (
                id INT AUTO_INCREMENT PRIMARY KEY,
                project_id INT NOT NULL,
                video_path VARCHAR(255) NOT NULL,
                uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
            )";
            
            if (!$conn->query($create_videos_table_sql)) {
                $errors[] = "Failed to create project_videos table: " . $conn->error;
            }
        }
        
        if (empty($errors)) {
            // Start transaction
            $conn->begin_transaction();
            
            try {
                // Prepare project data using the same approach as process_blog.php
                $project_title = $conn->real_escape_string($title);
                $project_content = $conn->real_escape_string($content);
                $project_owner_name = $conn->real_escape_string($owner_name);
                $project_contact_number = $conn->real_escape_string($contact_number);
                $project_location = $conn->real_escape_string($location);
                $project_start_date = $conn->real_escape_string($start_date);
                $project_end_date = $conn->real_escape_string($end_date);
                $project_estimated_budget = floatval($estimated_budget);
                $project_actual_budget = !empty($actual_budget) ? floatval($actual_budget) : null;
                $project_budget_notes = !empty($budget_notes) ? $conn->real_escape_string($budget_notes) : null;
                $project_category = $conn->real_escape_string($category);
                $project_tags = !empty($tags) ? $conn->real_escape_string($tags) : null;
                $project_featured = $featured;
                $project_staff_id = $_SESSION['staff_id'];

                // Insert project data (without staff_id first, like process_blog.php)
                $sql = "INSERT INTO projects (title, content, owner_name, contact_number, location, start_date, end_date, 
                        estimated_budget, actual_budget, budget_notes, category, tags, featured) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                
                $stmt = $conn->prepare($sql);
                
                // Debug: Count the parameters
                $param_count = substr_count($sql, '?');
                error_log("SQL placeholders: " . $param_count);
                error_log("Parameters: " . count([$project_title, $project_content, $project_owner_name, $project_contact_number, $project_location, 
                                               $project_start_date, $project_end_date, $project_estimated_budget, $project_actual_budget, $project_budget_notes, 
                                               $project_category, $project_tags, $project_featured]));
                
                $stmt->bind_param("sssssssddsssi", $project_title, $project_content, $project_owner_name, $project_contact_number, $project_location, 
                                 $project_start_date, $project_end_date, $project_estimated_budget, $project_actual_budget, $project_budget_notes, 
                                 $project_category, $project_tags, $project_featured);
                
                if (!$stmt->execute()) {
                    throw new Exception("Error inserting project: " . $stmt->error);
                }

                $project_id = $conn->insert_id;
                $stmt->close();
                
                // Now update the project with staff_id
                $update_sql = "UPDATE projects SET staff_id = ? WHERE id = ?";
                $update_stmt = $conn->prepare($update_sql);
                $update_stmt->bind_param("ii", $project_staff_id, $project_id);
                $update_stmt->execute();
                $update_stmt->close();
                
                // Handle image uploads
                $upload_dir = "uploads/images/";
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }

                for ($i = 1; $i <= 5; $i++) {
                    if (isset($_FILES["project_image_$i"]) && $_FILES["project_image_$i"]['error'] == 0) {
                        $file = $_FILES["project_image_$i"];
                        $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                        $new_filename = uniqid() . '.' . $file_extension;
                        $target_path = $upload_dir . $new_filename;

                        if (move_uploaded_file($file['tmp_name'], $target_path)) {
                            $sql = "INSERT INTO project_images (project_id, image_path) VALUES (?, ?)";
                            $stmt = $conn->prepare($sql);
                            $stmt->bind_param("is", $project_id, $target_path);
                            if (!$stmt->execute()) {
                                throw new Exception("Error inserting image: " . $stmt->error);
                            }
                        }
                    }
                }

                // Handle video uploads
                $upload_dir = "uploads/videos/";
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }

                if (isset($_FILES['project_videos'])) {
                    foreach ($_FILES['project_videos']['tmp_name'] as $key => $tmp_name) {
                        if ($_FILES['project_videos']['error'][$key] == 0) {
                            $file = $_FILES['project_videos'];
                            $file_extension = strtolower(pathinfo($file['name'][$key], PATHINFO_EXTENSION));
                            $new_filename = uniqid() . '.' . $file_extension;
                            $target_path = $upload_dir . $new_filename;

                            if (move_uploaded_file($tmp_name, $target_path)) {
                                $sql = "INSERT INTO project_videos (project_id, video_path) VALUES (?, ?)";
                                $stmt = $conn->prepare($sql);
                                $stmt->bind_param("is", $project_id, $target_path);
                                if (!$stmt->execute()) {
                                    throw new Exception("Error inserting video: " . $stmt->error);
                                }
                            }
                        }
                    }
                }
                
                // Commit transaction
                $conn->commit();
                
                $_SESSION['success_message'] = "Project has been added successfully!";
                header("Location: blog_add_staff.php");
                exit();
                
            } catch (Exception $e) {
                // Rollback transaction on error
                $conn->rollback();
                $errors[] = $e->getMessage();
            }
        }
    }
    
    if (!empty($errors)) {
        $_SESSION['error_message'] = implode("<br>", $errors);
        header("Location: blog_add_staff.php");
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Project - Leaf & Roots</title>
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
            /* Stack footer action buttons neatly on mobile */
            .text-center.mt-6 {
                display: grid;
                grid-template-columns: 1fr;
                gap: 0.75rem;
                text-align: center;
            }
            .text-center.mt-6 .custom-btn {
                width: 100%;
                margin-right: 0 !important;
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
        
        /* Form specific styles */
        .form-section {
            background: #fff;
            border-radius: 1rem;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }
        .section-header {
            border-bottom: 2px solid var(--secondary-color);
            padding-bottom: 0.5rem;
            margin-bottom: 1.5rem;
        }
        .section-header h5 {
            color: var(--accent-color);
            font-weight: 600;
            margin: 0;
        }
        .image-preview-item, .video-preview-item {
            border: 2px dashed var(--secondary-color);
            border-radius: 0.5rem;
            padding: 0.5rem;
            margin-top: 0.5rem;
        }
        .content-textarea {
            min-height: 200px;
            resize: vertical;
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
        <div class="welcome-card-wrapper mb-6 w-full max-w-6xl mx-auto">
            <div class="card welcome-card" data-aos="zoom-in">
                <div class="p-6 relative">
                    <h2 class="text-2xl font-bold tracking-tight">Add a New Project 📝</h2>
                    <p class="text-gray-100">Create and manage your projects</p>
                </div>
            </div>
        </div>
        
        <div class="w-full max-w-6xl mx-auto">
            <form method="POST" action="" enctype="multipart/form-data" class="needs-validation" novalidate>
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <!-- Main Content Column -->
                    <div class="lg:col-span-2">
                        <div class="form-section">
                            <div class="section-header">
                                <h5><i class="fas fa-info-circle me-2"></i>Project Details</h5>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">
                                    <i class="fas fa-heading text-success me-2"></i>Project Title <span class="text-danger">*</span>
                                </label>
                                <input type="text" class="form-control" id="title" name="title" required>
                                <div class="error-message" id="titleError"></div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">
                                    <i class="fas fa-align-left text-success me-2"></i>Project Description <span class="text-danger">*</span>
                                </label>
                                <textarea class="form-control content-textarea" id="content" name="content" required></textarea>
                                <div class="error-message" id="contentError"></div>
                            </div>
                        </div>

                        <div class="form-section">
                            <div class="section-header">
                                <h5><i class="fas fa-images me-2"></i>Media Gallery</h5>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Project Images</label>
                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                                    <div>
                                        <input type="file" class="form-control" id="project_image_1" name="project_image_1" accept="image/*">
                                        <div id="image_preview_1" class="image-preview-item"></div>
                                    </div>
                                    <div>
                                        <input type="file" class="form-control" id="project_image_2" name="project_image_2" accept="image/*">
                                        <div id="image_preview_2" class="image-preview-item"></div>
                                    </div>
                                    <div>
                                        <input type="file" class="form-control" id="project_image_3" name="project_image_3" accept="image/*">
                                        <div id="image_preview_3" class="image-preview-item"></div>
                                    </div>
                                    <div>
                                        <input type="file" class="form-control" id="project_image_4" name="project_image_4" accept="image/*">
                                        <div id="image_preview_4" class="image-preview-item"></div>
                                    </div>
                                    <div>
                                        <input type="file" class="form-control" id="project_image_5" name="project_image_5" accept="image/*">
                                        <div id="image_preview_5" class="image-preview-item"></div>
                                    </div>
                                </div>
                                <small class="text-muted">You can upload up to 5 images. Recommended size: 1200x800 pixels</small>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Project Videos</label>
                                <input type="file" class="form-control" id="project_videos" name="project_videos[]" accept="video/*" multiple>
                                <small class="text-muted">You can select multiple videos. Maximum size: 100MB per video</small>
                                <div id="video_preview" class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-3"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Sidebar Column -->
                    <div class="lg:col-span-1">
            <div class="form-section">
                <div class="section-header">
                    <h5><i class="fas fa-user me-2"></i>Client Information</h5>
                </div>
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-user text-success me-2"></i>Owner's Name
                    </label>
                    <input type="text" class="form-control" id="owner_name" name="owner_name">
                    <div class="error-message" id="ownerNameError"></div>
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-phone text-success me-2"></i>Contact Number
                    </label>
                    <input type="tel" class="form-control" id="contact_number" name="contact_number">
                    <div class="error-message" id="contactNumberError"></div>
                </div>

                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-map-marker-alt text-success me-2"></i>Project Location
                    </label>
                    <input type="text" class="form-control" id="location" name="location">
                    <div class="error-message" id="locationError"></div>
                </div>

                            <div class="form-group">
                                <label class="form-label">
                                    <i class="fas fa-calendar text-success me-2"></i>Project Start Date <span class="text-danger">*</span>
                                </label>
                                <input type="date" class="form-control" id="start_date" name="start_date" required>
                                <div class="error-message" id="startDateError"></div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">
                                    <i class="fas fa-calendar-check text-success me-2"></i>Project End Date <span class="text-danger">*</span>
                                </label>
                                <input type="date" class="form-control" id="end_date" name="end_date" required>
                                <div class="error-message" id="endDateError"></div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">
                                    <i class="fas fa-rupee-sign text-success me-2"></i>Estimated Budget (₹) <span class="text-danger">*</span>
                                </label>
                                <input type="number" class="form-control" id="estimated_budget" name="estimated_budget" min="0" step="100" required>
                                <div class="error-message" id="estimatedBudgetError"></div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">
                                    <i class="fas fa-rupee-sign text-success me-2"></i>Actual Budget (₹)
                                </label>
                                <input type="number" class="form-control" id="actual_budget" name="actual_budget" min="0" step="100">
                                <small class="text-muted">Leave blank if project is ongoing</small>
                                <div class="error-message" id="actualBudgetError"></div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">
                                    <i class="fas fa-sticky-note text-success me-2"></i>Budget Notes
                                </label>
                                <textarea class="form-control" id="budget_notes" name="budget_notes" rows="2"></textarea>
                                <div class="error-message" id="budgetNotesError"></div>
                            </div>
                        </div>

                        <div class="form-section">
                            <div class="section-header">
                                <h5><i class="fas fa-cog me-2"></i>Project Settings</h5>
                            </div>

                            <div class="form-group">
                                <label class="form-label">
                                    <i class="fas fa-tag text-success me-2"></i>Category <span class="text-danger">*</span>
                                </label>
                                <select class="form-control" id="category" name="category" required>
                                    <option value="">Select a category</option>
                                    <option value="Landscaping">Landscaping</option>
                                    <option value="Garden Maintenance">Garden Maintenance</option>
                                    <option value="Plant Installation">Plant Installation</option>
                                    <option value="Irrigation">Irrigation</option>
                                    <option value="Hardscaping">Hardscaping</option>
                                </select>
                                <div class="error-message" id="categoryError"></div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">
                                    <i class="fas fa-tags text-success me-2"></i>Tags
                                </label>
                                <input type="text" class="form-control" id="tags" name="tags" placeholder="Separate tags with commas">
                                <small class="text-muted">Example: garden, maintenance, irrigation</small>
                                <div class="error-message" id="tagsError"></div>
                            </div>

                            <div class="form-group">
                                <div class="flex items-center">
                                    <input type="checkbox" class="form-check-input mr-2" id="featured" name="featured">
                                    <label class="form-label mb-0" for="featured">
                                        <i class="fas fa-star text-success me-2"></i>Feature this Project
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="text-center mt-6">
                    <button type="button" class="custom-btn mr-4" style="background: #6c757d;">
                        <i class="fas fa-save me-2"></i>Save as Draft
                    </button>
                    <button type="reset" class="custom-btn mr-4" style="background: #ffc107; color: #000;">
                        <i class="fas fa-undo me-2"></i>Reset
                    </button>
                    <button type="submit" class="custom-btn">
                        <i class="fas fa-paper-plane me-2"></i>Publish Project
                    </button>
                </div>
            </form>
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

        // Validation patterns
        const patterns = {
            title: /^[a-zA-Z\s]+$/,
            ownerName: /^[a-zA-Z\s]+$/,
            contactNumber: /^[6-9]\d{9}$/,
            location: /^[a-zA-Z\s]+$/,
            budgetNotes: /^[a-zA-Z0-9\s]+$/,
            description: /^[a-zA-Z0-9\s.,!?-]+$/
        };

        // Function to show error message
        function showError(inputElement, message) {
            const errorDiv = document.getElementById(inputElement.id + 'Error');
            if (errorDiv) {
                errorDiv.textContent = message;
                errorDiv.style.display = 'block';
            }
            inputElement.classList.add('is-invalid');
        }

        // Function to clear error message
        function clearError(inputElement) {
            const errorDiv = document.getElementById(inputElement.id + 'Error');
            if (errorDiv) {
                errorDiv.style.display = 'none';
            }
            inputElement.classList.remove('is-invalid');
        }

        // Project Title Validation
        document.getElementById('title').addEventListener('input', function(e) {
            const value = e.target.value;
            if (value && !patterns.title.test(value)) {
                showError(e.target, 'Project title should only contain letters and spaces');
            } else {
                clearError(e.target);
            }
        });

        // Owner's Name Validation
        document.getElementById('owner_name').addEventListener('input', function(e) {
            const value = e.target.value;
            if (value && !patterns.ownerName.test(value)) {
                showError(e.target, 'Owner name should only contain letters and spaces');
            } else {
                clearError(e.target);
            }
        });

        // Contact Number Validation
        document.getElementById('contact_number').addEventListener('input', function(e) {
            const value = e.target.value;
            if (value) {
                if (!/^\d*$/.test(value)) {
                    showError(e.target, 'Contact number should only contain digits');
                } else if (value.length > 10) {
                    e.target.value = value.slice(0, 10);
                } else if (value.length === 10) {
                    if (!patterns.contactNumber.test(value)) {
                        showError(e.target, 'Number must start with 6,7,8,9');
                    } else if (new Set(value.split('')).size === 1) {
                        showError(e.target, 'All digits cannot be the same');
                    } else {
                        clearError(e.target);
                    }
                } else {
                    clearError(e.target);
                }
            } else {
                clearError(e.target);
            }
        });

        // Location Validation
        document.getElementById('location').addEventListener('input', function(e) {
            const value = e.target.value;
            if (value && !patterns.location.test(value)) {
                showError(e.target, 'Location should only contain letters and spaces');
            } else {
                clearError(e.target);
            }
        });

        // Budget Validation
        document.getElementById('estimated_budget').addEventListener('input', function(e) {
            const value = e.target.value;
            if (value && value <= 0) {
                showError(e.target, 'Budget must be greater than 0');
            } else {
                clearError(e.target);
            }
        });

        document.getElementById('actual_budget').addEventListener('input', function(e) {
            const value = e.target.value;
            if (value && value <= 0) {
                showError(e.target, 'Budget must be greater than 0');
            } else {
                clearError(e.target);
            }
        });

        // Project Description Validation
        document.getElementById('content').addEventListener('input', function(e) {
            const value = e.target.value;
            if (value && !patterns.description.test(value)) {
                showError(e.target, 'Description cannot contain special characters');
            } else {
                clearError(e.target);
            }
        });

        // Date validation
        const today = new Date().toISOString().split('T')[0];
        document.getElementById('start_date').setAttribute('max', today);
        document.getElementById('end_date').setAttribute('max', today);

        // Start date validation
        document.getElementById('start_date').addEventListener('change', function() {
            const startDate = this.value;
            const endDate = document.getElementById('end_date').value;
            
            if (endDate && new Date(endDate) < new Date(startDate)) {
                showError(document.getElementById('end_date'), 'End date must be after start date');
                document.getElementById('end_date').value = '';
            }
        });

        // End date validation
        document.getElementById('end_date').addEventListener('change', function() {
            const startDate = document.getElementById('start_date').value;
            const endDate = this.value;
            
            if (startDate && new Date(endDate) < new Date(startDate)) {
                showError(this, 'End date must be after start date');
                this.value = '';
            } else {
                clearError(this);
            }
        });

        // Image Validation
        for (let i = 1; i <= 5; i++) {
            document.getElementById('project_image_' + i).addEventListener('change', function(e) {
                const file = e.target.files[0];
                if (file) {
                    if (!file.type.startsWith('image/')) {
                        showError(e.target, 'Please select only image files');
                        e.target.value = '';
                        document.getElementById('image_preview_' + i).innerHTML = '';
                    } else {
                        clearError(e.target);
                        const reader = new FileReader();
                        reader.onload = function(e) {
                            document.getElementById('image_preview_' + i).innerHTML = `
                                <img src="${e.target.result}" class="img-fluid rounded" alt="Preview">
                            `;
                        }
                        reader.readAsDataURL(file);
                    }
                }
            });
        }

        // Video Validation
        document.getElementById('project_videos').addEventListener('change', function(e) {
            const preview = document.getElementById('video_preview');
            preview.innerHTML = '';
            
            [...e.target.files].forEach(file => {
                if (!file.type.startsWith('video/')) {
                    showError(e.target, 'Please select only video files');
                    e.target.value = '';
                    preview.innerHTML = '';
                } else {
                    clearError(e.target);
                    const col = document.createElement('div');
                    col.className = 'video-preview-item';
                    col.innerHTML = `
                        <video class="img-fluid rounded" controls>
                            <source src="${URL.createObjectURL(file)}" type="${file.type}">
                            Your browser does not support the video tag.
                        </video>
                        <p class="mt-2 text-muted small">${file.name}</p>
                    `;
                    preview.appendChild(col);
                }
            });
        });

        // Clear image previews on form reset
        const form = document.querySelector('form');
        const resetButton = form.querySelector('button[type="reset"]');
        
        resetButton.addEventListener('click', function(e) {
            // Clear all image previews
            for (let i = 1; i <= 5; i++) {
                document.getElementById('image_preview_' + i).innerHTML = '';
                document.getElementById('project_image_' + i).value = '';
                clearError(document.getElementById('project_image_' + i));
            }
            // Clear video preview and reset video input
            document.getElementById('video_preview').innerHTML = '';
            document.getElementById('project_videos').value = '';
            clearError(document.getElementById('project_videos'));
            
            // Clear all error messages
            document.querySelectorAll('.error-message').forEach(error => error.style.display = 'none');
            document.querySelectorAll('.is-invalid').forEach(input => input.classList.remove('is-invalid'));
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
