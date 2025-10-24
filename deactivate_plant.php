<?php
    include 'database-connection.php';

    if (isset($_GET['id'])) 
    {
        $id = $_GET['id'];

        $sql = "UPDATE plants SET status = 'inactive' WHERE id = ?";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "i", $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        
        header("Location: prune_manager.php");
        exit();
    }
?>