<?php
session_start();
include 'database-connection.php';

if(isset($_GET['id'])) {
    $category_id = $_GET['id'];
    
    // Update the status to 'active'
    $sql = "UPDATE categories SET status = 'active' WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $category_id);
    
    if($stmt->execute()) {
        $_SESSION['success_message'] = "Category has been successfully activated!";
    } else {
        $_SESSION['error_message'] = "Error activating category: " . $conn->error;
    }
    
    $stmt->close();
} else {
    $_SESSION['error_message'] = "No category ID provided!";
}

mysqli_close($conn);
// Redirect back to prune manager
header("Location: prune_manager.php");
exit();