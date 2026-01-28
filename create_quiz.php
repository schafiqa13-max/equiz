<?php
require_once '../includes/header.php';


// Verify admin role
if ($_SESSION['role'] !== 'lecturer') {
    // Show access denied via JavaScript and redirect to login
    echo '<script>alert("Access denied: You do not have permission to access this page."); window.location.href = "../login.php";</script>';
    exit;
}

// Get courses taught by this lecturer
$stmt = $mysqli->prepare("SELECT * FROM courses WHERE lecturer_id = ? ORDER BY course_name");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$courses = $result->fetch_all(MYSQLI_ASSOC);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Set your local timezone
    date_default_timezone_set('Asia/Kuala_Lumpur'); // Change to your local timezone if needed

    $title = $_POST['title'];
    $description = $_POST['description'];
    $course_id = $_POST['course_id'];
    $time_limit = $_POST['time_limit'];

    // Convert local datetime-local input to MySQL DATETIME format
    $available_from = date('Y-m-d H:i:s', strtotime($_POST['available_from']));
    $available_to = date('Y-m-d H:i:s', strtotime($_POST['available_to']));

    $stmt = $mysqli->prepare("
        INSERT INTO quizzes (title, description, course_id, lecturer_id, time_limit, available_from, available_to) 
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param(
        "ssiiiss",
        $title,
        $description,
        $course_id,
        $user_id,
        $time_limit,
        $available_from,
        $available_to
    );

    if ($stmt->execute()) {
        $quiz_id = $mysqli->insert_id;
        $_SESSION['success'] = "Quiz created successfully!";
        header("Location: manage_questions.php?quiz_id=$quiz_id");
        exit;
    } else {
        $error = "Failed to create quiz. Please try again.";
    }
}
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
            <a class="nav-link" href="manage_quizzes.php"><i class="fas fa-tasks me-2"></i>Manage Quizzes</a>
        </li>
        <li class="nav-item">
            <a class="nav-link active" href="view_results.php"><i class="fas fa-chart-bar me-2"></i>View Results</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
        </li>
    </ul>
</div>

<div class="col-md-9 py-3">
    <h2>Create New Quiz</h2>
    
    <?php if (isset($error)): ?>
        <div class="alert alert-danger"><?php echo $error; ?></div>
    <?php endif; ?>
    
    <form method="POST" action="">
        <div class="mb-3">
            <label for="title" class="form-label">Quiz Title</label>
            <input type="text" class="form-control" id="title" name="title" required>
        </div>
        
        <div class="mb-3">
            <label for="description" class="form-label">Description</label>
            <textarea class="form-control" id="description" name="description" rows="3"></textarea>
        </div>
        
        <div class="mb-3">
            <label for="course_id" class="form-label">Course</label>
            <select class="form-select" id="course_id" name="course_id" required>
                <option value="">Select a course</option>
                <?php foreach ($courses as $course): ?>
                    <option value="<?php echo $course['id']; ?>">
                        <?php echo htmlspecialchars($course['course_code'] . ' - ' . $course['course_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="time_limit" class="form-label">Time Limit (minutes)</label>
                <input type="number" class="form-control" id="time_limit" name="time_limit" min="0" value="0">
                <div class="form-text">Enter 0 for no time limit</div>
            </div>
        </div>
        
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="available_from" class="form-label">Available From</label>
                <input type="datetime-local" class="form-control" id="available_from" name="available_from" required>
            </div>
            
            <div class="col-md-6 mb-3">
                <label for="available_to" class="form-label">Available To</label>
                <input type="datetime-local" class="form-control" id="available_to" name="available_to" required>
            </div>
        </div>
        
        <button type="submit" class="btn btn-primary">Create Quiz</button>
        <a href="index.php" class="btn btn-secondary">Cancel</a>
    </form>
</div>

<?php
require_once '../includes/footer.php';
?>