<?php
session_start();
require_once '../includes/header.php';

// Load PHPMailer
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once '../vendor/autoload.php';

// Verify admin role
if ($_SESSION['role'] !== 'admin') {
    // Show access denied via JavaScript and redirect to login
    echo '<script>alert("Access denied: You do not have permission to access this page."); window.location.href = "../login.php";</script>';
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $full_name = trim($_POST['full_name']);
    $role = $_POST['role'];
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $send_welcome_email = isset($_POST['send_welcome_email']);
    $force_password_change = isset($_POST['force_password_change']) ? 1 : 0;
    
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
    
    if (empty($password)) {
        $errors[] = 'Password is required';
    } elseif (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters';
    } elseif ($password !== $confirm_password) {
        $errors[] = 'Passwords do not match';
    }
    
    // Check if username already exists
    $check_stmt = $mysqli->prepare("SELECT id FROM users WHERE username = ?");
    $check_stmt->bind_param("s", $username);
    $check_stmt->execute();
    $check_stmt->store_result();
    
    if ($check_stmt->num_rows > 0) {
        $errors[] = 'Username is already taken';
    }
    $check_stmt->close();
    
    // Check if email already exists
    $check_stmt = $mysqli->prepare("SELECT id FROM users WHERE email = ?");
    $check_stmt->bind_param("s", $email);
    $check_stmt->execute();
    $check_stmt->store_result();
    
    if ($check_stmt->num_rows > 0) {
        $errors[] = 'Email is already registered';
    }
    $check_stmt->close();
    
    if (empty($errors)) {
        // Hash password
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        
        // Insert user into database with is_newuser flag
        $stmt = $mysqli->prepare("INSERT INTO users (username, password, email, full_name, role, is_newuser) VALUES (?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            $errors[] = 'Database error: failed to prepare statement - ' . $mysqli->error;
            error_log('add_user.php prepare failed: ' . $mysqli->error);
        } else {
            $stmt->bind_param("sssssi", $username, $hashed_password, $email, $full_name, $role, $force_password_change);
            
            if ($stmt->execute()) {
                $new_user_id = $mysqli->insert_id;
                
                // Send welcome email if requested
                if ($send_welcome_email) {
                    $email_sent = sendWelcomeEmail($email, $full_name, $username, $password, $role, $force_password_change);
                    $_SESSION['email_sent'] = $email_sent;
                }
                
                // Set success message based on password change requirement
                if ($force_password_change) {
                    $_SESSION['success'] = 'User added successfully! The user will be required to change their password on first login.';
                } else {
                    $_SESSION['success'] = 'User added successfully!';
                }
                
                // Redirect to manage users or stay on page for adding another user
                if (isset($_POST['add_another'])) {
                    // Clear form fields
                    unset($_POST);
                    header('Location: add_user.php');
                    exit;
                } else {
                    header('Location: manage_users.php');
                    exit;
                }
            } else {
                // Capture statement error for debugging
                $stmt_error = $stmt->error ?: $mysqli->error;
                $errors[] = 'Failed to add user. Database error: ' . htmlspecialchars($stmt_error);
                error_log('add_user.php execute failed: ' . $stmt_error);
            }
            $stmt->close();
        }
    }
    
    if (!empty($errors)) {
        $_SESSION['error'] = implode('<br>', $errors);
    }
}

/**
 * Send welcome email using PHPMailer
 */
