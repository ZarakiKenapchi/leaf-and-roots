<?php
session_start();
include 'database-connection.php';

if(isset($_GET['id'])) {
    $plant_id = $_GET['id'];
    
    // Update the status to 0 (inactive) instead of using string
    $sql = "UPDATE plants SET status = 'inactive' WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $plant_id);
    
    if($stmt->execute()) {
        $_SESSION['success_message'] = "Plant has been successfully deactivated!";
    } else {
        $_SESSION['error_message'] = "Error deactivating plant: " . $conn->error;
    }
    
    $stmt->close();
} else {
    $_SESSION['error_message'] = "No plant ID provided!";
}

mysqli_close($conn);
// Redirect back to prune manager
header("Location: prune_manager.php");
exit();