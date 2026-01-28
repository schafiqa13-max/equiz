    <?php
    require_once '../includes/header.php';

    
// Verify admin role
if ($_SESSION['role'] !== 'lecturer') {
    // Show access denied via JavaScript and redirect to login
    echo '<script>alert("Access denied: You do not have permission to access this page."); window.location.href = "../login.php";</script>';
    exit;
}
    $lecturer_id = $_SESSION['user_id'];
    $quiz_id = isset($_GET['quiz_id']) ? intval($_GET['quiz_id']) : 0;

    // Get quiz details and verify ownership
    $quiz = null;
    if ($quiz_id) {
        $stmt = $mysqli->prepare("
            SELECT q.*, c.course_code, c.course_name 
            FROM quizzes q 
            JOIN courses c ON q.course_id = c.id 
            WHERE q.id = ? AND q.lecturer_id = ?
        ");
        $stmt->bind_param("ii", $quiz_id, $lecturer_id);
        $stmt->execute();
        $quiz = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    // Handle question actions
    if (isset($_GET['action']) && isset($_GET['id']) && $quiz) {
        $question_id = intval($_GET['id']);
        
        if ($_GET['action'] === 'delete') {
            $stmt = $mysqli->prepare("DELETE FROM questions WHERE id = ? AND quiz_id = ?");
            $stmt->bind_param("ii", $question_id, $quiz_id);
            $stmt->execute();
            $_SESSION['success'] = 'Question deleted successfully';
        } elseif ($_GET['action'] === 'move_up' || $_GET['action'] === 'move_down') {
            // Implement question reordering if needed
            $_SESSION['success'] = 'Question order updated';
        }
        
        header("Location: manage_questions.php?quiz_id=$quiz_id");
        exit;
    }

    // Handle form submission for adding/editing questions
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && $quiz) {
        $question_text = trim($_POST['question_text']);
        // Encrypt the question text before saving
        $encryption_key = 'your-32-char-secret-key-123456789012'; // Use a secure, random key in production!
        $iv_length = openssl_cipher_iv_length('AES-256-CBC');
        $iv = openssl_random_pseudo_bytes($iv_length);
        $encrypted_question_text = openssl_encrypt($question_text, 'AES-256-CBC', $encryption_key, 0, $iv);
        $encrypted_question_text = base64_encode($iv . '::' . $encrypted_question_text);
        $question_type = $_POST['question_type'];
        $points = intval($_POST['points']);
        $options = $_POST['options'] ?? [];
        $correct_options = $_POST['correct_options'] ?? [];
        
        if (!empty($question_text)) {
            // Insert question (store encrypted text)
            $stmt = $mysqli->prepare("INSERT INTO questions (quiz_id, question_text, question_type, points) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("issi", $quiz_id, $encrypted_question_text, $question_type, $points);
            
            if ($stmt->execute()) {
                $question_id = $mysqli->insert_id;
                
                // Insert options for multiple choice/true false questions
                if (in_array($question_type, ['multiple_choice', 'true_false']) && !empty($options)) {
                    foreach ($options as $index => $option_text) {
                        if (!empty(trim($option_text))) {
                            $is_correct = in_array($index, $correct_options) ? 1 : 0;
                            $opt_stmt = $mysqli->prepare("INSERT INTO options (question_id, option_text, is_correct) VALUES (?, ?, ?)");
                            $opt_stmt->bind_param("isi", $question_id, $option_text, $is_correct);
                            $opt_stmt->execute();
                            $opt_stmt->close();
                        }
                    }
                }
                
                $_SESSION['success'] = 'Question added successfully';
            } else {
                $_SESSION['error'] = 'Failed to add question';
            }
            $stmt->close();
        }
        
        header("Location: manage_questions.php?quiz_id=$quiz_id");
        exit;
    }

    // Get questions for this quiz
    $questions = [];
    if ($quiz) {
        $questions = $mysqli->query("
            SELECT q.*, 
                (SELECT COUNT(*) FROM options WHERE question_id = q.id) as option_count
            FROM questions q 
            WHERE q.quiz_id = $quiz_id 
            ORDER BY q.id ASC
        ")->fetch_all(MYSQLI_ASSOC);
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
                <a class="nav-link" href="manage_quizzes.php"><i class="fas fa-tasks me-2"></i>Manage Quizzes</a>
            </li>
            <li class="nav-item">
                <a class="nav-link active" href="manage_questions.php"><i class="fas fa-question-circle me-2"></i>Manage Questions</a>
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
        <?php if (!$quiz): ?>
            <div class="alert alert-warning">
                <h5><i class="fas fa-exclamation-triangle me-2"></i>Quiz Not Selected</h5>
                <p>Please select a quiz from the <a href="manage_quizzes.php">Manage Quizzes</a> page to manage questions.</p>
            </div>
        <?php else: ?>
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2>Manage Questions</h2>
                    <p class="text-muted mb-0">
                        Quiz: <strong><?php echo htmlspecialchars($quiz['title']); ?></strong> | 
                        Course: <strong><?php echo htmlspecialchars($quiz['course_code']); ?></strong>
                    </p>
                </div>
                <a href="manage_quizzes.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left me-2"></i>Back to Quizzes
                </a>
            </div>

            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-danger"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
            <?php endif; ?>

            <!-- Add Question Form -->
            <div class="card mb-4">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="fas fa-plus-circle me-2"></i>Add New Question</h5>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="row">
                            <div class="col-md-8">
                                <div class="mb-3">
                                    <label for="question_text" class="form-label">Question Text</label>
                                    <textarea class="form-control" id="question_text" name="question_text" rows="3" required></textarea>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="mb-3">
                                    <label for="question_type" class="form-label">Question Type</label>
                                    <select class="form-select" id="question_type" name="question_type" required>
                                        <option value="multiple_choice">Multiple Choice</option>
                                        <option value="true_false">True/False</option>
                                        <option value="short_answer">Short Answer</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <div class="mb-3">
                                    <label for="points" class="form-label">Points</label>
                                    <input type="number" class="form-control" id="points" name="points" value="1" min="1" required>
                                </div>
                            </div>
                        </div>

                        <!-- Options for multiple choice/true false -->
                        <div id="options-section" style="display: none;">
                            <h6 class="mb-3">Options</h6>
                            <div id="options-container">
                                <div class="option-row mb-2">
                                    <div class="input-group">
                                        <span class="input-group-text">
                                            <input type="checkbox" name="correct_options[]" value="0" class="form-check-input">
                                        </span>
                                        <input type="text" name="options[]" class="form-control" placeholder="Option text">
                                        <button type="button" class="btn btn-danger remove-option">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <button type="button" id="add-option" class="btn btn-sm btn-outline-primary">
                                <i class="fas fa-plus me-1"></i>Add Option
                            </button>
                        </div>

                        <button type="submit" class="btn btn-primary mt-3">
                            <i class="fas fa-save me-2"></i>Add Question
                        </button>
                    </form>
                </div>
            </div>

            <!-- Questions List -->
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">
                        <i class="fas fa-list me-2"></i>Questions (<?php echo count($questions); ?>)
                        <span class="badge bg-light text-dark ms-2">Total Points: <?php echo array_sum(array_column($questions, 'points')); ?></span>
                    </h5>
                </div>
                <div class="card-body">
                    <?php if ($questions): ?>
                        <div class="list-group">
                            <?php foreach ($questions as $index => $question): ?>
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div class="flex-grow-1">
                                        <h6 class="mb-1">
                                            <span class="badge bg-secondary me-2">#<?php echo $index + 1; ?></span>
                                            <?php
                                            // Decrypt the question text for preview
                                            $encryption_key = 'your-32-char-secret-key-123456789012';
                                            $data = base64_decode($question['question_text']);
                                            if ($data !== false && strpos($data, '::') !== false) {
                                                list($iv, $encrypted_data) = explode('::', $data, 2);
                                                $decrypted = openssl_decrypt($encrypted_data, 'AES-256-CBC', $encryption_key, 0, $iv);
                                                echo htmlspecialchars($decrypted);
                                            } else {
                                                echo '<span class="text-danger">[Unable to decrypt question]</span>';
                                            }
                                            ?>
                                        </h6>
                                        <div class="text-muted small">
                                            Type: <span class="badge bg-info"><?php echo ucfirst(str_replace('_', ' ', $question['question_type'])); ?></span>
                                            Points: <span class="badge bg-warning"><?php echo $question['points']; ?></span>
                                            Options: <span class="badge bg-secondary"><?php echo $question['option_count']; ?></span>
                                        </div>
                                    </div>
                                    <div class="btn-group">
                                        <a href="edit_question.php?id=<?php echo $question['id']; ?>" class="btn btn-sm btn-warning">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="manage_questions.php?quiz_id=<?php echo $quiz_id; ?>&action=delete&id=<?php echo $question['id']; ?>" 
                                        class="btn btn-sm btn-danger" 
                                        onclick="return confirm('Are you sure you want to delete this question?')">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-question-circle fa-3x text-muted mb-3"></i>
                            <h5>No questions yet</h5>
                            <p class="text-muted">Add your first question using the form above.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script>
    // Show/hide options based on question type
    document.getElementById('question_type').addEventListener('change', function() {
        const optionsSection = document.getElementById('options-section');
        if (this.value === 'short_answer') {
            optionsSection.style.display = 'none';
        } else {
            optionsSection.style.display = 'block';
        }
    });

    // Add option row
    document.getElementById('add-option').addEventListener('click', function() {
        const container = document.getElementById('options-container');
        const index = container.children.length;
        const optionRow = document.createElement('div');
        optionRow.className = 'option-row mb-2';
        optionRow.innerHTML = `
            <div class="input-group">
                <span class="input-group-text">
                    <input type="checkbox" name="correct_options[]" value="${index}" class="form-check-input">
                </span>
                <input type="text" name="options[]" class="form-control" placeholder="Option text">
                <button type="button" class="btn btn-danger remove-option">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        `;
        container.appendChild(optionRow);
    });

    // Remove option row
    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('remove-option')) {
            e.target.closest('.option-row').remove();
        }
    });
    </script>

    <?php require_once '../includes/footer.php'; ?>