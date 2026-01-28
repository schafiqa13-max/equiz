<?php
session_start();
header('Content-Type: application/json');
require_once '../config/database.php'; // Adjust path if needed

// 1. Security & Validation
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$student_id = $_SESSION['user_id'];
$attempt_id = isset($_POST['attempt_id']) ? intval($_POST['attempt_id']) : 0;
$action     = isset($_POST['action']) ? $_POST['action'] : 'save_answer'; // 'save_answer' or 'submit_quiz'

if ($attempt_id === 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid Attempt ID']);
    exit;
}

// 2. Verify Attempt Ownership & Status
// Ensure the attempt belongs to this student and is NOT already completed
$stmt = $mysqli->prepare("SELECT id, quiz_id, completed_at FROM quiz_attempts WHERE id = ? AND student_id = ?");
$stmt->bind_param("ii", $attempt_id, $student_id);
$stmt->execute();
$attempt = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$attempt) {
    echo json_encode(['success' => false, 'message' => 'Attempt not found or access denied.']);
    exit;
}

if ($attempt['completed_at'] !== NULL) {
    echo json_encode(['success' => false, 'message' => 'This quiz has already been submitted.']);
    exit;
}

// ==========================================
// ACTION: SUBMIT QUIZ (Calculate Score)
// ==========================================
if ($action === 'submit_quiz') {
    
    // Calculate Score based on saved answers
    $score_stmt = $mysqli->prepare("
        SELECT 
            SUM(q.points) as total_earned
        FROM student_answers sa
        JOIN questions q ON sa.question_id = q.id
        WHERE sa.attempt_id = ? AND sa.is_correct = 1
    ");
    $score_stmt->bind_param("i", $attempt_id);
    $score_stmt->execute();
    $score_result = $score_stmt->get_result()->fetch_assoc();
    $score_stmt->close();
    
    // Get total possible points to calculate percentage
    $total_stmt = $mysqli->prepare("SELECT SUM(points) as total_points FROM questions WHERE quiz_id = ?");
    $total_stmt->bind_param("i", $attempt['quiz_id']);
    $total_stmt->execute();
    $total_result = $total_stmt->get_result()->fetch_assoc();
    $total_stmt->close();

    $earned = $score_result['total_earned'] ?? 0;
    $possible = $total_result['total_points'] ?? 0;
    
    // Avoid division by zero
    $final_score = ($possible > 0) ? round(($earned / $possible) * 100, 2) : 0;
    
    // Mark attempt as completed
    $now = date('Y-m-d H:i:s');
    $update_stmt = $mysqli->prepare("UPDATE quiz_attempts SET completed_at = ?, score = ? WHERE id = ?");
    $update_stmt->bind_param("sdi", $now, $final_score, $attempt_id);
    
    if ($update_stmt->execute()) {
        $_SESSION['success'] = "Quiz submitted! Score: " . $final_score . "%";
        echo json_encode(['success' => true, 'redirect' => 'index.php']); // Or wherever you want them to go
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error during submission.']);
    }
    $update_stmt->close();
    exit;
}

// ==========================================
// ACTION: SAVE SINGLE ANSWER
// ==========================================
if ($action === 'save_answer') {
    $question_id = isset($_POST['question_id']) ? intval($_POST['question_id']) : 0;
    
    if ($question_id === 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid Question ID']);
        exit;
    }

    $option_id = !empty($_POST['option_id']) ? intval($_POST['option_id']) : NULL;
    $answer_text = isset($_POST['answer_text']) ? trim($_POST['answer_text']) : NULL;
    
    // Determine Correctness (Auto-grading)
    // Default is NULL (needs manual grading or not graded yet)
    $is_correct = NULL; 

    // If it's a multiple choice selection (option_id is present)
    if ($option_id !== NULL) {
        $check_opt = $mysqli->prepare("SELECT is_correct FROM options WHERE id = ? AND question_id = ?");
        $check_opt->bind_param("ii", $option_id, $question_id);
        $check_opt->execute();
        $res = $check_opt->get_result()->fetch_assoc();
        $check_opt->close();
        
        // If option exists, use its correctness (1 or 0)
        if ($res) {
            $is_correct = $res['is_correct'];
        } else {
            $is_correct = 0; // Invalid option selected
        }
    }

    // Check if answer entry exists
    $check_exist = $mysqli->prepare("SELECT id FROM student_answers WHERE attempt_id = ? AND question_id = ?");
    $check_exist->bind_param("ii", $attempt_id, $question_id);
    $check_exist->execute();
    $existing = $check_exist->get_result()->fetch_assoc();
    $check_exist->close();

    if ($existing) {
        // UPDATE
        // We handle logic: if $is_correct is NULL, we bind it differently or allow SQL to handle it
        // To keep it simple: We use a dynamic query or just update blindly assuming the DB allows NULL for is_correct
        $upd = $mysqli->prepare("UPDATE student_answers SET option_id = ?, answer_text = ?, is_correct = ? WHERE id = ?");
        $upd->bind_param("isii", $option_id, $answer_text, $is_correct, $existing['id']);
        $success = $upd->execute();
        $upd->close();
    } else {
        // INSERT
        $ins = $mysqli->prepare("INSERT INTO student_answers (attempt_id, question_id, option_id, answer_text, is_correct) VALUES (?, ?, ?, ?, ?)");
        $ins->bind_param("iiisi", $attempt_id, $question_id, $option_id, $answer_text, $is_correct);
        $success = $ins->execute();
        $ins->close();
    }

    if ($success) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'DB Write Failed: ' . $mysqli->error]);
    }
    exit;
}
?>