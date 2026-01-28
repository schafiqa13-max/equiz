<?php
session_start();

// Redirect to login if not authenticated
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

// Redirect to dashboard if not a new user
if (!isset($_SESSION['is_newuser']) || !$_SESSION['is_newuser']) {
    header('Location: ' . $_SESSION['role'] . '/index.php');
    exit;
}

// NOTE: Ensure 'config/database.php' correctly sets up the $mysqli connection
require_once 'config/database.php';

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    // --- NEW PASSWORD VALIDATION RULES ---
    $password_regex = '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^a-zA-Z\d\s]).{8,}$/';
    
    // Validate passwords
    if (empty($new_password)) {
        $errors['new_password'] = 'New password is required';
    } elseif (strlen($new_password) < 8) {
        $errors['new_password'] = 'Password must be at least 8 characters long';
    } elseif (!preg_match($password_regex, $new_password)) { // <-- ADDED COMPLEXITY CHECK
        $errors['new_password'] = 'Password must contain at least 1 capital letter, 1 number, and 1 symbol.';
    }

    if (empty($confirm_password)) {
        $errors['confirm_password'] = 'Please confirm your password';
    } elseif ($new_password !== $confirm_password) {
        $errors['confirm_password'] = 'Passwords do not match';
    }
    // -------------------------------------

    if (empty($errors)) {
        // Update password in database
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        $user_id = $_SESSION['user_id'];
        
        $stmt = $mysqli->prepare("UPDATE users SET password = ?, is_newuser = 0 WHERE id = ?");
        $stmt->bind_param("si", $hashed_password, $user_id);
        
        if ($stmt->execute()) {
            // Update session
            $_SESSION['is_newuser'] = false;
            
            // Set success message
            $_SESSION['success'] = 'Password changed successfully!';
            
            // Redirect to dashboard
            header('Location: ' . $_SESSION['role'] . '/index.php');
            exit;
        } else {
            $errors['general'] = 'Failed to update password. Please try again.';
        }
        
        $stmt->close();
    }
}

// Close connection
if (isset($mysqli) && !$mysqli->connect_error) {
    // Only close if it was successfully opened and not an error
    @$mysqli->close(); // Use @ to suppress potential "Connection already closed" warnings
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password - Equizes</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .password-container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
            overflow: hidden;
            width: 100%;
            max-width: 450px;
        }
        .password-header {
            background: linear-gradient(135deg, #4e73df 0%, #224abe 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }
        .password-body {
            padding: 30px;
        }
        .form-control:focus {
            border-color: #4e73df;
            box-shadow: 0 0 0 0.2rem rgba(78, 115, 223, 0.25);
        }
        .btn-change {
            background: linear-gradient(135deg, #4e73df 0%, #224abe 100%);
            border: none;
            padding: 12px;
            font-weight: 600;
            transition: all 0.3s;
        }
        .btn-change:hover {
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
        .error-box {
            background: #f8d7da;
            color: #721c24;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #f5c6cb;
        }
        .welcome-box {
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
    <div class="password-container">
        <div class="password-header">
            <h2><i class="fas fa-user-shield me-2"></i>Welcome to Equizes</h2>
            <p class="mb-0">Please set your new password</p>
        </div>
        
        <div class="password-body">
            <div class="welcome-box">
                <h5><i class="fas fa-info-circle me-2"></i>Welcome, <?php echo htmlspecialchars($_SESSION['full_name']); ?>!</h5>
                <p class="mb-0">As a new user, you need to set a secure password before accessing the system.</p>
            </div>
            
            <?php if (isset($errors['general'])): ?>
                <div class="error-box">
                    <i class="fas fa-exclamation-circle me-2"></i><?php echo $errors['general']; ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <div class="mb-3">
                    <label for="new_password" class="form-label">New Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                        <input type="password" class="form-control <?php echo isset($errors['new_password']) ? 'is-invalid' : ''; ?>" 
                            id="new_password" name="new_password" placeholder="Enter your new password" required>
                        <span class="input-group-text password-toggle" data-target="new_password">
                            <i class="fas fa-eye"></i>
                        </span>
                    </div>
                    <?php if (isset($errors['new_password'])): ?>
                        <div class="invalid-feedback d-block"><?php echo $errors['new_password']; ?></div>
                    <?php endif; ?>
                    <div class="form-text">
                        Password must be at least 8 characters long, and contain:
                        <ul>
                            <li>At least 1 **Capital letter**</li>
                            <li>At least 1 **Number**</li>
                            <li>At least 1 **Symbol** (e.g., !@#$%)</li>
                        </ul>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label for="confirm_password" class="form-label">Confirm Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                        <input type="password" class="form-control <?php echo isset($errors['confirm_password']) ? 'is-invalid' : ''; ?>" 
                            id="confirm_password" name="confirm_password" placeholder="Confirm your new password" required>
                        <span class="input-group-text password-toggle" data-target="confirm_password">
                            <i class="fas fa-eye"></i>
                        </span>
                    </div>
                    <?php if (isset($errors['confirm_password'])): ?>
                        <div class="invalid-feedback d-block"><?php echo $errors['confirm_password']; ?></div>
                    <?php endif; ?>
                </div>
                
                <button type="submit" class="btn btn-change w-100 py-2 mb-3">
                    <i class="fas fa-key me-2"></i>Change Password
                </button>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Password visibility toggling (No change needed)
        document.querySelectorAll('.password-toggle').forEach(toggle => {
            toggle.addEventListener('click', function() {
                const targetId = this.getAttribute('data-target');
                const passwordInput = document.getElementById(targetId);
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
        });

        // --- MODIFIED Form validation ---
        function validatePasswordComplexity(password) {
            // Must contain at least 1 capital letter, 1 symbol, and 1 number.
            // This RegExp checks:
            // (?=.*[A-Z]): At least one uppercase letter
            // (?=.*\d): At least one digit
            // (?=.*[^a-zA-Z\d\s]): At least one non-alphanumeric/non-whitespace character (a symbol)
            const complexityRegex = /^(?=.*[A-Z])(?=.*\d)(?=.*[^a-zA-Z\d\s])/;
            return complexityRegex.test(password);
        }

        document.querySelector('form').addEventListener('submit', function(e) {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (newPassword.length < 8) {
                e.preventDefault();
                alert('Password must be at least 8 characters long.');
                return;
            }
            
            if (!validatePasswordComplexity(newPassword)) { // <-- ADDED COMPLEXITY CHECK
                e.preventDefault();
                alert('Password complexity failed: Must contain at least 1 capital letter, 1 number, and 1 symbol.');
                return;
            }
            
            if (newPassword !== confirmPassword) {
                e.preventDefault();
                alert('Passwords do not match.');
                return;
            }
        });
        // --------------------------------
    </script>
</body>
</html>