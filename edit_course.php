<?php
require_once '../includes/header.php';

// Verify admin role
if ($_SESSION['role'] !== 'admin') {
    // Show access denied via JavaScript and redirect to login
    echo '<script>alert("Access denied: You do not have permission to access this page."); window.location.href = "../login.php";</script>';
    exit;
}


if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['course_id'])) {
    $course_id = intval($_POST['course_id']);
    $course_code = trim($_POST['course_code']);
    $course_name = trim($_POST['course_name']);
    $lecturer_id = isset($_POST['lecturer_id']) ? intval($_POST['lecturer_id']) : null;
    
    // Validate inputs
    $errors = [];
    
    if (empty($course_code)) {
        $errors[] = 'Course code is required';
    }
    
    if (empty($course_name)) {
        $errors[] = 'Course name is required';
    }
    
    // Check if course code already exists (excluding current course)
    $check_stmt = $mysqli->prepare("SELECT id FROM courses WHERE course_code = ? AND id != ?");
    $check_stmt->bind_param("si", $course_code, $course_id);
    $check_stmt->execute();
    $check_stmt->store_result();
    
    if ($check_stmt->num_rows > 0) {
        $errors[] = 'Course code already exists';
    }
    $check_stmt->close();
    
    if (empty($errors)) {
        $stmt = $mysqli->prepare("UPDATE courses SET course_code = ?, course_name = ?, lecturer_id = ? WHERE id = ?");
        $stmt->bind_param("ssii", $course_code, $course_name, $lecturer_id, $course_id);
        
        if ($stmt->execute()) {
            $_SESSION['success'] = 'Course updated successfully!';
        } else {
            $_SESSION['error'] = 'Failed to update course. Please try again.';
        }
        $stmt->close();
    } else {
        $_SESSION['error'] = implode('<br>', $errors);
    }
}

header('Location: manage_courses.php');
exit;
?>