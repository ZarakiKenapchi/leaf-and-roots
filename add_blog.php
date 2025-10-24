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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="add_blog.css">
    <title>Add New Project - Leaf and Roots</title>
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
        .form-container, .card.shadow-lg {
            background: #fff;
            border-radius: 15px;
            box-shadow: 0 2px 15px rgba(0,0,0,0.05);
            padding: 2.5rem 2rem;
            border: none;
        }
        .card-header {
            background: none !important;
            color: var(--primary-color) !important;
            border-radius: 15px 15px 0 0 !important;
            font-weight: 700;
            font-size: 1.5rem;
            border-bottom: 1px solid #e0e0e0;
            padding: 1.5rem 2rem 1rem 2rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .card-header i {
            color: var(--primary-color);
        }
        .card-body {
            padding: 2rem 2rem 1.5rem 2rem;
            background: #fff;
            border-radius: 0 0 15px 15px;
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
                            <a class="nav-link" href="plant_add.php"><i class="fas fa-seedling me-2"></i>Plants</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="category add.php"><i class="fas fa-tag me-2"></i>Category</a>
                        </li>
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
                                <a href="add_blog.php" class="dropdown-item" id="addProjectLink" role="menuitem" tabindex="0"><i class="fas fa-plus me-2"></i>Add Project</a>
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
                <div class="p-4">
                    <div class="form-container fade-in">
                        <div class="card-header d-flex align-items-center">
                            <i class="fas fa-project-diagram me-2"></i>
                            Add New Project
                    </div>
                    <div class="card-body">
                        <form action="process_blog.php" method="POST" enctype="multipart/form-data">
                            <div class="row">
                                <!-- Main Content Column -->
                                <div class="col-lg-8">
                                    <div class="form-section mb-4">
                                        <div class="section-header mb-3">
                                            <h5 class="text-primary"><i class="fas fa-info-circle me-2"></i>Project Details</h5>
                                        </div>
                                        
                                        <div class="mb-4">
                                            <label for="title" class="form-label">Project Title</label>
                                            <input type="text" class="form-control form-control-lg" id="title" name="title" placeholder="Enter project title" required>
                                        </div>

                                        <div class="mb-4">
                                            <label for="content" class="form-label">Project Description</label>
                                            <textarea class="form-control content-textarea" id="content" name="content" rows="15" required placeholder="Describe the project details, challenges, and solutions..."></textarea>
                                        </div>
                                    </div>

                                    <div class="form-section mb-4">
                                        <div class="section-header mb-3">
                                            <h5 class="text-primary"><i class="fas fa-images me-2"></i>Media Gallery</h5>
                                        </div>

                                        <div class="mb-4">
                                            <label class="form-label">Project Images</label>
                                            <div class="image-upload-container mb-3">
                                                <div class="row g-3">
                                                    <div class="col-md-4">
                                                        <input type="file" class="form-control mb-2" id="project_image_1" name="project_image_1" accept="image/*">
                                                        <div id="image_preview_1"></div>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <input type="file" class="form-control mb-2" id="project_image_2" name="project_image_2" accept="image/*">
                                                        <div id="image_preview_2"></div>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <input type="file" class="form-control mb-2" id="project_image_3" name="project_image_3" accept="image/*">
                                                        <div id="image_preview_3"></div>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <input type="file" class="form-control mb-2" id="project_image_4" name="project_image_4" accept="image/*">
                                                        <div id="image_preview_4"></div>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <input type="file" class="form-control mb-2" id="project_image_5" name="project_image_5" accept="image/*">
                                                        <div id="image_preview_5"></div>
                                                    </div>
                                                </div>
                                                <small class="text-muted d-block mt-2">You can upload up to 5 images. Recommended size: 1200x800 pixels</small>
                                            </div>
                                        </div>

                                        <div class="mb-4">
                                            <label class="form-label">Project Videos</label>
                                            <div class="video-upload-container">
                                                <input type="file" class="form-control" id="project_videos" name="project_videos[]" accept="video/*" multiple>
                                                <small class="text-muted d-block mt-2">You can select multiple videos. Maximum size: 100MB per video</small>
                                                <div id="video_preview" class="row mt-3 g-3"></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Sidebar Column -->
                                <div class="col-lg-4">
                                    <div class="form-section mb-4">
                                        <div class="section-header mb-3">
                                            <h5 class="text-primary"><i class="fas fa-user me-2"></i>Client Information</h5>
                                        </div>

                                        <div class="mb-3">
                                            <label for="owner_name" class="form-label">Owner's Name</label>
                                            <input type="text" class="form-control" id="owner_name" name="owner_name" required>
                                        </div>

                                        <div class="mb-3">
                                            <label for="contact_number" class="form-label">Contact Number</label>
                                            <input type="tel" class="form-control" id="contact_number" name="contact_number" required>
                                        </div>

                                        <div class="mb-3">
                                            <label for="location" class="form-label">Project Location</label>
                                            <input type="text" class="form-control" id="location" name="location" required>
                                        </div>

                                        <div class="mb-3">
                                            <label for="start_date" class="form-label">Project Start Date</label>
                                            <input type="date" class="form-control" id="start_date" name="start_date" required>
                                        </div>

                                        <div class="mb-3">
                                            <label for="end_date" class="form-label">Project End Date</label>
                                            <input type="date" class="form-control" id="end_date" name="end_date" required>
                                        </div>

                                        <div class="mb-3">
                                            <label for="estimated_budget" class="form-label">Estimated Budget (₹)</label>
                                            <div class="input-group">
                                                <span class="input-group-text">₹</span>
                                                <input type="number" class="form-control" id="estimated_budget" 
                                                    name="estimated_budget" placeholder="Enter estimated budget" 
                                                    min="0" step="100" required>
                                            </div>
                                        </div>

                                        <div class="mb-3">
                                            <label for="actual_budget" class="form-label">Actual Budget (₹)</label>
                                            <div class="input-group">
                                                <span class="input-group-text">₹</span>
                                                <input type="number" class="form-control" id="actual_budget" 
                                                    name="actual_budget" placeholder="Enter actual budget" 
                                                    min="0" step="100">
                                                <small class="form-text text-muted w-100 mt-1">Leave blank if project is ongoing</small>
                                            </div>
                                        </div>

                                        <div class="mb-3">
                                            <label for="budget_notes" class="form-label">Budget Notes</label>
                                            <textarea class="form-control" id="budget_notes" name="budget_notes" 
                                                rows="2" placeholder="Any additional notes about the budget..."></textarea>
                                        </div>
                                    </div>

                                    <div class="form-section mb-4">
                                        <div class="section-header mb-3">
                                            <h5 class="text-primary"><i class="fas fa-cog me-2"></i>Project Settings</h5>
                                        </div>

                                        <div class="mb-3">
                                            <label for="category" class="form-label">Category</label>
                                            <select class="form-select" id="category" name="category" required>
                                                <option value="">Select a category</option>
                                                <option value="Landscaping">Landscaping</option>
                                                <option value="Garden Maintenance">Garden Maintenance</option>
                                                <option value="Plant Installation">Plant Installation</option>
                                                <option value="Irrigation">Irrigation</option>
                                                <option value="Hardscaping">Hardscaping</option>
                                            </select>
                                        </div>

                                        <div class="mb-3">
                                            <label for="tags" class="form-label">Tags</label>
                                            <input type="text" class="form-control" id="tags" name="tags" placeholder="Separate tags with commas">
                                            <small class="text-muted">Example: garden, maintenance, irrigation</small>
                                        </div>

                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" id="featured" name="featured">
                                            <label class="form-check-label" for="featured">Feature this Project</label>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="form-actions mt-4">
                                <div class="d-flex justify-content-between align-items-center">
                                    <button type="button" class="btn btn-outline-secondary">
                                        <i class="fas fa-save me-2"></i>Save as Draft
                                    </button>
                                    <div class="btn-group">
                                        <button type="reset" class="btn btn-light">
                                            <i class="fas fa-undo me-2"></i>Reset
                                        </button>
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-paper-plane me-2"></i>Publish
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Validation patterns
        const patterns = {
            title: /^[a-zA-Z\s]+$/,  // Only letters and spaces
            ownerName: /^[a-zA-Z\s]+$/,  // Only letters and spaces
            contactNumber: /^[6-9]\d{9}$/,  // 10 digits starting with 6,7,8,9
            location: /^[a-zA-Z\s]+$/,  // Only letters and spaces
            budgetNotes: /^[a-zA-Z0-9\s]+$/,  // Letters, numbers and spaces
            description: /^[a-zA-Z0-9\s.,!?-]+$/  // Letters, numbers, spaces and basic punctuation
        };

        // Function to show error message
        function showError(inputElement, message) {
            const errorDiv = inputElement.nextElementSibling;
            if (!errorDiv || !errorDiv.classList.contains('error-message')) {
                const div = document.createElement('div');
                div.className = 'error-message text-danger mt-1';
                div.textContent = message;
                inputElement.parentNode.insertBefore(div, inputElement.nextSibling);
            } else {
                errorDiv.textContent = message;
            }
            inputElement.classList.add('is-invalid');
        }

        // Function to clear error message
        function clearError(inputElement) {
            const errorDiv = inputElement.nextElementSibling;
            if (errorDiv && errorDiv.classList.contains('error-message')) {
                errorDiv.remove();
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

        // Remove budget notes validation
        document.getElementById('budget_notes').addEventListener('input', function(e) {
            clearError(e.target);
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
                                <div class="image-preview-item">
                                    <img src="${e.target.result}" class="img-fluid rounded" alt="Preview">
                                </div>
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
                    col.className = 'col-md-6';
                    col.innerHTML = `
                        <div class="video-preview-item">
                            <video class="img-fluid rounded" controls>
                                <source src="${URL.createObjectURL(file)}" type="${file.type}">
                                Your browser does not support the video tag.
                            </video>
                            <p class="mt-2 text-muted small">${file.name}</p>
                        </div>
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
            document.querySelectorAll('.error-message').forEach(error => error.remove());
            document.querySelectorAll('.is-invalid').forEach(input => input.classList.remove('is-invalid'));
        });

        document.addEventListener('DOMContentLoaded', function() {
            const pruneParent = document.querySelector('.prune-dropdown-parent');
            const pruneLink = document.getElementById('pruneManagerLink');

            if (pruneParent && pruneLink) {
                pruneLink.addEventListener('click', function(e) {
                    e.preventDefault();
                    pruneParent.classList.toggle('open');
                });

                // Optional: close dropdown when clicking outside
                document.addEventListener('click', function(e) {
                    if (!pruneParent.contains(e.target)) {
                        pruneParent.classList.remove('open');
                    }
                });
            }

            // Project dropdown logic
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