<?php
require_once '../includes/header.php';

// Verify admin role
if ($_SESSION['role'] !== 'lecturer') {
    echo '<script>alert("Access denied: You do not have permission to access this page."); window.location.href = "../login.php";</script>';
    exit;
}

$lecturer_id = $_SESSION['user_id'];
$question_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$encryption_key = 'your-32-char-secret-key-123456789012'; // Defined once for consistency

// ---------------------------------------------------------
// HELPER FUNCTIONS FOR ENCRYPTION
// ---------------------------------------------------------
function encryptData($data, $key) {
    $iv_length = openssl_cipher_iv_length('AES-256-CBC');
    $iv = openssl_random_pseudo_bytes($iv_length);
    $encrypted = openssl_encrypt($data, 'AES-256-CBC', $key, 0, $iv);
    return base64_encode($iv . '::' . $encrypted);
}

function decryptData($data, $key) {
    $decoded = base64_decode($data);
    if ($decoded !== false && strpos($decoded, '::') !== false) {
        list($iv, $encrypted_data) = explode('::', $decoded, 2);
        $decrypted = openssl_decrypt($encrypted_data, 'AES-256-CBC', $key, 0, $iv);
        return $decrypted !== false ? $decrypted : '[Decryption Failed]';
    }
    return $data; // Return original if it wasn't encrypted (backward compatibility)
}

// Get question details and verify ownership
$question = null;
$quiz = null;
$options = [];

if ($question_id) {
    // Get question with quiz verification
    $stmt = $mysqli->prepare("
        SELECT q.*, qz.title as quiz_title, qz.course_id, qz.lecturer_id, 
               c.course_code, c.course_name
        FROM questions q 
        JOIN quizzes qz ON q.quiz_id = qz.id 
        JOIN courses c ON qz.course_id = c.id 
        WHERE q.id = ? AND qz.lecturer_id = ?
    ");
    $stmt->bind_param("ii", $question_id, $lecturer_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $question = $result->fetch_assoc();
    $stmt->close();

    if ($question) {
        // Decrypt the question text
        $question['question_text'] = decryptData($question['question_text'], $encryption_key);

        $quiz_id = $question['quiz_id'];
        $quiz = [
            'id' => $quiz_id,
            'title' => $question['quiz_title'],
            'course_code' => $question['course_code'],
            'course_name' => $question['course_name']
        ];

        // Get existing options
        $options_stmt = $mysqli->prepare("SELECT * FROM options WHERE question_id = ? ORDER BY id ASC");
        $options_stmt->bind_param("i", $question_id);
        $options_stmt->execute();
        $temp_options = $options_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $options_stmt->close();

        // DECRYPT OPTIONS HERE (For Form and Preview)
        foreach ($temp_options as $opt) {
            $opt['option_text'] = decryptData($opt['option_text'], $encryption_key);
            $options[] = $opt;
        }
    }
}

// ---------------------------------------------------------
// FORM SUBMISSION LOGIC
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] == 'POST' && $question) {
    $question_text = trim($_POST['question_text']);
    
    // Encrypt the question text
    $encrypted_question_text = encryptData($question_text, $encryption_key);
    
    $question_type = $_POST['question_type'];
    $points = intval($_POST['points']);
    
    // Arrays from form
    $new_options_text = $_POST['options'] ?? [];
    $correct_options = $_POST['correct_options'] ?? [];
    $submitted_existing_ids = $_POST['existing_option_ids'] ?? [];

    if (!empty($question_text)) {
        // 1. Update main question data
        $stmt = $mysqli->prepare("UPDATE questions SET question_text = ?, question_type = ?, points = ? WHERE id = ?");
        $stmt->bind_param("ssii", $encrypted_question_text, $question_type, $points, $question_id);
        
        if ($stmt->execute()) {
            
            // 2. Delete options that were removed in the UI
            $db_ids_stmt = $mysqli->prepare("SELECT id FROM options WHERE question_id = ?");
            $db_ids_stmt->bind_param("i", $question_id);
            $db_ids_stmt->execute();
            $result = $db_ids_stmt->get_result();
            $existing_db_ids = [];
            while ($row = $result->fetch_assoc()) {
                $existing_db_ids[] = $row['id'];
            }
            $db_ids_stmt->close();

            $ids_to_delete = array_diff($existing_db_ids, $submitted_existing_ids);

            if (!empty($ids_to_delete)) {
                $types = str_repeat('i', count($ids_to_delete));
                $placeholders = implode(',', array_fill(0, count($ids_to_delete), '?'));
                $delete_stmt = $mysqli->prepare("DELETE FROM options WHERE id IN ($placeholders)");
                $delete_stmt->bind_param($types, ...array_values($ids_to_delete));
                $delete_stmt->execute();
                $delete_stmt->close();
            }

            // 3. Handle Updates and Inserts
            if (in_array($question_type, ['multiple_choice', 'true_false'])) {
                
                // A. Update Existing Options
                foreach ($submitted_existing_ids as $index => $option_id) {
                    if (isset($new_options_text[$index]) && !empty(trim($new_options_text[$index]))) {
                        // ENCRYPT OPTION TEXT
                        $encrypted_option = encryptData($new_options_text[$index], $encryption_key);
                        
                        $is_correct = in_array($option_id, $correct_options) ? 1 : 0;
                        $update_stmt = $mysqli->prepare("UPDATE options SET option_text = ?, is_correct = ? WHERE id = ?");
                        $update_stmt->bind_param("sii", $encrypted_option, $is_correct, $option_id);
                        $update_stmt->execute();
                        $update_stmt->close();
                    }
                }

                // B. Insert New Options
                $start_index = count($submitted_existing_ids);
                $new_item_counter = 0; 
                for ($i = $start_index; $i < count($new_options_text); $i++) {
                    if (!empty(trim($new_options_text[$i]))) {
                        // ENCRYPT OPTION TEXT
                        $encrypted_option = encryptData($new_options_text[$i], $encryption_key);

                        $key_val = $_POST['new_option_keys'][$new_item_counter] ?? ('new_' . $new_item_counter);
                        $is_correct = in_array($key_val, $correct_options) ? 1 : 0;

                        $insert_stmt = $mysqli->prepare("INSERT INTO options (question_id, option_text, is_correct) VALUES (?, ?, ?)");
                        $insert_stmt->bind_param("isi", $question_id, $encrypted_option, $is_correct);
                        $insert_stmt->execute();
                        $insert_stmt->close();
                    }
                    $new_item_counter++;
                }

            } else {
                // Short answer: remove all options
                $delete_all_stmt = $mysqli->prepare("DELETE FROM options WHERE question_id = ?");
                $delete_all_stmt->bind_param("i", $question_id);
                $delete_all_stmt->execute();
                $delete_all_stmt->close();
            }
            
            $_SESSION['success'] = 'Question updated successfully';
            header("Location: manage_questions.php?quiz_id=" . $question['quiz_id']);
            exit;
        } else {
            $_SESSION['error'] = 'Failed to update question';
        }
        $stmt->close();
    } else {
        $_SESSION['error'] = 'Question text cannot be empty';
    }
}
// ---------------------------------------------------------
// END FORM SUBMISSION LOGIC
// ---------------------------------------------------------

