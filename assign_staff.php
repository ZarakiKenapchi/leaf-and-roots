<?php
session_start();
include 'database-connection.php';

if (!isset($_SESSION['login_id'])) {
    header("Location: login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $login_id = $_SESSION['login_id'];
    
    try {
        // Start transaction
        $conn->begin_transaction();
        
        // Get admin_id from tbl_admin using login_id
        $stmt = $conn->prepare("SELECT admin_id FROM tbl_admin WHERE login_id = ?");
        $stmt->bind_param("i", $login_id);
        $stmt->execute();
        $admin_result = $stmt->get_result();
        
        if ($admin_row = $admin_result->fetch_assoc()) {
            $admin_id = $admin_row['admin_id'];
            
            if ($_POST['action'] === 'assign' && isset($_POST['staff_id'])) {
                $staff_id = $_POST['staff_id'];
                
                // First deactivate any currently active staff assignments
                $stmt = $conn->prepare("UPDATE staff_query_manager SET is_active = 0 WHERE is_active = 1");
                $stmt->execute();
                
                // Get the staff_id from tbl_staff using login_id
                $stmt = $conn->prepare("SELECT staff_id, first_name FROM tbl_staff WHERE login_id = ?");
                $stmt->bind_param("i", $staff_id);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($row = $result->fetch_assoc()) {
                    $actual_staff_id = $row['staff_id'];
                    
                    // Insert new staff assignment using the actual staff_id and admin_id
                    $stmt = $conn->prepare("INSERT INTO staff_query_manager (staff_id, assigned_by_admin_id, assigned_at, is_active) 
                                           VALUES (?, ?, CURRENT_TIMESTAMP, 1)");
                    $stmt->bind_param("ii", $actual_staff_id, $admin_id);
                    $stmt->execute();
                    
                    // Get the assigned staff details for logging
                    $stmt = $conn->prepare("SELECT CONCAT(s.first_name, ' ', s.last_name) as full_name, l.email 
                                           FROM tbl_staff s 
                                           JOIN tbl_login l ON s.login_id = l.login_id 
                                           WHERE s.staff_id = ?");
                    $stmt->bind_param("i", $actual_staff_id);
                    $stmt->execute();
                    $staff_details = $stmt->get_result()->fetch_assoc();
                    
                    // Insert into admin log
                    $action_type = "ASSIGN_QUERY_MANAGER";
                    $table_name = "staff_query_manager";
                    $record_id = $actual_staff_id;
                    $action_details = sprintf(
                        "Assigned staff member %s (%s) as query manager. Assignment made by admin ID: %d",
                        $staff_details['full_name'],
                        $staff_details['email'],
                        $admin_id
                    );
                    
                    $stmt = $conn->prepare("INSERT INTO tbl_admin_log (admin_id, action_type, table_name, record_id, action_details, created_at) 
                                           VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)");
                    $stmt->bind_param("issis", $admin_id, $action_type, $table_name, $record_id, $action_details);
                    $stmt->execute();
                    
                    $_SESSION['success'] = "Staff member successfully assigned as query manager.";
                } else {
                    throw new Exception("Invalid staff member selected. No matching record found in tbl_staff.");
                }
            } 
            elseif ($_POST['action'] === 'remove' && isset($_POST['staff_id'])) {
                $staff_id = $_POST['staff_id'];
                
                // Get staff details before deactivating
                $stmt = $conn->prepare("SELECT CONCAT(s.first_name, ' ', s.last_name) as full_name, l.email 
                                      FROM tbl_staff s 
                                      JOIN tbl_login l ON s.login_id = l.login_id 
                                      WHERE s.staff_id = ?");
                $stmt->bind_param("i", $staff_id);
                $stmt->execute();
                $staff_details = $stmt->get_result()->fetch_assoc();
                
                // Deactivate the staff assignment
                $stmt = $conn->prepare("UPDATE staff_query_manager SET is_active = 0 WHERE staff_id = ? AND is_active = 1");
                $stmt->bind_param("i", $staff_id);
                $stmt->execute();
                
                if ($stmt->affected_rows > 0) {
                    // Log the removal action
                    $action_type = "REMOVE_QUERY_MANAGER";
                    $table_name = "staff_query_manager";
                    $record_id = $staff_id;
                    $action_details = sprintf(
                        "Removed staff member %s (%s) from query management. Action by admin ID: %d",
                        $staff_details['full_name'],
                        $staff_details['email'],
                        $admin_id
                    );
                    
                    $stmt = $conn->prepare("INSERT INTO tbl_admin_log (admin_id, action_type, table_name, record_id, action_details, created_at) 
                                           VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)");
                    $stmt->bind_param("issis", $admin_id, $action_type, $table_name, $record_id, $action_details);
                    $stmt->execute();
                    
                    $_SESSION['success'] = "Staff member successfully removed from query management.";
                } else {
                    throw new Exception("Staff member is not currently assigned or already removed.");
                }
            }
            
            // Commit transaction
            $conn->commit();
        } else {
            throw new Exception("Admin record not found. Please make sure you are logged in as an admin.");
        }
    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();
        $_SESSION['error'] = "Operation failed. Error: " . $e->getMessage();
    }
} else {
    $_SESSION['error'] = "Invalid request.";
}

// Redirect back to query manager
header("Location: query_manager.php");
exit(); 