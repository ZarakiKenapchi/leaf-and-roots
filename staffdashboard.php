<?php
session_start();
include 'database-connection.php';

if (!isset($_SESSION['staff_id'])) {
    header("Location: login.php");
    exit();
}

// Fetch staff assignment status for query management
$stmt = $conn->prepare("SELECT sqm.staff_id, sqm.assigned_at, sqm.is_active,
                        CONCAT(s.first_name, ' ', s.last_name) as staff_name,
                        l.email
                        FROM staff_query_manager sqm 
                        LEFT JOIN tbl_staff s ON sqm.staff_id = s.staff_id 
                        LEFT JOIN tbl_login l ON s.login_id = l.login_id
                        WHERE sqm.staff_id = ? AND sqm.is_active = 1");
$stmt->bind_param("i", $_SESSION['staff_id']);
$stmt->execute();
$assignment = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Fetch dynamic counts (replace with actual queries)
$tasks_count = 0; // Placeholder: Query for pending tasks
$messages_count = 0; // Placeholder: Query for unread messages
$schedule_count = 0; // Placeholder: Query for today's schedule
$alerts_count = 0; // Placeholder: Query for new alerts
$activity_log = []; // Placeholder: Query for recent activity
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Dashboard - Leaf & Roots</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #8B5E3C; /* Earthy Brown */
            --secondary-color: #F5E9D4; /* Warm Cream */
            --accent-color: #4A7043; /* Olive Green */
            --highlight-color: #E3A857; /* Golden Amber */
        }
        html, body {
            height: 100%;
            margin: 0;
            padding: 0;
            overflow-x: hidden;
        }
        body {
            font-family: 'Nunito', sans-serif;
            background: var(--secondary-color);
            min-height: 100vh;
            margin: 0 !important;
            padding: 0 !important;
        }
        /* Reset margins for common elements */
        h1, h2, h3, h4, h5, h6, p {
            margin: 0;
        }
        .main-content {
            margin-left: 260px;
            padding: 1rem 2rem 2rem 2rem;
            min-height: 100vh;
            background: var(--secondary-color);
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
        }
        .main-content > *:first-child {
            margin-top: 0 !important;
        }
        .main-content > *:last-child {
            margin-bottom: 0 !important;
        }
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
        .loading-spinner {
            width: 40px;
            height: 40px;
            border: 4px solid var(--secondary-color);
            border-top-color: var(--highlight-color);
            border-radius: 50%;
            animation: spin 0.7s linear infinite;
        }
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        .card {
            background: #fff;
            border-radius: 1rem;
            box-shadow: 5px 5px 15px rgba(0, 0, 0, 0.1), -5px -5px 15px rgba(255, 255, 255, 0.8);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        .card:hover {
            transform: translateY(-3px);
            box-shadow: 8px 8px 20px rgba(0, 0, 0, 0.12), -8px -8px 20px rgba(255, 255, 255, 0.9);
        }
        .welcome-card {
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            color: #fff;
            border-radius: 1rem;
            position: relative;
            overflow: hidden;
        }
        .welcome-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><path d="M20 20c2-2 5-2 7 0l5 5 5-5c2-2 5-2 7 0s2 5 0 7l-5 5 5 5c2 2 2 5 0 7s-5 2-7 0l-5-5-5 5c-2 2-5 2-7 0s-2-5 0-7l5-5-5-5c-2-2-2-5 0-7z" fill="rgba(255,255,255,0.1)"/></svg>');
            background-size: 50px 50px;
            opacity: 0.15;
        }
        .icon-wrapper {
            width: 48px;
            height: 48px;
            border-radius: 0.75rem;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--accent-color);
            transition: transform 0.3s ease;
        }
        .icon-wrapper i {
            font-size: 1.4rem;
            color: #fff;
        }
        .card:hover .icon-wrapper {
            transform: rotate(360deg);
        }
        .action-btn {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border-radius: 0.5rem;
            position: relative;
            overflow: hidden;
        }
        .action-btn:hover {
            background: #f5c16c !important;
            color: #fff;
            transform: scale(1.04) translateY(-2px);
            box-shadow: 0 6px 24px rgba(227, 168, 87, 0.25);
        }
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(227, 168, 87, 0.7); }
            70% { box-shadow: 0 0 0 10px rgba(227, 168, 87, 0); }
            100% { box-shadow: 0 0 0 0 rgba(227, 168, 87, 0); }
        }
        .action-btn:active {
            animation: pulse 0.4s;
            transform: scale(0.97);
        }
        .activity-item {
            border-radius: 0.5rem;
            padding: 0.75rem;
            transition: all 0.3s ease;
        }
        .activity-item:hover {
            background: var(--secondary-color);
            transform: translateX(3px);
        }
        .badge {
            padding: 0.3rem 0.6rem;
            border-radius: 0.75rem;
            font-size: 0.75rem;
            font-weight: 600;
        }
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 1rem;
            }
        }
        .quick-actions-card {
            background: #fff !important;
            color: inherit !important;
            border: none;
            box-shadow: 5px 5px 15px rgba(0, 0, 0, 0.1), -5px -5px 15px rgba(255, 255, 255, 0.8);
        }
    </style>
