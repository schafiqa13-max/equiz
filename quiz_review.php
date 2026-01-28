<?php
require_once '../includes/header.php';

// Verify student role
if ($_SESSION['role'] !== 'student') {
    echo '<script>alert("Access denied: You do not have permission to access this page."); window.location.href = "../login.php";</script>';
    exit;
}

$student_id = $_SESSION['user_id'];
$attempt_id = $_GET['attempt_id'] ?? 0;
$encryption_key = 'your-32-char-secret-key-123456789012'; // Must match other files

// ---------------------------------------------------------
// HELPER FUNCTION FOR DECRYPTION
// ---------------------------------------------------------
function decryptData($data, $key) {
    if (empty($data)) return $data;

    $decoded = base64_decode($data);
    if ($decoded !== false && strpos($decoded, '::') !== false) {
        list($iv, $encrypted_data) = explode('::', $decoded, 2);
        $decrypted = openssl_decrypt($encrypted_data, 'AES-256-CBC', $key, 0, $iv);
        return $decrypted !== false ? $decrypted : '[Decryption Failed]';
    }
    return $data; // Return original if it wasn't encrypted
}

// Validate and get quiz attempt details
$attempt_stmt = $mysqli->prepare("
    SELECT qa.*, q.title, q.description, q.course_id, c.course_name, c.course_code
    FROM quiz_attempts qa
    JOIN quizzes q ON qa.quiz_id = q.id
    JOIN courses c ON q.course_id = c.id
    WHERE qa.id = ? AND qa.student_id = ?
");
$attempt_stmt->bind_param("ii", $attempt_id, $student_id);
$attempt_stmt->execute();
$attempt_result = $attempt_stmt->get_result();

if ($attempt_result->num_rows === 0) {
    echo '<script>alert("Quiz attempt not found."); window.location.href = "take_quiz.php";</script>';
    exit;
}

$attempt = $attempt_result->fetch_assoc();
$attempt_stmt->close();

// Get all questions, options, and student answers for this attempt
$questions_stmt = $mysqli->prepare("
    SELECT 
        q.id as question_id,
        q.question_text,
        q.question_type,
        q.points,
        sa.answer_text,
        sa.option_id,
        sa.is_correct,
        sa.option_id as selected_option_id,
        -- Get correct option for the question
        (SELECT id FROM options WHERE question_id = q.id AND is_correct = 1 LIMIT 1) as correct_option_id,
        -- Get correct answer text for short answer
        (SELECT option_text FROM options WHERE question_id = q.id AND is_correct = 1 LIMIT 1) as correct_answer_text
    FROM questions q
    LEFT JOIN student_answers sa ON q.id = sa.question_id AND sa.attempt_id = ?
    WHERE q.quiz_id = ?
    ORDER BY q.id
");
$questions_stmt->bind_param("ii", $attempt_id, $attempt['quiz_id']);
$questions_stmt->execute();
$questions_result = $questions_stmt->get_result();
$questions = $questions_result->fetch_all(MYSQLI_ASSOC);
$questions_stmt->close();

// =========================================================
// DECRYPT QUESTIONS AND ANSWERS
// =========================================================
foreach ($questions as &$q_row) {
    // 1. Decrypt Question Text
    $q_row['question_text'] = decryptData($q_row['question_text'], $encryption_key);

    // 2. Decrypt Correct Answer Text (for Short Answer display)
    if (!empty($q_row['correct_answer_text'])) {
        $q_row['correct_answer_text'] = decryptData($q_row['correct_answer_text'], $encryption_key);
    }
}
unset($q_row); // Break reference

// Get all options for the questions
$question_ids = array_column($questions, 'question_id');
$options = [];

if (!empty($question_ids)) {
    $placeholders = str_repeat('?,', count($question_ids) - 1) . '?';
    $options_stmt = $mysqli->prepare("
        SELECT id, question_id, option_text, is_correct 
        FROM options 
        WHERE question_id IN ($placeholders)
        ORDER BY question_id, id
    ");
    $options_stmt->bind_param(str_repeat('i', count($question_ids)), ...$question_ids);
    $options_stmt->execute();
    $options_result = $options_stmt->get_result();
    
    while ($option = $options_result->fetch_assoc()) {
        // 3. Decrypt Option Text
        $option['option_text'] = decryptData($option['option_text'], $encryption_key);
        $options[$option['question_id']][] = $option;
    }
    $options_stmt->close();
}

// Calculate statistics
$total_questions = count($questions);
$correct_answers = 0;
$total_points_obtained = 0;
$total_possible_points = 0;

foreach ($questions as $question) {
    $total_possible_points += $question['points'];
    if ($question['is_correct']) {
        $correct_answers++;
        $total_points_obtained += $question['points'];
    }
}

$accuracy = $total_questions > 0 ? round(($correct_answers / $total_questions) * 100, 1) : 0;
?>

<div class="col-md-3 sidebar py-3">
    <ul class="nav flex-column">
        <li class="nav-item">
            <a class="nav-link" href="index.php"><i class="fas fa-tachometer-alt me-2"></i>Dashboard</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="enroll_course.php"><i class="fas fa-book me-2"></i>Enroll in Course</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="take_quiz.php"><i class="fas fa-pencil-alt me-2"></i>Take a Quiz</a>
        </li>
        <li class="nav-item">
            <a class="nav-link active" href="#"><i class="fas fa-eye me-2"></i>Quiz Review</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="view_results.php"><i class="fas fa-chart-bar me-2"></i>My Results</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
        </li>
    </ul>
</div>

<div class="col-md-9 py-3">
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h4 class="mb-0"><i class="fas fa-eye me-2"></i>Quiz Review</h4>
                    <p class="mb-0 mt-1"><?php echo htmlspecialchars($attempt['course_code'] . ' - ' . $attempt['course_name']); ?></p>
                </div>
                <a href="take_quiz.php" class="btn btn-light btn-sm">
                    <i class="fas fa-arrow-left me-1"></i>Back to Quizzes
                </a>
            </div>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-8">
                    <h3 class="text-primary"><?php echo htmlspecialchars($attempt['title']); ?></h3>
                    <?php if ($attempt['description']): ?>
                        <p class="text-muted"><?php echo htmlspecialchars($attempt['description']); ?></p>
                    <?php endif; ?>
                </div>
                <div class="col-md-4">
                    <div class="text-end">
                        <div class="mb-2">
                            <span class="badge bg-<?php 
                                echo $attempt['score'] >= 80 ? 'success' : 
                                     ($attempt['score'] >= 60 ? 'warning' : 'danger'); 
                            ?> fs-6">
                                Score: <?php echo $attempt['score']; ?>%
                            </span>
                        </div>
                        <small class="text-muted">
                            Completed: <?php
                                if (empty($attempt['completed_at'])) {
                                    echo 'In Progress';
                                } else {
                                    echo date('M j, g:i a', strtotime($attempt['completed_at']));
                                }
                            ?>
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card text-center bg-light">
                <div class="card-body">
                    <h3 class="text-primary mb-0"><?php echo $total_questions; ?></h3>
                    <small class="text-muted">Total Questions</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-center bg-success text-white">
                <div class="card-body">
                    <h3 class="mb-0"><?php echo $correct_answers; ?></h3>
                    <small>Correct Answers</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-center bg-danger text-white">
                <div class="card-body">
                    <h3 class="mb-0"><?php echo $total_questions - $correct_answers; ?></h3>
                    <small>Incorrect Answers</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-center bg-info text-white">
                <div class="card-body">
                    <h3 class="mb-0"><?php echo $accuracy; ?>%</h3>
                    <small>Accuracy</small>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Points Summary</h5>
        </div>
        <div class="card-body">
            <div class="row text-center">
                <div class="col-md-4">
                    <h4 class="text-success"><?php echo $total_points_obtained; ?></h4>
                    <small class="text-muted">Points Obtained</small>
                </div>
                <div class="col-md-4">
                    <h4 class="text-primary"><?php echo $total_possible_points; ?></h4>
                    <small class="text-muted">Total Possible Points</small>
                </div>
                <div class="col-md-4">
                    <h4 class="text-warning"><?php echo $total_possible_points > 0 ? round(($total_points_obtained / $total_possible_points) * 100, 1) : 0; ?>%</h4>
                    <small class="text-muted">Percentage</small>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header bg-warning text-dark">
            <h5 class="mb-0"><i class="fas fa-list-ol me-2"></i>Questions Review</h5>
        </div>
        <div class="card-body">
            <?php if ($questions): ?>
                <?php foreach ($questions as $index => $question): ?>
                    <div class="question-review mb-4 p-3 border rounded <?php echo $question['is_correct'] ? 'border-success bg-light' : 'border-danger bg-light'; ?>">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <h6 class="mb-0">Question <?php echo $index + 1; ?></h6>
                            <div>
                                <span class="badge bg-<?php echo $question['is_correct'] ? 'success' : 'danger'; ?>">
                                    <?php echo $question['is_correct'] ? 'Correct' : 'Incorrect'; ?>
                                </span>
                                <span class="badge bg-primary">
                                    Points: <?php echo $question['is_correct'] ? $question['points'] : 0; ?>/<?php echo $question['points']; ?>
                                </span>
                            </div>
                        </div>

                        <div class="mb-3">
                            <p class="fw-bold mb-2"><?php echo htmlspecialchars($question['question_text']); ?></p>
                        </div>

                        <?php if ($question['question_type'] === 'multiple_choice' && isset($options[$question['question_id']])): ?>
                            <div class="options mb-3">
                                <?php foreach ($options[$question['question_id']] as $option): ?>
                                    <?php
                                    $is_correct_option = $option['is_correct'];
                                    $is_selected = $question['selected_option_id'] == $option['id'];
                                    $option_class = '';
                                    
                                    if ($is_correct_option) {
                                        $option_class = 'border-success bg-success text-white';
                                    } elseif ($is_selected && !$is_correct_option) {
                                        $option_class = 'border-danger bg-danger text-white';
                                    } elseif ($is_selected) {
                                        $option_class = 'border-success bg-success text-white';
                                    }
                                    ?>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="radio" 
                                               <?php echo $is_selected ? 'checked' : ''; ?> disabled>
                                        <label class="form-check-label w-100 p-2 border rounded <?php echo $option_class; ?>">
                                            <?php echo htmlspecialchars($option['option_text']); ?>
                                            
                                            <?php if ($is_correct_option): ?>
                                                <i class="fas fa-check ms-2"></i>
                                            <?php elseif ($is_selected && !$is_correct_option): ?>
                                                <i class="fas fa-times ms-2"></i>
                                            <?php endif; ?>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($question['question_type'] === 'true_false' && isset($options[$question['question_id']])): ?>
                            <div class="options mb-3">
                                <?php foreach ($options[$question['question_id']] as $option): ?>
                                    <?php
                                    $is_correct_option = $option['is_correct'];
                                    $is_selected = $question['selected_option_id'] == $option['id'];
                                    $option_class = '';
                                    
                                    if ($is_correct_option) {
                                        $option_class = 'border-success bg-success text-white';
                                    } elseif ($is_selected && !$is_correct_option) {
                                        $option_class = 'border-danger bg-danger text-white';
                                    } elseif ($is_selected) {
                                        $option_class = 'border-success bg-success text-white';
                                    }
                                    ?>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="radio" 
                                               <?php echo $is_selected ? 'checked' : ''; ?> disabled>
                                        <label class="form-check-label w-100 p-2 border rounded <?php echo $option_class; ?>">
                                            <?php echo htmlspecialchars($option['option_text']); ?>
                                            
                                            <?php if ($is_correct_option): ?>
                                                <i class="fas fa-check ms-2"></i>
                                            <?php elseif ($is_selected && !$is_correct_option): ?>
                                                <i class="fas fa-times ms-2"></i>
                                            <?php endif; ?>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($question['question_type'] === 'short_answer'): ?>
                            <div class="mb-3">
                                <div class="row">
                                    <div class="col-md-6">
                                        <label class="form-label fw-bold">Your Answer:</label>
                                        <div class="p-2 border rounded bg-white">
                                            <?php echo htmlspecialchars($question['answer_text'] ?? 'No answer provided'); ?>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-bold text-success">Correct Answer:</label>
                                        <div class="p-2 border rounded bg-success text-white">
                                            <?php echo htmlspecialchars($question['correct_answer_text'] ?? 'Not available'); ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="feedback mt-3 p-3 rounded <?php echo $question['is_correct'] ? 'bg-success text-white' : 'bg-danger text-white'; ?>">
                            <strong>
                                <i class="fas fa-<?php echo $question['is_correct'] ? 'check' : 'times'; ?> me-1"></i>
                                <?php echo $question['is_correct'] ? 'Correct!' : 'Incorrect'; ?>
                            </strong>
                            <?php if (!$question['is_correct']): ?>
                                <div class="mt-1">
                                    <small>
                                        The correct answer is: 
                                        <?php 
                                        if ($question['question_type'] === 'short_answer') {
                                            echo htmlspecialchars($question['correct_answer_text'] ?? 'Not available');
                                        } elseif (isset($options[$question['question_id']])) {
                                            foreach ($options[$question['question_id']] as $option) {
                                                if ($option['is_correct']) {
                                                    echo htmlspecialchars($option['option_text']);
                                                    break;
                                                }
                                            }
                                        }
                                        ?>
                                    </small>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="text-center py-4">
                    <i class="fas fa-exclamation-circle fa-3x text-warning mb-3"></i>
                    <h5>No questions found for this quiz</h5>
                    <p class="text-muted">Please contact your instructor if this seems incorrect.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="text-center mt-4">
        <a href="take_quiz.php" class="btn btn-primary me-2">
            <i class="fas fa-tasks me-1"></i>Back to Available Quizzes
        </a>
        <a href="view_results.php" class="btn btn-info">
            <i class="fas fa-chart-bar me-1"></i>View All Results
        </a>
    </div>
</div>

<style>
.question-review {
    transition: all 0.3s ease;
}

.question-review:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}

.options .form-check-label {
    cursor: default;
    transition: all 0.3s ease;
}

.border-success {
    border-color: #198754 !important;
}

.border-danger {
    border-color: #dc3545 !important;
}

.feedback {
    border-left: 4px solid #0dcaf0;
}
</style>

<script>
// Add smooth scrolling to questions
document.addEventListener('DOMContentLoaded', function() {
    // Highlight incorrect answers
    const incorrectQuestions = document.querySelectorAll('.question-review.border-danger');
    incorrectQuestions.forEach((question, index) => {
        question.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
});

// Print functionality
function printQuizReview() {
    window.print();
}
</script>

<?php require_once '../includes/footer.php'; ?>