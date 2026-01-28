<?php
require_once '../includes/header.php';

// Verify admin role
if ($_SESSION['role'] !== 'student') {
    echo '<script>alert("Access denied: You do not have permission to access this page."); window.location.href = "../login.php";</script>';
    exit;
}

$student_id = $_SESSION['user_id'];

// Handle course enrollment
if (isset($_POST['enroll_course'])) {
    $course_id = intval($_POST['course_id']);
    $entered_key = $_POST['enrollment_key'] ?? ''; // Get the password from modal
    
    // 1. Get the actual enrollment key for this course
    $key_stmt = $mysqli->prepare("SELECT enrollment_key FROM courses WHERE id = ?");
    $key_stmt->bind_param("i", $course_id);
    $key_stmt->execute();
    $course_data = $key_stmt->get_result()->fetch_assoc();
    $key_stmt->close();

    // 2. Verify the Password
    if ($course_data && $course_data['enrollment_key'] === $entered_key) {
        
        // Check if already enrolled
        $check_stmt = $mysqli->prepare("SELECT id FROM enrollments WHERE student_id = ? AND course_id = ?");
        $check_stmt->bind_param("ii", $student_id, $course_id);
        $check_stmt->execute();
        $check_stmt->store_result();
        
        if ($check_stmt->num_rows === 0) {
            $stmt = $mysqli->prepare("INSERT INTO enrollments (student_id, course_id) VALUES (?, ?)");
            $stmt->bind_param("ii", $student_id, $course_id);
            
            if ($stmt->execute()) {
                $_SESSION['success'] = 'Successfully enrolled in the course!';
            } else {
                $_SESSION['error'] = 'Failed to enroll in the course. Please try again.';
            }
            $stmt->close();
        } else {
            $_SESSION['error'] = 'You are already enrolled in this course.';
        }
        $check_stmt->close();
        
    } else {
        // Password did not match
        $_SESSION['error'] = 'Invalid Enrollment Key/Password. Please try again.';
    }
    
    header('Location: enroll_course.php');
    exit;
}

// Get available courses (unchanged)
$available_courses = $mysqli->query("
    SELECT c.*, u.full_name as lecturer_name, 
           (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id) as enrolled_students
    FROM courses c
    LEFT JOIN users u ON c.lecturer_id = u.id
    WHERE c.id NOT IN (
        SELECT course_id FROM enrollments WHERE student_id = $student_id
    )
    ORDER BY c.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

// Get enrolled courses (unchanged)
$enrolled_courses = $mysqli->query("
    SELECT c.*, u.full_name as lecturer_name, e.enrolled_at
    FROM courses c
    JOIN enrollments e ON c.id = e.course_id
    LEFT JOIN users u ON c.lecturer_id = u.id
    WHERE e.student_id = $student_id
    ORDER BY e.enrolled_at DESC
")->fetch_all(MYSQLI_ASSOC);
?>

<div class="col-md-3 sidebar py-3">
    <ul class="nav flex-column">
        <li class="nav-item"><a class="nav-link" href="index.php"><i class="fas fa-tachometer-alt me-2"></i>Dashboard</a></li>
        <li class="nav-item"><a class="nav-link active" href="enroll_course.php"><i class="fas fa-book me-2"></i>Enroll in Course</a></li>
        <li class="nav-item"><a class="nav-link" href="take_quiz.php"><i class="fas fa-pencil-alt me-2"></i>Take a Quiz</a></li>
        <li class="nav-item"><a class="nav-link" href="view_results.php"><i class="fas fa-chart-bar me-2"></i>My Results</a></li>
        <li class="nav-item"><a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
    </ul>
</div>

<div class="col-md-9 py-3">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Course Enrollment</h2>
        <span class="badge bg-success">Student</span>
    </div>

    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0"><i class="fas fa-book-open me-2"></i>Available Courses</h5>
        </div>
        <div class="card-body">
            <?php if ($available_courses): ?>
                <div class="row">
                    <?php foreach ($available_courses as $course): ?>
                    <div class="col-md-6 mb-3">
                        <div class="card h-100">
                            <div class="card-body">
                                <h6 class="card-title text-primary"><?php echo htmlspecialchars($course['course_code']); ?></h6>
                                <h5 class="card-title"><?php echo htmlspecialchars($course['course_name']); ?></h5>
                                <p class="card-text">
                                    <small class="text-muted"><i class="fas fa-chalkboard-teacher me-1"></i> <?php echo htmlspecialchars($course['lecturer_name'] ?? 'Not assigned'); ?></small>
                                </p>
                                <p class="card-text">
                                    <small class="text-muted"><i class="fas fa-users me-1"></i> <?php echo $course['enrolled_students']; ?> students enrolled</small>
                                </p>
                            </div>
                            <div class="card-footer bg-transparent">
                                <button type="button" 
                                        class="btn btn-success btn-sm w-100" 
                                        data-bs-toggle="modal" 
                                        data-bs-target="#enrollModal"
                                        data-course-id="<?php echo $course['id']; ?>"
                                        data-course-name="<?php echo htmlspecialchars($course['course_name']); ?>">
                                    <i class="fas fa-lock me-1"></i> Enroll Now
                                </button>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted">No available courses to enroll in at the moment.</p>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header bg-success text-white">
            <h5 class="mb-0"><i class="fas fa-check-circle me-2"></i>My Enrolled Courses (<?php echo count($enrolled_courses); ?>)</h5>
        </div>
        <div class="card-body">
            <?php if ($enrolled_courses): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Course Code</th>
                                <th>Course Name</th>
                                <th>Lecturer</th>
                                <th>Enrolled On</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($enrolled_courses as $course): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($course['course_code']); ?></strong></td>
                                <td><?php echo htmlspecialchars($course['course_name']); ?></td>
                                <td><?php echo htmlspecialchars($course['lecturer_name'] ?? 'Not assigned'); ?></td>
                                <td><?php echo date('M j, Y', strtotime($course['enrolled_at'])); ?></td>
                                <td>
                                    <a href="take_quiz.php?course_id=<?php echo $course['id']; ?>" class="btn btn-primary btn-sm">
                                        <i class="fas fa-eye me-1"></i>View Quizzes
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted">You haven't enrolled in any courses yet.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="modal fade" id="enrollModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="fas fa-lock me-2"></i>Enter Enrollment Key</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <p>Enter the password to join <strong id="modalCourseName"></strong>:</p>
                    
                    <input type="hidden" name="course_id" id="modalCourseId">
                    
                    <div class="mb-3">
                        <label for="enrollment_key" class="form-label">Enrollment Key</label>
                        <input type="password" class="form-control" name="enrollment_key" required placeholder="Enter course password">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="enroll_course" class="btn btn-success">Enroll Now</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var enrollModal = document.getElementById('enrollModal');
    
    // Listen for the modal to open
    enrollModal.addEventListener('show.bs.modal', function (event) {
        // Button that triggered the modal
        var button = event.relatedTarget;
        
        // Extract info from data-* attributes
        var courseId = button.getAttribute('data-course-id');
        var courseName = button.getAttribute('data-course-name');
        
        // Update the modal's content.
        var modalTitle = enrollModal.querySelector('#modalCourseName');
        var modalInput = enrollModal.querySelector('#modalCourseId');
        
        modalTitle.textContent = courseName;
        modalInput.value = courseId;
    });
});
</script>

<?php require_once '../includes/footer.php'; ?>