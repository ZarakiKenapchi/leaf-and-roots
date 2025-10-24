<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
</head>
<body>
    
</body>
</html>

<?php
function showNotification($message, $type = 'success') {
    $bgColor = $type === 'success' ? 'bg-info' : 'bg-danger';
    return "
    <div class='notification-container'>
        <div class='notification $bgColor text-white' role='alert'>
            <div class='notification-content'>
                <span>$message</span>
                <button type='button' class='close-notification' data-dismiss='notification' aria-label='Close'>×</button>
            </div>
        </div>
    </div>
    ";
}

function displayNotification() {
    if (isset($_SESSION['success'])) {
        echo '<div class="notification success">' . $_SESSION['success'] . '</div>';
        unset($_SESSION['success']);
    }
    
    if (isset($_SESSION['error'])) {
        echo '<div class="notification error">' . $_SESSION['error'] . '</div>';
        unset($_SESSION['error']);
    }
}
?>