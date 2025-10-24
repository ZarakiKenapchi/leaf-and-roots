<?php
session_start();
include 'database-connection.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require 'vendor/autoload.php';

// Helper: send OTP email
function sendOTPEmail($email, $otp) {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'leafandroots743@gmail.com';
        $mail->Password = 'xuik pism rddd aguv';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port = 465;
        $mail->Timeout = 30;
        $mail->setFrom('leafandroots743@gmail.com', 'Leaf & Roots');
        $mail->addAddress($email);
        $mail->addReplyTo('leafandroots743@gmail.com', 'Leaf & Roots');
        $mail->isHTML(true);
        $mail->Subject = 'Password Reset Verification Code';
        $mail->Body = 'Your verification code for password reset is: <strong>' . $otp . '</strong>';
        $mail->AltBody = 'Your verification code is: ' . $otp;
        $mail->send();
        return true;
    } catch (Exception $e) {
        return false;
    }
}

// Helper: generate OTP
function generateRandomOTP($length = 4) {
    $otp = str_pad(rand(0, pow(10, $length) - 1), $length, '0', STR_PAD_LEFT);
    $_SESSION['reset_otp'] = $otp;
    $_SESSION['reset_otp_expiry'] = time() + 300; // 5 min expiry
    return $otp;
}

