<?php
session_start();
include 'database-connection.php';

if(isset($_GET['id'])) {
    $plant_id = $_GET['id'];
    
    // Update the status to 'active'
    $sql = "UPDATE plants SET status = 'active' WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $plant_id);
    
    if($stmt->execute()) {
        $_SESSION['success_message'] = "Plant has been successfully restored!";
    } else {
        $_SESSION['error_message'] = "Error restoring plant: " . $conn->error;
    }
    
    $stmt->close();
} else {
    $_SESSION['error_message'] = "No plant ID provided!";
}

mysqli_close($conn);
// Redirect back to prune manager
header("Location: prune_manager.php");
exit(); 