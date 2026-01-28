<?php
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../includes/header.php';


// Verify admin role
if ($_SESSION['role'] !== 'admin') {
    // Show access denied via JavaScript and redirect to login
    echo '<script>alert("Access denied: You do not have permission to access this page."); window.location.href = "../login.php";</script>';
    exit;
}

$user_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Get user details including is_active status
$user = null;
if ($user_id) {
    // First, let's check if the database connection exists
    if (!isset($mysqli)) {
        die("Database connection error");
    }
    
    $stmt = $mysqli->prepare("SELECT id, username, email, full_name, role FROM users WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();
        } else {
            die("Error executing query: " . $stmt->error);
        }
        $stmt->close();
    } else {
        die("Error preparing statement: " . $mysqli->error);
    }
}

// Redirect if user not found
if (!$user) {
    $_SESSION['error'] = 'User not found';
    header('Location: manage_users.php');
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $full_name = trim($_POST['full_name'] ?? '');
    $role = $_POST['role'] ?? '';
    
    $change_password = isset($_POST['change_password']) ? 1 : 0;
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    $errors = [];
    
    // Validate inputs
    if (empty($username)) {
        $errors[] = 'Username is required';
    } elseif (!preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username)) {
        $errors[] = 'Username must be 3-20 characters and can only contain letters, numbers, and underscores';
    }
    
    if (empty($email)) {
        $errors[] = 'Email is required';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address';
    }
    
    if (empty($full_name)) {
        $errors[] = 'Full name is required';
    }
    
    if (empty($role)) {
        $errors[] = 'Role is required';
    }
    
    // Check if username already exists (excluding current user)
    $check_stmt = $mysqli->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
    if ($check_stmt) {
        $check_stmt->bind_param("si", $username, $user_id);
        $check_stmt->execute();
        $check_stmt->store_result();
        
        if ($check_stmt->num_rows > 0) {
            $errors[] = 'Username is already taken';
        }
        $check_stmt->close();
    }
    
    // Check if email already exists (excluding current user)
    $check_stmt = $mysqli->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
    if ($check_stmt) {
        $check_stmt->bind_param("si", $email, $user_id);
        $check_stmt->execute();
        $check_stmt->store_result();
        
        if ($check_stmt->num_rows > 0) {
            $errors[] = 'Email is already registered';
        }
        $check_stmt->close();
    }
    
    // Validate password if changing
    if ($change_password) {
        if (empty($new_password)) {
            $errors[] = 'New password is required when changing password';
        } elseif (strlen($new_password) < 6) {
            $errors[] = 'Password must be at least 6 characters';
        } elseif ($new_password !== $confirm_password) {
            $errors[] = 'Passwords do not match';
        }
    }
    
    if (empty($errors)) {
        if ($change_password) {
            // Update with password change
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $mysqli->prepare("UPDATE users SET username = ?, email = ?, full_name = ?, role = ?, password = ? WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("sssssi", $username, $email, $full_name, $role, $hashed_password, $user_id);
                if ($stmt->execute()) {
                    $_SESSION['success'] = 'User updated successfully!';
                    header('Location: manage_users.php');
                    exit;
                } else {
                    $errors[] = 'Failed to update user. Please try again.';
                }
                $stmt->close();
            }
        } else {
            // Update without password change
            $stmt = $mysqli->prepare("UPDATE users SET username = ?, email = ?, full_name = ?, role = ?   WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("ssssi", $username, $email, $full_name, $role, $user_id);
                if ($stmt->execute()) {
                    $_SESSION['success'] = 'User updated successfully!';
                    header('Location: manage_users.php');
                    exit;
                } else {
                    $errors[] = 'Failed to update user. Please try again.';
                }
                $stmt->close();
            }
        }
    }
    
    if (!empty($errors)) {
        $_SESSION['error'] = implode('<br>', $errors);
        
        // Store form data in session to repopulate form after error
        $_SESSION['form_data'] = [
            'username' => $username,
            'email' => $email,
            'full_name' => $full_name,
            'role' => $role,
            
            'change_password' => $change_password
        ];
        
        // Redirect to avoid form resubmission
        header("Location: edit_user.php?id=$user_id");
        exit;
    }
}

