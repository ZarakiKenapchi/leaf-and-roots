<?php
    include 'database-connection.php';
    
    // Get admin information
    $admin_id = $_SESSION['admin_id'] ?? 1; // Assuming admin_id is stored in session
    $stmt = $conn->prepare("SELECT * FROM admins WHERE id = ?");
    $stmt->bind_param("i", $admin_id);
    $stmt->execute();
    $admin = $stmt->get_result()->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Profile - Leaf and Roots</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #e3f2fd 0%, #f8f9fa 100%);
            padding-top: 80px;
        }
        .container {
            padding: 2rem;
            margin-top: 1rem;
        }
        .profile-header {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }
        .profile-picture {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            object-fit: cover;
            border: 5px solid #fff;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }
        .profile-section {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }
        .section-title {
            color: #2c3e50;
            font-weight: 600;
            margin-bottom: 1.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #e9ecef;
        }
        .form-label {
            font-weight: 500;
            color: #2c3e50;
        }
        .btn-primary {
            background: #3498db;
            border: none;
            padding: 0.5rem 1.5rem;
            border-radius: 25px;
        }
        .btn-primary:hover {
            background: #2980b9;
            transform: translateY(-2px);
        }
        .btn-danger {
            background: #e74c3c;
            border: none;
            padding: 0.5rem 1.5rem;
            border-radius: 25px;
        }
        .btn-danger:hover {
            background: #c0392b;
            transform: translateY(-2px);
        }
        .nav-pills .nav-link {
            color: #2c3e50;
            border-radius: 25px;
            padding: 0.5rem 1.5rem;
            margin-right: 0.5rem;
        }
        .nav-pills .nav-link.active {
            background: #3498db;
        }
        .profile-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
        }
        .stat-card {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 10px;
            text-align: center;
        }
        .stat-value {
            font-size: 1.5rem;
            font-weight: 600;
            color: #3498db;
        }
        .stat-label {
            color: #6c757d;
            font-size: 0.9rem;
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'?>

    <div class="container">
        <!-- Profile Header -->
        <div class="profile-header">
            <div class="row align-items-center">
                <div class="col-md-3 text-center">
                    <img src="<?php echo $admin['profile_picture'] ?? 'assets/images/default-profile.jpg'; ?>" 
                         alt="Profile Picture" class="profile-picture mb-3">
                    <div class="mb-3">
                        <label for="profile-picture-upload" class="btn btn-outline-primary btn-sm">
                            <i class="fas fa-camera me-2"></i>Change Photo
                        </label>
                        <input type="file" id="profile-picture-upload" class="d-none" accept="image/*">
                    </div>
                </div>
                <div class="col-md-9">
                    <h2 class="mb-3"><?php echo htmlspecialchars($admin['name'] ?? 'Admin Name'); ?></h2>
                    <p class="text-muted mb-4">
                        <i class="fas fa-envelope me-2"></i><?php echo htmlspecialchars($admin['email'] ?? 'admin@example.com'); ?>
                    </p>
                    <div class="profile-stats">
                        <div class="stat-card">
                            <div class="stat-value"><?php echo $admin['total_logins'] ?? 0; ?></div>
                            <div class="stat-label">Total Logins</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-value"><?php echo $admin['last_login'] ? date('M d', strtotime($admin['last_login'])) : 'N/A'; ?></div>
                            <div class="stat-label">Last Login</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-value"><?php echo $admin['role'] ?? 'Administrator'; ?></div>
                            <div class="stat-label">Role</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Profile Navigation -->
        <ul class="nav nav-pills mb-4" id="profileTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="personal-tab" data-bs-toggle="pill" data-bs-target="#personal" type="button">
                    <i class="fas fa-user me-2"></i>Personal Information
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="security-tab" data-bs-toggle="pill" data-bs-target="#security" type="button">
                    <i class="fas fa-lock me-2"></i>Security
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="preferences-tab" data-bs-toggle="pill" data-bs-target="#preferences" type="button">
                    <i class="fas fa-cog me-2"></i>Preferences
                </button>
            </li>
        </ul>

        <!-- Tab Content -->
        <div class="tab-content" id="profileTabsContent">
            <!-- Personal Information -->
            <div class="tab-pane fade show active" id="personal" role="tabpanel">
                <div class="profile-section">
                    <h4 class="section-title">Personal Information</h4>
                    <form action="update_profile.php" method="POST">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Full Name</label>
                                <input type="text" class="form-control" name="name" 
                                       value="<?php echo htmlspecialchars($admin['name'] ?? ''); ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Email Address</label>
                                <input type="email" class="form-control" name="email" 
                                       value="<?php echo htmlspecialchars($admin['email'] ?? ''); ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Phone Number</label>
                                <input type="tel" class="form-control" name="phone" 
                                       value="<?php echo htmlspecialchars($admin['phone'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Role</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($admin['role'] ?? 'Administrator'); ?>" readonly>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Save Changes
                        </button>
                    </form>
                </div>
            </div>

            <!-- Security Settings -->
            <div class="tab-pane fade" id="security" role="tabpanel">
                <div class="profile-section">
                    <h4 class="section-title">Security Settings</h4>
                    <form action="update_password.php" method="POST">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Current Password</label>
                                <input type="password" class="form-control" name="current_password" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">New Password</label>
                                <input type="password" class="form-control" name="new_password" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Confirm New Password</label>
                                <input type="password" class="form-control" name="confirm_password" required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-key me-2"></i>Update Password
                        </button>
                    </form>
                </div>
            </div>

            <!-- Preferences -->
            <div class="tab-pane fade" id="preferences" role="tabpanel">
                <div class="profile-section">
                    <h4 class="section-title">Notification Preferences</h4>
                    <form action="update_preferences.php" method="POST">
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="email_notifications" 
                                       <?php echo ($admin['email_notifications'] ?? true) ? 'checked' : ''; ?>>
                                <label class="form-check-label">Email Notifications</label>
                            </div>
                        </div>
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="sms_notifications" 
                                       <?php echo ($admin['sms_notifications'] ?? false) ? 'checked' : ''; ?>>
                                <label class="form-check-label">SMS Notifications</label>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Save Preferences
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Handle profile picture upload
        document.getElementById('profile-picture-upload').addEventListener('change', function(e) {
            if (e.target.files && e.target.files[0]) {
                const formData = new FormData();
                formData.append('profile_picture', e.target.files[0]);
                
                fetch('update_profile_picture.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        location.reload();
                    } else {
                        alert('Error uploading profile picture');
                    }
                });
            }
        });
    </script>
</body>
</html>