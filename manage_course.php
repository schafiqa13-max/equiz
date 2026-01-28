<?php
require_once '../includes/header.php';

// 1. SET LOCAL TIMEZONE (For PHP functions like date())
date_default_timezone_set('Asia/Kuala_Lumpur'); 

// 2. Verify Lecturer Role
if ($_SESSION['role'] !== 'lecturer') {
    echo '<script>alert("Access denied."); window.location.href = "../login.php";</script>';
    exit;
}

$lecturer_id = $_SESSION['user_id'];

// ----------------------
// 3. HANDLE ACTIONS
// ----------------------

// Handle DELETE
if (isset($_GET['action']) && isset($_GET['id'])) {
    $course_id = intval($_GET['id']);
    
    if ($_GET['action'] === 'delete') {
        $stmt = $mysqli->prepare("DELETE FROM courses WHERE id = ? AND lecturer_id = ?");
        $stmt->bind_param("ii", $course_id, $lecturer_id);
        $stmt->execute();
        
        if ($stmt->affected_rows > 0) {
            $_SESSION['success'] = 'Course deleted successfully';
        } else {
            $_SESSION['error'] = 'Failed to delete course (Access Denied or Not Found)';
        }
        $stmt->close();
    }
    header('Location: manage_course.php');
    exit;
}

// Handle ADD COURSE
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_course'])) {
    $course_code = trim($_POST['course_code']);
    $course_name = trim($_POST['course_name']);
    $enrollment_key = trim($_POST['enrollment_key']);

    $errors = [];
    if (empty($course_code)) $errors[] = 'Course code is required';
    if (empty($course_name)) $errors[] = 'Course name is required';

    // Check duplication
    $check_stmt = $mysqli->prepare("SELECT id FROM courses WHERE course_code = ?");
    $check_stmt->bind_param("s", $course_code);
    $check_stmt->execute();
    if ($check_stmt->get_result()->num_rows > 0) $errors[] = 'Course code already exists';
    $check_stmt->close();
    
    if (empty($errors)) {
        $stmt = $mysqli->prepare("INSERT INTO courses (course_code, course_name, lecturer_id, enrollment_key) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssis", $course_code, $course_name, $lecturer_id, $enrollment_key);
        
        if ($stmt->execute()) {
            $_SESSION['success'] = 'Course created successfully!';
        } else {
            $_SESSION['error'] = 'Database error: ' . $mysqli->error;
        }
        $stmt->close();
    } else {
        $_SESSION['error'] = implode('<br>', $errors);
    }
    header('Location: manage_course.php');
    exit;
}

// Handle UPDATE COURSE
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_course'])) {
    $course_id = intval($_POST['course_id']);
    $course_code = trim($_POST['course_code']);
    $course_name = trim($_POST['course_name']);
    $enrollment_key = trim($_POST['enrollment_key']);

    if (!empty($course_code) && !empty($course_name)) {
        $stmt = $mysqli->prepare("UPDATE courses SET course_code=?, course_name=?, enrollment_key=? WHERE id=? AND lecturer_id=?");
        $stmt->bind_param("sssii", $course_code, $course_name, $enrollment_key, $course_id, $lecturer_id);
        
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0 || $stmt->errno === 0) {
                 $_SESSION['success'] = 'Course updated successfully!';
            } else {
                 $_SESSION['error'] = 'No changes made or access denied.';
            }
        } else {
            $_SESSION['error'] = 'Update failed: ' . $mysqli->error;
        }
        $stmt->close();
    } else {
        $_SESSION['error'] = 'Course Code and Name are required.';
    }
    header('Location: manage_course.php');
    exit;
}

