<?php
require_once '../includes/header.php';

// Verify student role
if ($_SESSION['role'] !== 'student') {
    header('Location: ../login.php');
    exit;
}

$student_id = $_SESSION['user_id'];
$quiz_id = isset($_GET['quiz_id']) ? intval($_GET['quiz_id']) : 0;

// Get quiz details and verify enrollment
$quiz = null;
if ($quiz_id) {
    $stmt = $mysqli->prepare("
        SELECT q.*, c.course_code, c.course_name 
        FROM quizzes q 
        JOIN courses c ON q.course_id = c.id 
        JOIN enrollments e ON c.id = e.course_id 
        WHERE q.id = ? AND e.student_id = ? 
        AND q.available_from <= NOW() AND q.available_to >= NOW()
    ");
    $stmt->bind_param("ii", $quiz_id, $student_id);
    $stmt->execute();
    $quiz = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Redirect if quiz not found or not available
if (!$quiz) {
    $_SESSION['error'] = 'Quiz not found or not available';
    header('Location: take_quiz.php');
    exit;
}

// Check if student has already completed this quiz
$check_attempt = $mysqli->prepare("
    SELECT id, completed_at FROM quiz_attempts 
    WHERE quiz_id = ? AND student_id = ? AND completed_at IS NOT NULL
");
$check_attempt->bind_param("ii", $quiz_id, $student_id);
$check_attempt->execute();
$existing_attempt = $check_attempt->get_result()->fetch_assoc();
$check_attempt->close();

if ($existing_attempt) {
    $_SESSION['error'] = 'You have already completed this quiz';
    header('Location: take_quiz.php');
    exit;
}

// Check for active attempt or start new one
$active_attempt = $mysqli->prepare("
    SELECT id, started_at FROM quiz_attempts 
    WHERE quiz_id = ? AND student_id = ? AND completed_at IS NULL
");
$active_attempt->bind_param("ii", $quiz_id, $student_id);
$active_attempt->execute();
$attempt = $active_attempt->get_result()->fetch_assoc();
$active_attempt->close();

if (!$attempt) {
    // Start new attempt
    $stmt = $mysqli->prepare("INSERT INTO quiz_attempts (student_id, quiz_id, started_at) VALUES (?, ?, NOW())");
    $stmt->bind_param("ii", $student_id, $quiz_id);
    $stmt->execute();
    $attempt_id = $mysqli->insert_id;
    $stmt->close();
} else {
    $attempt_id = $attempt['id'];
}

// Get quiz questions using prepared statements
$questions_stmt = $mysqli->prepare("
    SELECT q.* FROM questions q 
    WHERE q.quiz_id = ? 
    ORDER BY q.id ASC
");
$questions_stmt->bind_param("i", $quiz_id);
$questions_stmt->execute();
$questions = $questions_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$questions_stmt->close();

// Get options for each question using prepared statements
foreach ($questions as &$question) {
    $options_stmt = $mysqli->prepare("
        SELECT * FROM options 
        WHERE question_id = ? 
        ORDER BY id ASC
    ");
    $options_stmt->bind_param("i", $question['id']);
    $options_stmt->execute();
    $question['options'] = $options_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $options_stmt->close();
    
    // Check if student has already answered this question
    $answer_stmt = $mysqli->prepare("
        SELECT option_id, answer_text FROM student_answers 
        WHERE attempt_id = ? AND question_id = ?
    ");
    $answer_stmt->bind_param("ii", $attempt_id, $question['id']);
    $answer_stmt->execute();
    $answer = $answer_stmt->get_result()->fetch_assoc();
    $question['student_answer'] = $answer;
    $answer_stmt->close();
}
unset($question);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['save_answer'])) {
        $question_id = intval($_POST['question_id']);
        $option_id = isset($_POST['option_id']) ? intval($_POST['option_id']) : null;
        $answer_text = isset($_POST['answer_text']) ? trim($_POST['answer_text']) : null;
        
        // Debug logging
        error_log("Save answer - Question ID: $question_id, Option ID: " . ($option_id ?? 'NULL') . ", Answer Text: " . ($answer_text ?? 'NULL'));
        
        // Validate that at least one answer is provided
        if (($option_id === null || $option_id === 0) && (empty($answer_text))) {
            $response = [
                'success' => false, 
                'message' => 'Please provide an answer before saving',
                'debug' => 'No answer provided'
            ];
        } else {
            // Check if answer already exists
            $check_stmt = $mysqli->prepare("SELECT id FROM student_answers WHERE attempt_id = ? AND question_id = ?");
            if (!$check_stmt) {
                error_log("Check prepare failed: " . $mysqli->error);
                $response = ['success' => false, 'message' => 'Database error: ' . $mysqli->error];
            } else {
                $check_stmt->bind_param("ii", $attempt_id, $question_id);
                $check_stmt->execute();
                $check_stmt->store_result();
                $exists = $check_stmt->num_rows > 0;
                $check_stmt->close();
                
                if ($exists) {
                    // Update existing answer
                    $stmt = $mysqli->prepare("UPDATE student_answers SET option_id = ?, answer_text = ?, answered_at = NOW() WHERE attempt_id = ? AND question_id = ?");
                } else {
                    // Insert new answer
                    $stmt = $mysqli->prepare("INSERT INTO student_answers (attempt_id, question_id, option_id, answer_text, answered_at) VALUES (?, ?, ?, ?, NOW())");
                }
                
                if ($stmt) {
                    if ($exists) {
                        $stmt->bind_param("isii", $option_id, $answer_text, $attempt_id, $question_id);
                    } else {
                        $stmt->bind_param("iiis", $attempt_id, $question_id, $option_id, $answer_text);
                    }
                    
                    if ($stmt->execute()) {
                        $response = ['success' => true, 'message' => 'Answer saved successfully!'];
                        error_log("Answer saved successfully for question $question_id");
                    } else {
                        $response = ['success' => false, 'message' => 'Failed to save answer: ' . $stmt->error];
                        error_log("Save failed: " . $stmt->error);
                    }
                    $stmt->close();
                } else {
                    $response = ['success' => false, 'message' => 'Database prepare failed: ' . $mysqli->error];
                    error_log("Prepare failed: " . $mysqli->error);
                }
            }
        }
        
        // Return JSON response for AJAX requests
        if (isset($_POST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode($response);
            exit;
        }
        
        // For non-AJAX, use session messages
        if (isset($response['success'])) {
            if ($response['success']) {
                $_SESSION['success'] = $response['message'];
            } else {
                $_SESSION['error'] = $response['message'];
            }
        }
        
        // Redirect to prevent form resubmission for non-AJAX requests
        header("Location: ?quiz_id=$quiz_id&question=$current_question_index");
        exit;
        
    } elseif (isset($_POST['submit_quiz'])) {
        // Calculate score and complete the quiz
        $total_questions = count($questions);
        $correct_answers = 0;
        $total_auto_gradable_questions = 0; // <-- CORRECTED: Initialize auto-gradable counter
        
        foreach ($questions as $question) {
            
            if ($question['question_type'] === 'multiple_choice' || $question['question_type'] === 'true_false') {
                $total_auto_gradable_questions++; // <-- CORRECTED: Increment for auto-gradable questions
                
                if ($question['student_answer']) {
                    // Check if selected option is correct
                    foreach ($question['options'] as $option) {
                        if ($option['id'] == $question['student_answer']['option_id'] && $option['is_correct']) {
                            $correct_answers++;
                            // Mark answer as correct
                            $update_stmt = $mysqli->prepare("UPDATE student_answers SET is_correct = 1 WHERE attempt_id = ? AND question_id = ?");
                            $update_stmt->bind_param("ii", $attempt_id, $question['id']);
                            $update_stmt->execute();
                            $update_stmt->close();
                            break;
                        }
                    }
                }
            } elseif ($question['question_type'] === 'short_answer') {
                // For short answer questions, we'll mark them for manual review
                if ($question['student_answer']) { // Only mark if they provided an answer
                    $update_stmt = $mysqli->prepare("UPDATE student_answers SET is_correct = NULL WHERE attempt_id = ? AND question_id = ?");
                    $update_stmt->bind_param("ii", $attempt_id, $question['id']);
                    $update_stmt->execute();
                    $update_stmt->close();
                }
            }
        }
        
        // <-- CORRECTED: Calculate score based only on auto-gradable questions
        $score = $total_auto_gradable_questions > 0 ? round(($correct_answers / $total_auto_gradable_questions) * 100, 2) : 0;
        
        // Complete the quiz attempt
        $complete_stmt = $mysqli->prepare("UPDATE quiz_attempts SET completed_at = NOW(), score = ? WHERE id = ?");
        $complete_stmt->bind_param("di", $score, $attempt_id);
        $complete_stmt->execute();
        $complete_stmt->close();
        
        // <-- CORRECTED: Provide a more informative success message
        if ($total_auto_gradable_questions < $total_questions && $total_auto_gradable_questions > 0) {
            $_SESSION['success'] = "Quiz submitted! Your auto-graded score is: {$score}%. Short answer questions will be graded manually.";
        } elseif ($total_auto_gradable_questions == 0 && $total_questions > 0) {
            $_SESSION['success'] = "Quiz submitted! All questions will be graded manually.";
        } else {
            $_SESSION['success'] = "Quiz submitted successfully! Your score: {$score}%";
        }
        
        header('Location: view_results.php');
        exit;
    }
}

$current_question_index = isset($_GET['question']) ? intval($_GET['question']) : 0;
$current_question = isset($questions[$current_question_index]) ? $questions[$current_question_index] : null;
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
            <a class="nav-link" href="view_results.php"><i class="fas fa-chart-bar me-2"></i>My Results</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
        </li>
    </ul>
</div>

<div class="col-md-9 py-3">
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i><?php echo $_SESSION['success']; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i><?php echo $_SESSION['error']; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="mb-0"><i class="fas fa-tasks me-2"></i><?php echo htmlspecialchars($quiz['title']); ?></h5>
                    <small class="opacity-75"><?php echo htmlspecialchars($quiz['course_code'] . ' - ' . $quiz['course_name']); ?></small>
                </div>
                <div class="text-end">
                    <div id="quizTimer" class="h4 mb-0" data-time-limit="<?php echo $quiz['time_limit'] * 60; ?>">
                        <?php if ($quiz['time_limit'] > 0): ?>
                            <?php echo sprintf('%02d:%02d:00', floor($quiz['time_limit'] / 60), $quiz['time_limit'] % 60); ?>
                        <?php else: ?>
                            Unlimited Time
                        <?php endif; ?>
                    </div>
                    <small class="opacity-75">Time Remaining</small>
                </div>
            </div>
        </div>
        <div class="card-body">
            <?php if ($quiz['description']): ?>
                <p class="card-text"><?php echo htmlspecialchars($quiz['description']); ?></p>
            <?php endif; ?>
            
            <div class="row">
                <div class="col-md-6">
                    <small class="text-muted">
                        <i class="fas fa-question-circle me-1"></i>
                        <?php echo count($questions); ?> Questions
                    </small>
                </div>
                <div class="col-md-6 text-end">
                    <small class="text-muted">
                        <i class="fas fa-clock me-1"></i>
                        <?php echo $quiz['time_limit'] > 0 ? $quiz['time_limit'] . ' minutes time limit' : 'No time limit'; ?>
                    </small>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header bg-secondary text-white">
            <h6 class="mb-0"><i class="fas fa-map me-2"></i>Question Navigation</h6>
        </div>
        <div class="card-body">
            <div class="question-navigation">
                <?php foreach ($questions as $index => $question): ?>
                    <a href="?quiz_id=<?php echo $quiz_id; ?>&question=<?php echo $index; ?>" 
                       class="btn btn-sm m-1 <?php echo $index == $current_question_index ? 'btn-primary' : 
                                                    (isset($question['student_answer']) ? 'btn-success' : 'btn-outline-secondary'); ?>"
                       style="width: 40px; height: 40px;">
                        <?php echo $index + 1; ?>
                    </a>
                <?php endforeach; ?>
            </div>
            <div class="mt-3">
                <small class="text-muted">
                    <span class="badge bg-success me-2">Answered</span>
                    <span class="badge bg-outline-secondary me-2">Unanswered</span>
                    <span class="badge bg-primary me-2">Current</span>
                </small>
            </div>
        </div>
    </div>

    <?php if ($current_question): ?>
    <div class="card">
        <div class="card-header bg-info text-white">
            <h6 class="mb-0">
                Question <?php echo $current_question_index + 1; ?> of <?php echo count($questions); ?>
                <span class="badge bg-light text-dark ms-2"><?php echo $current_question['points']; ?> point(s)</span>
            </h6>
        </div>
        <div class="card-body">
            <form id="questionForm" method="POST" action="?quiz_id=<?php echo $quiz_id; ?>&question=<?php echo $current_question_index; ?>">
                <input type="hidden" name="question_id" value="<?php echo $current_question['id']; ?>">
                
                <h5 class="mb-4"><?php echo htmlspecialchars($current_question['question_text']); ?></h5>
                
                <?php if ($current_question['question_type'] === 'multiple_choice' || $current_question['question_type'] === 'true_false'): ?>
                    <div class="options-list">
                        <?php foreach ($current_question['options'] as $option): ?>
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="radio" name="option_id" 
                                       id="option_<?php echo $option['id']; ?>" 
                                       value="<?php echo $option['id']; ?>"
                                       <?php echo (isset($current_question['student_answer']['option_id']) && $current_question['student_answer']['option_id'] == $option['id']) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="option_<?php echo $option['id']; ?>">
                                    <?php echo htmlspecialchars($option['option_text']); ?>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                <?php elseif ($current_question['question_type'] === 'short_answer'): ?>
                    <div class="mb-3">
                        <label for="answer_text" class="form-label">Your Answer:</label>
                        <textarea class="form-control" id="answer_text" name="answer_text" rows="4" 
                                  placeholder="Type your answer here..."><?php echo isset($current_question['student_answer']['answer_text']) ? htmlspecialchars($current_question['student_answer']['answer_text']) : ''; ?></textarea>
                    </div>
                <?php endif; ?>
                
                <div class="d-flex justify-content-between mt-4">
                    <div>
                        <?php if ($current_question_index > 0): ?>
                            <a href="?quiz_id=<?php echo $quiz_id; ?>&question=<?php echo $current_question_index - 1; ?>" 
                               class="btn btn-secondary">
                                <i class="fas fa-arrow-left me-2"></i>Previous
                            </a>
                        <?php endif; ?>
                    </div>
                    
                    <div>
                        <button type="submit" name="save_answer" class="btn btn-success">
                            <i class="fas fa-save me-2"></i>Save Answer
                        </button>
                        
                        <?php if ($current_question_index < count($questions) - 1): ?>
                            <a href="?quiz_id=<?php echo $quiz_id; ?>&question=<?php echo $current_question_index + 1; ?>" 
                               class="btn btn-primary">
                                Next <i class="fas fa-arrow-right ms-2"></i>
                            </a>
                        <?php else: ?>
                            <button type="button" class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#submitQuizModal">
                                <i class="fas fa-paper-plane me-2"></i>Submit Quiz
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>
    </div>
    <?php else: ?>
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle me-2"></i>
            No questions found for this quiz.
        </div>
    <?php endif; ?>
</div>

<div class="modal fade" id="submitQuizModal" tabindex="-1" aria-labelledby="submitQuizModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title" id="submitQuizModalLabel">
                    <i class="fas fa-paper-plane me-2"></i>Submit Quiz
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to submit your quiz?</p>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>
                    <strong>Note:</strong> Once submitted, you cannot make any changes to your answers.
                </div>
                
                <?php
                $answered_count = 0;
                foreach ($questions as $question) {
                    if (isset($question['student_answer'])) {
                        $answered_count++;
                    }
                }
                ?>
                <p>You have answered <strong><?php echo $answered_count; ?></strong> out of <strong><?php echo count($questions); ?></strong> questions.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="POST" style="display: inline;">
                    <button type="submit" name="submit_quiz" class="btn btn-warning">
                        <i class="fas fa-paper-plane me-2"></i>Submit Quiz
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
// Quiz Timer
<?php if ($quiz['time_limit'] > 0): ?>
let timeLeft = <?php echo $quiz['time_limit'] * 60; ?>; // Convert to seconds
const timerElement = document.getElementById('quizTimer');

function updateTimer() {
    if (timeLeft <= 0) {
        timerElement.innerHTML = '<span class="text-danger">00:00:00</span>';
        alert('Time is up! Your quiz will be submitted automatically.');
        document.querySelector('button[name="submit_quiz"]').click();
        return;
    }
    
    const hours = Math.floor(timeLeft / 3600);
    const minutes = Math.floor((timeLeft % 3600) / 60);
    const seconds = timeLeft % 60;
    
    timerElement.textContent = 
        `${hours.toString().padStart(2, '0')}:${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
    
    // Change color when time is running low
    if (timeLeft <= 300) { // 5 minutes
        timerElement.className = 'h4 mb-0 text-danger';
    } else if (timeLeft <= 600) { // 10 minutes
        timerElement.className = 'h4 mb-0 text-warning';
    }
    
    timeLeft--;
}

setInterval(updateTimer, 1000);
<?php endif; ?>

// Simple save function without complex auto-save
let isSaving = false;

async function saveCurrentAnswer() {
    console.log('saveCurrentAnswer called');
    
    if (isSaving) {
        console.log('Already saving, skipping...');
        return;
    }
    
    const form = document.getElementById('questionForm');
    if (!form) {
        console.error('Form not found!');
        return;
    }
    
    const formData = new FormData(form);
    formData.append('ajax', 'true');
    formData.append('save_answer', 'true');
    
    // Log what we're sending
    console.log('Sending form data:');
    for (let [key, value] of formData.entries()) {
        console.log(key + ': ' + value);
    }
    
    const saveBtn = form.querySelector('button[name="save_answer"]');
    const originalText = saveBtn.innerHTML;
    
    try {
        isSaving = true;
        saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';
        saveBtn.disabled = true;
        
        const response = await fetch(window.location.href, {
            method: 'POST',
            body: formData
        });
        
        if (!response.ok) {
            throw new Error('Network response was not ok: ' + response.statusText);
        }
        
        const data = await response.json();
        console.log('Save response:', data);
        
        if (data.success) {
            saveBtn.innerHTML = '<i class="fas fa-check me-2"></i>Saved!';
            // Update navigation button
            const currentNavBtn = document.querySelector(`.question-navigation a[href*="question=<?php echo $current_question_index; ?>"]`);
            if (currentNavBtn) {
                currentNavBtn.className = 'btn btn-sm m-1 btn-success';
            }
        } else {
            saveBtn.innerHTML = '<i class="fas fa-times me-2"></i>Error!';
            console.error('Save failed:', data.message);
            alert('Save failed: ' + data.message);
        }
    } catch (error) {
        console.error('Save error:', error);
        saveBtn.innerHTML = '<i class="fas fa-times me-2"></i>Network Error!';
        alert('Network error: ' + error.message);
    } finally {
        setTimeout(() => {
            saveBtn.innerHTML = originalText;
            saveBtn.disabled = false;
            isSaving = false;
        }, 1500);
    }
}

// Manual save only - handle form submission
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('questionForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            // Check if the save button was clicked
            if (e.submitter && e.submitter.name === 'save_answer') {
                e.preventDefault();
                saveCurrentAnswer();
            }
        });
    }
    
    // Simple auto-save for radio buttons (optional)
    document.addEventListener('change', function(e) {
        if (e.target.matches('input[type="radio"]')) {
            // Auto-save after a short delay
            setTimeout(saveCurrentAnswer, 500);
        }
    });
    
    // Simple auto-save for textarea with debounce
    let textareaTimeout;
    document.addEventListener('input', function(e) {
        if (e.target.matches('textarea')) {
            clearTimeout(textareaTimeout);
            textareaTimeout = setTimeout(saveCurrentAnswer, 2000);
        }
    });
});

// Keyboard navigation
document.addEventListener('keydown', function(e) {
    if (e.target.tagName.toLowerCase() === 'textarea') {
        return; // Don't navigate while typing in textarea
    }
    if (e.key === 'ArrowLeft' && <?php echo $current_question_index > 0 ? 'true' : 'false'; ?>) {
        e.preventDefault();
        window.location.href = '?quiz_id=<?php echo $quiz_id; ?>&question=<?php echo $current_question_index - 1; ?>';
    } else if (e.key === 'ArrowRight' && <?php echo $current_question_index < count($questions) - 1 ? 'true' : 'false'; ?>) {
        e.preventDefault();
        window.location.href = '?quiz_id=<?php echo $quiz_id; ?>&question=<?php echo $current_question_index + 1; ?>';
    }
});

// Prevent accidental navigation when saving
window.addEventListener('beforeunload', function(e) {
    if (isSaving) {
        const message = 'Your answer is still saving. Are you sure you want to leave?';
        e.returnValue = message;
        return message;
    }
});
</script>

<style>
.question-navigation {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}

.options-list .form-check {
    padding: 10px;
    border: 1px solid #dee2e6;
    border-radius: 5px;
    transition: all 0.3s ease;
}

.options-list .form-check:hover {
    background-color: #f8f9fa;
    border-color: #007bff;
}

.options-list .form-check-input:checked ~ .form-check-label {
    font-weight: bold;
    color: #007bff;
}

#quizTimer {
    font-family: 'Courier New', monospace;
    font-weight: bold;
}

.btn:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

.fa-spinner.fa-spin {
    animation: fa-spin 1s infinite linear;
}

@keyframes fa-spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}
</style>

<?php require_once '../includes/footer.php'; ?>