if (!$question) {
    $_SESSION['error'] = 'Question not found or access denied';
    header('Location: manage_questions.php');
    exit;
}
?>

<div class="col-md-3 sidebar py-3">
    <ul class="nav flex-column">
        <li class="nav-item"><a class="nav-link" href="index.php"><i class="fas fa-tachometer-alt me-2"></i>Dashboard</a></li>
        <li class="nav-item"><a class="nav-link" href="create_quiz.php"><i class="fas fa-plus-circle me-2"></i>Create Quiz</a></li>
        <li class="nav-item"><a class="nav-link" href="manage_quizzes.php"><i class="fas fa-tasks me-2"></i>Manage Quizzes</a></li>
        <li class="nav-item"><a class="nav-link active" href="manage_questions.php"><i class="fas fa-question-circle me-2"></i>Manage Questions</a></li>
        <li class="nav-item"><a class="nav-link" href="view_results.php"><i class="fas fa-chart-bar me-2"></i>View Results</a></li>
        <li class="nav-item"><a class="nav-link" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
    </ul>
</div>

<div class="col-md-9 py-3">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2>Edit Question</h2>
            <p class="text-muted mb-0">Quiz: <strong><?php echo htmlspecialchars($quiz['title']); ?></strong> | Course: <strong><?php echo htmlspecialchars($quiz['course_code']); ?></strong></p>
        </div>
        <a href="manage_questions.php?quiz_id=<?php echo $quiz_id; ?>" class="btn btn-secondary">
            <i class="fas fa-arrow-left me-2"></i>Back to Questions
        </a>
    </div>

    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i><?php echo $_SESSION['success']; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle me-2"></i><?php echo $_SESSION['error']; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <div class="card">
        <div class="card-header bg-warning text-dark">
            <h5 class="mb-0"><i class="fas fa-edit me-2"></i>Edit Question</h5>
        </div>
        <div class="card-body">
            <form method="POST">
                <div class="row">
                    <div class="col-md-8">
                        <div class="mb-3">
                            <label for="question_text" class="form-label">Question Text</label>
                            <textarea class="form-control" id="question_text" name="question_text" rows="3" required><?php echo htmlspecialchars($question['question_text']); ?></textarea>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="mb-3">
                            <label for="question_type" class="form-label">Question Type</label>
                            <select class="form-select" id="question_type" name="question_type" required>
                                <option value="multiple_choice" <?php echo $question['question_type'] === 'multiple_choice' ? 'selected' : ''; ?>>Multiple Choice</option>
                                <option value="true_false" <?php echo $question['question_type'] === 'true_false' ? 'selected' : ''; ?>>True/False</option>
                                <option value="short_answer" <?php echo $question['question_type'] === 'short_answer' ? 'selected' : ''; ?>>Short Answer</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="mb-3">
                            <label for="points" class="form-label">Points</label>
                            <input type="number" class="form-control" id="points" name="points" value="<?php echo $question['points']; ?>" min="1" required>
                        </div>
                    </div>
                </div>

                <div id="options-section" style="<?php echo in_array($question['question_type'], ['multiple_choice', 'true_false']) ? 'display: block;' : 'display: none;'; ?>">
                    <h6 class="mb-3">Options <small class="text-muted">(Check the correct answers)</small></h6>
                    <div id="options-container">
                        <?php if (in_array($question['question_type'], ['multiple_choice', 'true_false'])): ?>
                            <?php foreach ($options as $index => $option): ?>
                                <div class="option-row mb-2">
                                    <div class="input-group">
                                        <span class="input-group-text">
                                            <input type="checkbox" name="correct_options[]" value="<?php echo $option['id']; ?>" class="form-check-input" <?php echo $option['is_correct'] ? 'checked' : ''; ?>>
                                        </span>
                                        <input type="hidden" name="existing_option_ids[]" value="<?php echo $option['id']; ?>">
                                        <input type="text" name="options[]" class="form-control" value="<?php echo htmlspecialchars($option['option_text']); ?>" placeholder="Option text">
                                        <button type="button" class="btn btn-danger remove-option"><i class="fas fa-times"></i></button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    
                    <button type="button" id="add-option" class="btn btn-sm btn-outline-primary">
                        <i class="fas fa-plus me-1"></i>Add Option
                    </button>
                </div>

                <div class="mt-4">
                    <button type="submit" class="btn btn-warning"><i class="fas fa-save me-2"></i>Update Question</button>
                    <a href="manage_questions.php?quiz_id=<?php echo $quiz_id; ?>" class="btn btn-secondary"><i class="fas fa-times me-2"></i>Cancel</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card mt-4">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0"><i class="fas fa-eye me-2"></i>Question Preview</h5>
        </div>
        <div class="card-body">
            <div class="preview-container">
                <h6 class="text-muted mb-3">How this question will appear to students:</h6>
                <div class="border rounded p-4 bg-light">
                    <h5 class="mb-3" id="preview-question-text"><?php echo htmlspecialchars($question['question_text']); ?></h5>
                    <div id="preview-options">
                        <?php if (in_array($question['question_type'], ['multiple_choice', 'true_false'])): ?>
                            <?php foreach ($options as $option): ?>
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="radio" disabled>
                                    <label class="form-check-label">
                                        <?php echo htmlspecialchars($option['option_text']); ?>
                                        <?php if ($option['is_correct']): ?>
                                            <span class="badge bg-success ms-2">Correct</span>
                                        <?php endif; ?>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Show/hide options
