<?php
require_once '../includes/header.php';

// Verify admin role
if ($_SESSION['role'] !== 'admin') {
    echo '<script>alert("Access denied: You do not have permission to access this page."); window.location.href = "../login.php";</script>';
    exit;
}

// Handle DELETE action
if (isset($_GET['action']) && isset($_GET['id'])) {
    $course_id = intval($_GET['id']);
    
    if ($_GET['action'] === 'delete') {
        $stmt = $mysqli->prepare("DELETE FROM courses WHERE id = ?");
        $stmt->bind_param("i", $course_id);
        $stmt->execute();
        $_SESSION['success'] = 'Course deleted successfully';
    }
    
    header('Location: manage_courses.php');
    exit;
}

// Handle ADD COURSE form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_course'])) {
    $course_code = trim($_POST['course_code']);
    $course_name = trim($_POST['course_name']);
    $lecturer_id = isset($_POST['lecturer_id']) && !empty($_POST['lecturer_id']) ? intval($_POST['lecturer_id']) : null;
    $enrollment_key = trim($_POST['enrollment_key']); // New Field

    $errors = [];
    
    if (empty($course_code)) $errors[] = 'Course code is required';
    if (empty($course_name)) $errors[] = 'Course name is required';
    if (empty($enrollment_key)) $errors[] = 'Enrollment Key (Password) is required';
    
    // Check duplication
    $check_stmt = $mysqli->prepare("SELECT id FROM courses WHERE course_code = ?");
    $check_stmt->bind_param("s", $course_code);
    $check_stmt->execute();
    $check_stmt->store_result();
    if ($check_stmt->num_rows > 0) $errors[] = 'Course code already exists';
    $check_stmt->close();
    
    if (empty($errors)) {
        // Updated INSERT to include enrollment_key
        $stmt = $mysqli->prepare("INSERT INTO courses (course_code, course_name, lecturer_id, enrollment_key) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssis", $course_code, $course_name, $lecturer_id, $enrollment_key);
      
        if ($stmt->execute()) {
            $_SESSION['success'] = 'Course added successfully!';
        } else {
            $_SESSION['error'] = 'Failed to add course: ' . $mysqli->error;
        }
        $stmt->close();
    } else {
        $_SESSION['error'] = implode('<br>', $errors);
    }
    header('Location: manage_courses.php');
    exit;
}

// Handle UPDATE COURSE form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_course'])) {
    $course_id = intval($_POST['course_id']);
    $course_code = trim($_POST['course_code']);
    $course_name = trim($_POST['course_name']);
    $lecturer_id = isset($_POST['lecturer_id']) && !empty($_POST['lecturer_id']) ? intval($_POST['lecturer_id']) : null;
    $enrollment_key = trim($_POST['enrollment_key']); // Allowed to be empty

    // FIX: Only check code and name. enrollment_key is optional.
    if (!empty($course_code) && !empty($course_name)) {
        if(!empty($enrollment_key)){
            $stmt = $mysqli->prepare("UPDATE courses SET course_code=?, course_name=?, lecturer_id=?, enrollment_key=? WHERE id=?");
        	$stmt->bind_param("ssisi", $course_code, $course_name, $lecturer_id, $enrollment_key, $course_id);
        }
       	else{
            $stmt = $mysqli->prepare("UPDATE courses SET course_code=?, course_name=?, lecturer_id=? WHERE id=?");
        	$stmt->bind_param("ssii", $course_code, $course_name, $lecturer_id, $course_id);
        }
        
        if ($stmt->execute()) {
            $_SESSION['success'] = 'Course updated successfully!';
        } else {
            $_SESSION['error'] = 'Update failed: ' . $mysqli->error;
        }
        $stmt->close();
    } else {
        $_SESSION['error'] = 'Course Code and Name are required.';
    }
    header('Location: manage_courses.php');
    exit;
}

// Get all lecturers
$lecturers = $mysqli->query("SELECT id, username, full_name FROM users WHERE role = 'lecturer' ORDER BY full_name ASC")->fetch_all(MYSQLI_ASSOC);

