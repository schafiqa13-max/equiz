<?php
require_once '../includes/header.php';

header('Content-Type: application/json');


// Verify admin role
if ($_SESSION['role'] !== 'student') {
    // Show access denied via JavaScript and redirect to login
    echo '<script>alert("Access denied: You do not have permission to access this page."); window.location.href = "../login.php";</script>';
    exit;
}


if ($_SESSION['role'] !== 'student') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$student_id = $_SESSION['user_id'];
$action = $_POST['action'] ?? $_GET['action'] ?? '';

switch ($action) {
    case 'get_questions':
        getQuestions();
        break;
    case 'save_answer':
        saveAnswer();
        break;
    case 'flag_question':
        flagQuestion();
        break;
    case 'submit_quiz':
        submitQuiz();
        break;
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}

function getQuestions() {
    global $mysqli, $student_id;
    
    $quiz_id = intval($_GET['quiz_id']);
    $attempt_id = intval($_GET['attempt_id']);
    
    // Verify the attempt belongs to the student
    $check_stmt = $mysqli->prepare("SELECT student_id FROM quiz_attempts WHERE id = ? AND student_id = ?");
    $check_stmt->bind_param("ii", $attempt_id, $student_id);
    $check_stmt->execute();
    $attempt = $check_stmt->get_result()->fetch_assoc();
    $check_stmt->close();
    
    if (!$attempt) {
        echo json_encode(['success' => false, 'message' => 'Invalid attempt']);
        return;
    }
    
    // Get questions
    $questions_stmt = $mysqli->prepare("
        SELECT q.* 
        FROM questions q 
        WHERE q.quiz_id = ? 
        ORDER BY q.id ASC
    ");
    $questions_stmt->bind_param("i", $quiz_id);
    $questions_stmt->execute();
    $questions = $questions_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $questions_stmt->close();
    
    // Get options for each question
    foreach ($questions as &$question) {
        $options_stmt = $mysqli->prepare("
            SELECT id, option_text 
            FROM options 
            WHERE question_id = ? 
            ORDER BY id ASC
        ");
        $options_stmt->bind_param("i", $question['id']);
        $options_stmt->execute();
        $question['options'] = $options_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $options_stmt->close();
    }
    
    // Get user answers
    $answers_stmt = $mysqli->prepare("
        SELECT question_id, option_id, answer_text 
        FROM student_answers 
        WHERE attempt_id = ?
    ");
    $answers_stmt->bind_param("i", $attempt_id);
    $answers_stmt->execute();
    $answers_result = $answers_stmt->get_result();
    
    $userAnswers = [];
    while ($answer = $answers_result->fetch_assoc()) {
        $userAnswers[$answer['question_id']] = [
            'option_id' => $answer['option_id'],
            'answer_text' => $answer['answer_text']
        ];
    }
    $answers_stmt->close();
    
    // Get flagged questions (you might want to create a flagged_questions table)
    $flaggedQuestions = []; // This would come from your database
    
    echo json_encode([
        'success' => true,
        'questions' => $questions,
        'userAnswers' => $userAnswers,
        'flaggedQuestions' => $flaggedQuestions
    ]);
}

function saveAnswer() {
    global $mysqli, $student_id;
    
    $attempt_id = intval($_POST['attempt_id']);
    $question_id = intval($_POST['question_id']);
    $option_id = !empty($_POST['option_id']) ? intval($_POST['option_id']) : null;
    $answer_text = !empty($_POST['answer_text']) ? trim($_POST['answer_text']) : null;
    
    // Verify the attempt belongs to the student
    $check_stmt = $mysqli->prepare("SELECT student_id FROM quiz_attempts WHERE id = ? AND student_id = ?");
    $check_stmt->bind_param("ii", $attempt_id, $student_id);
    $check_stmt->execute();
    $attempt = $check_stmt->get_result()->fetch_assoc();
    $check_stmt->close();
    
    if (!$attempt) {
        echo json_encode(['success' => false, 'message' => 'Invalid attempt']);
        return;
    }
    
    // Check if answer already exists
    $exists_stmt = $mysqli->prepare("SELECT id FROM student_answers WHERE attempt_id = ? AND question_id = ?");
    $exists_stmt->bind_param("ii", $attempt_id, $question_id);
    $exists_stmt->execute();
    $exists_stmt->store_result();
    $exists = $exists_stmt->num_rows > 0;
    $exists_stmt->close();
    
    if ($exists) {
        // Update existing answer
        $stmt = $mysqli->prepare("UPDATE student_answers SET option_id = ?, answer_text = ?, answered_at = NOW() WHERE attempt_id = ? AND question_id = ?");
        $stmt->bind_param("isii", $option_id, $answer_text, $attempt_id, $question_id);
    } else {
        // Insert new answer
        $stmt = $mysqli->prepare("INSERT INTO student_answers (attempt_id, question_id, option_id, answer_text, answered_at) VALUES (?, ?, ?, ?, NOW())");
        $stmt->bind_param("iiis", $attempt_id, $question_id, $option_id, $answer_text);
    }
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Answer saved successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to save answer: ' . $stmt->error]);
    }
    $stmt->close();
}

function flagQuestion() {
    global $mysqli, $student_id;
    
    $attempt_id = intval($_POST['attempt_id']);
    $question_id = intval($_POST['question_id']);
    $is_flagged = $_POST['is_flagged'] === '1';
    
    // Verify the attempt belongs to the student
    $check_stmt = $mysqli->prepare("SELECT student_id FROM quiz_attempts WHERE id = ? AND student_id = ?");
    $check_stmt->bind_param("ii", $attempt_id, $student_id);
    $check_stmt->execute();
    $attempt = $check_stmt->get_result()->fetch_assoc();
    $check_stmt->close();
    
    if (!$attempt) {
        echo json_encode(['success' => false, 'message' => 'Invalid attempt']);
        return;
    }
    
    // You would implement your flagging logic here
    // For now, we'll just return success
    echo json_encode(['success' => true, 'message' => 'Flag state updated']);
}

function submitQuiz() {
    global $mysqli, $student_id;
    
    $attempt_id = intval($_POST['attempt_id']);
    
    // Verify the attempt belongs to the student
    $check_stmt = $mysqli->prepare("SELECT quiz_id, student_id FROM quiz_attempts WHERE id = ? AND student_id = ?");
    $check_stmt->bind_param("ii", $attempt_id, $student_id);
    $check_stmt->execute();
    $attempt = $check_stmt->get_result()->fetch_assoc();
    $check_stmt->close();
    
    if (!$attempt) {
        echo json_encode(['success' => false, 'message' => 'Invalid attempt']);
        return;
    }
    
    $quiz_id = $attempt['quiz_id'];
    
    // Get questions and answers to calculate score
    $questions_stmt = $mysqli->prepare("
        SELECT q.id, q.question_type 
        FROM questions q 
        WHERE q.quiz_id = ?
    ");
    $questions_stmt->bind_param("i", $quiz_id);
    $questions_stmt->execute();
    $questions = $questions_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $questions_stmt->close();
    
    $total_questions = count($questions);
    $correct_answers = 0;
    
    foreach ($questions as $question) {
        $answer_stmt = $mysqli->prepare("
            SELECT sa.option_id, sa.answer_text 
            FROM student_answers sa 
            WHERE sa.attempt_id = ? AND sa.question_id = ?
        ");
        $answer_stmt->bind_param("ii", $attempt_id, $question['id']);
        $answer_stmt->execute();
        $student_answer = $answer_stmt->get_result()->fetch_assoc();
        $answer_stmt->close();
        
        if ($student_answer) {
            if ($question['question_type'] === 'multiple_choice' || $question['question_type'] === 'true_false') {
                $option_stmt = $mysqli->prepare("SELECT is_correct FROM options WHERE id = ?");
                $option_stmt->bind_param("i", $student_answer['option_id']);
                $option_stmt->execute();
                $option = $option_stmt->get_result()->fetch_assoc();
                $option_stmt->close();
                
                if ($option && $option['is_correct']) {
                    $correct_answers++;
                    // Mark as correct
                    $update_stmt = $mysqli->prepare("UPDATE student_answers SET is_correct = 1 WHERE attempt_id = ? AND question_id = ?");
                    $update_stmt->bind_param("ii", $attempt_id, $question['id']);
                    $update_stmt->execute();
                    $update_stmt->close();
                }
            }
        }
    }
    
    // Calculate score
    $score = $total_questions > 0 ? round(($correct_answers / $total_questions) * 100, 2) : 0;
    
    // Complete the quiz attempt
    $complete_stmt = $mysqli->prepare("UPDATE quiz_attempts SET completed_at = NOW(), score = ? WHERE id = ?");
    $complete_stmt->bind_param("di", $score, $attempt_id);
    
    if ($complete_stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Quiz submitted successfully', 'score' => $score]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to submit quiz: ' . $complete_stmt->error]);
    }
    $complete_stmt->close();
}