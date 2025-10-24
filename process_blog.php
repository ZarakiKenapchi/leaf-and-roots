<?php
include 'database-connection.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    try {
        // Start transaction
        $conn->begin_transaction();

        // Prepare project data
        $title = $conn->real_escape_string($_POST['title']);
        $content = $conn->real_escape_string($_POST['content']);
        $owner_name = $conn->real_escape_string($_POST['owner_name']);
        $contact_number = !empty($_POST['contact_number']) ? $conn->real_escape_string($_POST['contact_number']) : null;
        $location = $conn->real_escape_string($_POST['location']);
        $start_date = $conn->real_escape_string($_POST['start_date']);
        $end_date = $conn->real_escape_string($_POST['end_date']);
        $estimated_budget = floatval($_POST['estimated_budget']);
        $actual_budget = !empty($_POST['actual_budget']) ? floatval($_POST['actual_budget']) : null;
        $budget_notes = !empty($_POST['budget_notes']) ? $conn->real_escape_string($_POST['budget_notes']) : null;
        $category = $conn->real_escape_string($_POST['category']);
        $tags = !empty($_POST['tags']) ? $conn->real_escape_string($_POST['tags']) : null;
        $featured = isset($_POST['featured']) ? 1 : 0;

        // Insert project data
        $sql = "INSERT INTO projects (title, content, owner_name, contact_number, location, start_date, end_date, 
                estimated_budget, actual_budget, budget_notes, category, tags, featured) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssssssddsssi", $title, $content, $owner_name, $contact_number, $location, 
                         $start_date, $end_date, $estimated_budget, $actual_budget, $budget_notes, 
                         $category, $tags, $featured);
        
        if (!$stmt->execute()) {
            throw new Exception("Error inserting project: " . $stmt->error);
        }

        $project_id = $conn->insert_id;

        // Handle image uploads
        $upload_dir = "uploads/images/";
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }

        for ($i = 1; $i <= 5; $i++) {
            if (isset($_FILES["project_image_$i"]) && $_FILES["project_image_$i"]['error'] == 0) {
                $file = $_FILES["project_image_$i"];
                $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $new_filename = uniqid() . '.' . $file_extension;
                $target_path = $upload_dir . $new_filename;

                if (move_uploaded_file($file['tmp_name'], $target_path)) {
                    $sql = "INSERT INTO project_images (project_id, image_path) VALUES (?, ?)";
                    $stmt = $conn->prepare($sql);
                    $stmt->bind_param("is", $project_id, $target_path);
                    if (!$stmt->execute()) {
                        throw new Exception("Error inserting image: " . $stmt->error);
                    }
                }
            }
        }

        // Handle video uploads
        $upload_dir = "uploads/videos/";
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }

        if (isset($_FILES['project_videos'])) {
            foreach ($_FILES['project_videos']['tmp_name'] as $key => $tmp_name) {
                if ($_FILES['project_videos']['error'][$key] == 0) {
                    $file = $_FILES['project_videos'];
                    $file_extension = strtolower(pathinfo($file['name'][$key], PATHINFO_EXTENSION));
                    $new_filename = uniqid() . '.' . $file_extension;
                    $target_path = $upload_dir . $new_filename;

                    if (move_uploaded_file($tmp_name, $target_path)) {
                        $sql = "INSERT INTO project_videos (project_id, video_path) VALUES (?, ?)";
                        $stmt = $conn->prepare($sql);
                        $stmt->bind_param("is", $project_id, $target_path);
                        if (!$stmt->execute()) {
                            throw new Exception("Error inserting video: " . $stmt->error);
                        }
                    }
                }
            }
        }

        // Commit transaction
        $conn->commit();
        
        // Redirect to success page
        header("Location: success.php?project_id=" . $project_id);
        exit();

    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();
        die("Error: " . $e->getMessage());
    }
} else {
    // If not POST request, redirect to form
    header("Location: add_blog.php");
    exit();
}
?> 