function sendWelcomeEmail($email, $full_name, $username, $password, $role, $force_password_change) {
    try {
        $mail = new PHPMailer(true);
        
        // Server settings - UPDATE THESE WITH YOUR SMTP SETTINGS
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';                      // Gmail SMTP server
        $mail->SMTPAuth   = true;
        $mail->Username   = 'ainnsyafiqa12@gmail.com';               // Your Gmail address
        $mail->Password   = 'zayycakfxinjrmvi';                   // Your Gmail app password
        $mail->SMTPSecure = 'tls';
        $mail->Port       = 587;
        
        // Alternative SMTP settings for other providers:
        /*
        // For Outlook/Office365:
        $mail->Host = 'smtp.office365.com';
        $mail->Port = 587;
        
        // For Yahoo:
        $mail->Host = 'smtp.mail.yahoo.com';
        $mail->Port = 587;
        
        // For custom SMTP:
        $mail->Host = 'your-smtp-server.com';
        $mail->Port = 587; // or 465 for SSL
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS; // for SSL
        */
        
        // Recipients
        $mail->setFrom('noreply@equizes.com', 'Equizes System');
        $mail->addAddress($email, $full_name);
        
        // Content
        $mail->isHTML(true);
        $mail->Subject = 'Welcome to Equizes - Your Account Has Been Created';
        
        $login_url = (isset($_SERVER['HTTPS']) ? "https://" : "http://") . $_SERVER['HTTP_HOST'] . "/login.php";
        
        // Build email content based on password change requirement
        $password_instructions = $force_password_change 
            ? "<div class='security-note'>
                    <h4 style='color: #856404; margin-top: 0;'>🔒 Important Security Notice</h4>
                    <p style='margin-bottom: 0;'>For security reasons, you are <strong>required to change your password</strong> immediately after your first login.</p>
                    <ul style='margin-bottom: 0;'>
                        <li>You will be automatically redirected to the password change page</li>
                        <li>Choose a strong, memorable password</li>
                        <li>Never share your login credentials with anyone</li>
                    </ul>
                </div>"
            : "<div class='security-note'>
                    <h4 style='color: #856404; margin-top: 0;'>🔒 Security Recommendation</h4>
                    <p style='margin-bottom: 0;'>For your security, we recommend that you:</p>
                    <ul style='margin-bottom: 0;'>
                        <li>Change your password periodically</li>
                        <li>Use a strong, unique password</li>
                        <li>Never share your login credentials with anyone</li>
                        <li>Contact support if you notice any suspicious activity</li>
                    </ul>
                </div>";
        
        $mail->Body = "
            <!DOCTYPE html>
            <html lang='en'>
            <head>
                <meta charset='UTF-8'>
                <meta name='viewport' content='width=device-width, initial-scale=1.0'>
                <title>Welcome to Equizes</title>
                <style>
                    body { 
                        font-family: 'Arial', sans-serif; 
                        line-height: 1.6; 
                        color: #333; 
                        margin: 0; 
                        padding: 0; 
                        background-color: #f4f4f4;
                    }
                    .container { 
                        max-width: 600px; 
                        margin: 0 auto; 
                        background: white;
                        border-radius: 10px;
                        overflow: hidden;
                        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
                    }
                    .header { 
                        background: linear-gradient(135deg, #007bff, #0056b3);
                        color: white; 
                        padding: 30px 20px; 
                        text-align: center;
                    }
                    .header h1 { 
                        margin: 0; 
                        font-size: 28px;
                    }
                    .content { 
                        padding: 30px;
                    }
                    .credentials { 
                        background: #f8f9fa; 
                        padding: 20px; 
                        border-radius: 8px; 
                        border-left: 4px solid #007bff;
                        margin: 20px 0;
                    }
                    .credential-item {
                        margin: 10px 0;
                        padding: 8px 0;
                    }
                    .credential-label {
                        font-weight: bold;
                        color: #495057;
                    }
                    .credential-value {
                        color: #007bff;
                        font-family: 'Courier New', monospace;
                        background: white;
                        padding: 5px 10px;
                        border-radius: 4px;
                        border: 1px solid #dee2e6;
                    }
                    .login-button {
                        display: inline-block;
                        background: #28a745;
                        color: white;
                        padding: 12px 30px;
                        text-decoration: none;
                        border-radius: 5px;
                        font-weight: bold;
                        margin: 15px 0;
                    }
                    .security-note {
                        background: #fff3cd;
                        border: 1px solid #ffeaa7;
                        border-radius: 5px;
                        padding: 15px;
                        margin: 20px 0;
                    }
                    .footer { 
                        text-align: center; 
                        margin-top: 30px; 
                        font-size: 14px; 
                        color: #6c757d;
                        border-top: 1px solid #e9ecef;
                        padding-top: 20px;
                    }
                    .role-badge {
                        display: inline-block;
                        padding: 4px 12px;
                        border-radius: 20px;
                        font-size: 12px;
                        font-weight: bold;
                        text-transform: uppercase;
                    }
                    .role-admin { background: #dc3545; color: white; }
                    .role-lecturer { background: #ffc107; color: #212529; }
                    .role-student { background: #28a745; color: white; }
                    .requirement-badge {
                        display: inline-block;
                        background: #dc3545;
                        color: white;
                        padding: 4px 8px;
                        border-radius: 4px;
                        font-size: 12px;
                        font-weight: bold;
                        margin-left: 10px;
                    }
                </style>
            </head>
            <body>
                <div class='container'>
                    <div class='header'>
                        <h1>🎓 Welcome to Equizes!</h1>
                        <p>Your learning journey starts here</p>
                    </div>
                    <div class='content'>
                        <p>Dear <strong>{$full_name}</strong>,</p>
                        <p>Welcome to Equizes! Your account has been successfully created and you're now part of our learning community.</p>
                        
                        <div class='credentials'>
                            <h3 style='margin-top: 0; color: #495057;'>Your Account Details:</h3>
                            
                            <div class='credential-item'>
                                <span class='credential-label'>Username:</span><br>
                                <span class='credential-value'>{$username}</span>
                            </div>
                            
                            <div class='credential-item'>
                                <span class='credential-label'>Temporary Password:</span><br>
                                <span class='credential-value'>{$password}</span>
                                " . ($force_password_change ? "<span class='requirement-badge'>Change Required</span>" : "") . "
                            </div>
                            
                            <div class='credential-item'>
                                <span class='credential-label'>Role:</span><br>
                                <span class='role-badge role-" . strtolower($role) . "'>{$role}</span>
                            </div>
                        </div>
                        
                        <div style='text-align: center;'>
                            <a href='{$login_url}' class='login-button'>🚀 Get Started - Login Now</a>
                        </div>
                        
                        {$password_instructions}
                        
                        <p>If you have any questions or need assistance, our support team is here to help.</p>
                    </div>
                    <div class='footer'>
                        <p>Best regards,<br><strong>The Equizes Team</strong></p>
                        <p>This is an automated message. Please do not reply to this email.</p>
                        <p>If you didn't request this account, please contact us immediately.</p>
                    </div>
                </div>
            </body>
            </html>
        ";
        
        // Plain text version for non-HTML email clients
        $plain_text_password_note = $force_password_change 
            ? "IMPORTANT: You are REQUIRED to change your password immediately after first login for security reasons.\n\n"
            : "SECURITY RECOMMENDATION: We recommend changing your password periodically for security.\n\n";
            
        $mail->AltBody = "Welcome to Equizes!\n\n" .
            "Dear {$full_name},\n\n" .
            "Your Equizes account has been created successfully.\n\n" .
            "ACCOUNT DETAILS:\n" .
            "Username: {$username}\n" .
            "Password: {$password}" . ($force_password_change ? " (Change Required)" : "") . "\n" .
            "Role: {$role}\n\n" .
            "Login URL: {$login_url}\n\n" .
            $plain_text_password_note .
            "Best regards,\n" .
            "The Equizes Team";
        
        $mail->send();
        return true;
        
    } catch (Exception $e) {
        // Log the error but don't show it to the user
        error_log("Email could not be sent. PHPMailer Error: {$mail->ErrorInfo}");
        return false;
    }
}

// Preserve form data if there was an error
$form_data = $_POST ?? [];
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
            <a class="nav-link active" href="add_user.php"><i class="fas fa-user-plus me-2"></i>Add User</a>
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
            <h2>Add New User</h2>
            <p class="text-muted mb-0">Create a new user account in the system</p>
        </div>
        <a href="manage_users.php" class="btn btn-secondary">
            <i class="fas fa-users me-2"></i>View All Users
        </a>
    </div>

    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success">
            <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
            <?php if (isset($_SESSION['email_sent'])): ?>
                <?php if ($_SESSION['email_sent']): ?>
                    <div class="mt-2"><i class="fas fa-check-circle text-success me-1"></i> Welcome email was sent successfully to the user.</div>
                <?php else: ?>
                    <div class="mt-2"><i class="fas fa-exclamation-triangle text-warning me-1"></i> Welcome email could not be sent, but user was created successfully.</div>
                <?php endif; ?>
                <?php unset($_SESSION['email_sent']); ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0"><i class="fas fa-user-plus me-2"></i>User Information</h5>
        </div>
        <div class="card-body">
            <form method="POST" id="addUserForm" action="">
                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="username" class="form-label">Username *</label>
                            <input type="text" class="form-control" id="username" name="username" 
                                   value="<?php echo htmlspecialchars($form_data['username'] ?? ''); ?>" 
                                   pattern="[a-zA-Z0-9_]{3,20}" required>
                            <div class="form-text">3-20 characters, letters, numbers, and underscores only</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="email" class="form-label">Email Address *</label>
                            <input type="email" class="form-control" id="email" name="email" 
                                   value="<?php echo htmlspecialchars($form_data['email'] ?? ''); ?>" required>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="full_name" class="form-label">Full Name *</label>
                            <input type="text" class="form-control" id="full_name" name="full_name" 
                                   value="<?php echo htmlspecialchars($form_data['full_name'] ?? ''); ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="role" class="form-label">Role *</label>
                            <select class="form-select" id="role" name="role" required>
                                <option value="">Select Role</option>
                                <option value="admin" <?php echo ($form_data['role'] ?? '') === 'admin' ? 'selected' : ''; ?>>Administrator</option>
                                <option value="lecturer" <?php echo ($form_data['role'] ?? '') === 'lecturer' ? 'selected' : ''; ?>>Teacher</option>
                                <option value="student" <?php echo ($form_data['role'] ?? '') === 'student' ? 'selected' : ''; ?>>Student</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="password" class="form-label">Password *</label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="password" name="password" required>
                                <button type="button" class="btn btn-outline-secondary" id="togglePassword">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <div class="form-text">Minimum 6 characters</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="confirm_password" class="form-label">Confirm Password *</label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                                <button type="button" class="btn btn-outline-secondary" id="toggleConfirmPassword">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label">Security Settings</label>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="force_password_change" name="force_password_change" 
                                       <?php echo isset($form_data['force_password_change']) ? 'checked' : 'checked'; ?>>
                                <label class="form-check-label" for="force_password_change">
                                    Require password change on first login
                                </label>
                            </div>
                            <div class="form-text">User will be forced to set a new password immediately</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label">Welcome Email</label>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="send_welcome_email" name="send_welcome_email" 
                                       <?php echo isset($form_data['send_welcome_email']) ? 'checked' : 'checked'; ?>>
                                <label class="form-check-label" for="send_welcome_email">
                                    Send welcome email
                                </label>
                            </div>
                            <div class="form-text">Send login credentials to the user's email</div>
                        </div>
                    </div>
                </div>

                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>
                    <strong>Security Best Practice:</strong> It's recommended to enable "Require password change on first login" 
                    for new users. This ensures they set their own secure password and enhances account security.
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" name="add_user" class="btn btn-primary">
                        <i class="fas fa-save me-2"></i>Add User
                    </button>
                    <button type="submit" name="add_another" class="btn btn-success">
                        <i class="fas fa-plus-circle me-2"></i>Add & Create Another
                    </button>
                    <a href="manage_users.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Role Information Card -->
    <div class="card mt-4">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0"><i class="fas fa-info-circle me-2"></i>Role Information</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-4">
                    <div class="card bg-light mb-3">
                        <div class="card-body">
                            <h6 class="card-title text-primary">
                                <i class="fas fa-crown me-2"></i>Administrator
                            </h6>
                            <p class="card-text small">
                                Full system access. Can manage users, courses, and view all reports.
                            </p>
                            <span class="badge bg-danger">Full Access</span>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card bg-light mb-3">
                        <div class="card-body">
                            <h6 class="card-title text-warning">
                                <i class="fas fa-chalkboard-teacher me-2"></i>Lecturer
                            </h6>
                            <p class="card-text small">
                                Can create and manage courses, quizzes, and view student results for their courses.
                            </p>
                            <span class="badge bg-warning">Course Management</span>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card bg-light mb-3">
                        <div class="card-body">
                            <h6 class="card-title text-success">
                                <i class="fas fa-user-graduate me-2"></i>Student
                            </h6>
                            <p class="card-text small">
                                Can enroll in courses, take quizzes, and view their own results and progress.
                            </p>
                            <span class="badge bg-success">Learning Access</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Password Generator Tool -->
    <div class="card mt-4">
        <div class="card-header bg-success text-white">
            <h5 class="mb-0"><i class="fas fa-key me-2"></i>Password Generator Tool</h5>
        </div>
        <div class="card-body">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <div class="input-group">
                        <input type="text" class="form-control" id="generatedPassword" readonly>
                        <button class="btn btn-outline-primary" type="button" id="generatePassword">
                            <i class="fas fa-sync-alt me-2"></i>Generate
                        </button>
                        <button class="btn btn-outline-success" type="button" id="copyPassword">
                            <i class="fas fa-copy me-2"></i>Copy
                        </button>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="autoFillPassword" checked>
                        <label class="form-check-label" for="autoFillPassword">
                            Auto-fill password fields
                        </label>
                    </div>
                    <small class="text-muted">Generated passwords are strong and secure</small>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Password visibility toggling
document.getElementById('togglePassword').addEventListener('click', function() {
    const passwordInput = document.getElementById('password');
    const icon = this.querySelector('i');
    
    if (passwordInput.type === 'password') {
        passwordInput.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        passwordInput.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
});

document.getElementById('toggleConfirmPassword').addEventListener('click', function() {
    const confirmInput = document.getElementById('confirm_password');
    const icon = this.querySelector('i');
    
    if (confirmInput.type === 'password') {
        confirmInput.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        confirmInput.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
});

// Form validation
document.getElementById('addUserForm').addEventListener('submit', function(e) {
    const password = document.getElementById('password').value;
    const confirm = document.getElementById('confirm_password').value;
    if (password !== confirm) {
        e.preventDefault();
        alert('Passwords do not match!');
    }
});

// Password generator
function generateStrongPassword(length = 12) {
    const charset = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()_+";
    let password = "";
    for (let i = 0, n = charset.length; i < length; ++i) {
        password += charset.charAt(Math.floor(Math.random() * n));
    }
    return password;
}

document.getElementById('generatePassword').addEventListener('click', function() {
    const pwd = generateStrongPassword();
    document.getElementById('generatedPassword').value = pwd;
    if (document.getElementById('autoFillPassword').checked) {
        document.getElementById('password').value = pwd;
        document.getElementById('confirm_password').value = pwd;
    }
});

document.getElementById('copyPassword').addEventListener('click', function() {
    const pwdField = document.getElementById('generatedPassword');
    pwdField.select();
    pwdField.setSelectionRange(0, 99999); // For mobile devices
    document.execCommand('copy');
    alert('Password copied to clipboard!');
});

// Auto-check force password change when generating strong passwords
document.getElementById('generatePassword').addEventListener('click', function() {
    document.getElementById('force_password_change').checked = true;
});
</script>

<?php
require_once '../includes/footer.php';
?>