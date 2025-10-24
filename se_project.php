<?php
session_start();
include 'database-connection.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: show_projects.php');
    exit;
}
$project_id = (int)$_GET['id'];

$projectq = $conn->prepare("SELECT * FROM projects WHERE id = ?");
$projectq->bind_param('i', $project_id);
$projectq->execute();
$project = $projectq->get_result()->fetch_assoc();
if (!$project) {
    echo '<div class="container mt-5"><div class="alert alert-danger">Project not found.</div></div>';
    exit;
}
// Fetch images
$imgq = $conn->query("SELECT image_path FROM project_images WHERE project_id = $project_id ORDER BY id ASC");
$images = [];
if ($imgq && $imgq->num_rows > 0) {
    while ($img = $imgq->fetch_assoc()) {
        $images[] = $img['image_path'];
    }
}
// Fetch videos
$vidq = $conn->query("SELECT video_path FROM project_videos WHERE project_id = $project_id ORDER BY id ASC");
$videos = [];
if ($vidq && $vidq->num_rows > 0) {
    while ($vid = $vidq->fetch_assoc()) {
        $videos[] = $vid['video_path'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($project['title']); ?> - Project Details</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #00a859;
            --secondary-color: #e8f5e9;
            --dark-color: #1a1a1a;
            --light-color: #f8f9fa;
        }
        body { font-family: 'Poppins', sans-serif; background: #f0f2f5; }
        .navbar { background: rgba(255,255,255,0.95); backdrop-filter: blur(10px); box-shadow: 0 2px 20px rgba(0,0,0,0.1); }
        .navbar-brand { font-weight: 700; font-size: 1.8rem; color: var(--primary-color) !important; }
        .hero-section {
            background: linear-gradient(135deg, rgba(0,168,89,0.85) 0%, rgba(76,175,80,0.85) 100%), url('<?php echo !empty($images) ? htmlspecialchars($images[0]) : 'background1.webp'; ?>') center/cover;
            color: white;
            padding: 90px 0 60px 0;
            position: relative;
            min-height: 350px;
        }
        .hero-content {
            position: relative;
            z-index: 1;
            text-align: center;
        }
        .category-badge {
            background: #e8f5e9;
            color: #00a859;
            padding: 6px 16px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 1rem;
            display: inline-block;
            margin-bottom: 10px;
        }
        .project-card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 4px 24px rgba(0,0,0,0.08);
            padding: 32px;
            margin-top: -80px;
            position: relative;
            z-index: 2;
        }
        .main-image {
            width: 100%;
            max-width: 900px;
            max-height: 500px;
            object-fit: cover;
            border-radius: 16px;
            margin-bottom: 2rem;
            display: block;
            margin-left: auto;
            margin-right: auto;
        }
        .section-title {
            font-size: 1.3rem;
            font-weight: 600;
            color: #00a859;
            margin-top: 2rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .gallery-row { display: flex; flex-wrap: wrap; gap: 24px; margin-bottom: 1.5rem; justify-content: flex-start; }
        .gallery-thumb {
            border-radius: 12px;
            width: 220px;
            height: 150px;
            object-fit: cover;
            background: #eee;
            cursor: pointer;
            transition: box-shadow 0.2s;
        }
        .gallery-thumb:hover { box-shadow: 0 4px 16px rgba(0,168,89,0.15); }
        .video-responsive {
            width: 100%;
            max-width: 600px;
            aspect-ratio: 16/9;
            margin-bottom: 1.5rem;
            border-radius: 16px;
            overflow: hidden;
            background: #eee;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .video-responsive video {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 16px;
        }
        .project-description { color: #555; font-size: 1.1rem; margin-bottom: 18px; }
        .project-meta { display: flex; flex-wrap: wrap; gap: 18px 40px; font-size: 1rem; color: #6c757d; margin-bottom: 12px; }
        .project-details-table { width: 100%; font-size: 1rem; margin-bottom: 0; }
        .project-details-table td { padding: 5px 12px 5px 0; border: none; color: #333; }
        .footer { background: var(--dark-color); color: white; padding: 3rem 0 1rem; margin-top: 4rem; }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg fixed-top">
        <div class="container">
            <a class="navbar-brand" href="homepage.php">
                <i class="fas fa-leaf me-2"></i>Leaf & Roots
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item"><a class="nav-link" href="homepage.php">Home</a></li>
                    <li class="nav-item"><a class="nav-link" href="show_plants.php">Plants</a></li>
                    <li class="nav-item"><a class="nav-link active" href="show_projects.php">Projects</a></li>
                    <li class="nav-item"><a class="nav-link" href="homepage.php#services">Services</a></li>
                    <li class="nav-item"><a class="nav-link" href="homepage.php#about">About</a></li>
                    <li class="nav-item"><a class="nav-link" href="homepage.php#contact">Contact</a></li>
                    <li class="nav-item"><a class="btn btn-primary ms-2" href="login.php">Login</a></li>
                </ul>
            </div>
        </div>
    </nav>
    <!-- Hero Section -->
    <section class="hero-section d-flex align-items-center justify-content-center">
        <div class="container">
            <div class="hero-content">
                <span class="category-badge"><?php echo htmlspecialchars($project['category']); ?></span>
                <h1 class="display-4 fw-bold mb-3"><?php echo htmlspecialchars($project['title']); ?></h1>
            </div>
        </div>
    </section>
    <div class="container">
        <a href="show_projects.php" class="btn btn-outline-success mb-3" style="margin-top: 30px;"><i class="fas fa-arrow-left me-2"></i>Back to Projects</a>
        <div class="project-card mx-auto mt-4">
            <?php if (!empty($images)): ?>
                <img src="<?php echo htmlspecialchars($images[0]); ?>" class="main-image" alt="Project Main Image">
            <?php endif; ?>
            <?php if (count($images) > 1): ?>
                <div class="section-title"><i class="fas fa-images"></i>Gallery</div>
                <div class="gallery-row">
                    <?php foreach (array_slice($images, 1) as $img): ?>
                        <img src="<?php echo htmlspecialchars($img); ?>" class="gallery-thumb" alt="Project Image Thumb">
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($videos)): ?>
                <div class="section-title"><i class="fas fa-video"></i>Videos</div>
                <div class="gallery-row">
                    <?php foreach ($videos as $vid): ?>
                        <div class="video-responsive">
                            <video src="<?php echo htmlspecialchars($vid); ?>" controls></video>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div class="section-title"><i class="fas fa-info-circle"></i>Project Description</div>
            <p class="project-description"><?php echo nl2br(htmlspecialchars($project['content'])); ?></p>
            <div class="project-meta">
                <span><i class="fas fa-calendar-alt me-1"></i>Start: <?php echo date('M Y', strtotime($project['start_date'])); ?></span>
                <span><i class="fas fa-calendar-check me-1"></i>End: <?php echo date('M Y', strtotime($project['end_date'])); ?></span>
                <span><i class="fas fa-location-dot me-1"></i><?php echo htmlspecialchars($project['location']); ?></span>
            </div>
            <div class="section-title"><i class="fas fa-list"></i>Project Details</div>
            <table class="project-details-table">
                <tr><td><b>Owner:</b></td><td><?php echo htmlspecialchars($project['owner_name']); ?></td></tr>
                <tr><td><b>Contact:</b></td><td><?php echo htmlspecialchars($project['contact_number']); ?></td></tr>
                <tr><td><b>Estimated Budget:</b></td><td>₹<?php echo number_format($project['estimated_budget'],2); ?></td></tr>
                <tr><td><b>Actual Budget:</b></td><td><?php echo $project['actual_budget'] !== null ? '₹' . number_format($project['actual_budget'],2) : '-'; ?></td></tr>
                <tr><td><b>Tags:</b></td><td><?php echo htmlspecialchars($project['tags']); ?></td></tr>
                <tr><td><b>Notes:</b></td><td><?php echo htmlspecialchars($project['budget_notes']); ?></td></tr>
            </table>
        </div>
    </div>
    <footer class="footer">
        <div class="container">
            <div class="row">
                <div class="col-lg-4">
                    <h5 class="text-success mb-3"><i class="fas fa-leaf me-2"></i>Leaf & Roots</h5>
                    <p>Transforming outdoor spaces with professional landscaping and plant care services.</p>
                </div>
                <div class="col-lg-4">
                    <h5 class="text-success mb-3">Contact Info</h5>
                    <p><i class="fas fa-phone me-2"></i>Sijo Mon Mathew <br>+91 9656358600</p>
                    <p><i class="fas fa-envelope me-2"></i>leafandroots743@gmail.com</p>
                    <p><i class="fas fa-map-marker-alt me-2"></i>Anjlipa,Kerala, India</p>
                </div>
                <div class="col-lg-4">
                    <h5 class="text-success mb-3">Quick Links</h5>
                    <ul class="list-unstyled">
                        <li><a href="homepage.php#services" class="text-light text-decoration-none">Services</a></li>
                        <li><a href="homepage.php#about" class="text-light text-decoration-none">About Us</a></li>
                        <li><a href="homepage.php#contact" class="text-light text-decoration-none">Contact</a></li>
                        <li><a href="login.php" class="text-light text-decoration-none">Login</a></li>
                    </ul>
                </div>
            </div>
            <hr class="my-4">
            <div class="text-center">
                <p>&copy; <?php echo date('Y'); ?> Leaf & Roots. All rights reserved.</p>
            </div>
        </div>
    </footer>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html> 