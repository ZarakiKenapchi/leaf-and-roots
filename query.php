<?php
session_start();
include 'database-connection.php';

// Initialize variables
$name = $email = $subject = $message = '';

// Check if form was submitted
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_SESSION['form_submitted'])) {
    // Get form data
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $subject = trim($_POST['subject']);
    $message = trim($_POST['message']);
    
    // Validate input
    $errors = [];
    
    if (empty($name)) {
        $errors[] = "Name is required";
    } elseif (!preg_match("/^[a-zA-Z\s]+$/", $name)) {
        $errors[] = "Name should only contain letters and spaces";
    }
    
    if (empty($email)) {
        $errors[] = "Email is required";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format";
    }
    
    if (empty($subject)) {
        $errors[] = "Subject is required";
    }
    
    if (empty($message)) {
        $errors[] = "Message is required";
    }
    
    if (empty($errors)) {
        try {
            // Prepare SQL statement
            $stmt = $conn->prepare("INSERT INTO user_queries (name, email, subject, message, status) VALUES (?, ?, ?, ?, 'Pending')");
            
            // Bind parameters
            $stmt->bind_param("ssss", $name, $email, $subject, $message);
            
            // Execute the statement
            if ($stmt->execute()) {
                $_SESSION['success'] = "Message sent successfully";
                $_SESSION['form_submitted'] = true;
                $stmt->close();
                
                // Redirect to prevent form resubmission
                header("Location: " . $_SERVER['PHP_SELF']);
                exit();
            } else {
                throw new Exception("Failed to send message. Please try again.");
            }
        } catch (Exception $e) {
            $_SESSION['error'] = $e->getMessage();
        }
    } else {
        $_SESSION['error'] = implode("<br>", $errors);
    }
}

