<?php
require_once '../includes/header.php';

// Verify admin role
if ($_SESSION['role'] !== 'student') {
    // Show access denied via JavaScript and redirect to login
    echo '<script>alert("Access denied: You do not have permission to access this page."); window.location.href = "../login.php";</script>';
    exit;
}

$student_id = $_SESSION['user_id'];

// Get available quizzes for enrolled courses (simplified)
$available_quizzes = [];
$sql = "
    SELECT q.*, c.course_code, c.course_name,
           (SELECT COUNT(*) FROM questions WHERE quiz_id = q.id) as question_count
    FROM quizzes q
    INNER JOIN courses c ON q.course_id = c.id
    INNER JOIN enrollments e ON c.id = e.course_id
    WHERE e.student_id = ?
      AND q.available_from <= NOW()
      AND q.available_to >= NOW()
      AND q.id NOT IN (
          SELECT quiz_id FROM quiz_attempts WHERE student_id = ? AND completed_at IS NOT NULL
      )
    ORDER BY q.available_to ASC
";
if ($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param("ii", $student_id, $student_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $available_quizzes = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// Get quiz attempts history
$quiz_attempts = $mysqli->query("
    SELECT qa.*, q.title, q.course_id, c.course_name, c.course_code
    FROM quiz_attempts qa
    JOIN quizzes q ON qa.quiz_id = q.id
    JOIN courses c ON q.course_id = c.id
    WHERE qa.student_id = $student_id
    ORDER BY qa.completed_at DESC
")->fetch_all(MYSQLI_ASSOC);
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
            <a class="nav-link active" href="take_quiz.php"><i class="fas fa-pencil-alt me-2"></i>Take a Quiz</a>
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
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Take a Quiz</h2>
        <span class="badge bg-success">Student</span>
    </div>

    <!-- Available Quizzes -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0"><i class="fas fa-tasks me-2"></i>Available Quizzes</h5>
        </div>
        <div class="card-body">
            <?php if ($available_quizzes): ?>
                <div class="row">
                    <?php foreach ($available_quizzes as $quiz): ?>
                    <div class="col-md-6 mb-3">
                        <div class="card h-100 border-primary">
                            <div class="card-header bg-light">
                                <h6 class="card-title mb-0 text-primary">
                                    <?php echo htmlspecialchars($quiz['course_code']); ?>
                                </h6>
                            </div>
                            <div class="card-body">
                                <h5 class="card-title"><?php echo htmlspecialchars($quiz['title']); ?></h5>
                                <p class="card-text"><?php echo htmlspecialchars($quiz['description']); ?></p>
                                
                                <div class="quiz-details">
                                    <small class="text-muted d-block">
                                        <i class="fas fa-question-circle me-1"></i>
                                        <?php echo $quiz['question_count']; ?> questions
                                    </small>
                                    <small class="text-muted d-block">
                                        <i class="fas fa-clock me-1"></i>
                                        <?php echo $quiz['time_limit'] > 0 ? $quiz['time_limit'] . ' minutes' : 'No time limit'; ?>
                                    </small>
                                    <small class="text-muted d-block">
                                        <i class="fas fa-calendar me-1"></i>
                                        Available until: <?php echo date('M j, g:i a', strtotime($quiz['available_to'])); ?>
                                    </small>
                                </div>
                            </div>
                            <div class="card-footer bg-transparent">
                                <a href="start_quiz.php?quiz_id=<?php echo $quiz['id']; ?>" class="btn btn-primary w-100">
                                    <i class="fas fa-play-circle me-1"></i>Start Quiz
                                </a>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-4">
                    <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                    <h5>No quizzes available at the moment</h5>
                    <p class="text-muted">You've completed all available quizzes or there are no quizzes scheduled.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Quiz Attempts History -->
    <div class="card">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0"><i class="fas fa-history me-2"></i>Quiz Attempts History</h5>
        </div>
        <div class="card-body">
            <?php if ($quiz_attempts): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Quiz</th>
                                <th>Course</th>
                                <th>Completed</th>
                                <th>Time Taken</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($quiz_attempts as $attempt): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($attempt['title']); ?></td>
                                <td><?php echo htmlspecialchars($attempt['course_name']); ?></td>
                                <td>
                                    <?php
                                    if (empty($attempt['completed_at'])) {
                                        echo 'In Progress';
                                    } else {
                                        echo date('M j, g:i a', strtotime($attempt['completed_at']));
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php 
                                    if ($attempt['started_at'] && $attempt['completed_at']) {
                                        $start = new DateTime($attempt['started_at']);
                                        $end = new DateTime($attempt['completed_at']);
                                        $diff = $start->diff($end);
                                        echo $diff->format('%i minutes %s seconds');
                                    } else {
                                        echo 'N/A';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <a href="quiz_review.php?attempt_id=<?php echo $attempt['id']; ?>" class="btn btn-sm btn-info">
                                        <i class="fas fa-eye me-1"></i>Review
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted">You haven't taken any quizzes yet.</p>
            <?php endif; ?>
        </div>
    </div>

    <?php
    
    ?>
</div>

<?php require_once '../includes/footer.php'; ?>