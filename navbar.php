
<?php
// Include database connection
include 'database-connection.php';

// Check database connection
if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}
?>
<!-- Navbar -->
<nav class="navbar navbar-expand-lg navbar-dark fixed-top">
    <div class="container-fluid">
        <!-- Logo and Brand -->
        <a class="navbar-brand d-flex align-items-center" href="admindashboard.php">
            <img src="logo.jpg" alt="Leaf and Roots Logo" class="navbar-logo">
            <span class="brand-text">Leaf and Roots</span>
        </a>

        <!-- Toggle Button -->
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>

        <!-- Navbar Items -->
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto">
                <li class="nav-item">
                    <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) === 'admindashboard.php' ? 'active' : ''; ?>" href="admindashboard.php">
                        <i class="fas fa-home"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) === 'category add.php' ? 'active' : ''; ?>" href="category add.php">
                        <i class="fas fa-leaf"></i> Categories
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) === 'plant_add.php' ? 'active' : ''; ?>" href="plant_add.php">
                        <i class="fas fa-seedling"></i> Plants
                    </a>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?php echo (in_array(basename($_SERVER['PHP_SELF']), ['prune_manager.php', 'plant_add.php', 'category add.php', 'staff_management.php'])) ? 'active' : ''; ?>" href="#" id="pruneDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-cut"></i> Prune Manager
                    </a>
                    <ul class="dropdown-menu" aria-labelledby="pruneDropdown">
                        <li><a class="dropdown-item" href="prune_manager.php"><i class="fas fa-seedling"></i> Plant and Category Management</a></li>
                        <li><a class="dropdown-item" href="staff_management.php"><i class="fas fa-users"></i> Staff Management</a></li>
                    </ul>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) === 'query_manager.php' ? 'active' : ''; ?>" href="query_manager.php">
                        <span class="position-relative d-inline-block">
                            <i class="fas fa-envelope"></i>
                            <?php
                            // Get count of pending queries
                            $count_stmt = $conn->prepare("SELECT COUNT(*) as count FROM user_queries WHERE status = 'Pending'");
                            $count_stmt->execute();
                            $count_result = $count_stmt->get_result();
                            $count = $count_result->fetch_assoc()['count'];
                            $count_stmt->close();
                            
                            if ($count > 0) {
                                echo '<span class="notification-badge">' . $count . '</span>';
                            }
                            ?>
                        </span>
                        User Queries
                    </a>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" id="projectsDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-project-diagram"></i> Projects
                    </a>
                    <ul class="dropdown-menu" aria-labelledby="projectsDropdown">
                        <li><a class="dropdown-item" href="add_blog.php"><i class="fas fa-plus-circle"></i> Add Project</a></li>
                        <li><a class="dropdown-item" href="manage_project.php"><i class="fas fa-tasks"></i> Manage Projects</a></li>
                    </ul>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                        <i class="fas fa-user-circle"></i> Admin
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user"></i> Profile</a></li>
                        <li><a class="dropdown-item" href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>

