<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leaf & Roots Staff</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Inter:400,600,700&display=swap">
    <style>
        :root {
            --primary: #388e3c;
            --accent: #8bc34a;
            --earth: #a1887f;
            --navbar-bg: rgba(255,255,255,0.85);
            --navbar-blur: 18px;
            --navbar-shadow: 0 4px 24px 0 rgba(56, 142, 60, 0.10);
            --text-main: #2e3d27;
            --text-muted: #6c757d;
            --hover-bg: rgba(67, 160, 71, 0.08);
            --active-bg: rgba(67, 160, 71, 0.15);
        }
        body {
            font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .navbar {
            background: var(--navbar-bg);
            box-shadow: var(--navbar-shadow);
            backdrop-filter: blur(var(--navbar-blur));
            -webkit-backdrop-filter: blur(var(--navbar-blur));
            padding: 0.7rem 2rem;
            border-radius: 0 0 18px 18px;
            margin-bottom: 2rem;
        }
        .navbar-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 700;
            font-size: 1.4rem;
            color: var(--primary) !important;
            letter-spacing: 0.5px;
        }
        .navbar-logo {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: linear-gradient(135deg, #c8e6c9 60%, #fffde7 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 8px 0 rgba(56, 142, 60, 0.10);
        }
        .navbar-logo svg {
            width: 28px;
            height: 28px;
        }
        .navbar-nav .nav-link {
            color: var(--text-main) !important;
            font-weight: 500;
            font-size: 1.08rem;
            border-radius: 8px;
            margin: 0 0.2rem;
            padding: 0.6rem 1.1rem !important;
            transition: background 0.2s, color 0.2s, transform 0.2s;
            position: relative;
        }
        .navbar-nav .nav-link:hover, .navbar-nav .nav-link:focus {
            background: var(--hover-bg);
            color: var(--primary) !important;
            transform: translateY(-2px);
        }
        .navbar-nav .nav-link.active {
            background: var(--active-bg);
            color: var(--primary) !important;
        }
        .navbar-nav .nav-link i {
            margin-right: 8px;
            font-size: 1.15rem;
        }
        .notification-badge {
            position: absolute;
            top: 8px;
            right: 10px;
            background: var(--accent);
            color: white;
            border-radius: 50%;
            padding: 0.18rem 0.5rem;
            font-size: 0.75rem;
            font-weight: bold;
            box-shadow: 0 2px 6px 0 rgba(139, 195, 74, 0.15);
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }
        .dropdown-menu {
            background: var(--navbar-bg);
            border: none;
            border-radius: 12px;
            box-shadow: 0 8px 30px rgba(56, 142, 60, 0.10);
            padding: 0.7rem;
            min-width: 180px;
        }
        .dropdown-item {
            color: var(--text-main);
            border-radius: 8px;
            font-weight: 500;
            padding: 0.6rem 1rem;
            transition: background 0.2s, color 0.2s;
        }
        .dropdown-item:hover, .dropdown-item:focus {
            background: var(--hover-bg);
            color: var(--primary);
        }
        .dropdown-divider {
            border-color: #e0e0e0;
        }
        @media (max-width: 991.98px) {
            .navbar {
                padding: 0.7rem 1rem;
            }
            .navbar-nav .nav-link {
                margin: 0.4rem 0;
                text-align: center;
            }
        }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg fixed-top">
    <div class="container-fluid">
        <!-- Logo and Brand -->
        <a class="navbar-brand" href="staffdashboard.php">
            <span class="navbar-logo">
                <!-- Leaf SVG Icon -->
                <svg viewBox="0 0 32 32" fill="none"><path d="M16 30 Q28 18 16 2 Q4 18 16 30 Z" fill="#43a047" stroke="#388e3c" stroke-width="2"/></svg>
            </span>
            Leaf & Roots Staff
        </a>
        <!-- Toggle Button -->
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNavStaff">
            <span class="navbar-toggler-icon"></span>
        </button>
        <!-- Navbar Items -->
        <div class="collapse navbar-collapse" id="navbarNavStaff">
            <ul class="navbar-nav ms-auto">
                <li class="nav-item">
                    <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) === 'staffdashboard.php' ? 'active' : ''; ?>" href="staffdashboard.php">
                        <i class="fas fa-home"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) === 'plants.php' ? 'active' : ''; ?>" href="plants.php">
                        <i class="fas fa-seedling"></i> Plants
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) === 'watering.php' ? 'active' : ''; ?>" href="watering.php">
                        <i class="fas fa-tint"></i> Watering
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) === 'inventory.php' ? 'active' : ''; ?>" href="inventory.php">
                        <i class="fas fa-warehouse"></i> Inventory
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link position-relative <?php echo basename($_SERVER['PHP_SELF']) === 'queries.php' ? 'active' : ''; ?>" href="queries.php">
                        <i class="fas fa-comments"></i> Queries
                        <span class="notification-badge">2</span>
                    </a>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" id="navbarDropdownStaff" role="button" data-bs-toggle="dropdown">
                        <i class="fas fa-user-circle"></i> <?php echo isset($_SESSION['staff_name']) ? htmlspecialchars($_SESSION['staff_name']) : 'Staff'; ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="staff_profile.php"><i class="fas fa-user"></i> Profile</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>