// ----------------------
// 4. FETCH DATA
// ----------------------
$courses_stmt = $mysqli->prepare("
    SELECT c.id, c.course_code, c.course_name, c.enrollment_key, c.created_at,
           (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id) as student_count
    FROM courses c 
    WHERE c.lecturer_id = ? 
    ORDER BY c.created_at DESC
");
$courses_stmt->bind_param("i", $lecturer_id);
$courses_stmt->execute();
$courses = $courses_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$courses_stmt->close();
?>

<div class="col-md-3 sidebar py-3">
    <ul class="nav flex-column">
        <li class="nav-item">
            <a class="nav-link" href="index.php"><i class="fas fa-tachometer-alt me-2"></i>Dashboard</a>
        </li>
        <li class="nav-item">
            <a class="nav-link active" href="manage_course.php"><i class="fas fa-book me-2"></i>Manage Course</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="create_quiz.php"><i class="fas fa-plus-circle me-2"></i>Create Quiz</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="manage_quizzes.php"><i class="fas fa-tasks me-2"></i>Manage Quizzes</a>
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
        <h2>My Courses</h2>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCourseModal">
            <i class="fas fa-plus me-2"></i>Create New Course
        </button>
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

    <div class="card">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0"><i class="fas fa-chalkboard-teacher me-2"></i>Courses I Teach (<?php echo count($courses); ?>)</h5>
        </div>
        <div class="card-body">
            <?php if ($courses): ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Name</th>
                                <th>Password</th>
                                <th>Students</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($courses as $course): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($course['course_code']); ?></strong></td>
                                <td><?php echo htmlspecialchars($course['course_name']); ?></td>
                                <td>
                                    <?php if (!empty($course['enrollment_key'])): ?>
                                        <code class="text-dark bg-light px-2 rounded"><?php echo htmlspecialchars($course['enrollment_key']); ?></code>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">No Password</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-info text-dark">
                                        <i class="fas fa-user-graduate me-1"></i><?php echo $course['student_count']; ?>
                                    </span>
                                </td>
                                <td>
                                    <?php 
                                        // 1. Create a DateTime object from the DB date, telling PHP it is UTC
                                        $dt = new DateTime($course['created_at'], new DateTimeZone('UTC'));

                                        // 2. Convert it to Kuala Lumpur time
                                        $dt->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'));

                                        // 3. Display it
                                        echo $dt->format('M j, Y'); 
                                    ?>
                                </td>
                                <td>
                                    <div class="btn-group">
                                        <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" 
                                                data-bs-target="#editCourseModal" 
                                                data-course-id="<?php echo $course['id']; ?>"
                                                data-course-code="<?php echo htmlspecialchars($course['course_code']); ?>"
                                                data-course-name="<?php echo htmlspecialchars($course['course_name']); ?>"
                                                data-enrollment-key="<?php echo htmlspecialchars($course['enrollment_key'] ?? ''); ?>">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <a href="manage_course.php?action=delete&id=<?php echo $course['id']; ?>" 
                                           class="btn btn-sm btn-danger" 
                                           onclick="return confirm('Delete this course? All associated quizzes and student data will be lost.')">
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
                    <i class="fas fa-book-open fa-4x text-muted mb-3"></i>
                    <h5>You haven't created any courses yet.</h5>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="modal fade" id="addCourseModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">Create New Course</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Course Code *</label>
                        <input type="text" class="form-control" name="course_code" required maxlength="20" placeholder="e.g. CS101" oninput="this.value = this.value.toUpperCase()">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Course Name *</label>
                        <input type="text" class="form-control" name="course_name" required maxlength="100" placeholder="e.g. Intro to Programming">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Enrollment Key (Optional)</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-key"></i></span>
                            <input type="text" class="form-control" name="enrollment_key" maxlength="50" placeholder="Student Password">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_course" class="btn btn-primary">Create Course</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="editCourseModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title">Edit My Course</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" id="edit_course_id" name="course_id">
                    
                    <div class="mb-3">
                        <label class="form-label">Course Code *</label>
                        <input type="text" class="form-control" id="edit_course_code" name="course_code" required maxlength="20" oninput="this.value = this.value.toUpperCase()">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Course Name *</label>
                        <input type="text" class="form-control" id="edit_course_name" name="course_name" required maxlength="100">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Enrollment Key (Password)</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-key"></i></span>
                            <input type="text" class="form-control" id="edit_enrollment_key" name="enrollment_key" maxlength="50" placeholder="Leave empty for open access">
                        </div>
                        <div class="form-text text-muted">Clear this field to remove the password.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_course" class="btn btn-warning">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Load data into edit modal
const editCourseModal = document.getElementById('editCourseModal');
editCourseModal.addEventListener('show.bs.modal', function (event) {
    const button = event.relatedTarget;
    this.querySelector('#edit_course_id').value = button.getAttribute('data-course-id');
    this.querySelector('#edit_course_code').value = button.getAttribute('data-course-code');
    this.querySelector('#edit_course_name').value = button.getAttribute('data-course-name');
    this.querySelector('#edit_enrollment_key').value = button.getAttribute('data-enrollment-key');
});
</script>

<?php require_once '../includes/footer.php'; ?>