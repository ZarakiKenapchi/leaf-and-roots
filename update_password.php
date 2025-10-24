<?php
include 'database-connection.php';

$email = 'trafaglardwaterlaw90@gmail.com';
$new_password = 'alan2004!';
$hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

$sql = "UPDATE tbl_login SET password = ? WHERE email = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $hashed_password, $email);

if ($stmt->execute()) {
    echo "Password updated successfully!";
} else {
    echo "Error updating password: " . $conn->error;
}

$stmt->close();
$conn->close();
?> 