// Get all courses (Added enrollment_key to select)
$courses = $mysqli->query("
    SELECT c.id, c.course_code, c.course_name, c.enrollment_key, c.lecturer_id, u.full_name as lecturer, c.created_at 
    FROM courses c 
    LEFT JOIN users u ON c.lecturer_id = u.id 
    ORDER BY c.created_at DESC
")->fetch_all(MYSQLI_ASSOC);
?>

<div class="col-md-3 sidebar py-3">
    <ul class="nav flex-column">
        <li class="nav-item"><a class="nav-link" href="index.php"><i class="fas fa-tachometer-alt me-2"></i>Dashboard</a></li>
        <li class="nav-item"><a class="nav-link" href="manage_users.php"><i class="fas fa-users me-2"></i>Manage Users</a></li>
        <li class="nav-item"><a class="nav-link active" href="manage_courses.php"><i class="fas fa-book me-2"></i>Manage Courses</a></li>
        <li class="nav-item"><a class="nav-link" href="view_reports.php"><i class="fas fa-chart-bar me-2"></i>View Reports</a></li>
        <li class="nav-item"><a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
    </ul>
</div>

<div class="col-md-9 py-3">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Manage Courses</h2>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCourseModal">
            <i class="fas fa-plus me-2"></i>Add New Course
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
        <div class="card-header bg-success text-white">
            <h5 class="mb-0"><i class="fas fa-book me-2"></i>All Courses (<?php echo count($courses); ?>)</h5>
        </div>
        <div class="card-body">
            <?php if ($courses): ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Course Code</th>
                                <th>Course Name</th>
                                <th>Password</th>
                                <th>Lecturer</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($courses as $course): ?>
                            <tr>
                                <td><?php echo $course['id']; ?></td>
                                <td><strong><?php echo htmlspecialchars($course['course_code']); ?></strong></td>
                                <td><?php echo htmlspecialchars($course['course_name']); ?></td>
                                <td>
                                    <?php if (!empty($course['enrollment_key'])): ?>
                                        <code class="text-dark bg-light px-2 rounded">
                                            <?php echo htmlspecialchars($course['enrollment_key']); ?>
                                        </code>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">No Password</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($course['lecturer']): ?>
                                        <span class="badge bg-info"><?php echo htmlspecialchars($course['lecturer']); ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Unassigned</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('M j, Y', strtotime($course['created_at'])); ?></td>
                                <td>
                                    <div class="btn-group">
                                        <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" 
                                                data-bs-target="#editCourseModal" 
                                                data-course-id="<?php echo $course['id']; ?>"
                                                data-course-code="<?php echo htmlspecialchars($course['course_code']); ?>"
                                                data-course-name="<?php echo htmlspecialchars($course['course_name']); ?>"
                                                data-enrollment-key="<?php echo htmlspecialchars($course['enrollment_key'] ?? ''); ?>"
                                                data-lecturer-id="<?php echo $course['lecturer_id'] ?? ''; ?>">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <a href="manage_courses.php?action=delete&id=<?php echo $course['id']; ?>" 
                                           class="btn btn-sm btn-danger" 
                                           onclick="return confirm('Are you sure? This deletes quizzes and enrollments too.')">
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
                    <i class="fas fa-book fa-4x text-muted mb-3"></i>
                    <h5>No courses found</h5>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="modal fade" id="addCourseModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add New Course</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Course Code *</label>
                                <input type="text" class="form-control" name="course_code" required maxlength="20" oninput="this.value = this.value.toUpperCase()">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Course Name *</label>
                                <input type="text" class="form-control" name="course_name" required maxlength="100">
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Enrollment Key (Password) *</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-key"></i></span>
                            <input type="text" class="form-control" name="enrollment_key" required placeholder="e.g. 123456" maxlength="50">
                        </div>
                        <div class="form-text">Students must enter this to join the course.</div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Assign Lecturer</label>
                        <select class="form-select" name="lecturer_id">
                            <option value="">-- Select Lecturer --</option>
                            <?php foreach ($lecturers as $lecturer): ?>
                                <option value="<?php echo $lecturer['id']; ?>">
                                    <?php echo htmlspecialchars($lecturer['full_name'] . ' (@' . $lecturer['username'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_course" class="btn btn-primary"><i class="fas fa-save me-2"></i>Add Course</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="editCourseModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Edit Course</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" id="edit_course_id" name="course_id">
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Course Code *</label>
                                <input type="text" class="form-control" id="edit_course_code" name="course_code" required maxlength="20" oninput="this.value = this.value.toUpperCase()">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Course Name *</label>
                                <input type="text" class="form-control" id="edit_course_name" name="course_name" required maxlength="100">
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Enrollment Key (Password)</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-key"></i></span>
                            <input type="text" class="form-control" id="edit_enrollment_key" name="enrollment_key" maxlength="50" placeholder="Leave empty for open access">
                        </div>
                        <div class="form-text text-muted">Clear this field to make the course free/open.</div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Assign Lecturer</label>
                        <select class="form-select" id="edit_lecturer_id" name="lecturer_id">
                            <option value="">-- Select Lecturer --</option>
                            <?php foreach ($lecturers as $lecturer): ?>
                                <option value="<?php echo $lecturer['id']; ?>">
                                    <?php echo htmlspecialchars($lecturer['full_name'] . ' (@' . $lecturer['username'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_course" class="btn btn-warning"><i class="fas fa-save me-2"></i>Update Course</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Initialize edit modal with data
const editCourseModal = document.getElementById('editCourseModal');
editCourseModal.addEventListener('show.bs.modal', function (event) {
    const button = event.relatedTarget;
    
    // Fill data
    this.querySelector('#edit_course_id').value = button.getAttribute('data-course-id');
    this.querySelector('#edit_course_code').value = button.getAttribute('data-course-code');
    this.querySelector('#edit_course_name').value = button.getAttribute('data-course-name');
    this.querySelector('#edit_enrollment_key').value = button.getAttribute('data-enrollment-key'); // New Field
    this.querySelector('#edit_lecturer_id').value = button.getAttribute('data-lecturer-id');
});
</script>

<?php require_once '../includes/footer.php'; ?>