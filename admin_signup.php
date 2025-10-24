<?php
session_start();
include 'database-connection.php';

// Function to sanitize input
function sanitize_input($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

// Check if token is provided and valid
$token = isset($_GET['token']) ? $_GET['token'] : '';
$invite = null;
$error = null;

if (empty($token)) {
    header("Location: login.php");
    exit();
}

// Validate token
$sql = "SELECT * FROM tbl_admin_invites WHERE token = ? AND is_used = 0 AND expires_at > NOW()";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $token);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $error = "Invalid or expired invitation link. Please contact your administrator for a new invitation.";
} else {
    $invite = $result->fetch_assoc();
}

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST" && !$error) {
    $full_name = sanitize_input($_POST['full_name']);
    $phone_number = sanitize_input($_POST['phone_number']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Validation
    $errors = [];
    
    if (strlen($full_name) < 2) {
        $errors[] = "Full name must be at least 2 characters long.";
    }
    
    if (!preg_match("/^[0-9]{10}$/", $phone_number)) {
        $errors[] = "Phone number must be exactly 10 digits.";
    }
    
    if (strlen($password) < 6) {
        $errors[] = "Password must be at least 6 characters long.";
    }
    
    if ($password !== $confirm_password) {
        $errors[] = "Passwords do not match.";
    }
    
    if (empty($errors)) {
        // Hash password
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        
        // Begin transaction
        $conn->begin_transaction();
        
        try {
            // Insert into tbl_login (email, password, user_type, is_active)
            $sql_login = "INSERT INTO tbl_login (email, password, user_type, is_active) VALUES (?, ?, 'admin', 1)";
            $stmt_login = $conn->prepare($sql_login);
            if ($stmt_login === false) {
                die("MySQL prepare error (tbl_login): " . $conn->error);
            }
            $stmt_login->bind_param("ss", $invite['email'], $hashed_password);
            
            if ($stmt_login->execute()) {
                $login_id = $stmt_login->insert_id;
                
                // Insert into tbl_admin
                $sql_admin = "INSERT INTO tbl_admin (login_id, full_name, phone_number) VALUES (?, ?, ?)";
                $stmt_admin = $conn->prepare($sql_admin);
                if ($stmt_admin === false) {
                    throw new Exception("MySQL prepare error (tbl_admin): " . $conn->error);
                }
                $stmt_admin->bind_param("iss", $login_id, $full_name, $phone_number);
                
                if ($stmt_admin->execute()) {
                    // Mark invite as used
                    $update_sql = "UPDATE tbl_admin_invites SET is_used = 1 WHERE id = ?";
                    $update_stmt = $conn->prepare($update_sql);
                    $update_stmt->bind_param("i", $invite['id']);
                    $update_stmt->execute();
                    
                    // Commit transaction
                    $conn->commit();
                    $_SESSION['success_message'] = "Admin account created successfully! You can now login.";
                    header("Location: login.php");
                    exit();
                } else {
                    throw new Exception("Error creating admin details: " . $stmt_admin->error);
                }
            } else {
                throw new Exception("Error creating login: " . $stmt_login->error);
            }
        } catch (Exception $e) {
            // Rollback transaction on error
            $conn->rollback();
            $errors[] = $e->getMessage();
        }
    }
    
    // If there are errors, store them in session
    if (!empty($errors)) {
        $_SESSION['error_message'] = implode("<br>", $errors);
    }
}

// Show success/error messages from session
if (isset($_SESSION['success_message'])) {
    echo '<div class="alert alert-success">' . $_SESSION['success_message'] . '</div>';
    unset($_SESSION['success_message']);
}

