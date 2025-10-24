<?php
include 'database-connection.php';

if (!isset($_GET['project_id'])) {
    header("Location: add_blog.php");
    exit();
}

$project_id = intval($_GET['project_id']);

// Fetch project details
$sql = "SELECT * FROM projects WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $project_id);
$stmt->execute();
$result = $stmt->get_result();
$project = $result->fetch_assoc();

if (!$project) {
    header("Location: add_blog.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Project Added Successfully - Leaf and Roots</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card shadow-lg">
                    <div class="card-body text-center">
                        <i class="fas fa-check-circle text-success" style="font-size: 4rem;"></i>
                        <h2 class="mt-3">Project Added Successfully!</h2>
                        <p class="lead">Your project "<?php echo htmlspecialchars($project['title']); ?>" has been added to the database.</p>
                        
                        <div class="mt-4">
                            <a href="add_blog.php" class="btn btn-primary me-2">
                                <i class="fas fa-plus me-2"></i>Add Another Project
                            </a>
                            <a href="view_project.php?id=<?php echo $project_id; ?>" class="btn btn-outline-primary">
                                <i class="fas fa-eye me-2"></i>View Project
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html> 