// Clear form submission flag if it exists
if (isset($_SESSION['form_submitted'])) {
    unset($_SESSION['form_submitted']);
    $name = $email = $subject = $message = '';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Us - Leaf and Roots</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="query.css">
    <style>
        .error-message {
            color: #dc3545;
            font-size: 0.85rem;
            margin-top: 5px;
            display: none;
        }
        .input-error {
            border-color: #dc3545 !important;
        }
        .input-success {
            border-color: #28a745 !important;
        }
    </style>
</head>
<body>
    <?php include 'user_navbar.php';?>
    <div class="contact-container">
        <div class="contact-wrapper">
            <div class="contact-info">
                <h2>Get in Touch</h2>
                <p>Have questions about our plants or services? We're here to help!</p>
                
                <div class="info-item">
                    <i class="fas fa-phone"></i>
                    <div>
                        <h3>Phone</h3>
                        <p>+1 234 567 890</p>
                    </div>
                </div>
                
                <div class="info-item">
                    <i class="fas fa-envelope"></i>
                    <div>
                        <h3>Email</h3>
                        <p>info@leafandroots.com</p>
                    </div>
                </div>
                
                <div class="info-item">
                    <i class="fas fa-map-marker-alt"></i>
                    <div>
                        <h3>Address</h3>
                        <p>123 Plant Street, Garden City</p>
                    </div>
                </div>
            </div>
            
            <div class="contact-form">
                <h2>Send us a Message</h2>
                <div id="alertContainer">
                    <?php 
                    if (isset($_SESSION['success'])) {
                        echo '<div class="alert alert-success alert-dismissible fade show" role="alert">' . $_SESSION['success'] . '</div>';
                        unset($_SESSION['success']);
                    }
                    if (isset($_SESSION['error'])) {
                        echo '<div class="alert alert-danger alert-dismissible fade show" role="alert">' . $_SESSION['error'] . '</div>';
                        unset($_SESSION['error']);
                    }
                    ?>
                </div>
                
                <form method="POST" class="query-form" id="contactForm">
                    <div class="form-group">
                        <div class="input-group">
                            <i class="fas fa-user"></i>
                            <input type="text" name="name" id="name" placeholder="Your Name" 
                                   value="<?php echo isset($name) ? htmlspecialchars($name) : ''; ?>" 
                                   required>
                        </div>
                        <div class="error-message" id="nameError">Name should only contain alphabets and spaces</div>
                    </div>
                    
                    <div class="form-group">
                        <div class="input-group">
                            <i class="fas fa-envelope"></i>
                            <input type="email" name="email" id="email" placeholder="Your Email" 
                                   value="<?php echo isset($email) ? htmlspecialchars($email) : ''; ?>" 
                                   required>
                        </div>
                        <div class="error-message" id="emailError">Please enter a valid email address (e.g., example@gmail.com)</div>
                    </div>
                    
                    <div class="form-group">
                        <div class="input-group">
                            <i class="fas fa-tag"></i>
                            <input type="text" name="subject" id="subject" placeholder="Subject" 
                                   value="<?php echo isset($subject) ? htmlspecialchars($subject) : ''; ?>" 
                                   required>
                        </div>
                        <div class="error-message" id="subjectError">Subject should only contain letters, numbers, and spaces</div>
                    </div>
                    
                    <div class="form-group">
                        <div class="input-group">
                            <i class="fas fa-comment"></i>
                            <textarea name="message" id="message" placeholder="Your Message" required><?php echo isset($message) ? htmlspecialchars($message) : ''; ?></textarea>
                        </div>
                        <div class="error-message" id="messageError">Message should only contain letters, numbers, and spaces</div>
                    </div>
                    <button type="submit" class="submit-btn" id="submitBtn">
                        <i class="fas fa-paper-plane"></i> Send Message
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-remove alerts after 3 seconds
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.classList.remove('show');
                    setTimeout(() => {
                        alert.remove();
                    }, 300);
                }, 3000);
            });
        });

        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('contactForm');
            const nameInput = document.getElementById('name');
            const emailInput = document.getElementById('email');
            const subjectInput = document.getElementById('subject');
            const messageInput = document.getElementById('message');
            const submitBtn = document.getElementById('submitBtn');

            // Allowed email domains
            const allowedDomains = ['gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'icloud.com'];

            // Validation functions
            function validateName(name) {
                return /^[a-zA-Z\s]+$/.test(name);
            }

            function validateEmail(email) {
                const emailRegex = /^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/;
                if (!emailRegex.test(email)) return false;
                
                const domain = email.split('@')[1];
                return allowedDomains.includes(domain);
            }

            function validateText(text) {
                return /^[a-zA-Z0-9\s.,!?]+$/.test(text);
            }

            // Show error message
            function showError(input, errorElement, message) {
                input.classList.add('input-error');
                input.classList.remove('input-success');
                errorElement.textContent = message;
                errorElement.style.display = 'block';
            }

            // Show success
            function showSuccess(input, errorElement) {
                input.classList.remove('input-error');
                input.classList.add('input-success');
                errorElement.style.display = 'none';
            }

            // Validate input on change
            function validateInput(input, errorElement, validator, errorMessage) {
                const value = input.value.trim();
                if (value === '') {
                    showError(input, errorElement, 'This field is required');
                    return false;
                }
                if (!validator(value)) {
                    showError(input, errorElement, errorMessage);
                    return false;
                }
                showSuccess(input, errorElement);
                return true;
            }

            // Add event listeners
            nameInput.addEventListener('input', function() {
                validateInput(nameInput, document.getElementById('nameError'), validateName, 'Name should only contain alphabets and spaces');
            });

            emailInput.addEventListener('input', function() {
                validateInput(emailInput, document.getElementById('emailError'), validateEmail, 'Please enter a valid email address (e.g., example@gmail.com)');
            });

            subjectInput.addEventListener('input', function() {
                validateInput(subjectInput, document.getElementById('subjectError'), validateText, 'Subject should only contain letters, numbers, and spaces');
            });

            messageInput.addEventListener('input', function() {
                validateInput(messageInput, document.getElementById('messageError'), validateText, 'Message should only contain letters, numbers, and spaces');
            });

            // Form submission validation
            form.addEventListener('submit', function(e) {
                let isValid = true;

                if (!validateInput(nameInput, document.getElementById('nameError'), validateName, 'Name should only contain alphabets and spaces')) {
                    isValid = false;
                }

                if (!validateInput(emailInput, document.getElementById('emailError'), validateEmail, 'Please enter a valid email address (e.g., example@gmail.com)')) {
                    isValid = false;
                }

                if (!validateInput(subjectInput, document.getElementById('subjectError'), validateText, 'Subject should only contain letters, numbers, and spaces')) {
                    isValid = false;
                }

                if (!validateInput(messageInput, document.getElementById('messageError'), validateText, 'Message should only contain letters, numbers, and spaces')) {
                    isValid = false;
                }

                if (!isValid) {
                    e.preventDefault();
                }
            });
        });
    </script>
</body>
</html>