<!-- Navbar Styles -->
<style>
    :root {
        --primary-color: #2c3e50;
        --secondary-color: #3498db;
        --accent-color: #2ecc71;
        --text-color: #ffffff;
        --hover-bg: rgba(255, 255, 255, 0.1);
        --active-bg: rgba(255, 255, 255, 0.2);
    }

    .navbar {
        background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
        padding: 0.8rem 2rem;
        transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        backdrop-filter: blur(10px);
        -webkit-backdrop-filter: blur(10px);
    }

    .navbar.scrolled {
        background: rgba(44, 62, 80, 0.95);
        padding: 0.5rem 2rem;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
    }

    .navbar-brand {
        padding: 0.5rem 0;
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .navbar-logo {
        height: 45px;
        width: auto;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        filter: drop-shadow(0 2px 4px rgba(0, 0, 0, 0.2));
    }

    .navbar-brand:hover .navbar-logo {
        transform: scale(1.1) rotate(5deg);
    }

    .brand-text {
        font-size: 1.5rem;
        font-weight: 600;
        color: var(--text-color);
        text-shadow: 2px 2px 4px rgba(0, 0, 0, 0.2);
        letter-spacing: 0.5px;
    }

    .nav-link {
        color: rgba(255, 255, 255, 0.9) !important;
        padding: 0.7rem 1.2rem !important;
        margin: 0 0.3rem;
        border-radius: 8px;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        position: relative;
        font-weight: 500;
        letter-spacing: 0.3px;
    }

    .nav-link::before {
        content: '';
        position: absolute;
        bottom: 0;
        left: 50%;
        width: 0;
        height: 2px;
        background: var(--accent-color);
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        transform: translateX(-50%);
    }

    .nav-link:hover {
        color: var(--text-color) !important;
        background: var(--hover-bg);
        transform: translateY(-2px);
    }

    .nav-link:hover::before {
        width: 80%;
    }

    .nav-link.active {
        background: var(--active-bg);
        color: var(--text-color) !important;
    }

    .nav-link.active::before {
        width: 80%;
        background: var(--accent-color);
    }

    .nav-link i {
        margin-right: 10px;
        font-size: 1.2rem;
        transition: transform 0.3s ease;
    }

    .nav-link:hover i {
        transform: scale(1.2);
    }

    .dropdown-menu {
        background: rgba(44, 62, 80, 0.95);
        border: none;
        border-radius: 12px;
        box-shadow: 0 8px 30px rgba(0, 0, 0, 0.2);
        padding: 0.8rem;
        animation: fadeIn 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        backdrop-filter: blur(10px);
        -webkit-backdrop-filter: blur(10px);
    }

    .dropdown-item {
        color: rgba(255, 255, 255, 0.9);
        padding: 0.7rem 1.2rem;
        border-radius: 8px;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        font-weight: 500;
        position: relative;
        overflow: hidden;
    }

    .dropdown-item::before {
        content: '';
        position: absolute;
        left: 0;
        top: 0;
        height: 100%;
        width: 4px;
        background: var(--accent-color);
        transform: scaleY(0);
        transition: transform 0.3s ease;
    }

    .dropdown-item:hover {
        background: var(--hover-bg);
        color: var(--text-color);
        transform: translateX(5px);
    }

    .dropdown-item:hover::before {
        transform: scaleY(1);
    }

    .dropdown-item i {
        margin-right: 12px;
        width: 20px;
        text-align: center;
        transition: transform 0.3s ease;
    }

    .dropdown-item:hover i {
        transform: scale(1.2);
    }

    .dropdown-divider {
        border-color: rgba(255, 255, 255, 0.1);
        margin: 0.7rem 0;
    }

    .navbar-toggler {
        border: none;
        padding: 0.5rem;
        transition: all 0.3s ease;
    }

    .navbar-toggler:focus {
        box-shadow: none;
    }

    .navbar-toggler:hover {
        transform: scale(1.1);
    }

    .navbar-toggler-icon {
        background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 30 30'%3e%3cpath stroke='rgba(255, 255, 255, 0.9)' stroke-linecap='round' stroke-miterlimit='10' stroke-width='2' d='M4 7h22M4 15h22M4 23h22'/%3e%3c/svg%3e");
        transition: transform 0.3s ease;
    }

    .navbar-toggler:hover .navbar-toggler-icon {
        transform: scale(1.1);
    }

    @keyframes fadeIn {
        from {
            opacity: 0;
            transform: translateY(-10px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    @media (max-width: 991.98px) {
        .navbar-collapse {
            background: rgba(44, 62, 80, 0.95);
            padding: 1.5rem;
            border-radius: 12px;
            margin-top: 1rem;
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
        }

        .nav-link {
            margin: 0.5rem 0;
            text-align: center;
        }

        .dropdown-menu {
            background: rgba(255, 255, 255, 0.05);
            margin: 0.5rem 0;
            text-align: center;
        }

        .navbar-brand {
            padding: 0.5rem 0;
        }
    }

    /* Notification Badge */
    .notification-badge {
        position: absolute;
        top: -5px;
        right: -5px;
        background: var(--accent-color);
        color: white;
        border-radius: 50%;
        padding: 0.2rem 0.5rem;
        font-size: 0.7rem;
        font-weight: bold;
        animation: pulse 2s infinite;
        min-width: 18px;
        height: 18px;
        display: flex;
        align-items: center;
        justify-content: center;
        transform: translate(50%, -50%);
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
    }

    @keyframes pulse {
        0% {
            transform: scale(1);
        }
        50% {
            transform: scale(1.1);
        }
        100% {
            transform: scale(1);
        }
    }
</style>

<!-- Navbar JavaScript -->
<script>
    // Function to initialize navbar functionality
    function initializeNavbar() {
        // Navbar scroll effect
        window.addEventListener('scroll', function() {
            const navbar = document.querySelector('.navbar');
            if (window.scrollY > 50) {
                navbar.classList.add('scrolled');
            } else {
                navbar.classList.remove('scrolled');
            }
        });

        // Add animation to nav items on hover
        document.querySelectorAll('.nav-link').forEach(link => {
            link.addEventListener('mouseenter', function() {
                this.classList.add('animate__animated', 'animate__pulse');
            });
            link.addEventListener('mouseleave', function() {
                this.classList.remove('animate__animated', 'animate__pulse');
            });
        });

        // Add animation to dropdown items using Bootstrap's event system
        document.querySelectorAll('.dropdown').forEach(dropdown => {
            dropdown.addEventListener('show.bs.dropdown', function() {
                const menu = this.querySelector('.dropdown-menu');
                menu.classList.add('animate__animated', 'animate__fadeIn');
            });
            
            dropdown.addEventListener('hide.bs.dropdown', function() {
                const menu = this.querySelector('.dropdown-menu');
                menu.classList.remove('animate__animated', 'animate__fadeIn');
            });
        });

        // Add hover animation to dropdown items
        document.querySelectorAll('.dropdown-item').forEach(item => {
            item.addEventListener('mouseenter', function() {
                this.classList.add('animate__animated', 'animate__fadeInRight');
            });
            item.addEventListener('mouseleave', function() {
                this.classList.remove('animate__animated', 'animate__fadeInRight');
            });
        });
    }

    // Initialize if this file is loaded directly
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeNavbar);
    } else {
        initializeNavbar();
    }
</script>