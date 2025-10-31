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
            --primary-color: #198754;
            --primary-hover: #157347;
            --secondary-color: #6c757d;
            --background-color: #f8f9fa;
            --text-color: #212529;
            --border-color: #dee2e6;
            --shadow-color: rgba(0, 0, 0, 0.1);
        }

        body {
            font-family: 'Poppins', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: linear-gradient(120deg, #e3f2fd, #b2f7ef, #f8f9fa, #e0c3fc);
            background-size: 400% 400%;
            animation: gradientBG 12s ease infinite;
            color: var(--text-color);
        }

        @keyframes gradientBG {
            0% {background-position: 0% 50%;}
            50% {background-position: 100% 50%;}
            100% {background-position: 0% 50%;}
        }

        .form-container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 30px var(--shadow-color);
            padding: 2.5rem;
            max-width: 550px;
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
            background: linear-gradient(90deg, var(--primary-color), #28a745);
        }

        .form-title {
            color: var(--primary-color);
            font-weight: 600;
            margin-bottom: 2rem;
            text-align: center;
            font-size: 1.75rem;
        }

        .form-label {
            font-weight: 500;
            color: var(--text-color);
            margin-bottom: 0.5rem;
            font-size: 0.95rem;
        }

        .form-control {
            border-radius: 8px;
            padding: 0.75rem 1rem;
            border: 1px solid var(--border-color);
            transition: all 0.3s ease;
            font-size: 0.95rem;
        }

        .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.2rem rgba(25, 135, 84, 0.15);
        }

        .form-control::placeholder {
            color: var(--secondary-color);
            opacity: 0.7;
        }

        .input-group-text {
            background-color: transparent;
            border: 1px solid var(--border-color);
            border-right: none;
            color: var(--secondary-color);
        }

        .input-group .form-control {
            border-left: none;
        }

        .btn-success {
            width: 100%;
            padding: 0.875rem;
            font-weight: 500;
            border-radius: 8px;
            background: var(--primary-color);
            border: none;
            transition: all 0.3s ease;
            font-size: 1rem;
        }

        .btn-success:hover {
            background: var(--primary-hover);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(25, 135, 84, 0.2);
        }

        .login-link {
            text-align: center;
            margin-top: 1.5rem;
            font-size: 0.95rem;
            color: var(--secondary-color);
        }

        .login-link a {
            color: var(--primary-color);
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .login-link a:hover {
            color: var(--primary-hover);
            text-decoration: underline;
        }

        .form-text {
            font-size: 0.85rem;
            color: var(--secondary-color);
            margin-top: 0.25rem;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .form-container {
                padding: 2rem;
                margin: 1rem;
            }
            
            .form-title {
                font-size: 1.5rem;
                margin-bottom: 1.5rem;
            }
            
            .form-label {
                font-size: 0.9rem;
            }
            
            .form-control {
                padding: 0.65rem 0.85rem;
                font-size: 0.9rem;
            }
            
            .btn-success {
                padding: 0.75rem;
                font-size: 0.95rem;
            }
        }

        @media (max-width: 576px) {
            body {
                padding: 15px;
                align-items: flex-start;
            }
            
            .form-container {
                padding: 1.5rem;
                margin: 0.5rem;
                border-radius: 12px;
            }
            
            .form-title {
                font-size: 1.4rem;
                margin-bottom: 1.25rem;
            }
            
            .form-label {
                font-size: 0.85rem;
            }
            
            .form-control {
                padding: 0.6rem 0.75rem;
                font-size: 0.85rem;
            }
            
            .btn-success {
                padding: 0.7rem;
                font-size: 0.9rem;
            }
            
            .login-link {
                font-size: 0.9rem;
            }
        }

        @media (max-width: 400px) {
            body {
                padding: 10px;
            }
            
            .form-container {
                padding: 1.25rem;
            }
            
            .form-title {
                font-size: 1.3rem;
            }
            
            .form-control {
                padding: 0.55rem 0.65rem;
            }
        }

        @media (max-width: 360px) {
            .form-container {
                padding: 1rem;
            }
            
            .form-title {
                font-size: 1.2rem;
            }
            
            .form-control {
                padding: 0.5rem 0.6rem;
                font-size: 0.8rem;
            }
            
            .btn-success {
                padding: 0.6rem;
                font-size: 0.85rem;
            }
        }

        /* For very small devices */
        @media (max-width: 320px) {
            body {
                padding: 5px;
            }
            
            .form-container {
                padding: 0.75rem;
                margin: 0.25rem;
            }
        }

        /* Landscape orientation for mobile */
        @media (max-height: 600px) and (orientation: landscape) {
            body {
                align-items: flex-start;
                padding-top: 20px;
                padding-bottom: 20px;
            }
            
            .form-container {
                margin: 10px auto;
            }
        }

        /* Large screens */
        @media (min-width: 1200px) {
            .form-container {
                max-width: 600px;
            }
        }

        /* Extra large screens */
        @media (min-width: 1400px) {
            .form-container {
                max-width: 650px;
                padding: 3rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="form-container">
            <h1 class="form-title">
                <i class="fas fa-user-shield me-2"></i>
                Admin Registration
            </h1>

            <?php if ($error): ?>
                <div class="alert alert-danger d-flex align-items-center" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <div><?php echo htmlspecialchars($error); ?></div>
                </div>
            <?php endif; ?>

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
                    <div class="position-relative">
                        <input type="password" class="form-control" id="password" name="password" 
                               placeholder="Enter your password"
                               required minlength="6">
                        <div class="invalid-feedback">Password must be at least 6 characters long</div>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="confirm_password" class="form-label">
                        <i class="fas fa-lock text-success me-2"></i>
                        Confirm Password
                    </label>
                    <div class="position-relative">
                        <input type="password" class="form-control" id="confirm_password" 
                               name="confirm_password" placeholder="Confirm your password" required>
                        <div class="invalid-feedback">Passwords do not match</div>
                    </div>
                </div>

                <button type="submit" class="btn btn-success">
                    <i class="fas fa-user-shield me-2"></i>
                    Create Admin Account
                </button>

                <div class="login-link">
                    Already have an account? <a href="login.php">Login here</a>
                </div>
            </form>
        </div>
    </div>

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

        // Auto-focus first input on mobile for better UX
        if (window.innerWidth < 768) {
            document.getElementById('full_name').focus();
        }
    </script>
</body>
</html>