document.getElementById('question_type').addEventListener('change', function() {
    const optionsSection = document.getElementById('options-section');
    optionsSection.style.display = (this.value === 'short_answer') ? 'none' : 'block';
    updatePreview();
});

// Global counter for new options
let newOptionCounter = 0;

document.getElementById('add-option').addEventListener('click', function() {
    const container = document.getElementById('options-container');
    const optionRow = document.createElement('div');
    const uniqueKey = 'new_' + newOptionCounter;
    
    optionRow.className = 'option-row mb-2';
    optionRow.innerHTML = `
        <div class="input-group">
            <span class="input-group-text">
                <input type="checkbox" name="correct_options[]" value="${uniqueKey}" class="form-check-input">
            </span>
            <input type="hidden" name="new_option_keys[]" value="${uniqueKey}">
            <input type="text" name="options[]" class="form-control" placeholder="New option text">
            <button type="button" class="btn btn-danger remove-option">
                <i class="fas fa-times"></i>
            </button>
        </div>
    `;
    container.appendChild(optionRow);
    newOptionCounter++;
});

// Remove option row
document.addEventListener('click', function(e) {
    if (e.target.closest('.remove-option')) {
        e.target.closest('.option-row').remove();
    }
});

function updatePreview() {
    document.getElementById('preview-question-text').textContent = document.getElementById('question_text').value;
    const type = document.getElementById('question_type').value;
    const previewOptions = document.getElementById('preview-options');
    
    if (type === 'short_answer') {
        previewOptions.innerHTML = '<div class="mb-3"><textarea class="form-control" rows="3" disabled placeholder="Student answer..."></textarea></div>';
    } else {
        previewOptions.innerHTML = '<div class="text-muted"><i class="fas fa-sync me-1"></i>Options will update on save.</div>';
    }
}

document.getElementById('question_text').addEventListener('input', updatePreview);
</script>

<style>
.option-row .input-group-text { background-color: #f8f9fa; border-right: none; }
.option-row .form-control { border-left: none; }
.option-row .remove-option { border-left: none; }
.card { border: none; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
</style>

<?php require_once '../includes/footer.php'; ?>