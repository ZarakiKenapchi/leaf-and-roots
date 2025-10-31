<?php
// Ensure session is started
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Validate session and redirect to login if not authenticated
if (!isset($_SESSION['staff_name'])) {
    header("Location: /login.php");
    exit();
}

// Get staff name, default to 'Staff Member' if not set
$staff_name = isset($_SESSION['staff_name']) ? htmlspecialchars($_SESSION['staff_name'], ENT_QUOTES, 'UTF-8') : 'Staff Member';

// Get current file name for active link highlighting
$current_page = basename($_SERVER['PHP_SELF']);

// Set defaults
$is_query_manager = false;
$pending_query_count = 0;
$profile_pic_path = 'uploads/staff/default.png'; // Default picture

if (isset($_SESSION['staff_id'])) {
    include 'database-connection.php';

    // Fetch profile picture from tbl_staff
    $stmt_pic = $conn->prepare("SELECT profilepicture FROM tbl_staff WHERE staff_id = ?");
    $stmt_pic->bind_param("i", $_SESSION['staff_id']);
    $stmt_pic->execute();
    $result_pic = $stmt_pic->get_result();
    if ($row_pic = $result_pic->fetch_assoc()) {
        $picture_filename = $row_pic['profilepicture'];
        if (!empty($picture_filename) && $picture_filename !== 'default.png') {
            $potential_path = 'uploads/staff/' . $picture_filename;
            if (file_exists($potential_path)) {
                $profile_pic_path = $potential_path;
            }
        }
    }
    $stmt_pic->close();

    // Always fetch the latest staff name to reflect updates immediately
    $stmt_name = $conn->prepare("SELECT CONCAT(first_name, ' ', last_name) AS staff_name FROM tbl_staff WHERE staff_id = ?");
    $stmt_name->bind_param("i", $_SESSION['staff_id']);
    $stmt_name->execute();
    $result_name = $stmt_name->get_result();
    if ($row_name = $result_name->fetch_assoc()) {
        $fresh_name = trim($row_name['staff_name'] ?? '');
        if ($fresh_name !== '') {
            $_SESSION['staff_name'] = $fresh_name;
            $staff_name = htmlspecialchars($fresh_name, ENT_QUOTES, 'UTF-8');
        }
    }
    $stmt_name->close();

    // Check if the logged-in staff is assigned for query management
    $stmt = $conn->prepare("SELECT staff_id FROM staff_query_manager WHERE staff_id = ? AND is_active = 1");
    $stmt->bind_param("i", $_SESSION['staff_id']);
    $stmt->execute();
    $assignment = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $is_query_manager = $assignment ? true : false;

    // Get count of pending queries for badge
    if ($is_query_manager) {
        $pending_stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM user_queries WHERE status = 'Pending'");
        $pending_stmt->execute();
        $pending_stmt->bind_result($pending_query_count);
        $pending_stmt->fetch();
        $pending_stmt->close();
    }
}
?>

<div class="sidebar">
    <div>
        <div class="sidebar-logo">
            <i class="fas fa-leaf"></i> Leaf & Roots
            <div class="hamburger">
                <i class="fas fa-bars"></i>
            </div>
        </div>
        <nav class="sidebar-nav">
            <a href="staffdashboard.php" class="<?php echo $current_page === 'staffdashboard.php' ? 'active' : ''; ?>"><i class="fas fa-home"></i> Dashboard</a>
            <a href="category_add_staff.php" class="<?php echo $current_page === 'category_add_staff.php' ? 'active' : ''; ?>"><i class="fas fa-list"></i> Category</a>
            <a href="plant_add_staff.php" class="<?php echo $current_page === 'plant_add_staff.php' ? 'active' : ''; ?>"><i class="fa-solid fa-seedling"></i> Plant</a>
            <?php if ($is_query_manager): ?>
            <a href="queries.php" class="<?php echo $current_page === 'queries.php' ? 'active' : ''; ?>">
                <i class="fas fa-question-circle"></i> Queries
                <?php if ($pending_query_count > 0): ?>
                    <span class="sidebar-badge"><?php echo $pending_query_count; ?></span>
                <?php endif; ?>
            </a>
            <?php else: ?>
                <a href="#" onclick="showQueryAccessMessage()" class="queries-disabled"><i class="fas fa-question-circle"></i> Queries</a>
            <?php endif; ?>
            <a href="blog_add_staff.php" class="<?php echo $current_page === 'blog_add_staff.php' ? 'active' : ''; ?>"><i class="fas fa-blog"></i> Add blog</a>
            <a href="staff_settings.php" class="<?php echo $current_page === 'staff_settings.php' ? 'active' : ''; ?>"><i class="fas fa-gear"></i> Settings</a>
            <!-- <a href="schedule.php" class="<?php echo $current_page === 'schedule.php' ? 'active' : ''; ?>"><i class="fas fa-calendar"></i> Schedule</a>
            <a href="tasks.php" class="<?php echo $current_page === 'tasks.php' ? 'active' : ''; ?>"><i class="fas fa-clipboard-list"></i> Tasks</a> -->
        </nav>
    </div>
    <div class="sidebar-footer">
        <div class="sidebar-user">
            <img src="<?php echo htmlspecialchars($profile_pic_path) . '?t=' . time(); ?>" alt="User Avatar">
            <div class="sidebar-user-info">
                <p><?php echo $staff_name; ?></p>
                <span>Staff</span>
            </div>
        </div>
        <a href="logout.php" class="logout-btn" onclick="logoutFallback(event)">
            <i class="fas fa-sign-out-alt"></i> Logout
        </a>
    </div>
