<?php
require_once '../includes/header.php';

// 1. Basic Access Control
if ($_SESSION['role'] !== 'student') {
    echo '<script>window.location.href = "../login.php";</script>';
    exit;
}

$student_id = $_SESSION['user_id'];
$quiz_id = isset($_GET['quiz_id']) ? intval($_GET['quiz_id']) : 0;
date_default_timezone_set('Asia/Kuala_Lumpur'); 

// ---------------------------------------------------------
// CONFIGURATION & HELPER FUNCTION
// ---------------------------------------------------------
$encryption_key = 'your-32-char-secret-key-123456789012'; // Must match admin/lecturer side

function decryptData($data, $key) {
    if (empty($data)) return $data;
    
    // Check if looks like base64
    $decoded = base64_decode($data);
    if ($decoded !== false && strpos($decoded, '::') !== false) {
        list($iv, $encrypted_data) = explode('::', $decoded, 2);
        $decrypted = openssl_decrypt($encrypted_data, 'AES-256-CBC', $key, 0, $iv);
        return $decrypted !== false ? $decrypted : $data; // Return original if fail
    }
    return $data; // Return original if not encrypted
}

// 2. Fetch Quiz Details
$quiz = null;
if ($quiz_id) {
    $stmt = $mysqli->prepare("
        SELECT q.*, c.course_code, c.course_name 
        FROM quizzes q 
        JOIN courses c ON q.course_id = c.id 
        JOIN enrollments e ON c.id = e.course_id 
        WHERE q.id = ? AND e.student_id = ? 
        AND q.available_from <= NOW() AND q.available_to >= NOW()
    ");
    $stmt->bind_param("ii", $quiz_id, $student_id);
    $stmt->execute();
    $quiz = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

if (!$quiz) {
    $_SESSION['error'] = 'Quiz not found or not available';
    header('Location: index.php');
    exit;
}

// 3. Check/Create Attempt
$check_attempt = $mysqli->prepare("SELECT id FROM quiz_attempts WHERE quiz_id = ? AND student_id = ? AND completed_at IS NOT NULL");
$check_attempt->bind_param("ii", $quiz_id, $student_id);
$check_attempt->execute();
if ($check_attempt->get_result()->fetch_assoc()) {
    $_SESSION['error'] = 'You have already completed this quiz';
    header('Location: index.php');
    exit;
}
$check_attempt->close();

$active_attempt = $mysqli->prepare("SELECT id, started_at FROM quiz_attempts WHERE quiz_id = ? AND student_id = ? AND completed_at IS NULL");
$active_attempt->bind_param("ii", $quiz_id, $student_id);
$active_attempt->execute();
$attempt = $active_attempt->get_result()->fetch_assoc();
$active_attempt->close();

if (!$attempt) {
    $now_local = date('Y-m-d H:i:s');
    $stmt = $mysqli->prepare("INSERT INTO quiz_attempts (student_id, quiz_id, started_at) VALUES (?, ?, ?)");
    $stmt->bind_param("iis", $student_id, $quiz_id, $now_local);
    $stmt->execute();
    $attempt_id = $mysqli->insert_id;
    $stmt->close();
} else {
    $attempt_id = $attempt['id'];
}

// 4. Fetch Questions (With Decryption)
$questions = [];
$questions_stmt = $mysqli->prepare("SELECT q.* FROM questions q WHERE q.quiz_id = ? ORDER BY q.id ASC");
$questions_stmt->bind_param("i", $quiz_id);
$questions_stmt->execute();
$questions_result = $questions_stmt->get_result();

while ($question = $questions_result->fetch_assoc()) {
    
    // --- DECRYPT QUESTION TEXT ---
    $question['question_text'] = decryptData($question['question_text'], $encryption_key);

    // Get Options
    $options_stmt = $mysqli->prepare("SELECT id, option_text FROM options WHERE question_id = ? ORDER BY id ASC");
    $options_stmt->bind_param("i", $question['id']);
    $options_stmt->execute();
    $raw_options = $options_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $options_stmt->close();
    
    // --- DECRYPT OPTION TEXT ---
    foreach ($raw_options as &$opt) {
        $opt['option_text'] = decryptData($opt['option_text'], $encryption_key);
    }
    $question['options'] = $raw_options;
    
    // Get Existing Answer
    $answer_stmt = $mysqli->prepare("SELECT option_id, answer_text FROM student_answers WHERE attempt_id = ? AND question_id = ?");
    $answer_stmt->bind_param("ii", $attempt_id, $question['id']);
    $answer_stmt->execute();
    $question['student_answer'] = $answer_stmt->get_result()->fetch_assoc();
    $answer_stmt->close();
    
    $questions[] = $question;
}
$questions_stmt->close();
$questions_json = json_encode($questions);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Take Quiz - <?php echo htmlspecialchars($quiz['title']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .quiz-container { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); min-height: 100vh; padding: 20px; }
        .quiz-card { background: white; border-radius: 15px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); }
        .quiz-header { background: linear-gradient(45deg, #2c3e50, #34495e); color: white; padding: 25px; }
        .nav-btn { width: 40px; height: 40px; margin: 2px; border: 1px solid #ddd; text-align: center; line-height: 38px; display: inline-block; text-decoration: none; color: #333; border-radius: 4px; }
        .nav-btn.current { background-color: #007bff; color: white; border-color: #007bff; }
        .nav-btn.answered { background-color: #28a745; color: white; border-color: #28a745; }
        .option-card { padding: 15px; border: 1px solid #ddd; border-radius: 8px; margin-bottom: 10px; cursor: pointer; transition: 0.2s; }
        .option-card:hover { background-color: #f8f9fa; }
        .option-card.selected { background-color: #e3f2fd; border-color: #007bff; }
        .save-indicator { position: fixed; top: 20px; right: 20px; background: #28a745; color: white; padding: 10px 20px; border-radius: 25px; opacity: 0; transition: 0.3s; z-index: 1055; }
        .save-indicator.show { opacity: 1; }
    </style>
</head>
<body>
    <div class="quiz-container">
        <div class="container">
            <div class="quiz-card">
                <div class="quiz-header">
                    <div class="row align-items-center">
                        <div class="col-8">
                            <h3><?php echo htmlspecialchars($quiz['title']); ?></h3>
                            <small><?php echo htmlspecialchars($quiz['course_code']); ?></small>
                        </div>
                        <div class="col-4 text-end">
                             <div id="quizTimer" class="h2 mb-0"></div>
                             <small>Time Remaining</small>
                        </div>
                    </div>
                    <div class="progress mt-3" style="height: 5px;">
                        <div id="progressBar" class="progress-bar" style="width: 0%"></div>
                    </div>
                </div>

                <div class="row g-0">
                    <div class="col-md-3 border-end p-3">
                        <h5>Questions</h5>
                        <div id="questionNav" class="d-flex flex-wrap"></div>
                        <hr>
                        <button id="submitQuizBtn" class="btn btn-warning w-100">Submit Quiz</button>
                    </div>

                    <div class="col-md-9 p-4">
                        <div id="questionContent"></div>
                        
                        <div class="d-flex justify-content-between mt-4">
                            <button id="prevBtn" class="btn btn-secondary">Previous</button>
                            <button id="saveBtn" class="btn btn-success">Save Answer</button>
                            <button id="nextBtn" class="btn btn-primary">Next</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div id="saveIndicator" class="save-indicator"><i class="fas fa-check"></i> Saved</div>

    <div class="modal fade" id="submitModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">Submit Quiz?</h5></div>
                <div class="modal-body">Are you sure? You cannot change answers after submitting.</div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="confirmSubmit">Yes, Submit</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="violationWarningModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-warning">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title"><i class="fas fa-exclamation-triangle"></i> Warning: Tab Switching Detected</h5>
                </div>
                <div class="modal-body">
                    <p class="fw-bold">You are not allowed to switch tabs or minimize the browser during the quiz.</p>
                    <p>This is your <strong>1st warning</strong>. If you switch tabs again, your quiz will be <strong>automatically submitted</strong>.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">I Understand</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="violationSubmitModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-danger">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="fas fa-ban"></i> Quiz Terminated</h5>
                </div>
                <div class="modal-body">
                    <p class="fw-bold text-danger">Multiple tab switching attempts detected.</p>
                    <p>As per the exam rules, your quiz is now being automatically submitted.</p>
                    <p class="text-muted"><small>Please wait while we save your results...</small></p>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Data & State
        const questions = <?php echo $questions_json; ?>;
        const attemptId = <?php echo $attempt_id; ?>;
        const timeLimitMinutes = <?php echo $quiz['time_limit']; ?>;
        let currentIndex = 0;
        let autoSaveTimeout;

        // --- NEW: PROCTORING VARIABLES ---
        let violationCount = 0;
        const maxViolations = 2; // 1 = Warn, 2 = Submit

        // Init
        document.addEventListener('DOMContentLoaded', () => {
            renderNav();
            loadQuestion(0);
            updateProgress();
            if(timeLimitMinutes > 0) startTimer();
            
            // Event Listeners
            document.getElementById('prevBtn').addEventListener('click', () => loadQuestion(currentIndex - 1));
            document.getElementById('nextBtn').addEventListener('click', () => loadQuestion(currentIndex + 1));
            document.getElementById('saveBtn').addEventListener('click', manualSave);
            document.getElementById('submitQuizBtn').addEventListener('click', () => new bootstrap.Modal(document.getElementById('submitModal')).show());
            document.getElementById('confirmSubmit').addEventListener('click', submitQuizFinal);

            // --- NEW: PROCTORING LISTENER ---
            document.addEventListener("visibilitychange", handleVisibilityChange);
        });

        // --- NEW: PROCTORING LOGIC ---
        function handleVisibilityChange() {
            // Check if document is hidden (user switched tab or minimized)
            if (document.hidden) {
                violationCount++;
                
                if (violationCount === 1) {
                    // 1st Violation: Show Warning
                    const warningModal = new bootstrap.Modal(document.getElementById('violationWarningModal'));
                    warningModal.show();
                } else if (violationCount >= maxViolations) {
                    // 2nd Violation: Force Submit
                    // Remove listener to prevent multiple triggers
                    document.removeEventListener("visibilitychange", handleVisibilityChange);
                    
                    // Close any existing modals
                    document.querySelectorAll('.modal').forEach(modal => {
                        const bsModal = bootstrap.Modal.getInstance(modal);
                        if (bsModal) bsModal.hide();
                    });

                    // Show Termination Modal
                    const violationModal = new bootstrap.Modal(document.getElementById('violationSubmitModal'));
                    violationModal.show();

                    // Submit after 2 seconds
                    setTimeout(() => {
                        submitQuizFinal(true); // pass true to indicate forced
                    }, 2000);
                }
            }
        }

        function renderNav() {
            const container = document.getElementById('questionNav');
            container.innerHTML = '';
            questions.forEach((q, idx) => {
                const btn = document.createElement('a');
                btn.className = `nav-btn ${idx === currentIndex ? 'current' : ''}`;
                if (q.student_answer && (q.student_answer.option_id || q.student_answer.answer_text)) {
                    btn.classList.add('answered');
                }
                btn.innerText = idx + 1;
                btn.href = '#';
                btn.onclick = (e) => { e.preventDefault(); loadQuestion(idx); };
                container.appendChild(btn);
            });
        }

        function loadQuestion(index) {
            if (index < 0 || index >= questions.length) return;
            currentIndex = index;
            
            document.getElementById('prevBtn').disabled = (index === 0);
            document.getElementById('nextBtn').disabled = (index === questions.length - 1);
            
            document.querySelectorAll('.nav-btn').forEach((b, i) => {
                b.classList.toggle('current', i === index);
            });

            const q = questions[index];
            let html = `<h5>Question ${index + 1} (${formatType(q.question_type)})</h5>
                        <div class="my-3 fs-5">${q.question_text}</div>`;

            if (q.question_type === 'multiple_choice' || q.question_type === 'true_false') {
                q.options.forEach(opt => {
                    const isSelected = q.student_answer?.option_id == opt.id ? 'selected' : '';
                    const isChecked = q.student_answer?.option_id == opt.id ? 'checked' : '';
                    html += `
                        <div class="option-card ${isSelected}" onclick="selectOption(this, ${opt.id})">
                            <input type="radio" name="q_${q.id}" value="${opt.id}" ${isChecked} style="pointer-events:none;">
                            <span class="ms-2">${opt.option_text}</span>
                        </div>`;
                });
            } else {
                const textVal = q.student_answer?.answer_text || '';
                html += `<textarea class="form-control" rows="4" oninput="debounceSave(this.value)">${textVal}</textarea>`;
            }
            
            document.getElementById('questionContent').innerHTML = html;
        }

        function formatType(type) {
            if(type === 'multiple_choice') return 'Multiple Choice';
            if(type === 'true_false') return 'True/False';
            return 'Short Answer';
        }

        window.selectOption = function(card, optionId) {
            document.querySelectorAll('.option-card').forEach(c => c.classList.remove('selected'));
            document.querySelectorAll('input[type=radio]').forEach(r => r.checked = false);
            card.classList.add('selected');
            card.querySelector('input').checked = true;
            saveData(optionId, null);
        };

        window.debounceSave = function(text) {
            clearTimeout(autoSaveTimeout);
            autoSaveTimeout = setTimeout(() => {
                saveData(null, text);
            }, 1000);
        };

        function manualSave() {
            const q = questions[currentIndex];
            if (q.question_type === 'short_answer') {
                const text = document.querySelector('textarea').value;
                saveData(null, text);
            } else {
                const selected = document.querySelector('input[type=radio]:checked');
                if (selected) saveData(selected.value, null);
            }
        }

        function saveData(optionId, answerText) {
            const q = questions[currentIndex];
            const formData = new FormData();
            formData.append('action', 'save_answer');
            formData.append('attempt_id', attemptId);
            formData.append('question_id', q.id);
            if(optionId) formData.append('option_id', optionId);
            if(answerText !== null) formData.append('answer_text', answerText);

            fetch('save_answer.php', { method: 'POST', body: formData })
                .then(r => r.json())
                .then(data => {
                    if(data.success) {
                        q.student_answer = { option_id: optionId, answer_text: answerText };
                        renderNav();
                        updateProgress();
                        const ind = document.getElementById('saveIndicator');
                        ind.classList.add('show');
                        setTimeout(() => ind.classList.remove('show'), 1500);
                    }
                })
                .catch(err => console.error(err));
        }

        function submitQuizFinal(isForced = false) {
            const btn = document.getElementById('confirmSubmit');
            if(btn) {
                btn.disabled = true;
                btn.innerText = "Submitting...";
            }

            const formData = new FormData();
            formData.append('action', 'submit_quiz');
            formData.append('attempt_id', attemptId);
            if (isForced) {
                formData.append('forced_submit', '1'); // Optional: Log that this was forced
            }

            fetch('save_answer.php', { method: 'POST', body: formData })
                .then(r => r.json())
                .then(data => {
                    if(data.success) {
                        window.location.href = data.redirect;
                    } else {
                        // Even if error, if forced, try to redirect
                        if (isForced) {
                            window.location.href = 'index.php'; 
                        } else {
                            alert(data.message);
                            if(btn) btn.disabled = false;
                        }
                    }
                })
                .catch(err => {
                    if (isForced) {
                        window.location.href = 'index.php'; 
                    } else {
                        alert('Network error during submission.');
                        if(btn) btn.disabled = false;
                    }
                });
        }

        function updateProgress() {
            const answered = questions.filter(q => q.student_answer && (q.student_answer.option_id || q.student_answer.answer_text)).length;
            const pct = (answered / questions.length) * 100;
            document.getElementById('progressBar').style.width = pct + '%';
        }

        function startTimer() {
            let seconds = timeLimitMinutes * 60;
            const el = document.getElementById('quizTimer');
            
            const timer = setInterval(() => {
                seconds--;
                const m = Math.floor(seconds / 60);
                const s = seconds % 60;
                el.innerText = `${m}:${s < 10 ? '0'+s : s}`;
                
                if(seconds <= 0) {
                    clearInterval(timer);
                    alert("Time is up! Submitting quiz.");
                    submitQuizFinal();
                }
            }, 1000);
        }
    </script>
</body>
</html>