</head>
<body>
    <!-- Loading Overlay -->
    <div class="loading-overlay">
        <div class="loading-spinner"></div>
    </div>

    <!-- Sidebar -->
    <?php include 'sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Welcome Card -->
        <div class="welcome-card-wrapper mb-6">
            <div class="card welcome-card" data-aos="zoom-in">
                <div class="p-6 relative">
                    <h2 class="text-2xl font-bold tracking-tight">Welcome, <?php echo htmlspecialchars($_SESSION['staff_name']); ?>! 🌿</h2>
                    <p class="text-gray-100">Manage your tasks and queries with ease</p>
                </div>
            </div>
        </div>

        <!-- Assignment Status -->
        <div class="mb-6">
            <div class="card" data-aos="fade-right">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-3 flex items-center">
                        <i class="fas fa-user-tie mr-2 text-[var(--accent-color)]"></i>Query Management
                    </h3>
                    <?php if ($assignment): ?>
                        <div class="p-4 rounded-lg bg-[var(--secondary-color)]">
                            <p class="font-medium text-gray-800">Assigned to Query Management</p>
                            <p class="text-sm text-gray-600"><i class="fas fa-envelope mr-2"></i><?php echo htmlspecialchars($assignment['email'] ?? 'N/A'); ?></p>
                            <p class="text-sm text-gray-600"><i class="fas fa-clock mr-2"></i>Assigned since: <?php echo isset($assignment['assigned_at']) ? date('M d, Y H:i', strtotime($assignment['assigned_at'])) : 'N/A'; ?></p>
                        </div>
                    <?php else: ?>
                        <p class="text-sm text-gray-600">You are not currently assigned to query management.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="card" data-aos="fade-up" data-aos-delay="100">
                <div class="p-4 text-center">
                    <div class="icon-wrapper mx-auto">
                        <i class="fas fa-tasks"></i>
                    </div>
                    <h3 class="text-base font-semibold text-gray-800 mt-2">Tasks</h3>
                    <p class="text-3xl font-bold text-[var(--primary-color)]"><?php echo $tasks_count; ?></p>
                    <p class="text-sm text-gray-500">Pending</p>
                </div>
            </div>
            <div class="card" data-aos="fade-up" data-aos-delay="200">
                <div class="p-4 text-center">
                    <div class="icon-wrapper mx-auto">
                        <i class="fas fa-envelope"></i>
                    </div>
                    <h3 class="text-base font-semibold text-gray-800 mt-2">Messages</h3>
                    <p class="text-3xl font-bold text-[var(--primary-color)]"><?php echo $messages_count; ?></p>
                    <p class="text-sm text-gray-500">Unread</p>
                </div>
            </div>
            <div class="card" data-aos="fade-up" data-aos-delay="300">
                <div class="p-4 text-center">
                    <div class="icon-wrapper mx-auto">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                    <h3 class="text-base font-semibold text-gray-800 mt-2">Schedule</h3>
                    <p class="text-3xl font-bold text-[var(--primary-color)]"><?php echo $schedule_count; ?></p>
                    <p class="text-sm text-gray-500">Today</p>
                </div>
            </div>
            <div class="card" data-aos="fade-up" data-aos-delay="400">
                <div class="p-4 text-center">
                    <div class="icon-wrapper mx-auto">
                        <i class="fas fa-bell"></i>
                    </div>
                    <h3 class="text-base font-semibold text-gray-800 mt-2">Alerts</h3>
                    <p class="text-3xl font-bold text-[var(--primary-color)]"><?php echo $alerts_count; ?></p>
                    <p class="text-sm text-gray-500">New</p>
                </div>
            </div>
        </div>

        <!-- Activity and Quick Actions -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <!-- Recent Activity -->
            <div class="lg:col-span-2">
                <div class="card" data-aos="fade-left">
                    <div class="p-6">
                        <h3 class="text-lg font-semibold text-gray-800 mb-3">Recent Activity</h3>
                        <div class="space-y-2">
                            <?php if (empty($activity_log)): ?>
                                <p class="text-sm text-gray-500">No recent activity to display.</p>
                            <?php else: ?>
                                <?php foreach ($activity_log as $activity): ?>
                                    <div class="activity-item flex justify-between items-center p-3">
                                        <div>
                                            <p class="text-sm font-medium text-gray-800"><?php echo htmlspecialchars($activity['activity']); ?></p>
                                            <p class="text-xs text-gray-500"><?php echo date('M d, Y H:i', strtotime($activity['created_at'])); ?></p>
                                        </div>
                                        <span class="badge bg-[var(--accent-color)] text-white">Recent</span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="card quick-actions-card" data-aos="fade-right">
                <div class="p-6">
                    <h3 class="text-lg font-semibold mb-3" style="color:var(--accent-color);">Quick Actions</h3>
                    <div class="space-y-2">
                        <a href="inventory.php" class="action-btn block w-full px-4 py-2 text-white text-center" style="background: #E3A857;">Inventory</a>
                        <a href="queries.php" class="action-btn block w-full px-4 py-2 text-white text-center" style="background: #E3A857;">Queries</a>
                        <a href="schedule.php" class="action-btn block w-full px-4 py-2 text-white text-center" style="background: #E3A857;">Schedule</a>
                        <a href="tasks.php" class="action-btn block w-full px-4 py-2 text-white text-center" style="background: #E3A857;">Tasks</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <script>
        AOS.init({
            duration: 500,
            easing: 'ease-in-out',
            once: true,
            offset: 0
        });

        window.addEventListener('load', function() {
            const loadingOverlay = document.querySelector('.loading-overlay');
            loadingOverlay.style.opacity = '0';
            setTimeout(() => {
                loadingOverlay.style.display = 'none';
            }, 400);

            // Hamburger menu toggle for mobile
            const hamburger = document.querySelector('.hamburger');
            const sidebarNav = document.querySelector('.sidebar-nav');
            if (hamburger && sidebarNav) {
                hamburger.addEventListener('click', () => {
                    sidebarNav.classList.toggle('active');
                });
            }
        });

        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                e.preventDefault();
                document.querySelector(this.getAttribute('href')).scrollIntoView({
                    behavior: 'smooth'
                });
            });
        });
    </script>
</body>
</html>