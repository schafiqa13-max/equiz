<?php 
session_start();

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    // If user is new and hasn't changed password, redirect to change password
    if (isset($_SESSION['is_newuser']) && $_SESSION['is_newuser']) {
        header('Location: change_password.php');
        exit;
    }
    header('Location: ' . $_SESSION['role'] . '/index.php');
    exit;
}

require_once 'config/database.php';

// ----------------------------
// Helper: Log Login Attempt
// ----------------------------
function log_login_attempt($mysqli, $username, $is_success, $reason, $user_id = null) {
    if ($mysqli->connect_error) return;

    $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'UNKNOWN';

    $stmt = $mysqli->prepare("
        INSERT INTO login_attempts (username, user_id, ip_address, user_agent, is_success, failure_reason)
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "sissis",
        $username,
        $user_id,
        $ip_address,
        $user_agent,
        $is_success,
        $reason
    );

    $stmt->execute();
    $stmt->close();
}

// Initialize variables
$login_username = '';
$errors = [];

// Process login form
if (!$mysqli->connect_error && $_SERVER['REQUEST_METHOD'] == 'POST') {

    $login_username = trim($_POST['username']);
    $login_password = $_POST['password'];

    // Validate inputs
    if (empty($login_username)) {
        $errors['username'] = 'Username is required';
    }

    if (empty($login_password)) {
        $errors['password'] = 'Password is required';
    }

    // If no validation errors, check credentials
    if (empty($errors)) {
        $stmt = $mysqli->prepare("SELECT id, username, password, full_name, role, is_newuser FROM users WHERE username = ? OR email = ?");
        $stmt->bind_param("ss", $login_username, $login_username);
        $stmt->execute();
        $result = $stmt->get_result();

        // User found
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            $user_id = $user['id'];
            $is_newuser = $user['is_newuser'];

            // Verify password
            if (password_verify($login_password, $user['password'])) {

                // Check if user is new and needs to change password
                if ($is_newuser) {
                    // Log successful login but user needs to change password
                    log_login_attempt($mysqli, $login_username, 1, "Login successful - password change required", $user_id);

                    // Set session variables
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['is_newuser'] = true;
                    $_SESSION['last_activity'] = time();

                    // Redirect to password change page
                    header('Location: change_password.php');
                    exit;
                } else {
                    // Log successful login
                    log_login_attempt($mysqli, $login_username, 1, "Login successful", $user_id);

                    // Set session variables
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['is_newuser'] = false;
                    $_SESSION['last_activity'] = time();

                    // Redirect to appropriate dashboard
                    header('Location: ' . $user['role'] . '/index.php');
                    exit;
                }

            } else {
                // Log failed login (wrong password)
                log_login_attempt($mysqli, $login_username, 0, "Invalid password", $user_id);

                $errors['general'] = 'Invalid username or password';
            }

        } else {
            // Log failed login (invalid username)
            log_login_attempt($mysqli, $login_username, 0, "Username not found", null);

            $errors['general'] = 'Invalid username or password';
        }

        $stmt->close();
    }
}

// Close connection
if (isset($mysqli) && !$mysqli->connect_error) {
    $mysqli->close();
}

// Check for registration success message
$success_message = '';
if (isset($_SESSION['success'])) {
    $success_message = $_SESSION['success'];
    unset($_SESSION['success']);
}

if (isset($_GET['timeout'])) {
    echo '<div class="alert alert-warning">Your session has expired due to inactivity. Please log in again.</div>';
}

