<?php
require_once '../includes/header.php';

if ($_SESSION['role'] !== 'lecturer') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if (!isset($_POST['answer_id'], $_POST['is_correct'])) {
    echo json_encode(['success' => false, 'message' => 'Missing parameters']);
    exit;
}

$answer_id = intval($_POST['answer_id']);
$is_correct = ($_POST['is_correct'] == '1') ? 1 : 0;

// Update the answer
$stmt = $mysqli->prepare("UPDATE student_answers SET is_correct = ? WHERE id = ?");
$stmt->bind_param("ii", $is_correct, $answer_id);
if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'message' => 'Database error']);
}
$stmt->close();
