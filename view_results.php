<?php
require_once '../includes/header.php';

// Verify admin role
if ($_SESSION['role'] !== 'student') {
    // Show access denied via JavaScript and redirect to login
    echo '<script>alert("Access denied: You do not have permission to access this page."); window.location.href = "../login.php";</script>';
    exit;
}

$student_id = $_SESSION['user_id'];

// Get all quiz attempts with detailed information
$quiz_attempts = $mysqli->query("
    SELECT qa.*, q.title, q.description, q.time_limit, 
           c.course_code, c.course_name, c.id as course_id,
           (SELECT COUNT(*) FROM questions WHERE quiz_id = q.id) as total_questions,
           (SELECT COUNT(*) FROM student_answers sa 
            JOIN questions q2 ON sa.question_id = q2.id 
            WHERE sa.attempt_id = qa.id AND sa.is_correct = 1) as correct_answers
    FROM quiz_attempts qa
    JOIN quizzes q ON qa.quiz_id = q.id
    JOIN courses c ON q.course_id = c.id
    WHERE qa.student_id = $student_id AND qa.completed_at IS NOT NULL
    ORDER BY qa.completed_at DESC
")->fetch_all(MYSQLI_ASSOC);

// Calculate overall statistics
$total_quizzes = count($quiz_attempts);
$average_score = $total_quizzes > 0 ? array_sum(array_column($quiz_attempts, 'score')) / $total_quizzes : 0;
$total_questions_answered = array_sum(array_column($quiz_attempts, 'total_questions'));
$total_correct_answers = array_sum(array_column($quiz_attempts, 'correct_answers'));
$overall_accuracy = $total_questions_answered > 0 ? ($total_correct_answers / $total_questions_answered) * 100 : 0;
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
            <a class="nav-link active" href="view_results.php"><i class="fas fa-chart-bar me-2"></i>My Results</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
        </li>
    </ul>
</div>

<div class="col-md-9 py-3">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>My Results & Performance</h2>
        <span class="badge bg-success">Student</span>
    </div>

    <!-- Performance Statistics -->
    <div class="row mb-4">
        <div class="col-md-3 mb-3">
            <div class="card bg-primary text-white text-center">
                <div class="card-body">
                    <h3><?php echo $total_quizzes; ?></h3>
                    <p class="mb-0">Quizzes Taken</p>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card bg-success text-white text-center">
                <div class="card-body">
                    <h3><?php echo number_format($average_score, 1); ?>%</h3>
                    <p class="mb-0">Average Score</p>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card bg-info text-white text-center">
                <div class="card-body">
                    <h3><?php echo $total_questions_answered; ?></h3>
                    <p class="mb-0">Questions Answered</p>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card bg-warning text-dark text-center">
                <div class="card-body">
                    <h3><?php echo number_format($overall_accuracy, 1); ?>%</h3>
                    <p class="mb-0">Accuracy</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Quiz Results -->
    <div class="card">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0"><i class="fas fa-list-alt me-2"></i>Quiz Results</h5>
        </div>
        <div class="card-body">
            <?php if ($quiz_attempts): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Quiz</th>
                                <th>Course</th>
                                <th>Correct Answers</th>
                                <th>Time Limit</th>
                                <th>Completed</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($quiz_attempts as $attempt): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($attempt['title']); ?></strong>
                                    <?php if ($attempt['description']): ?>
                                        <br><small class="text-muted"><?php echo htmlspecialchars($attempt['description']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-secondary"><?php echo htmlspecialchars($attempt['course_code']); ?></span>
                                    <br><?php echo htmlspecialchars($attempt['course_name']); ?>
                                </td>
                                <td>
                                    <?php echo $attempt['correct_answers']; ?> / <?php echo $attempt['total_questions']; ?>
                                    <br>
                                    <small class="text-muted">
                                        (<?php echo number_format(($attempt['correct_answers'] / $attempt['total_questions']) * 100, 1); ?>%)
                                    </small>
                                </td>
                                <td>
                                    <?php echo $attempt['time_limit'] > 0 ? $attempt['time_limit'] . ' min' : 'Unlimited'; ?>
                                </td>
                                <td>
                                    <?php echo date('M j, Y', strtotime($attempt['completed_at'])); ?>
                                    <br>
                                    <small class="text-muted">
                                        <?php echo date('g:i a', strtotime($attempt['completed_at'])); ?>
                                    </small>
                                </td>
                                <td>
                                    <div class="btn-group">
                                        <a href="quiz_review.php?attempt_id=<?php echo $attempt['id']; ?>" class="btn btn-sm btn-info">
                                            <i class="fas fa-eye me-1"></i>Review
                                        </a>
                                        
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Export Options -->
                <div class="mt-3">
                    <!--<button class="btn btn-outline-primary btn-sm">
                        <i class="fas fa-download me-1"></i>Export Results
                    </button>
                    <button class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-print me-1"></i>Print Results
                    </button>-->
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="fas fa-chart-bar fa-4x text-muted mb-3"></i>
                    <h5>No quiz results yet</h5>
                    <p class="text-muted">Take some quizzes to see your results here.</p>
                    <a href="take_quiz.php" class="btn btn-primary">
                        <i class="fas fa-pencil-alt me-1"></i>Take a Quiz
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Performance Chart (Placeholder) -->
    <div class="card mt-4">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0"><i class="fas fa-chart-line me-2"></i>Performance Trend</h5>
        </div>
        <div class="card-body">
            <div class="text-center py-4">
                <i class="fas fa-chart-bar fa-3x text-muted mb-3"></i>
                <p class="text-muted">Performance analytics chart will be displayed here</p>
                <small class="text-muted">(This feature requires additional charting library integration)</small>
            </div>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>