if (isset($_SESSION['error_message'])) {
    echo '<div class="alert alert-danger">' . $_SESSION['error_message'] . '</div>';
    unset($_SESSION['error_message']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Registration - Leaf and Roots</title>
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
        }

        body {
            font-family: 'Poppins', sans-serif;
            line-height: 1.6;
            background: var(--light-color);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            padding: 20px;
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

        .main-content {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 80px 0 40px 0;
        }

        .form-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            padding: 2.5rem;
            max-width: 450px;
            width: 100%;
            margin: 0 auto;
            position: relative;
            overflow: hidden;
        }

        .form-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 5px;
            background: linear-gradient(90deg, var(--primary-color), #4CAF50);
        }

        .form-title {
            color: var(--primary-color);
            font-weight: 700;
            margin-bottom: 1.5rem;
            text-align: center;
            font-size: 1.75rem;
        }

        .form-label {
            font-weight: 500;
            color: var(--dark-color);
            margin-bottom: 0.5rem;
            font-size: 0.9rem;
        }

        .form-control {
            border-radius: 10px;
            padding: 0.75rem 1rem;
            border: 2px solid #e9ecef;
            transition: all 0.3s ease;
            font-size: 0.9rem;
            background: #f8f9fa;
        }

        .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.2rem rgba(0, 168, 89, 0.15);
            background: white;
        }

        .form-control::placeholder {
            color: #6c757d;
            opacity: 0.7;
        }

        .input-group-text {
            background-color: #f8f9fa;
            border: 2px solid #e9ecef;
            border-right: none;
            color: #6c757d;
            border-radius: 10px 0 0 10px;
            font-size: 0.9rem;
        }

        .input-group .form-control {
            border-left: none;
            border-radius: 0 10px 10px 0;
        }

        .btn-primary {
            width: 100%;
            padding: 0.75rem;
            font-weight: 600;
            border-radius: 50px;
            background: var(--primary-color);
            border: none;
            transition: all 0.3s ease;
            font-size: 0.95rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .btn-primary:hover {
            background: #008f4d;
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(0, 168, 89, 0.3);
        }

        .login-link {
            text-align: center;
            margin-top: 1.5rem;
            font-size: 0.9rem;
            color: #6c757d;
        }

        .login-link a {
            color: var(--primary-color);
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .login-link a:hover {
            color: #008f4d;
            text-decoration: underline;
        }

        .alert {
            border-radius: 10px;
            margin-bottom: 1.5rem;
            border: none;
            font-size: 0.9rem;
        }

        .form-text {
            font-size: 0.8rem;
            color: #6c757d;
            margin-top: 0.5rem;
        }

        .service-icon {
            width: 70px;
            height: 70px;
            background: linear-gradient(135deg, var(--primary-color), #4CAF50);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            font-size: 1.75rem;
            color: white;
        }

        .footer {
            background: var(--dark-color);
            color: white;
            padding: 1.5rem 0 1rem;
            margin-top: auto;
        }

        @media (max-width: 576px) {
            .form-container {
                padding: 2rem;
                margin: 0 1rem;
                max-width: 400px;
            }
            
            .form-title {
                font-size: 1.5rem;
            }

            .main-content {
                padding: 70px 0 30px 0;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg fixed-top">
        <div class="container">
            <a class="navbar-brand" href="homepage.php">
                <i class="fas fa-leaf me-2"></i>Leaf & Roots
            </a>
            <div class="navbar-nav ms-auto">
                <a class="btn btn-primary" href="login.php">Login</a>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <div class="container">
            <div class="form-container">
                <div class="text-center mb-4">
                    <div class="service-icon">
                        <i class="fas fa-user-shield"></i>
                    </div>
                    <h1 class="form-title">Admin Registration</h1>
                    <p class="text-muted">Complete your admin account setup</p>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php else: ?>
                    <form method="POST" action="" class="needs-validation" novalidate>
                        <div class="mb-3">
                            <label for="email" class="form-label">
                                <i class="fas fa-envelope text-success me-2"></i>
                                Email Address
                            </label>
                            <input type="email" class="form-control" id="email" name="email" 
                                   value="<?php echo htmlspecialchars($invite['email']); ?>" 
                                   readonly>
                            <div class="form-text">
                                <i class="fas fa-info-circle me-1"></i>
                                This email was used for the invitation
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="full_name" class="form-label">
                                <i class="fas fa-user text-success me-2"></i>
                                Full Name
                            </label>
                            <input type="text" class="form-control" id="full_name" name="full_name" 
                                   placeholder="Enter your full name"
                                   required pattern="[A-Za-z\s]+" 
                                   value="<?php echo isset($_POST['full_name']) ? htmlspecialchars($_POST['full_name']) : ''; ?>">
                            <div class="invalid-feedback">Please enter a valid full name (letters and spaces only)</div>
                        </div>

                        <div class="mb-3">
                            <label for="phone_number" class="form-label">
                                <i class="fas fa-phone text-success me-2"></i>
                                Phone Number
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">+91</span>
                                <input type="tel" class="form-control" id="phone_number" name="phone_number" 
                                       placeholder="Enter your phone number"
                                       required pattern="[6-9]\d{9}"
                                       value="<?php echo isset($_POST['phone_number']) ? htmlspecialchars($_POST['phone_number']) : ''; ?>">
                            </div>
                            <div class="invalid-feedback">Phone must start with 6,7,8,9 and be exactly 10 digits</div>
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label">
                                <i class="fas fa-lock text-success me-2"></i>
                                Password
                            </label>
                            <input type="password" class="form-control" id="password" name="password" 
                                   placeholder="Enter your password"
                                   required minlength="6">
                            <div class="invalid-feedback">Password must be at least 6 characters long</div>
                        </div>

                        <div class="mb-4">
                            <label for="confirm_password" class="form-label">
                                <i class="fas fa-lock text-success me-2"></i>
                                Confirm Password
                            </label>
                            <input type="password" class="form-control" id="confirm_password" 
                                   name="confirm_password" placeholder="Confirm your password" required>
                            <div class="invalid-feedback">Passwords do not match</div>
                        </div>

                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-user-shield me-2"></i>
                            Create Admin Account
                        </button>

                        <div class="login-link">
                            Already have an account? <a href="login.php">Login here</a>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="footer">
        <div class="container">
            <div class="row">
                <div class="col-lg-4">
                    <h5 class="text-success mb-3"><i class="fas fa-leaf me-2"></i>Leaf & Roots</h5>
                    <p>Transforming outdoor spaces with professional landscaping and plant care services.</p>
                </div>
                <div class="col-lg-4">
                    <h5 class="text-success mb-3">Contact Info</h5>
                    <p><i class="fas fa-phone me-2"></i>Sijo Mon Mathew <br>+91 9656358600</p>
                    <p><i class="fas fa-envelope me-2"></i>leafandroots743@gmail.com</p>
                    <p><i class="fas fa-map-marker-alt me-2"></i>Anjlipa,Kerala, India</p>
                </div>
                <div class="col-lg-4">
                    <h5 class="text-success mb-3">Quick Links</h5>
                    <ul class="list-unstyled">
                        <li><a href="homepage.php" class="text-light text-decoration-none">Home</a></li>
                        <li><a href="show_plants.php" class="text-light text-decoration-none">Plants</a></li>
                        <li><a href="show_projects.php" class="text-light text-decoration-none">Projects</a></li>
                        <li><a href="login.php" class="text-light text-decoration-none">Login</a></li>
                    </ul>
                </div>
            </div>
            <hr class="my-4">
            <div class="text-center">
                <p>&copy; 2025 Leaf & Roots. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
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

        // Live validation functions
        function validateName(input) {
            const nameRegex = /^[A-Za-z\s]+$/;
            const isValid = nameRegex.test(input.value);
            input.setCustomValidity(isValid ? '' : 'Please enter a valid full name (letters and spaces only)');
            input.classList.toggle('is-invalid', !isValid);
            input.classList.toggle('is-valid', isValid);
            return isValid;
        }

        function validatePhone(input) {
            const phoneRegex = /^[6-9]\d{9}$/;
            const isValid = phoneRegex.test(input.value);
            input.setCustomValidity(isValid ? '' : 'Phone must start with 6,7,8,9 and be exactly 10 digits');
            input.classList.toggle('is-invalid', !isValid);
            input.classList.toggle('is-valid', isValid);
            return isValid;
        }

        function validatePassword(input) {
            const isValid = input.value.length >= 6;
            input.setCustomValidity(isValid ? '' : 'Password must be at least 6 characters long');
            input.classList.toggle('is-invalid', !isValid);
            input.classList.toggle('is-valid', isValid);
            return isValid;
        }

        function validateConfirmPassword() {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password');
            if (confirmPassword.value !== password) {
                confirmPassword.setCustomValidity('Passwords do not match');
                confirmPassword.classList.add('is-invalid');
                confirmPassword.classList.remove('is-valid');
                return false;
            } else {
                confirmPassword.setCustomValidity('');
                confirmPassword.classList.remove('is-invalid');
                confirmPassword.classList.add('is-valid');
                return true;
            }
        }

        // Add event listeners for live validation
        document.getElementById('full_name').addEventListener('input', function() {
            validateName(this);
        });

        document.getElementById('phone_number').addEventListener('input', function() {
            validatePhone(this);
        });

        document.getElementById('password').addEventListener('input', function() {
            validatePassword(this);
            // Trigger confirm password validation when password changes
            if (document.getElementById('confirm_password').value) {
                validateConfirmPassword();
            }
        });

        document.getElementById('confirm_password').addEventListener('input', validateConfirmPassword);
    </script>
</body>
</html>
