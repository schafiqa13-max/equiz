<?php
require_once '../includes/header.php';


// Verify admin role
if ($_SESSION['role'] !== 'admin') {
    // Show access denied via JavaScript and redirect to login
    echo '<script>alert("Access denied: You do not have permission to access this page."); window.location.href = "../login.php";</script>';
    exit;
}

// Error handling setup
$errors = [];

// Initialize variables with default values
$user_stats = [];
$course_stats = [];
$quiz_stats = [];
$recent_attempts = [];
$performance_data = [];
$popular_quizzes = [];
$total_users = 0;

// Check if database connection is available
if (!isset($mysqli)) {
    $errors[] = "Database connection not available";
} else {
    try {
        // Get user statistics
        $user_stats_query = $mysqli->query("
            SELECT role, COUNT(*) as count 
            FROM users 
            WHERE role IN ('student', 'lecturer', 'admin')
            GROUP BY role
        ");
        
        if ($user_stats_query) {
            $user_stats = $user_stats_query->fetch_all(MYSQLI_ASSOC);
            $user_stats_query->free();
            $total_users = array_sum(array_column($user_stats, 'count'));
        } else {
            throw new Exception("Unable to fetch user statistics: " . $mysqli->error);
        }

        // Get course statistics
        $course_stats_query = $mysqli->query("
            SELECT 
                COUNT(*) as total_courses,
                COUNT(DISTINCT lecturer_id) as active_lecturers,
                (SELECT COUNT(*) FROM enrollments) as total_enrollments,
                (SELECT COUNT(DISTINCT student_id) FROM enrollments) as unique_students
            FROM courses
            WHERE lecturer_id IS NOT NULL
        ");
        
        if ($course_stats_query) {
            $course_stats = $course_stats_query->fetch_assoc();
            $course_stats_query->free();
        } else {
            throw new Exception("Unable to fetch course statistics: " . $mysqli->error);
        }

        // Get quiz statistics
        $quiz_stats_query = $mysqli->query("
            SELECT 
                COUNT(*) as total_quizzes,
                COUNT(DISTINCT course_id) as courses_with_quizzes,
                (SELECT COUNT(*) FROM quiz_attempts WHERE completed_at IS NOT NULL) as completed_attempts,
                (SELECT COUNT(DISTINCT student_id) FROM quiz_attempts) as active_students,
                (SELECT AVG(score) FROM quiz_attempts WHERE completed_at IS NOT NULL AND score IS NOT NULL) as avg_score
            FROM quizzes
        ");
        
        if ($quiz_stats_query) {
            $quiz_stats = $quiz_stats_query->fetch_assoc();
            $quiz_stats_query->free();
        } else {
            throw new Exception("Unable to fetch quiz statistics: " . $mysqli->error);
        }

        // Get recent quiz attempts
        $recent_attempts_query = $mysqli->query("
            SELECT 
                qa.score, 
                q.title as quiz_title, 
                c.course_name,
                u.username, 
                u.full_name, 
                qa.completed_at
            FROM quiz_attempts qa
            JOIN quizzes q ON qa.quiz_id = q.id
            JOIN courses c ON q.course_id = c.id
            JOIN users u ON qa.student_id = u.id
            WHERE qa.completed_at IS NOT NULL
            ORDER BY qa.completed_at DESC
            LIMIT 10
        ");
        
        if ($recent_attempts_query) {
            $recent_attempts = $recent_attempts_query->fetch_all(MYSQLI_ASSOC);
            $recent_attempts_query->free();
        } else {
            throw new Exception("Unable to fetch recent quiz attempts: " . $mysqli->error);
        }

        // Get performance data for charts
        $performance_query = $mysqli->query("
            SELECT 
                DATE(completed_at) as attempt_date,
                COUNT(*) as attempts,
                AVG(score) as avg_score
            FROM quiz_attempts 
            WHERE completed_at IS NOT NULL 
                AND completed_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY DATE(completed_at)
            ORDER BY attempt_date DESC
            LIMIT 30
        ");
        
        if ($performance_query) {
            $performance_data = $performance_query->fetch_all(MYSQLI_ASSOC);
            $performance_query->free();
        }

        // Get popular quizzes
        $popular_quizzes_query = $mysqli->query("
            SELECT 
                q.title,
                c.course_name,
                COUNT(qa.id) as attempt_count,
                AVG(qa.score) as avg_score
            FROM quizzes q
            LEFT JOIN quiz_attempts qa ON q.id = qa.quiz_id
            LEFT JOIN courses c ON q.course_id = c.id
            WHERE qa.completed_at IS NOT NULL
            GROUP BY q.id, q.title, c.course_name
            ORDER BY attempt_count DESC
            LIMIT 5
        ");
        
        if ($popular_quizzes_query) {
            $popular_quizzes = $popular_quizzes_query->fetch_all(MYSQLI_ASSOC);
            $popular_quizzes_query->free();
        }

    } catch (Exception $e) {
        $errors[] = $e->getMessage();
    }
}
?>

<div class="col-md-3 sidebar py-3">
    <ul class="nav flex-column">
        <li class="nav-item">
            <a class="nav-link" href="index.php"><i class="fas fa-tachometer-alt me-2"></i>Dashboard</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="manage_users.php"><i class="fas fa-users me-2"></i>Manage Users</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="manage_courses.php"><i class="fas fa-book me-2"></i>Manage Courses</a>
        </li>
        <li class="nav-item">
            <a class="nav-link active" href="view_reports.php"><i class="fas fa-chart-bar me-2"></i>View Reports</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
        </li>
    </ul>
</div>

<div class="col-md-9 py-3">
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <h5><i class="fas fa-exclamation-triangle me-2"></i>System Errors:</h5>
            <ul class="mb-0">
                <?php foreach ($errors as $err): ?>
                    <li><?php echo htmlspecialchars($err); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i><?php echo $_SESSION['success']; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2><i class="fas fa-chart-bar me-2"></i>System Reports & Analytics</h2>
            <p class="text-muted mb-0">Comprehensive overview of system performance and usage statistics</p>
        </div>
        <div>
            <!--<button class="btn btn-primary me-2" onclick="window.print()">
                <i class="fas fa-print me-2"></i>Print Report
            </button>
            <button class="btn btn-success" onclick="exportToExcel()">
                <i class="fas fa-file-excel me-2"></i>Export Excel
            </button>-->
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                Total Users
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php echo $total_users; ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-users fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                Total Courses
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php echo $course_stats['total_courses'] ?? 0; ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-book fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                Quiz Attempts
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php echo $quiz_stats['completed_attempts'] ?? 0; ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-tasks fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                Avg. Score
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php echo isset($quiz_stats['avg_score']) ? number_format($quiz_stats['avg_score'], 1) . '%' : 'N/A'; ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-chart-line fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- User Statistics -->
        <div class="col-lg-6 mb-4">
            <div class="card shadow">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0">
                        <i class="fas fa-users me-2"></i>User Distribution
                    </h5>
                </div>
                <div class="card-body">
                    <?php if (!empty($user_stats) && $total_users > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th>Role</th> 
                                        <th>Count</th>
                                        <th>Percentage</th>
                                        <th>Progress</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($user_stats as $stat): 
                                        $percentage = ($stat['count'] / $total_users) * 100;
                                        $role_color = match($stat['role']) {
                                            'admin' => 'danger',
                                            'lecturer' => 'warning',
                                            'student' => 'success',
                                            default => 'secondary'
                                        };
                                    ?>
                                        <tr>
                                            <td>
                                                <i class="fas fa-<?php echo $stat['role'] === 'admin' ? 'crown' : ($stat['role'] === 'lecturer' ? 'chalkboard-lecturer' : 'user-graduate'); ?> me-2 text-<?php echo $role_color; ?>"></i>
                                                <?php echo ucfirst(htmlspecialchars($stat['role'])); ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($stat['count']); ?></td>
                                            <td><?php echo number_format($percentage, 1); ?>%</td>
                                            <td>
                                                <div class="progress" style="height: 8px;">
                                                    <div class="progress-bar bg-<?php echo $role_color; ?>" 
                                                         style="width: <?php echo $percentage; ?>%"
                                                         title="<?php echo number_format($percentage, 1); ?>%">
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot class="table-primary">
                                    <tr>
                                        <td><strong>Total</strong></td>
                                        <td><strong><?php echo $total_users; ?></strong></td>
                                        <td><strong>100%</strong></td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-warning text-center">
                            <i class="fas fa-exclamation-circle me-2"></i>No user statistics available.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Course & Quiz Statistics -->
        <div class="col-lg-6 mb-4">
            <div class="card shadow">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0">
                        <i class="fas fa-chart-pie me-2"></i>System Overview
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row text-center">
                        <div class="col-6 mb-3">
                            <div class="card border-primary">
                                <div class="card-body py-3">
                                    <i class="fas fa-book fa-2x text-primary mb-2"></i>
                                    <h4 class="text-primary"><?php echo $course_stats['total_courses'] ?? 0; ?></h4>
                                    <small class="text-muted">Total Courses</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 mb-3">
                            <div class="card border-warning">
                                <div class="card-body py-3">
                                    <i class="fas fa-chalkboard-lecturer fa-2x text-warning mb-2"></i>
                                    <h4 class="text-warning"><?php echo $course_stats['active_lecturers'] ?? 0; ?></h4>
                                    <small class="text-muted">Active Lecturer</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 mb-3">
                            <div class="card border-info">
                                <div class="card-body py-3">
                                    <i class="fas fa-tasks fa-2x text-info mb-2"></i>
                                    <h4 class="text-info"><?php echo $quiz_stats['total_quizzes'] ?? 0; ?></h4>
                                    <small class="text-muted">Total Quizzes</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 mb-3">
                            <div class="card border-danger">
                                <div class="card-body py-3">
                                    <i class="fas fa-user-graduate fa-2x text-danger mb-2"></i>
                                    <h4 class="text-danger"><?php echo $course_stats['unique_students'] ?? 0; ?></h4>
                                    <small class="text-muted">Unique Students</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Quiz Attempts -->
        <div class="col-lg-12 mb-4">
            <div class="card shadow">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0">
                        <i class="fas fa-history me-2"></i>Recent Quiz Attempts
                    </h5>
                </div>
                <div class="card-body">
                    <?php if (!empty($recent_attempts)): ?>
                    <div class="table-responsive">
                        <table class="table table-hover table-striped">
                            <thead class="table-dark">
                                <tr>
                                    <th>Student</th>
                                    <th>Course</th>
                                    <th>Quiz</th>
                                    <th>Score</th>
                                    <th>Completion Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_attempts as $attempt): 
                                    $score = $attempt['score'] ?? 0;
                                    $score_class = $score >= 80 ? 'success' : ($score >= 60 ? 'warning' : 'danger');
                                ?>
                                <tr>
                                    <td>
                                        <i class="fas fa-user-graduate me-2 text-muted"></i>
                                        <?php echo htmlspecialchars($attempt['full_name'] ?? $attempt['username'] ?? 'Unknown'); ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($attempt['course_name'] ?? 'N/A'); ?></td>
                                    <td><?php echo htmlspecialchars($attempt['quiz_title'] ?? 'Unknown Quiz'); ?></td>
                                    <td>
                                        <span class="badge bg-<?php echo $score_class; ?> fs-6">
                                            <?php echo $score; ?>%
                                        </span>
                                    </td>
                                    <td>
                                        <small class="text-muted">
                                            <i class="fas fa-clock me-1"></i>
                                            <?php echo isset($attempt['completed_at']) ? date('M j, Y H:i', strtotime($attempt['completed_at'])) : 'N/A'; ?>
                                        </small>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                        <div class="alert alert-info text-center">
                            <i class="fas fa-info-circle me-2"></i>No recent quiz attempts found.
                        </div>
                    <?php endif; ?>
                </div>  
            </div>
        </div>

        <!-- Popular Quizzes -->
        <?php if (!empty($popular_quizzes)): ?>
        <div class="col-lg-6 mb-4">
            <div class="card shadow">
                <div class="card-header bg-warning text-dark">
                    <h5 class="mb-0">
                        <i class="fas fa-fire me-2"></i>Most Popular Quizzes
                    </h5>
                </div>
                <div class="card-body">
                    <div class="list-group">
                        <?php foreach ($popular_quizzes as $quiz): ?>
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="mb-1"><?php echo htmlspecialchars($quiz['title']); ?></h6>
                                <small class="text-muted"><?php echo htmlspecialchars($quiz['course_name']); ?></small>
                            </div>
                            <div class="text-end">
                                <span class="badge bg-primary rounded-pill"><?php echo $quiz['attempt_count']; ?> attempts</span>
                                <br>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
function exportToExcel() {
    // Simple table export functionality
    const html = document.documentElement.outerHTML;
    const blob = new Blob([html], {type: 'application/vnd.ms-excel'});
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'system-reports-<?php echo date('Y-m-d'); ?>.xls';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}

// Add some basic interactivity
document.addEventListener('DOMContentLoaded', function() {
    // Add hover effects to cards
    const cards = document.querySelectorAll('.card');
    cards.forEach(card => {
        card.style.transition = 'transform 0.2s ease-in-out';
        card.addEventListener('mouseenter', function() {
            this.style.transform = 'translateY(-5px)';
        });
        card.addEventListener('mouseleave', function() {
            this.style.transform = 'translateY(0)';
        });
    });
});
</script>

<style>
.card {
    border: none;
    border-radius: 10px;
}
.card-header {
    border-radius: 10px 10px 0 0 !important;
}
.progress {
    border-radius: 4px;
}
.table th {
    border-top: none;
    font-weight: 600;
}
.border-left-primary { border-left: 4px solid #4e73df !important; }
.border-left-success { border-left: 4px solid #1cc88a !important; }
.border-left-info { border-left: 4px solid #36b9cc !important; }
.border-left-warning { border-left: 4px solid #f6c23e !important; }
</style>

<?php require_once '../includes/footer.php'; ?>