// Step 1: Email input and validation
$email = '';
$step = 1;
$error = '';
$success = '';
$otp_debug = '';
if (isset($_POST['start_reset'])) {
    $email = trim($_POST['email']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        // Check if email exists in admin or staff
        $stmt = $conn->prepare("SELECT login_id, 'admin' as type FROM tbl_login WHERE email = ? UNION SELECT login_id, 'staff' as type FROM tbl_login WHERE email = ?");
        $stmt->bind_param("ss", $email, $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        if ($row) {
            $_SESSION['reset_email'] = $email;
            $_SESSION['reset_login_id'] = $row['login_id'];
            $_SESSION['reset_user_type'] = $row['type'];
            $otp = generateRandomOTP();
            if (sendOTPEmail($email, $otp)) {
                $step = 2;
                $success = 'Verification code sent to your email.';
            } else {
                $error = 'Failed to send verification code. Please try again later.';
            }
        } else {
            $error = 'No account found with that email.';
        }
    }
} elseif (isset($_POST['verify_otp'])) {
    $step = 2;
    $email = $_SESSION['reset_email'] ?? '';
    $entered_otp = isset($_POST['otp']) ? implode('', $_POST['otp']) : '';
    $otp_debug = 'Entered: ' . htmlspecialchars($entered_otp) . ' | Expected: ' . ($_SESSION['reset_otp'] ?? 'none');
    if (!isset($_SESSION['reset_otp']) || !isset($_SESSION['reset_otp_expiry'])) {
        $error = 'Verification code has expired. Please request a new one.';
        $step = 1;
    } elseif (time() > $_SESSION['reset_otp_expiry']) {
        $error = 'Verification code has expired. Please request a new one.';
        $step = 1;
    } elseif ($entered_otp !== $_SESSION['reset_otp']) {
        $error = 'Invalid verification code.';
    } else {
        $_SESSION['reset_otp_verified'] = true;
        $step = 3;
        $success = 'Verification successful. You can now reset your password.';
    }
} elseif (isset($_POST['reset_password'])) {
    $step = 3;
    $email = $_SESSION['reset_email'] ?? '';
    if (!isset($_SESSION['reset_otp_verified']) || !$_SESSION['reset_otp_verified']) {
        $error = 'Please verify your email first.';
        $step = 1;
    } else {
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        if (empty($new_password) || empty($confirm_password)) {
            $error = 'All password fields are required.';
        } elseif ($new_password !== $confirm_password) {
            $error = 'Passwords do not match.';
        } elseif (strlen($new_password) < 6) {
            $error = 'Password must be at least 6 characters.';
        } else {
            $hashed = password_hash($new_password, PASSWORD_DEFAULT);
            $login_id = $_SESSION['reset_login_id'];
            $stmt = $conn->prepare("UPDATE tbl_login SET password = ? WHERE login_id = ?");
            $stmt->bind_param("si", $hashed, $login_id);
            if ($stmt->execute()) {
                unset($_SESSION['reset_email'], $_SESSION['reset_login_id'], $_SESSION['reset_user_type'], $_SESSION['reset_otp'], $_SESSION['reset_otp_expiry'], $_SESSION['reset_otp_verified']);
                header('Location: login.php?reset=success');
                exit();
            } else {
                $error = 'Failed to update password. Please try again.';
            }
            $stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - Leaf & Roots</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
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
            background: var(--light-color);
            min-height: 100vh;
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
        .forgot-card {
            background: #fff;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.10);
            padding: 2.5rem 2rem;
            max-width: 430px;
            margin: 40px auto 0 auto;
        }
        .progress-dots {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 32px;
            margin-bottom: 2rem;
        }
        .dot {
            width: 22px;
            height: 22px;
            border-radius: 50%;
            background: #e0e0e0;
            position: relative;
            transition: background 0.3s, box-shadow 0.3s;
        }
        .dot.active {
            background: var(--primary-color);
            box-shadow: 0 0 0 4px #e8f5e9;
        }
        .dot.waiting {
            animation: pulse 1s infinite alternate;
        }
        .dot.animating {
            animation: moveDot 1s forwards;
        }
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 var(--primary-color, #00a859); }
            100% { box-shadow: 0 0 0 8px rgba(0,168,89,0.15); }
        }
        @keyframes moveDot {
            0% { background: #e0e0e0; }
            50% { background: #4CAF50; }
            100% { background: var(--primary-color); }
        }
        .otp-row { gap: 0.5rem; }
        .otp-input {
            width: 48px; height: 48px; text-align: center; font-size: 1.5rem; margin-right: 8px;
            border-radius: 8px; border: 1px solid #ccc; background: #f8f9fa;
        }
        .otp-input:focus { border: 2px solid var(--primary-color); outline: none; background: #fff; }
        .otp-input:last-child { margin-right: 0; }
        .btn-primary, .btn-success {
            background: var(--primary-color);
            border: none;
            border-radius: 50px;
            font-weight: 600;
            padding: 0.75rem 2rem;
        }
        .btn-success { background: #4CAF50; }
        .alert { border-radius: 0.75rem; font-size: 1rem; }
        .form-label { font-weight: 500; color: #333; }
        @media (max-width: 600px) {
            .forgot-card { padding: 1.2rem !important; }
            .otp-input { width: 40px; height: 40px; font-size: 1.1rem; }
        }
        .footer {
            background: var(--dark-color);
            color: white;
            padding: 3rem 0 1rem;
        }
    </style>
</head>
<body>
    <div class="container" style="padding-top: 100px; min-height: 80vh;">
        <div class="forgot-card">
            <div class="progress-dots mb-4">
                <div class="dot <?php echo $step >= 1 ? 'active' : ''; ?>"></div>
                <div class="dot <?php echo $step >= 2 ? 'active' : ''; ?> <?php echo $step === 2 ? 'waiting' : ''; ?>"></div>
                <div class="dot <?php echo $step === 3 ? 'active' : ''; ?> <?php echo $step === 2 ? 'animating' : ''; ?>"></div>
            </div>
            <h3 class="mb-4 text-center" style="color: var(--primary-color); font-weight: 700;"><i class="fas fa-unlock-alt me-2"></i>Forgot Password</h3>
            <div class="text-center mb-3" style="font-weight:500; color:#888;">
                <?php
                    if ($step === 1) echo "Enter Email";
                    elseif ($step === 2) echo "Verify OTP";
                    elseif ($step === 3) echo "Reset Password";
                ?>
            </div>
            <?php if ($error): ?>
                <div class="alert alert-danger"> <?php echo $error; ?> </div>
            <?php elseif ($success): ?>
                <div class="alert alert-success"> <?php echo $success; ?> </div>
            <?php endif; ?>
            <?php if ($otp_debug && $step === 2): ?>
                <div class="alert alert-info small">DEBUG: <?php echo $otp_debug; ?></div>
            <?php endif; ?>
            <?php if ($step === 1): ?>
                <form method="POST" id="emailForm" autocomplete="off">
                    <div class="mb-3">
                        <label for="email" class="form-label">Enter your email address</label>
                        <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required>
                        <div class="invalid-feedback" id="emailError">Please enter a valid email address.</div>
                    </div>
                    <button type="submit" name="start_reset" class="btn btn-primary w-100">Send Verification Code</button>
                </form>
                <script>
                    const emailInput = document.getElementById('email');
                    const emailError = document.getElementById('emailError');
                    emailInput.addEventListener('input', function() {
                        const val = emailInput.value.trim();
                        const valid = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val);
                        if (!valid) {
                            emailInput.classList.add('is-invalid');
                            emailError.style.display = 'block';
                        } else {
                            emailInput.classList.remove('is-invalid');
                            emailError.style.display = 'none';
                        }
                    });
                    document.getElementById('emailForm').addEventListener('submit', function(e) {
                        if (emailInput.classList.contains('is-invalid') || !emailInput.value.trim()) {
                            e.preventDefault();
                            emailInput.focus();
                        }
                    });
                </script>
            <?php elseif ($step === 2): ?>
                <form method="POST" autocomplete="off">
                    <div class="mb-3 text-center">
                        <label class="form-label">Enter the 4-digit code sent to your email</label>
                        <div class="d-flex justify-content-center mb-2 otp-row">
                            <input type="text" maxlength="1" pattern="\d" inputmode="numeric" class="otp-input" name="otp[]" required autofocus>
                            <input type="text" maxlength="1" pattern="\d" inputmode="numeric" class="otp-input" name="otp[]" required>
                            <input type="text" maxlength="1" pattern="\d" inputmode="numeric" class="otp-input" name="otp[]" required>
                            <input type="text" maxlength="1" pattern="\d" inputmode="numeric" class="otp-input" name="otp[]" required>
                        </div>
                    </div>
                    <button type="submit" name="verify_otp" class="btn btn-primary w-100">Verify Code</button>
                </form>
                <script>
                    // OTP auto-advance
                    const otpInputs = document.querySelectorAll('.otp-input');
                    otpInputs.forEach((input, idx) => {
                        input.addEventListener('input', function(e) {
                            if (this.value.length === 1 && idx < otpInputs.length - 1) {
                                otpInputs[idx + 1].focus();
                            }
                            // Only allow digits
                            this.value = this.value.replace(/[^0-9]/g, '');
                        });
                        input.addEventListener('keydown', function(e) {
                            if (e.key === 'Backspace' && this.value === '' && idx > 0) {
                                otpInputs[idx - 1].focus();
                            }
                        });
                    });
                    // On form submit, combine values
                    document.querySelector('form[method="POST"]').addEventListener('submit', function(e) {
                        let valid = true;
                        otpInputs.forEach(input => {
                            if (!input.value.match(/^\d$/)) valid = false;
                        });
                        if (!valid) {
                            e.preventDefault();
                            otpInputs[0].focus();
                        }
                    });
                </script>
            <?php elseif ($step === 3): ?>
                <form method="POST" autocomplete="off">
                    <div class="mb-3">
                        <label for="new_password" class="form-label">New Password</label>
                        <input type="password" class="form-control" id="new_password" name="new_password" required minlength="6">
                    </div>
                    <div class="mb-3">
                        <label for="confirm_password" class="form-label">Confirm New Password</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" required minlength="6">
                    </div>
                    <button type="submit" name="reset_password" class="btn btn-success w-100">Update Password</button>
                </form>
            <?php endif; ?>
            <div class="mt-3 text-center">
                <a href="login.php" style="color:var(--primary-color); font-weight:500;">Back to Login</a>
            </div>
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
                    <li><a href="#services" class="text-light text-decoration-none">Services</a></li>
                    <li><a href="#about" class="text-light text-decoration-none">About Us</a></li>
                    <li><a href="#contact" class="text-light text-decoration-none">Contact</a></li>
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
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
