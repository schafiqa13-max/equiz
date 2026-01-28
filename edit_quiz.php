<?php
require_once '../includes/header.php';



// Verify admin role
if ($_SESSION['role'] !== 'lecturer') {
    // Show access denied via JavaScript and redirect to login
    echo '<script>alert("Access denied: You do not have permission to access this page."); window.location.href = "../login.php";</script>';
    exit;
}

$lecturer_id = $_SESSION['user_id'];
$quiz_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Get quiz details and verify ownership
$quiz = null;
$courses = [];

if ($quiz_id) {
    // Get quiz with ownership verification
    $stmt = $mysqli->prepare("
        SELECT q.*, c.course_code, c.course_name 
        FROM quizzes q 
        JOIN courses c ON q.course_id = c.id 
        WHERE q.id = ? AND q.lecturer_id = ?
    ");
    $stmt->bind_param("ii", $quiz_id, $lecturer_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $quiz = $result->fetch_assoc();
    $stmt->close();
}

// Get lecturer's courses for dropdown
$courses_stmt = $mysqli->prepare("
    SELECT c.id, c.course_code, c.course_name 
    FROM courses c 
    WHERE c.lecturer_id = ? 
    ORDER BY c.course_code ASC
");
$courses_stmt->bind_param("i", $lecturer_id);
$courses_stmt->execute();
$courses = $courses_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$courses_stmt->close();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && $quiz) {
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $course_id = intval($_POST['course_id']);
    $time_limit = intval($_POST['time_limit']);
    $available_from = $_POST['available_from'];
    $available_to = $_POST['available_to'];

    // Validate dates
    $errors = [];
    
    if (empty($title)) {
        $errors[] = "Quiz title is required";
    }
    
    if (empty($course_id)) {
        $errors[] = "Please select a course";
    }
    
    if (!empty($available_from) && !empty($available_to)) {
        if (strtotime($available_to) <= strtotime($available_from)) {
            $errors[] = "Available to date must be after available from date";
        }
    }

    if (empty($errors)) {
        // Update quiz
        $stmt = $mysqli->prepare("
            UPDATE quizzes 
            SET title = ?, description = ?, course_id = ?, time_limit = ?, 
                available_from = ?, available_to = ?
            WHERE id = ? AND lecturer_id = ?
        ");
        
        // Convert empty dates to NULL
        $available_from = !empty($available_from) ? $available_from : null;
        $available_to = !empty($available_to) ? $available_to : null;
        
        $stmt->bind_param(
            "ssiissii", 
            $title, $description, $course_id, $time_limit,
            $available_from, $available_to,
            $quiz_id, $lecturer_id
        );
        
        if ($stmt->execute()) {
            $_SESSION['success'] = 'Quiz updated successfully';
            header("Location: manage_quizzes.php");
            exit;
        } else {
            $_SESSION['error'] = 'Failed to update quiz: ' . $stmt->error;
        }
        $stmt->close();
    } else {
        $_SESSION['error'] = implode('<br>', $errors);
    }
}

// Redirect if quiz not found or not owned by lecturer
if (!$quiz) {
    $_SESSION['error'] = 'Quiz not found or access denied';
    header('Location: manage_quizzes.php');
    exit;
}

// Check if quiz is currently active based on availability dates
$current_time = date('Y-m-d H:i:s');
$is_quiz_active = true;

if ($quiz['available_from'] && $current_time < $quiz['available_from']) {
    $is_quiz_active = false; // Not started yet
} elseif ($quiz['available_to'] && $current_time > $quiz['available_to']) {
    $is_quiz_active = false; // Expired
}
?>

<div class="col-md-3 sidebar py-3">
    <ul class="nav flex-column">
        <li class="nav-item">
            <a class="nav-link" href="index.php"><i class="fas fa-tachometer-alt me-2"></i>Dashboard</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="create_quiz.php"><i class="fas fa-plus-circle me-2"></i>Create Quiz</a>
        </li>
        <li class="nav-item">
            <a class="nav-link active" href="manage_quizzes.php"><i class="fas fa-tasks me-2"></i>Manage Quizzes</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="manage_questions.php"><i class="fas fa-question-circle me-2"></i>Manage Questions</a>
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
        <div>
            <h2>Edit Quiz</h2>
            <p class="text-muted mb-0">Update quiz details and settings</p>
        </div>
        <a href="manage_quizzes.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left me-2"></i>Back to Quizzes
        </a>
    </div>

    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i><?php echo $_SESSION['success']; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle me-2"></i><?php echo $_SESSION['error']; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <div class="row">
        <!-- Edit Quiz Form -->
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header bg-warning text-dark">
                    <h5 class="mb-0"><i class="fas fa-edit me-2"></i>Edit Quiz Details</h5>
                </div>
                <div class="card-body">
                    <form method="POST" id="editQuizForm">
                        <div class="row">
                            <div class="col-md-8">
                                <div class="mb-3">
                                    <label for="title" class="form-label">Quiz Title <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="title" name="title" 
                                           value="<?php echo htmlspecialchars($quiz['title']); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="course_id" class="form-label">Course <span class="text-danger">*</span></label>
                                    <select class="form-select" id="course_id" name="course_id" required>
                                        <option value="">Select Course</option>
                                        <?php foreach ($courses as $course): ?>
                                            <option value="<?php echo $course['id']; ?>" 
                                                <?php echo $course['id'] == $quiz['course_id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($course['course_code'] . ' - ' . $course['course_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3" 
                                      placeholder="Optional quiz description..."><?php echo htmlspecialchars($quiz['description'] ?? ''); ?></textarea>
                        </div>

                        <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="time_limit" class="form-label">Time Limit (minutes)</label>
                                    <input type="number" class="form-control" id="time_limit" name="time_limit" 
                                           value="<?php echo $quiz['time_limit']; ?>" min="0" 
                                           placeholder="0 for unlimited time">
                                    <div class="form-text">Set to 0 for no time limit</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="available_from" class="form-label">Available From</label>
                                    <input type="datetime-local" class="form-control" id="available_from" name="available_from" 
                                           value="<?php echo $quiz['available_from'] ? date('Y-m-d\TH:i', strtotime($quiz['available_from'])) : ''; ?>">
                                    <div class="form-text">Leave empty for immediate availability</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="available_to" class="form-label">Available To</label>
                                    <input type="datetime-local" class="form-control" id="available_to" name="available_to" 
                                           value="<?php echo $quiz['available_to'] ? date('Y-m-d\TH:i', strtotime($quiz['available_to'])) : ''; ?>">
                                    <div class="form-text">Leave empty for no expiration</div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mt-4">
                            <div>
                                <button type="submit" class="btn btn-warning">
                                    <i class="fas fa-save me-2"></i>Update Quiz
                                </button>
                                <a href="manage_quizzes.php" class="btn btn-secondary">
                                    <i class="fas fa-times me-2"></i>Cancel
                                </a>
                            </div>
                            <a href="manage_questions.php?quiz_id=<?php echo $quiz_id; ?>" class="btn btn-info">
                                <i class="fas fa-question-circle me-2"></i>Manage Questions
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Quiz Information & Statistics -->
        <div class="col-lg-4">
            <!-- Quiz Statistics -->
            <div class="card mb-4">
                <div class="card-header bg-info text-white">
                    <h6 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Quiz Statistics</h6>
                </div>
                <div class="card-body">
                    <?php
                    // Get quiz statistics
                    $stats_stmt = $mysqli->prepare("
                        SELECT 
                            COUNT(DISTINCT qu.id) as question_count,
                            COUNT(DISTINCT qa.id) as attempt_count,
                            COUNT(DISTINCT qa.student_id) as unique_students,
                            AVG(qa.score) as average_score
                        FROM quizzes q
                        LEFT JOIN questions qu ON q.id = qu.quiz_id
                        LEFT JOIN quiz_attempts qa ON q.id = qa.quiz_id AND qa.completed_at IS NOT NULL
                        WHERE q.id = ?
                    ");
                    $stats_stmt->bind_param("i", $quiz_id);
                    $stats_stmt->execute();
                    $stats = $stats_stmt->get_result()->fetch_assoc();
                    $stats_stmt->close();
                    ?>
                    
                    <div class="list-group list-group-flush">
                        <div class="list-group-item d-flex justify-content-between align-items-center px-0">
                            <span>Questions</span>
                            <span class="badge bg-primary"><?php echo $stats['question_count']; ?></span>
                        </div>
                        <div class="list-group-item d-flex justify-content-between align-items-center px-0">
                            <span>Total Attempts</span>
                            <span class="badge bg-success"><?php echo $stats['attempt_count']; ?></span>
                        </div>
                        <div class="list-group-item d-flex justify-content-between align-items-center px-0">
                            <span>Unique Students</span>
                            <span class="badge bg-warning"><?php echo $stats['unique_students']; ?></span>
                        </div>
                        <div class="list-group-item d-flex justify-content-between align-items-center px-0">
                            <span>Average Score</span>
                            <span class="badge bg-<?php 
                                echo $stats['average_score'] >= 80 ? 'success' : 
                                     ($stats['average_score'] >= 60 ? 'warning' : 'danger'); 
                            ?>">
                                <?php echo $stats['average_score'] ? number_format($stats['average_score'], 1) . '%' : 'N/A'; ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h6 class="mb-0"><i class="fas fa-bolt me-2"></i>Quick Actions</h6>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <a href="manage_questions.php?quiz_id=<?php echo $quiz_id; ?>" class="btn btn-outline-primary btn-sm">
                            <i class="fas fa-question-circle me-2"></i>Manage Questions
                        </a>
                        <a href="view_results.php?quiz_id=<?php echo $quiz_id; ?>" class="btn btn-outline-success btn-sm">
                            <i class="fas fa-chart-bar me-2"></i>View Results
                        </a>
                        <a href="manage_quizzes.php?action=delete&id=<?php echo $quiz_id; ?>" 
                           class="btn btn-outline-danger btn-sm"
                           onclick="return confirm('Are you sure you want to delete this quiz? This will also delete all questions and attempts.')">
                            <i class="fas fa-trash me-2"></i>Delete Quiz
                        </a>
                    </div>
                </div>
            </div>

            <!-- Quiz Preview -->
            <div class="card mt-4">
                <div class="card-header bg-secondary text-white">
                    <h6 class="mb-0"><i class="fas fa-eye me-2"></i>Quiz Preview</h6>
                </div>
                <div class="card-body">
                    <h6 class="card-title" id="preview-title"><?php echo htmlspecialchars($quiz['title']); ?></h6>
                    <p class="card-text text-muted small" id="preview-description">
                        <?php echo $quiz['description'] ? htmlspecialchars($quiz['description']) : 'No description'; ?>
                    </p>
                    
                    <div class="mt-3">
                        <small class="text-muted d-block">
                            <i class="fas fa-clock me-1"></i>
                            Time Limit: <span id="preview-time"><?php echo $quiz['time_limit'] > 0 ? $quiz['time_limit'] . ' minutes' : 'Unlimited'; ?></span>
                        </small>
                        <small class="text-muted d-block">
                            <i class="fas fa-calendar me-1"></i>
                            Available: 
                            <span id="preview-availability">
                                <?php 
                                if ($quiz['available_from'] && $quiz['available_to']) {
                                    echo date('M j, Y', strtotime($quiz['available_from'])) . ' - ' . date('M j, Y', strtotime($quiz['available_to']));
                                } elseif ($quiz['available_from']) {
                                    echo 'From ' . date('M j, Y', strtotime($quiz['available_from']));
                                } elseif ($quiz['available_to']) {
                                    echo 'Until ' . date('M j, Y', strtotime($quiz['available_to']));
                                } else {
                                    echo 'Always available';
                                }
                                ?>
                            </span>
                        </small>
                        <small class="text-muted d-block">
                            <i class="fas fa-circle me-1"></i>
                            Status: <span class="badge bg-<?php echo $is_quiz_active ? 'success' : 'secondary'; ?>" id="preview-status">
                                <?php echo $is_quiz_active ? 'Active' : 'Inactive'; ?>
                            </span>
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Real-time preview updates
document.addEventListener('DOMContentLoaded', function() {
    const titleInput = document.getElementById('title');
    const descriptionInput = document.getElementById('description');
    const timeLimitInput = document.getElementById('time_limit');
    const availableFromInput = document.getElementById('available_from');
    const availableToInput = document.getElementById('available_to');

    function updatePreview() {
        // Update title
        document.getElementById('preview-title').textContent = titleInput.value || 'Quiz Title';
        
        // Update description
        document.getElementById('preview-description').textContent = descriptionInput.value || 'No description';
        
        // Update time limit
        const timeLimit = timeLimitInput.value;
        document.getElementById('preview-time').textContent = timeLimit > 0 ? timeLimit + ' minutes' : 'Unlimited';
        
        // Update availability
        const fromDate = availableFromInput.value;
        const toDate = availableToInput.value;
        let availabilityText = 'Always available';
        
        if (fromDate && toDate) {
            availabilityText = new Date(fromDate).toLocaleDateString() + ' - ' + new Date(toDate).toLocaleDateString();
        } else if (fromDate) {
            availabilityText = 'From ' + new Date(fromDate).toLocaleDateString();
        } else if (toDate) {
            availabilityText = 'Until ' + new Date(toDate).toLocaleDateString();
        }
        document.getElementById('preview-availability').textContent = availabilityText;
        
        // Update status based on current time and availability dates
        const currentTime = new Date();
        const fromDateTime = fromDate ? new Date(fromDate) : null;
        const toDateTime = toDate ? new Date(toDate) : null;
        
        let isActive = true;
        if (fromDateTime && currentTime < fromDateTime) {
            isActive = false; // Not started yet
        } else if (toDateTime && currentTime > toDateTime) {
            isActive = false; // Expired
        }
        
        const statusBadge = document.getElementById('preview-status');
        if (isActive) {
            statusBadge.textContent = 'Active';
            statusBadge.className = 'badge bg-success';
        } else {
            statusBadge.textContent = 'Inactive';
            statusBadge.className = 'badge bg-secondary';
        }
    }

    // Add event listeners
    titleInput.addEventListener('input', updatePreview);
    descriptionInput.addEventListener('input', updatePreview);
    timeLimitInput.addEventListener('input', updatePreview);
    availableFromInput.addEventListener('change', updatePreview);
    availableToInput.addEventListener('change', updatePreview);

    // Initialize preview
    updatePreview();
});

// Form validation
document.getElementById('editQuizForm').addEventListener('submit', function(e) {
    const availableFrom = document.getElementById('available_from').value;
    const availableTo = document.getElementById('available_to').value;
    
    if (availableFrom && availableTo) {
        const fromDate = new Date(availableFrom);
        const toDate = new Date(availableTo);
        
        if (toDate <= fromDate) {
            e.preventDefault();
            alert('Available To date must be after Available From date');
            return false;
        }
    }
    
    return true;
});
</script>

<style>
.card {
    border: none;
    border-radius: 10px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.card-header {
    border-radius: 10px 10px 0 0 !important;
    font-weight: 600;
}

.list-group-item {
    border: none;
    padding: 0.75rem 0;
}

.btn-group-vertical .btn {
    text-align: left;
}

.badge {
    font-size: 0.75em;
}
</style>

<?php require_once '../includes/footer.php'; ?>