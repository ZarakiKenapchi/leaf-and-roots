<?php
session_start();
include 'database-connection.php';

if (!isset($_SESSION['staff_id'])) {
    header("Location: login.php");
    exit();
}

// Set staff name in session if not set
if (!isset($_SESSION['staff_name'])) {
    $stmt = $conn->prepare("SELECT CONCAT(first_name, ' ', last_name) as staff_name FROM tbl_staff WHERE staff_id = ?");
    $stmt->bind_param("i", $_SESSION['staff_id']);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $_SESSION['staff_name'] = $result['staff_name'] ?? 'Staff';
    $stmt->close();
}

// Fetch assignment status
$stmt = $conn->prepare("
    SELECT sqm.staff_id, sqm.assigned_at, sqm.is_active,
           CONCAT(s.first_name, ' ', s.last_name) AS staff_name,
           l.email
    FROM staff_query_manager sqm 
    LEFT JOIN tbl_staff s ON sqm.staff_id = s.staff_id 
    LEFT JOIN tbl_login l ON s.login_id = l.login_id
    WHERE sqm.staff_id = ? AND sqm.is_active = 1
");
$stmt->bind_param("i", $_SESSION['staff_id']);
$stmt->execute();
$assignment = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Dynamic stats for Query Management
$total_queries = 0;
$pending_queries = 0;
$resolved_today = 0;

if ($assignment) {
    // Total queries
    $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM user_queries");
    $stmt->execute();
    $stmt->bind_result($total_queries);
    $stmt->fetch();
    $stmt->close();

    // Pending queries
    $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM user_queries WHERE status = 'Pending'");
    $stmt->execute();
    $stmt->bind_result($pending_queries);
    $stmt->fetch();
    $stmt->close();

    // Resolved today
    $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM user_queries WHERE status = 'Resolved' AND DATE(responded_at) = CURDATE()");
    $stmt->execute();
    $stmt->bind_result($resolved_today);
    $stmt->fetch();
    $stmt->close();

    // Fetch top 5 most recent pending queries
    $pending_list = [];
    $stmt = $conn->prepare("SELECT query_id, name, email, subject, created_at FROM user_queries WHERE status = 'Pending' ORDER BY created_at DESC LIMIT 5");
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $pending_list[] = $row;
    }
    $stmt->close();
}

$activity_log = [
    ['activity' => 'Responded to customer query #1234', 'created_at' => '2025-10-29 10:30:00'],
    ['activity' => 'Updated inventory for Product A', 'created_at' => '2025-10-29 09:15:00'],
    ['activity' => 'Scheduled delivery for Order #567', 'created_at' => '2025-10-28 14:20:00'],
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Dashboard - Leaf & Roots</title>

    <!-- CDN -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/aos@2.3.1/dist/aos.css">

    <style>
        :root {
            --primary-color: #8B5E3C;
            --secondary-color: #F5E9D4;
            --accent-color: #4A7043;
            --highlight-color: #E3A857;
        }

        * {
            box-sizing: border-box;
        }

        html, body {
            height: 100%;
            margin: 0;
            padding: 0;
            overflow-x: hidden;
            font-family: 'Nunito', sans-serif;
            background: var(--secondary-color);
        }

        /* Loading Overlay */
        .loading-overlay {
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: var(--primary-color);
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: opacity 0.4s ease;
        }
        .loading-spinner {
            width: 40px; height: 40px;
            border: 4px solid var(--secondary-color);
            border-top-color: var(--highlight-color);
            border-radius: 50%;
            animation: spin 0.7s linear infinite;
        }
        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* (Using shared sidebar.php for navbar/responsive behavior) */

        /* Main Content */
        .main-content {
            margin-left: 260px;
            padding: 1.5rem 2rem 2rem;
            min-height: 100vh;
            background: var(--secondary-color);
            transition: margin-left 0.3s ease;
        }

        /* MOBILE: No margin */
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 1rem;
                padding-top: 70px;
            }
            /* Ensure AOS-animated elements are visible on mobile */
            [data-aos] {
                opacity: 1 !important;
                transform: none !important;
            }
        }

        /* Cards */
        .card {
            background: #fff;
            border-radius: 1rem;
            box-shadow: 5px 5px 15px rgba(0,0,0,0.1), -5px -5px 15px rgba(255,255,255,0.8);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            overflow: hidden;
        }
        .card:hover {
            transform: translateY(-4px);
            box-shadow: 8px 8px 25px rgba(0,0,0,0.15), -8px -8px 25px rgba(255,255,255,0.9);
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
            inset: 0;
            background-image: 
                radial-gradient(circle at 20% 50%, rgba(255,255,255,0.1) 0%, transparent 50%),
                radial-gradient(circle at 80% 20%, rgba(255,255,255,0.05) 0%, transparent 50%),
                radial-gradient(circle at 40% 80%, rgba(255,255,255,0.08) 0%, transparent 50%);
            pointer-events: none;
        }

        .icon-wrapper {
            width: 48px; height: 48px;
            border-radius: 0.75rem;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--accent-color);
            transition: all 0.4s ease;
            flex-shrink: 0;
        }
        .icon-wrapper i { font-size: 1.4rem; color: #fff; }
        .card:hover .icon-wrapper { 
            transform: rotate(360deg) scale(1.1);
            box-shadow: 0 4px 15px rgba(74, 112, 67, 0.4);
        }

        /* Action Buttons */
        .action-btn {
            display: block;
            width: 100%;
            padding: 0.875rem 1.25rem;
            text-align: center;
            background: var(--highlight-color);
            color: white;
            font-weight: 600;
            font-size: 0.95rem;
            border-radius: 0.75rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            text-decoration: none;
        }
        .action-btn:hover {
            background: #f5c16c;
            transform: translateY(-2px) scale(1.02);
            box-shadow: 0 8px 25px rgba(227, 168, 87, 0.3);
            color: white !important;
        }
        .action-btn:active { 
            transform: scale(0.98);
            animation: pulse 0.3s ease;
        }
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(227, 168, 87, 0.7); }
            70% { box-shadow: 0 0 0 12px rgba(227, 168, 87, 0); }
            100% { box-shadow: 0 0 0 0 rgba(227, 168, 87, 0); }
        }

        /* Activity Items */
        .activity-item {
            border-radius: 0.75rem;
            padding: 1rem;
            transition: all 0.3s ease;
            border: 1px solid transparent;
        }
        .activity-item:hover {
            background: var(--secondary-color);
            transform: translateX(4px);
            border-color: rgba(139, 94, 60, 0.1);
        }

        .badge {
            padding: 0.375rem 0.75rem;
            border-radius: 1rem;
            font-size: 0.75rem;
            font-weight: 600;
            background: var(--accent-color);
            color: white;
        }

        /* (Sidebar overlay removed; handled by shared sidebar) */

        /* Responsive Adjustments */
        @media (max-width: 640px) {
            .main-content { 
                padding: 0.75rem; 
                padding-top: 70px; 
            }
            .p-6 { padding: 1.25rem !important; }
            .p-4 { padding: 1rem !important; }
            .text-3xl { font-size: 1.875rem !important; }
            .text-2xl { font-size: 1.5rem !important; }
            .action-btn { 
                padding: 0.75rem 1rem; 
                font-size: 0.9rem; 
            }
            .grid-cols-4 { grid-template-columns: repeat(2, 1fr) !important; }
        }

        /* Sidebar link styles are defined in sidebar.php; avoid overriding them here. */
    </style>