</div>

<style>
    .sidebar {
        position: fixed;
        top: 0;
        left: 0;
        width: 260px;
        height: 100vh;
        background: linear-gradient(180deg, #ffffff 0%, #f9f9f9 100%);
        box-shadow: 2px 0 15px rgba(0, 0, 0, 0.05);
        padding: 1.5rem;
        z-index: 1000;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .sidebar-logo {
        display: flex;
        align-items: center;
        font-size: 1.6rem;
        font-weight: 700;
        color: var(--primary-color);
        margin-bottom: 2rem;
    }
    .sidebar-logo i {
        margin-right: 0.5rem;
        font-size: 2rem;
        color: var(--accent-color);
    }
    .sidebar-nav {
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
    }
    .sidebar-nav a {
        display: flex;
        align-items: center;
        padding: 0.75rem 1rem;
        color: #4a4a4a;
        border-radius: 0.5rem;
        transition: all 0.3s ease;
        font-size: 1.1rem;
        font-weight: 500;
        text-decoration: none;
    }
    .sidebar-nav a i {
        margin-right: 0.75rem;
        font-size: 1.2rem;
    }
    .sidebar-nav a:hover {
        background: var(--accent-color);
        color: #fff;
        transform: translateX(5px);
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
    }
    .sidebar-nav a.active {
        background: var(--accent-color);
        color: #fff;
        font-weight: 600;
    }
    .sidebar-footer {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }
    .sidebar-user {
        display: flex;
        align-items: center;
        padding: 0.5rem 0;
        border-top: 1px solid #e5e5e5;
    }
    .sidebar-user img {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        margin-right: 0.75rem;
    }
    .sidebar-user-info {
        flex: 1;
    }
    .sidebar-user-info p {
        font-size: 0.9rem;
        font-weight: 600;
        color: #4a4a4a;
    }
    .sidebar-user-info span {
        font-size: 0.75rem;
        color: #888;
    }
    .logout-btn {
        display: flex;
        align-items: center;
        gap: 0.7em;
        background: linear-gradient(90deg, #e53935 0%, #e35d5b 100%);
        color: #fff;
        border: none;
        border-radius: 0.9em;
        padding: 0.5em 1.5em;
        font-size: 1.1em;
        font-weight: 600;
        box-shadow: 0 2px 12px rgba(229, 57, 53, 0.08);
        transition: background 0.3s, box-shadow 0.3s, transform 0.2s;
        cursor: pointer;
        text-decoration: none;
        justify-content: center;
        margin-top: 0.75rem; /* add a bit of gap from previous items */
    }
    /* Ensure logout text and icon remain white */
    .logout-btn,
    .logout-btn i {
        color: #ffffff !important;
    }
    .logout-btn:hover {
        background: linear-gradient(90deg, #d32f2f 0%, #e35d5b 100%);
        box-shadow: 0 4px 18px rgba(229, 57, 53, 0.18);
        transform: scale(1.04) translateY(-2px);
    }
    .logout-btn:hover,
    .logout-btn:hover i {
        color: #ffffff !important;
    }
    @keyframes pulse {
        0% { box-shadow: 0 0 0 0 rgba(229, 57, 53, 0.7); }
        70% { box-shadow: 0 0 0 10px rgba(229, 57, 53, 0); }
        100% { box-shadow: 0 0 0 0 rgba(229, 57, 53, 0); }
    }
    .logout-btn:active {
        animation: pulse 0.4s;
        transform: scale(0.97);
    }
    @media (max-width: 768px) {
        .sidebar {
            width: 100%;
            height: auto;
            position: static;
            box-shadow: none;
            padding: 1rem;
        }
        /* Place the hamburger at the end (right side) on mobile */
        .sidebar-logo {
            width: 100%;
            justify-content: space-between;
        }
        .sidebar-nav {
            display: none;
        }
        .sidebar-nav.active {
            display: flex;
        }
        .sidebar-footer {
            display: none;
        }
        .sidebar-footer.active {
            display: flex;
        }
        .sidebar-user {
            display: none;
        }
        .hamburger {
            display: block;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--primary-color);
            margin-left: auto;
        }
    }
    @media (min-width: 769px) {
        .hamburger {
            display: none;
        }
    }
    
    .queries-disabled {
        opacity: 0.6;
        cursor: not-allowed;
        position: relative;
    }
    
    .queries-disabled:hover {
        background: #f8f9fa !important;
        color: #6c757d !important;
        transform: none !important;
        box-shadow: none !important;
    }
    
    .queries-disabled::after {
        content: "🔒";
        position: absolute;
        right: 10px;
        top: 50%;
        transform: translateY(-50%);
        font-size: 0.8rem;
    }
    
    .sidebar-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 22px;
        height: 22px;
        padding: 0 7px;
        font-size: 0.85em;
        font-weight: 700;
        color: #fff;
        background: linear-gradient(135deg, #e53935 60%, #e35d5b 100%);
        border-radius: 999px;
        margin-left: 10px;
        vertical-align: middle;
        box-shadow: 0 2px 8px rgba(229,57,53,0.12);
        /* border: 2px solid #fff; */
        transition: background 0.2s, box-shadow 0.2s;
        letter-spacing: 0.02em;
    }
    .sidebar-nav a.active .sidebar-badge {
        background: linear-gradient(135deg, #b71c1c 60%, #e53935 100%);
        box-shadow: 0 4px 12px rgba(229,57,53,0.18);
        border-color: #f9f9f9;
    }
</style>

<script>
    // Toggle sidebar navigation and footer on mobile
    document.querySelector('.hamburger').addEventListener('click', () => {
        document.querySelector('.sidebar-nav').classList.toggle('active');
        document.querySelector('.sidebar-footer').classList.toggle('active');
    });

    // Fallback for logout if PHP redirect fails
    function logoutFallback(event) {
        // Allow default behavior (PHP redirect) to proceed
        // If it fails (e.g., headers issue), this runs after a delay
        setTimeout(() => {
            if (window.location.pathname !== '/login.php') {
                window.location.href = '/login.php';
            }
        }, 1000);
    }
    
    // Function to show query access message
    function showQueryAccessMessage() {
        // Remove any existing modal
        const oldModal = document.getElementById('query-access-modal');
        if (oldModal) oldModal.remove();

        // Create overlay
        const overlay = document.createElement('div');
        overlay.id = 'query-access-modal';
        overlay.style.cssText = `
            position: fixed; top: 0; left: 0; width: 100vw; height: 100vh;
            background: rgba(0,0,0,0.45); z-index: 9999; display: flex; align-items: center; justify-content: center;
        `;

        // Create modal box
        const modal = document.createElement('div');
        modal.style.cssText = `
            background: #fff; border-radius: 16px; max-width: 370px; width: 90%; padding: 2rem 1.5rem 1.5rem 1.5rem;
            box-shadow: 0 8px 32px rgba(0,0,0,0.18); text-align: center; position: relative;
            font-family: 'Poppins', sans-serif;
        `;

        modal.innerHTML = `
            <div style="font-size: 2.5rem; color: #e53935; margin-bottom: 0.5rem;">
                <i class="fas fa-lock"></i>
            </div>
            <h3 style="color: #1b4d3e; font-weight: 600; margin-bottom: 0.5rem;">Access Restricted</h3>
            <p style="color: #444; font-size: 1rem; margin-bottom: 1.5rem;">
                You do not have permission to manage queries.<br>
                Please contact your administrator if you believe this is a mistake.
            </p>
            <button style="
                background: linear-gradient(90deg, #1b4d3e 0%, #2d7a5e 100%);
                color: #fff; border: none; border-radius: 8px; padding: 0.6em 2em;
                font-weight: 600; font-size: 1rem; cursor: pointer; box-shadow: 0 2px 8px rgba(27,77,62,0.08);
                transition: background 0.2s;
            " onclick="document.getElementById('query-access-modal').remove()">OK</button>
        `;

        overlay.appendChild(modal);
        document.body.appendChild(overlay);

        // Close modal when clicking outside
        overlay.addEventListener('click', function(e) {
            if (e.target === overlay) overlay.remove();
        });
    }
</script>

<span class="error-message text-danger" style="display: none; font-size: 0.875rem; margin-top: 0.25rem;" id="plantNameError">
</span>