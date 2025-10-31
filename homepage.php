<?php
session_start();
include 'database-connection.php';

// Get featured projects
$featured_projects = [];
$stmt = $conn->prepare("SELECT * FROM projects WHERE featured = 1 ORDER BY created_at DESC LIMIT 3");
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $featured_projects[] = $row;
    }
    $stmt->close();
}

// Get recent projects
$recent_projects = [];
$stmt = $conn->prepare("SELECT * FROM projects ORDER BY created_at DESC LIMIT 6");
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $recent_projects[] = $row;
    }
    $stmt->close();
}

// --- Query form logic (from query.php) ---
$name = $email = $subject = $message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_SESSION['form_submitted'])) {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');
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
            $stmt = $conn->prepare("INSERT INTO user_queries (name, email, subject, message, status) VALUES (?, ?, ?, ?, 'Pending')");
            $stmt->bind_param("ssss", $name, $email, $subject, $message);
            if ($stmt->execute()) {
                $_SESSION['success'] = "Message sent successfully";
                $_SESSION['form_submitted'] = true;
                $stmt->close();
                header("Location: " . $_SERVER['PHP_SELF'] . "#contact");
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
if (isset($_SESSION['form_submitted'])) {
    unset($_SESSION['form_submitted']);
    $name = $email = $subject = $message = '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="theme-color" content="#00a859">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>Leaf & Roots - Professional Landscaping Services</title>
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
            line-height: 1.6;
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
        
        .hero {
            background: linear-gradient(135deg, rgba(0, 168, 89, 0.9) 0%, rgba(76, 175, 80, 0.9) 100%),
                        url('background1.webp') center/cover no-repeat;
            min-height: 100vh;
            display: flex;
            align-items: center;
            color: white;
            padding: 80px 0;
        }
        
        .hero-content {
            position: relative;
            z-index: 2;
        }
        
        .hero-buttons {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
        }
        
        .hero h1 {
            font-size: 3.5rem;
            font-weight: 800;
            margin-bottom: 1.5rem;
        }
        
        .hero p {
            font-size: 1.2rem;
            margin-bottom: 2rem;
            opacity: 0.9;
        }
        
        .btn-primary {
            background: var(--primary-color);
            border: none;
            padding: 0.75rem 2rem;
            border-radius: 50px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover, .btn-primary:focus {
            background: #008f4c;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
        }
        
        .btn-outline-light {
            border: 2px solid white;
            color: white;
            padding: 0.75rem 2rem;
            border-radius: 50px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-outline-light:hover, .btn-outline-light:focus {
            background: rgba(255, 255, 255, 0.1);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }
        
        .section-title {
            text-align: center;
            margin-bottom: 4rem;
        }
        
        .section-title h2 {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--dark-color);
            margin-bottom: 1rem;
        }
        
        .service-card {
            background: white;
            padding: 2rem 1.5rem;
            border-radius: 15px;
            text-align: center;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            height: 100%;
            margin-bottom: 1.5rem;
            border: 1px solid rgba(0, 0, 0, 0.05);
        }
        
        .service-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
        }
        
        .service-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--primary-color), #4CAF50);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1.5rem;
            font-size: 2rem;
            color: white;
        }
        
        .footer {
            background: var(--dark-color);
            color: white;
            padding: 3rem 0 1rem;
        }
        
        /* Base Mobile Styles */
        @media (max-width: 767.98px) {
            /* Typography */
            html {
                font-size: 15px;
            }
            
            /* Hero Section */
            .hero {
                min-height: 80vh;
                padding: 100px 0 60px;
                text-align: center;
            }
            
            .hero h1 {
                font-size: 2.2rem;
                line-height: 1.2;
                margin-bottom: 1rem;
            }
            
            .hero p {
                font-size: 1rem;
                margin-bottom: 1.5rem;
            }
            
            .hero-buttons {
                display: flex;
                flex-direction: column;
                gap: 1rem;
                max-width: 300px;
                margin: 0 auto;
            }
            
            .btn, .btn-outline-light {
                width: 100%;
                padding: 0.8rem 1.5rem;
                font-size: 1rem;
            }
            
            /* Navigation */
            .navbar {
                padding: 0.75rem 1rem;
            }
            
            .navbar-brand {
                font-size: 1.5rem;
            }
            
            .navbar-toggler {
                padding: 0.25rem 0.5rem;
                font-size: 1.25rem;
            }
            
            /* Section Titles */
            .section-title h2 {
                font-size: 1.8rem;
                margin-bottom: 0.75rem;
            }
            
            .section-title p {
                font-size: 1rem;
                padding: 0 1rem;
            }
            
            /* Service Cards */
            .service-card {
                margin-bottom: 1.5rem;
                padding: 1.5rem 1rem;
            }
            
            .service-icon {
                width: 70px;
                height: 70px;
                font-size: 1.75rem;
            }
            
            /* Contact Form */
            .contact-form {
                padding: 1.5rem;
            }
            
            .form-control, .form-select {
                padding: 0.75rem;
                font-size: 1rem;
            }
            
            /* Footer */
            .footer {
                text-align: center;
                padding: 2rem 0 1rem;
            }
            
            .footer .col-md-6 {
                margin-bottom: 1.5rem;
            }
        }
        
        /* Small devices (landscape phones, 576px and up) */
        @media (min-width: 576px) and (max-width: 767.98px) {
            .hero h1 {
                font-size: 2.5rem;
            }
            
            .hero-buttons {
                flex-direction: row;
                justify-content: center;
                max-width: 100%;
            }
            
            .btn, .btn-outline-light {
                width: auto;
                min-width: 160px;
            }
        }
        
        /* Medium devices (tablets, 768px and up) */
        @media (min-width: 768px) and (max-width: 991.98px) {
            .hero h1 {
                font-size: 2.8rem;
            }
            
            .service-card {
                padding: 2rem 1.5rem;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg fixed-top">
        <div class="container">
            <a class="navbar-brand" href="#">
                <i class="fas fa-leaf me-2"></i>Leaf & Roots
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="#home">Home</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="show_plants.php">Plants</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="show_projects.php">Projects</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#services">Services</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#about">About</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#contact">Contact</a>
                    </li>
                    <li class="nav-item">
                        <a class="btn btn-primary ms-2" href="login.php">Login</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section id="home" class="hero">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-lg-6">
                    <h1>Transform Your Space with Nature's Beauty</h1>
                    <p>Professional landscaping and plant services to create stunning outdoor environments that inspire and rejuvenate.</p>
                    <div class="d-flex gap-3 flex-wrap">
                        <a href="#contact" class="btn btn-primary">Get Started</a>
                        <a href="#services" class="btn btn-outline-light">Our Services</a>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="hero-image-container">
                        <img src="pic1.webp" alt="Landscaping" class="img-fluid rounded">
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Services Section -->
    <section id="services" class="py-5" style="background: var(--light-color);">
        <div class="container">
            <div class="section-title">
                <h2>Our Services</h2>
                <p>Comprehensive landscaping solutions tailored to your vision and needs</p>
            </div>
            <div class="row g-4">
                <div class="col-lg-4 col-md-6">
                    <div class="service-card">
                        <div class="service-icon">
                            <i class="fas fa-seedling"></i>
                        </div>
                        <h3>Landscaping Design</h3>
                        <p>Custom landscape designs that transform your outdoor space into a beautiful, functional environment.</p>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="service-card">
                        <div class="service-icon">
                            <i class="fas fa-tint"></i>
                        </div>
                        <h3>Irrigation Systems</h3>
                        <p>Smart irrigation solutions to keep your plants healthy and your garden thriving all year round.</p>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="service-card">
                        <div class="service-icon">
                            <i class="fas fa-tree"></i>
                        </div>
                        <h3>Plant Installation</h3>
                        <p>Professional plant installation services with a wide variety of plants to choose from.</p>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="service-card">
                        <div class="service-icon">
                            <i class="fas fa-tools"></i>
                        </div>
                        <h3>Garden Maintenance</h3>
                        <p>Regular maintenance services to keep your garden looking its best throughout the seasons.</p>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="service-card">
                        <div class="service-icon">
                            <i class="fas fa-mountain"></i>
                        </div>
                        <h3>Hardscaping</h3>
                        <p>Beautiful hardscape elements including patios, walkways, and retaining walls.</p>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="service-card">
                        <div class="service-icon">
                            <i class="fas fa-leaf"></i>
                        </div>
                        <h3>Plant Care</h3>
                        <p>Expert plant care and consultation to ensure your plants thrive in their environment.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- About Section -->
    <section id="about" class="py-5">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-lg-6">
                    <h2 class="mb-4">About Leaf & Roots</h2>
                    <p class="mb-3">We are passionate about creating beautiful outdoor spaces that connect people with nature. With years of experience in landscaping and plant care, our team of experts is dedicated to bringing your vision to life.</p>
                    <p class="mb-4">From initial design to ongoing maintenance, we provide comprehensive solutions that enhance the beauty and value of your property while promoting environmental sustainability.</p>
                    <a href="#contact" class="btn btn-primary">Learn More</a>
                </div>
                <div class="col-lg-6 about-image">
                    <img src="pic2.webp" alt="About Us" class="img-fluid rounded">
                </div>
            </div>
        </div>
    </section>

    <!-- Contact Section -->
    <section id="contact" class="py-5" style="background: var(--light-color);">
        <div class="container">
            <div class="section-title">
                <h2>Get In Touch</h2>
                <p>Ready to transform your outdoor space? Contact us today for a consultation</p>
            </div>
            <div class="row">
                <div class="col-lg-8 mx-auto">
                    <div class="card">
                        <div class="card-body p-5">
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
                            <form method="POST" action="#contact">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <input type="text" class="form-control" name="name" placeholder="Your Name" value="<?php echo htmlspecialchars($name); ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <input type="email" class="form-control" name="email" placeholder="Your Email" value="<?php echo htmlspecialchars($email); ?>" required>
                                    </div>
                                    <div class="col-12">
                                        <input type="text" class="form-control" name="subject" placeholder="Subject" value="<?php echo htmlspecialchars($subject); ?>" required>
                                    </div>
                                    <div class="col-12">
                                        <textarea class="form-control" name="message" rows="5" placeholder="Your Message" required><?php echo htmlspecialchars($message); ?></textarea>
                                    </div>
                                    <div class="col-12 text-center">
                                        <button type="submit" class="btn btn-primary">Send Message</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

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
    <script>
        // Smooth scrolling
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });
    </script>
</body>
</html>