// Check for form data from previous submission with errors
$form_data = [];
if (isset($_SESSION['form_data'])) {
    $form_data = $_SESSION['form_data'];
    unset($_SESSION['form_data']);
} else {
    // Use user data from database
    $form_data = [
        'username' => $user['username'] ?? '',
        'email' => $user['email'] ?? '',
        'full_name' => $user['full_name'] ?? '',
        'role' => $user['role'] ?? '',
        
        'change_password' => 0
    ];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit User - Admin Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <div class="col-md-3 sidebar py-3 bg-light">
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
                        <a class="nav-link" href="view_reports.php"><i class="fas fa-chart-bar me-2"></i>View Reports</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
                    </li>
                </ul>
            </div>

            <div class="col-md-9 py-3">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h2>Edit User</h2>
                        <p class="text-muted mb-0">Update user information and permissions</p>
                    </div>
                    <a href="manage_users.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left me-2"></i>Back to Users
                    </a>
                </div>

                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
                <?php endif; ?>

                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-user-edit me-2"></i>Edit User: <?php echo htmlspecialchars($user['username']); ?></h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" id="editUserForm" action="">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="username" class="form-label">Username *</label>
                                        <input type="text" class="form-control" id="username" name="username" 
                                               value="<?php echo htmlspecialchars($form_data['username']); ?>" 
                                               pattern="[a-zA-Z0-9_]{3,20}" required>
                                        <div class="form-text">3-20 characters, letters, numbers, and underscores only</div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="email" class="form-label">Email Address *</label>
                                        <input type="email" class="form-control" id="email" name="email" 
                                               value="<?php echo htmlspecialchars($form_data['email']); ?>" required>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="full_name" class="form-label">Full Name *</label>
                                        <input type="text" class="form-control" id="full_name" name="full_name" 
                                               value="<?php echo htmlspecialchars($form_data['full_name']); ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="role" class="form-label">Role *</label>
                                        <select class="form-select" id="role" name="role" required>
                                            <option value="">Select Role</option>
                                            <option value="admin" <?php echo ($form_data['role'] === 'admin') ? 'selected' : ''; ?>>Administrator</option>
                                            <option value="lecturer" <?php echo ($form_data['role'] === 'lecturer') ? 'selected' : ''; ?>>Lecturer</option>
                                            <option value="student" <?php echo ($form_data['role'] === 'student') ? 'selected' : ''; ?>>Student</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Password</label>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="change_password" name="change_password"
                                                   <?php echo $form_data['change_password'] ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="change_password">
                                                Change Password
                                            </label>
                                        </div>
                                        <div class="form-text">Leave unchecked to keep current password</div>
                                    </div>
                                </div>
                            </div>

                            <!-- Password Fields -->
                            <div id="passwordFields" style="display: <?php echo $form_data['change_password'] ? 'block' : 'none'; ?>;">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="new_password" class="form-label">New Password</label>
                                            <input type="password" class="form-control" id="new_password" name="new_password"
                                                   <?php echo $form_data['change_password'] ? 'required' : ''; ?>>
                                            <div class="form-text">Minimum 6 characters</div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="confirm_password" class="form-label">Confirm Password</label>
                                            <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                                                   <?php echo $form_data['change_password'] ? 'required' : ''; ?>>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                <strong>Note:</strong> Fields marked with * are required. Password changes will take effect immediately.
                            </div>

                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save me-2"></i>Update User
                                </button>
                                <a href="manage_users.php" class="btn btn-secondary">Cancel</a>
                                <?php if ($user['id'] != ($_SESSION['user_id'] ?? 0)): ?>
                                    <a href="manage_users.php?action=delete&id=<?php echo $user['id']; ?>" 
                                       class="btn btn-danger ms-auto" 
                                       onclick="return confirm('Are you sure you want to delete this user? This action cannot be undone.')">
                                        <i class="fas fa-trash me-2"></i>Delete User
                                    </a>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Toggle password fields
    document.getElementById('change_password').addEventListener('change', function() {
        const passwordFields = document.getElementById('passwordFields');
        const newPassword = document.getElementById('new_password');
        const confirmPassword = document.getElementById('confirm_password');
        
        if (this.checked) {
            passwordFields.style.display = 'block';
            newPassword.setAttribute('required', 'required');
            confirmPassword.setAttribute('required', 'required');
        } else {
            passwordFields.style.display = 'none';
            newPassword.removeAttribute('required');
            confirmPassword.removeAttribute('required');
            newPassword.value = '';
            confirmPassword.value = '';
        }
    });

    // Toggle switch label update
    document.getElementById('is_active').addEventListener('change', function() {
        const label = document.getElementById('is_active_label');
        label.textContent = this.checked ? 'Active' : 'Inactive';
    });

    // Form validation
    document.getElementById('editUserForm').addEventListener('submit', function(e) {
        const username = document.getElementById('username').value.trim();
        const email = document.getElementById('email').value.trim();
        const fullName = document.getElementById('full_name').value.trim();
        const role = document.getElementById('role').value;
        const changePassword = document.getElementById('change_password').checked;
        const newPassword = document.getElementById('new_password').value;
        const confirmPassword = document.getElementById('confirm_password').value;
        
        let isValid = true;
        let errorMessage = '';
        
        // Basic validation
        if (!username) {
            isValid = false;
            errorMessage += 'Username is required\n';
        }
        
        if (!email) {
            isValid = false;
            errorMessage += 'Email is required\n';
        } else if (!/\S+@\S+\.\S+/.test(email)) {
            isValid = false;
            errorMessage += 'Please enter a valid email address\n';
        }
        
        if (!fullName) {
            isValid = false;
            errorMessage += 'Full name is required\n';
        }
        
        if (!role) {
            isValid = false;
            errorMessage += 'Role is required\n';
        }
        
        // Password validation if changing
        if (changePassword) {
            if (!newPassword) {
                isValid = false;
                errorMessage += 'New password is required\n';
            } else if (newPassword.length < 6) {
                isValid = false;
                errorMessage += 'Password must be at least 6 characters\n';
            } else if (newPassword !== confirmPassword) {
                isValid = false;
                errorMessage += 'Passwords do not match\n';
            }
        }
        
        if (!isValid) {
            e.preventDefault();
            alert('Please fix the following errors:\n\n' + errorMessage);
        }
    });

    // Initialize form state on page load
    document.addEventListener('DOMContentLoaded', function() {
        // Trigger change event for password checkbox to set initial state
        document.getElementById('change_password').dispatchEvent(new Event('change'));
        document.getElementById('is_active').dispatchEvent(new Event('change'));
    });
    </script>
</body>
</html>