</head>
<body>

    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-spinner"></div>
    </div>

    <?php include 'sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">

        <!-- Welcome Card -->
        <div class="mb-8">
            <div class="card welcome-card p-8" data-aos="zoom-in">
                <div class="relative z-10">
                    <h1 class="text-3xl md:text-4xl font-bold tracking-tight mb-3">
                        Welcome back, <?php echo htmlspecialchars($_SESSION['staff_name']); ?>!
                    </h1>
                    <p class="text-xl text-gray-100 opacity-90">Manage your tasks and queries with ease</p>
                </div>
                <?php if ($assignment): ?>
                <div class="card mt-6" data-aos="fade-up">
                    <div class="p-8">
                        <h3 class="text-2xl font-bold text-gray-800 mb-6 flex items-center">
                            <i class="fas fa-inbox mr-3 text-[var(--accent-color)]"></i>
                            Pending Queries (Top 5)
                        </h3>
                        <?php if (empty($pending_list)): ?>
                            <div class="text-center py-8">
                                <i class="fas fa-check-circle text-5xl text-green-400 mb-3"></i>
                                <p class="text-gray-600">No pending queries. Great job!</p>
                            </div>
                        <?php else: ?>
                            <div class="divide-y divide-gray-100">
                                <?php foreach ($pending_list as $q): ?>
                                    <div class="py-4 flex items-start justify-between">
                                        <div class="pr-4">
                                            <div class="font-semibold text-gray-800 mb-1"><?php echo htmlspecialchars($q['subject']); ?></div>
                                            <div class="text-sm text-gray-500 flex flex-wrap gap-4">
                                                <span><i class="fas fa-user mr-1"></i><?php echo htmlspecialchars($q['name']); ?></span>
                                                <span><i class="fas fa-envelope mr-1"></i><?php echo htmlspecialchars($q['email']); ?></span>
                                                <span><i class="fas fa-clock mr-1"></i><?php echo date('M d, Y H:i', strtotime($q['created_at'])); ?></span>
                                            </div>
                                        </div>
                                        <a href="queries.php?filter=pending" class="text-[var(--accent-color)] font-semibold hover:underline whitespace-nowrap">
                                            Manage
                                            <i class="fas fa-arrow-right ml-1"></i>
                                        </a>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Assignment Status -->
        <div class="mb-8" data-aos="fade-right">
            <div class="card p-8">
                <h3 class="text-xl font-bold text-gray-800 mb-6 flex items-center">
                    <i class="fas fa-user-tie mr-3 text-[var(--accent-color)] text-2xl"></i>
                    Query Management Status
                </h3>
                <?php if ($assignment): ?>
                    <div class="p-6 rounded-2xl bg-[var(--secondary-color)] border border-[var(--accent-color)]/10">
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-2xl font-bold text-[var(--primary-color)]">✅ Active</span>
                            <span class="badge bg-[var(--accent-color)]">Assigned</span>
                        </div>
                        <p class="text-sm text-gray-600 mb-2"><i class="fas fa-envelope mr-2"></i><?php echo htmlspecialchars($assignment['email'] ?? 'N/A'); ?></p>
                        <p class="text-sm text-gray-600"><i class="fas fa-clock mr-2"></i>
                            Assigned: <?php echo isset($assignment['assigned_at']) ? date('M d, Y • H:i', strtotime($assignment['assigned_at'])) : 'N/A'; ?>
                        </p>
                    </div>
                <?php else: ?>
                    <div class="text-center py-12">
                        <i class="fas fa-user-clock text-5xl text-gray-300 mb-4"></i>
                        <p class="text-lg text-gray-600 mb-2">Not assigned to Query Management</p>
                        <p class="text-sm text-gray-500">You'll be notified when assigned</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Stats Grid -->
        <?php if ($assignment): ?>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-6 mb-8" data-aos="fade-up">
            <div class="card p-6 text-center">
                <div class="icon-wrapper mx-auto mb-4"><i class="fas fa-hourglass-half"></i></div>
                <h3 class="text-lg font-semibold text-gray-800 mb-2">Pending Queries</h3>
                <p class="text-4xl font-bold text-[var(--primary-color)] mb-1"><?php echo (int)$pending_queries; ?></p>
                <p class="text-sm text-gray-500">Awaiting response</p>
            </div>
            <div class="card p-6 text-center">
                <div class="icon-wrapper mx-auto mb-4"><i class="fas fa-check-circle"></i></div>
                <h3 class="text-lg font-semibold text-gray-800 mb-2">Resolved Today</h3>
                <p class="text-4xl font-bold text-[var(--primary-color)] mb-1"><?php echo (int)$resolved_today; ?></p>
                <p class="text-sm text-gray-500">Completed</p>
            </div>
            <div class="card p-6 text-center">
                <div class="icon-wrapper mx-auto mb-4"><i class="fas fa-inbox"></i></div>
                <h3 class="text-lg font-semibold text-gray-800 mb-2">Total Queries</h3>
                <p class="text-4xl font-bold text-[var(--primary-color)] mb-1"><?php echo (int)$total_queries; ?></p>
                <p class="text-sm text-gray-500">All time</p>
            </div>
        </div>
        <?php endif; ?>

        <!-- Activity + Quick Actions -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2">
                <div class="card" data-aos="fade-left">
                    <div class="p-8">
                        <h3 class="text-2xl font-bold text-gray-800 mb-6 flex items-center">
                            <i class="fas fa-history mr-3 text-[var(--accent-color)]"></i>
                            Recent Activity
                        </h3>
                        <div class="space-y-3">
                            <?php if (empty($activity_log)): ?>
                                <div class="text-center py-12">
                                    <i class="fas fa-clock text-6xl text-gray-200 mb-4"></i>
                                    <p class="text-gray-500">No recent activity</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($activity_log as $activity): ?>
                                    <div class="activity-item flex justify-between items-start">
                                        <div class="flex-1">
                                            <p class="font-semibold text-gray-800 mb-1"><?php echo htmlspecialchars($activity['activity']); ?></p>
                                            <p class="text-xs text-gray-500"><?php echo date('M d, Y • H:i', strtotime($activity['created_at'])); ?></p>
                                        </div>
                                        <span class="badge ml-4 flex-shrink-0">Recent</span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card" data-aos="fade-right">
                <div class="p-8">
                    <h3 class="text-2xl font-bold mb-6 flex items-center text-[var(--accent-color)]">
                        <i class="fas fa-bolt mr-3"></i>
                        Quick Actions
                    </h3>
                    <div class="space-y-3">
                        <a href="blog_add_staff.php" class="action-btn">
                            <i class="fas fa-box mr-2"></i>Blog
                        </a>
                        <a href="queries.php" class="action-btn">
                            <i class="fas fa-comments mr-2"></i>Queries
                        </a>
                        <a href="staff_settings.php" class="action-btn">
                            <i class="fas fa-user mr-2"></i>Profile
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <script>
        // Initialize AOS
        AOS.init({ 
            duration: 800, 
            easing: 'ease-out-cubic', 
            once: true, 
            offset: 50 
        });

        document.addEventListener('DOMContentLoaded', function () {
            const loadingOverlay = document.getElementById('loadingOverlay');
            if (loadingOverlay) {
                loadingOverlay.style.opacity = '0';
                setTimeout(() => {
                    loadingOverlay.style.display = 'none';
                }, 400);
            }
        });
    </script>
</body>
</html>