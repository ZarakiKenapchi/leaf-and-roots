<?php
session_start();
include 'database-connection.php';

// PHPMailer imports and autoload
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require 'vendor/autoload.php';

if (!isset($_SESSION['staff_id'])) {
    header("Location: login.php");
    exit();
}

$stmt = $conn->prepare("SELECT staff_id, is_active FROM staff_query_manager WHERE staff_id = ? AND is_active = 1");
$stmt->bind_param("i", $_SESSION['staff_id']);
$stmt->execute();
$assignment = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$assignment) {
    $error_message = "You are not authorized to manage queries. Please contact the administrator to get assigned for query management duties.";
} else {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['query_id']) && isset($_POST['response'])) {
        $query_id = $_POST['query_id'];
        $response = trim($_POST['response']);
        if (!empty($response)) {
            $stmt = $conn->prepare("UPDATE user_queries SET response = ?, status = 'Resolved', responded_at = CURRENT_TIMESTAMP WHERE query_id = ?");
            $stmt->bind_param("si", $response, $query_id);
            if ($stmt->execute()) {
                // Fetch user query details for email
                $fetch_stmt = $conn->prepare("SELECT name, email, subject, message FROM user_queries WHERE query_id = ?");
                $fetch_stmt->bind_param("i", $query_id);
                $fetch_stmt->execute();
                $result = $fetch_stmt->get_result();
                $query = $result->fetch_assoc();
                $fetch_stmt->close();
                if ($query && !empty($query['email'])) {
                    $to = $query['email'];
                    $subject = "Response to your query: " . $query['subject'];
                    $body = "<p>Dear " . htmlspecialchars($query['name']) . ",</p>"
                        . "<p>Thank you for reaching out to Leaf & Roots. Here is our response to your query:</p>"
                        . "<hr><strong>Your Query:</strong><br>" . nl2br(htmlspecialchars($query['message'])) . "<hr>"
                        . "<strong>Our Response:</strong><br>" . nl2br(htmlspecialchars($response)) . "<br><br>"
                        . "<p>If you have further questions, feel free to reply or contact us again.</p>"
                        . "<p>Best regards,<br>Leaf & Roots Team</p>";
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
                        $mail->addAddress($to, $query['name']);
                        $mail->addReplyTo('leafandroots743@gmail.com', 'Leaf & Roots');
                        $mail->isHTML(true);
                        $mail->Subject = $subject;
                        $mail->Body = $body;
                        $mail->AltBody = strip_tags($body);
                        $mail->send();
                        $_SESSION['success'] = "Response sent successfully and email notification delivered!";
                    } catch (Exception $e) {
                        $_SESSION['success'] = "Response sent, but email notification failed: " . $mail->ErrorInfo;
                    }
                } else {
                    $_SESSION['success'] = "Response sent successfully! (No email address found for user)";
                }
            } else {
                $_SESSION['error'] = "Failed to send response. Please try again.";
            }
            $stmt->close();
        }
    }
    $filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
    $sql = "SELECT * FROM user_queries";
    if ($filter === 'pending') {
        $sql .= " WHERE status = 'Pending'";
    } elseif ($filter === 'resolved') {
        $sql .= " WHERE status = 'Resolved'";
    }
    $sql .= " ORDER BY created_at DESC";
    $queries = [];
    $stmt = $conn->prepare($sql);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $queries[] = $row;
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Queries - Leaf & Roots</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #8B5E3C;
            --secondary-color: #F5E9D4;
            --accent-color: #4A7043;
            --highlight-color: #E3A857;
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
        .main-content {
            margin-left: 260px;
            padding: 1rem 2rem 2rem 2rem;
            min-height: 100vh;
            background: var(--secondary-color);
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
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
        .status-badge {
            padding: 0.3rem 0.8rem;
            border-radius: 0.75rem;
            font-size: 0.85rem;
            font-weight: 600;
            background: var(--highlight-color);
            color: #fff;
        }
        .status-pending { background: #fff3cd; color: #856404; }
        .status-resolved { background: #d4edda; color: #155724; }
        .btn-respond {
            background: var(--accent-color);
            color: #fff;
            border: none;
            border-radius: 8px;
            padding: 0.6em 2em;
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(27,77,62,0.08);
            transition: background 0.2s;
        }
        .btn-respond:hover {
            background: var(--primary-color);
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
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 1rem;
            }
        }
    </style>
</head>
<body>
    <!-- Loading Overlay -->
    <div class="loading-overlay">
        <div class="loading-spinner"></div>
    </div>

    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <?php if (isset($error_message)): ?>
            <div class="card p-8 max-w-lg mx-auto mt-16 text-center">
                <div class="text-4xl text-red-500 mb-4"><i class="fas fa-lock"></i></div>
                <h2 class="text-2xl font-bold mb-2 text-gray-800">Access Restricted</h2>
                <p class="text-gray-600 mb-6"><?php echo $error_message; ?></p>
                <a href="staffdashboard.php" class="btn-respond">Back to Dashboard</a>
            </div>
        <?php else: ?>
            <div class="mb-8">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-4">
                    <h1 class="text-2xl font-bold text-[var(--primary-color)] flex items-center gap-2">
                        <i class="fas fa-question-circle"></i> Manage User Queries
                    </h1>
                    <div class="flex items-center gap-2 mt-3 sm:mt-0">
                        <!-- <label for="queryFilter" class="font-semibold text-gray-700">Filter:</label> -->
                        <div class="relative">
                            <select id="queryFilter"
                                class="appearance-none border border-gray-300 rounded-lg pl-4 pr-10 py-2 bg-white text-gray-800 font-medium focus:outline-none focus:ring-2 focus:ring-[var(--accent-color)] transition"
                                onchange="window.location.href='?filter='+this.value">
                                <option value="all" <?php echo $filter === 'all' ? 'selected' : ''; ?>>All Queries</option>
                                <option value="pending" <?php echo $filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="resolved" <?php echo $filter === 'resolved' ? 'selected' : ''; ?>>Resolved</option>
                            </select>
                            <span class="pointer-events-none absolute right-3 top-1/2 transform -translate-y-1/2 text-gray-400">
                                <i class="fas fa-chevron-down"></i>
                            </span>
                        </div>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="card p-4 text-center">
                        <div class="icon-wrapper mx-auto mb-2"><i class="fas fa-inbox"></i></div>
                        <div class="text-lg font-semibold text-gray-800">Total Queries</div>
                        <div class="text-2xl font-bold text-[var(--primary-color)]"><?php echo count($queries); ?></div>
                    </div>
                    <div class="card p-4 text-center">
                        <div class="icon-wrapper mx-auto mb-2"><i class="fas fa-hourglass-half"></i></div>
                        <div class="text-lg font-semibold text-gray-800">Pending</div>
                        <div class="text-2xl font-bold text-yellow-600"><?php echo count(array_filter($queries, function($q) { return $q['status'] === 'Pending'; })); ?></div>
                    </div>
                    <div class="card p-4 text-center">
                        <div class="icon-wrapper mx-auto mb-2"><i class="fas fa-check-circle"></i></div>
                        <div class="text-lg font-semibold text-gray-800">Resolved</div>
                        <div class="text-2xl font-bold text-green-600"><?php echo count(array_filter($queries, function($q) { return $q['status'] === 'Resolved'; })); ?></div>
                    </div>
                </div>
            </div>
            <?php if (empty($queries)): ?>
                <div class="card p-8 text-center mt-8">
                    <div class="text-3xl text-gray-400 mb-2"><i class="fas fa-inbox"></i></div>
                    <h4 class="text-lg font-semibold mb-2">No Queries Found</h4>
                    <p class="text-gray-500">There are no queries matching your current filter.</p>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-1 gap-6">
                    <?php foreach ($queries as $query): ?>
                        <div class="card p-6">
                            <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center mb-2">
                                <div>
                                    <div class="text-lg font-bold text-gray-800"><?php echo htmlspecialchars($query['subject']); ?></div>
                                    <div class="flex flex-wrap gap-4 text-sm text-gray-500 mt-1">
                                        <span><i class="fas fa-user mr-1"></i><?php echo htmlspecialchars($query['name']); ?></span>
                                        <span><i class="fas fa-envelope mr-1"></i><?php echo htmlspecialchars($query['email']); ?></span>
                                        <span><i class="fas fa-clock mr-1"></i><?php echo date('M d, Y H:i', strtotime($query['created_at'])); ?></span>
                                    </div>
                                </div>
                                <span class="status-badge status-<?php echo strtolower($query['status']); ?> mt-2 sm:mt-0">
                                    <?php echo $query['status']; ?>
                                </span>
                            </div>
                            <div class="bg-gray-50 rounded p-4 my-3">
                                <strong>Message:</strong><br>
                                <?php echo nl2br(htmlspecialchars($query['message'])); ?>
                            </div>
                            <?php if ($query['status'] === 'Resolved' && !empty($query['response'])): ?>
                                <div class="bg-green-50 rounded p-4 my-2">
                                    <strong>Response:</strong><br>
                                    <?php echo nl2br(htmlspecialchars($query['response'])); ?>
                                    <div class="mt-2 text-xs text-gray-500">
                                        <i class="fas fa-clock mr-1"></i>Responded on: <?php echo date('M d, Y H:i', strtotime($query['responded_at'])); ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <?php if ($query['status'] === 'Pending'): ?>
                                <form method="POST" class="mt-4">
                                    <input type="hidden" name="query_id" value="<?php echo $query['query_id']; ?>">
                                    <label for="response_<?php echo $query['query_id']; ?>" class="block font-semibold mb-1">Your Response:</label>
                                    <textarea name="response" id="response_<?php echo $query['query_id']; ?>" class="w-full border border-gray-300 rounded p-2 mb-2" placeholder="Type your response here..." required></textarea>
                                    <button type="submit" class="btn-respond"><i class="fas fa-paper-plane mr-2"></i>Send Response</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        window.addEventListener('load', function() {
            const loadingOverlay = document.querySelector('.loading-overlay');
            loadingOverlay.style.opacity = '0';
            setTimeout(() => {
                loadingOverlay.style.display = 'none';
            }, 400);
        });
    </script>
</body>
</html>