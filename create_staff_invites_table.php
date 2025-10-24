<?php
include 'database-connection.php';

// Create staff invites table
$sql = "CREATE TABLE IF NOT EXISTS tbl_staff_invites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) NOT NULL,
    token VARCHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    is_used TINYINT(1) DEFAULT 0,
    created_by_admin_id INT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by_admin_id) REFERENCES tbl_login(login_id)
)";

if ($conn->query($sql) === TRUE) {
    echo "Table tbl_staff_invites created successfully";
} else {
    echo "Error creating table: " . $conn->error;
}

$conn->close();
?> 