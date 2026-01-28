<?php
require_once '../includes/header.php';

// Verify admin role
if ($_SESSION['role'] !== 'lecturer') {
    // Show access denied via JavaScript and redirect to login
    echo '<script>alert("Access denied: You do not have permission to access this page."); window.location.href = "../login.php";</script>';
    exit;
}

$lecturer_id = $_SESSION['user_id'];

// Handle quiz actions
if (isset($_GET['action']) && isset($_GET['id'])) {
    $quiz_id = intval($_GET['id']);
    
    // Verify ownership
    $check_stmt = $mysqli->prepare("SELECT id FROM quizzes WHERE id = ? AND lecturer_id = ?");
    $check_stmt->bind_param("ii", $quiz_id, $lecturer_id);
    $check_stmt->execute();
    $check_stmt->store_result();
    
    if ($check_stmt->num_rows === 1) {
        if ($_GET['action'] === 'delete') {
            $stmt = $mysqli->prepare("DELETE FROM quizzes WHERE id = ?");
            $stmt->bind_param("i", $quiz_id);
            $stmt->execute();
            $_SESSION['success'] = 'Quiz deleted successfully';
        } elseif ($_GET['action'] === 'toggle_status') {
            $stmt = $mysqli->prepare("UPDATE quizzes SET is_active = NOT is_active WHERE id = ?");
            $stmt->bind_param("i", $quiz_id);
            $stmt->execute();
            $_SESSION['success'] = 'Quiz status updated successfully';
        }
    } else {
        $_SESSION['error'] = 'You are not authorized to perform this action';
    }
    $check_stmt->close();
    
    header('Location: manage_quizzes.php');
    exit;
}

// Get all quizzes created by this lecturer
$quizzes = $mysqli->query("
    SELECT q.*, c.course_code, c.course_name, 
           COUNT(DISTINCT qa.id) as attempt_count,
           COUNT(DISTINCT qu.id) as question_count,
           AVG(qa.score) as average_score
    FROM quizzes q
    JOIN courses c ON q.course_id = c.id
    LEFT JOIN questions qu ON q.id = qu.quiz_id
    LEFT JOIN quiz_attempts qa ON q.id = qa.quiz_id
    WHERE q.lecturer_id = $lecturer_id
    GROUP BY q.id
    ORDER BY q.created_at DESC
")->fetch_all(MYSQLI_ASSOC);
?>

<div class="col-md-3 sidebar py-3">
    <ul class="nav flex-column">
        <li class="nav-item">
            <a class="nav-link" href="index.php"><i class="fas fa-tachometer-alt me-2"></i>Dashboard</a>
        </li>
        
        <li class="nav-item">
            <a class="nav-link" href="manage_course.php"><i class="fas fa-book me-2"></i>Manage Course</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="create_quiz.php"><i class="fas fa-plus-circle me-2"></i>Create Quiz</a>
        </li>
        <li class="nav-item">
            <a class="nav-link active" href="manage_quizzes.php"><i class="fas fa-tasks me-2"></i>Manage Quizzes</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="view_results.php"><i class="fas fa-chart-bar me-2"></i>View Results</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
        </li>
    </ul>
</div>

<div class="col-md-9 py-3">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Manage Quizzes</h2>
        <a href="create_quiz.php" class="btn btn-primary"><i class="fas fa-plus me-2"></i>Create New Quiz</a>
    </div>

    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0"><i class="fas fa-tasks me-2"></i>My Quizzes (<?php echo count($quizzes); ?>)</h5>
        </div>
        <div class="card-body">
            <?php if ($quizzes): ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>Title</th>
                                <th>Course</th>
                                <th>Questions</th>
                                <th>Attempts</th>
                                <th>Avg Score</th>
                                <th>Time Limit</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($quizzes as $quiz): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($quiz['title']); ?></strong>
                                    <?php if ($quiz['description']): ?>
                                        <br><small class="text-muted"><?php echo htmlspecialchars($quiz['description']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-secondary"><?php echo htmlspecialchars($quiz['course_code']); ?></span>
                                    <br><?php echo htmlspecialchars($quiz['course_name']); ?>
                                </td>
                                <td>
                                    <span class="badge bg-info"><?php echo $quiz['question_count']; ?></span>
                                </td>
                                <td>
                                    <span class="badge bg-warning"><?php echo $quiz['attempt_count']; ?></span>
                                </td>
                                <td>
                                    <span class="badge bg-<?php 
                                        echo $quiz['average_score'] >= 80 ? 'success' : 
                                             ($quiz['average_score'] >= 60 ? 'warning' : 'danger'); 
                                    ?>">
                                        <?php echo $quiz['average_score'] ? number_format($quiz['average_score'], 1) . '%' : 'N/A'; ?>
                                    </span>
                                </td>
                                <td>
                                    <?php echo $quiz['time_limit'] > 0 ? $quiz['time_limit'] . ' min' : 'Unlimited'; ?>
                                </td>
                                <td><?php echo date('M j, Y', strtotime($quiz['created_at'])); ?></td>
                                <td>
                                    <div class="btn-group">
                                        <a href="manage_questions.php?quiz_id=<?php echo $quiz['id']; ?>" class="btn btn-sm btn-info">
                                            <i class="fas fa-question-circle"></i>
                                        </a>
                                        <a href="edit_quiz.php?id=<?php echo $quiz['id']; ?>" class="btn btn-sm btn-warning">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        
                                        <a href="manage_quizzes.php?action=delete&id=<?php echo $quiz['id']; ?>" 
                                           class="btn btn-sm btn-danger" 
                                           onclick="return confirm('Are you sure you want to delete this quiz? This will also delete all questions and attempts.')">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="fas fa-tasks fa-4x text-muted mb-3"></i>
                    <h5>No quizzes created yet</h5>
                    <p class="text-muted">Create your first quiz to get started.</p>
                    <a href="create_quiz.php" class="btn btn-primary">
                        <i class="fas fa-plus me-1"></i>Create Your First Quiz
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Quick Stats -->
    <div class="row mt-4">
        <div class="col-md-4">
            <div class="card bg-primary text-white text-center">
                <div class="card-body">
                    <h3><?php echo count($quizzes); ?></h3>
                    <p class="mb-0">Total Quizzes</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card bg-success text-white text-center">
                <div class="card-body">
                    <h3><?php echo array_sum(array_column($quizzes, 'question_count')); ?></h3>
                    <p class="mb-0">Total Questions</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card bg-info text-white text-center">
                <div class="card-body">
                    <h3><?php echo array_sum(array_column($quizzes, 'attempt_count')); ?></h3>
                    <p class="mb-0">Total Attempts</p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>