?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Equizes</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome@6.4.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .login-container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
            overflow: hidden;
            width: 100%;
            max-width: 400px;
        }
        .login-header {
            background: linear-gradient(135deg, #4e73df 0%, #224abe 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }
        .login-body {
            padding: 30px;
        }
        .form-control:focus {
            border-color: #4e73df;
            box-shadow: 0 0 0 0.2rem rgba(78, 115, 223, 0.25);
        }
        .btn-login {
            background: linear-gradient(135deg, #4e73df 0%, #224abe 100%);
            border: none;
            padding: 12px;
            font-weight: 600;
            transition: all 0.3s;
        }
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(78, 115, 223, 0.4);
        }
        .password-toggle {
            cursor: pointer;
            transition: color 0.3s;
        }
        .password-toggle:hover {
            color: #4e73df;
        }
        .register-link {
            color: #4e73df;
            text-decoration: none;
            font-weight: 600;
        }
        .register-link:hover {
            text-decoration: underline;
            color: #224abe;
        }
        .error-box {
            background: #f8d7da;
            color: #721c24;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #f5c6cb;
        }
        .success-box {
            background: #d4edda;
            color: #155724;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #c3e6cb;
        }
        .role-badge {
            font-size: 0.8em;
            padding: 0.3em 0.6em;
            border-radius: 10px;
            margin-left: 10px;
        }
        .badge-admin { background: #dc3545; color: white; }
        .badge-lecturer { background: #fd7e14; color: white; }
        .badge-student { background: #20c997; color: white; }
        .info-box {
            background: #d1ecf1;
            color: #0c5460;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #bee5eb;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-header">
            <h2><i class="fas fa-graduation-cap me-2"></i>Equizes</h2>
            <p class="mb-0">Sign in to your account</p>
        </div>
        
        <div class="login-body">
            <?php if (isset($_SESSION['db_error'])): ?>
                <div class="error-box">
                    <h5><i class="fas fa-database me-2"></i>Database Connection Error</h5>
                    <p class="mb-0"><?php echo $_SESSION['db_error']; unset($_SESSION['db_error']); ?></p>
                </div>
            <?php endif; ?>
            
            <?php if ($success_message): ?>
                <div class="success-box">
                    <i class="fas fa-check-circle me-2"></i><?php echo $success_message; ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($errors['general'])): ?>
                <div class="error-box">
                    <i class="fas fa-exclamation-circle me-2"></i><?php echo $errors['general']; ?>
                </div>
            <?php endif; ?>
            
            <?php if ($mysqli->connect_error && !isset($_SESSION['db_error'])): ?>
                <div class="alert alert-warning">
                    <h5><i class="fas fa-exclamation-triangle me-2"></i>Database Not Connected</h5>
                    <p class="mb-0">Please check your database configuration</p>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['password_changed'])): ?>
                <div class="info-box">
                    <i class="fas fa-info-circle me-2"></i>Password changed successfully! Please log in with your new password.
                </div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <div class="mb-3">
                    <label for="username" class="form-label">Username or Email</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-user"></i></span>
                        <input type="text" class="form-control <?php echo isset($errors['username']) ? 'is-invalid' : ''; ?>" 
                            id="username" name="username" value="<?php echo htmlspecialchars($login_username); ?>" 
                            placeholder="Enter your username or email" required>
                    </div>
                    <?php if (isset($errors['username'])): ?>
                        <div class="invalid-feedback d-block"><?php echo $errors['username']; ?></div>
                    <?php endif; ?>
                </div>
                
                <div class="mb-3">
                    <label for="password" class="form-label">Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                        <input type="password" class="form-control <?php echo isset($errors['password']) ? 'is-invalid' : ''; ?>" 
                            id="password" name="password" placeholder="Enter your password" required>
                        <span class="input-group-text password-toggle" id="togglePassword">
                            <i class="fas fa-eye"></i>
                        </span>
                    </div>
                    <?php if (isset($errors['password'])): ?>
                        <div class="invalid-feedback d-block"><?php echo $errors['password']; ?></div>
                    <?php endif; ?>
                </div>
                
                <div class="mb-3 form-check">
                    <input type="checkbox" class="form-check-input" id="rememberMe" name="rememberMe">
                    <label class="form-check-label" for="rememberMe">Remember me</label>
                </div>
                
                <button type="submit" class="btn btn-login w-100 py-2 mb-3" <?php echo $mysqli->connect_error ? 'disabled' : ''; ?>>
                    <i class="fas fa-sign-in-alt me-2"></i>Sign In
                </button>
                
                <div class="text-center mb-3">
                    <a href="#" class="text-muted">Forgot your password?</a>
                </div>
                
            </form>
            
            <hr>
            
          
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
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

        // Auto-fill demo accounts for testing
        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            const demo = urlParams.get('demo');
            
            if (demo) {
                const demoAccounts = {
                    'admin': { username: 'admin', password: 'admin123' },
                    'lecturer': { username: 'lecturer', password: 'lecturer123' },
                    'student': { username: 'student', password: 'student123' }
                };
                
                if (demoAccounts[demo]) {
                    document.getElementById('username').value = demoAccounts[demo].username;
                    document.getElementById('password').value = demoAccounts[demo].password;
                }
            }
        });

        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            let isValid = true;
            const inputs = this.querySelectorAll('input[required]');
            
            inputs.forEach(input => {
                if (!input.value.trim()) {
                    isValid = false;
                    input.classList.add('is-invalid');
                }
            });
            
            if (!isValid) {
                e.preventDefault();
            }
        });
    </script>
</body>
</html>