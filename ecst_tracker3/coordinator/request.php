<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('coordinator');
ensure_notification_field();

$message = '';
$error = '';

// Handle AJAX request for filtering students by course
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET['fetch_students'])) {
    header('Content-Type: application/json');
    $courseId = intval($_GET['course_id'] ?? 0);
    
    if ($courseId === 0) {
        echo json_encode(['students' => []]);
        exit;
    }
    
    // Get all curriculums for this course, then get students for those curriculums
    $stmt = db()->prepare(
        'SELECT s.id, s.student_no, s.name, s.section, s.curriculum_id, cur.name AS curriculum_name
         FROM students s
         INNER JOIN curriculums cur ON s.curriculum_id = cur.id
         WHERE cur.course_id = ?
         ORDER BY s.name'
    );
    $stmt->execute([$courseId]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['students' => $students]);
    exit;
}

// Handle AJAX request for fetching assessment types by course
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET['fetch_assessments'])) {
    header('Content-Type: application/json');
    $courseId = intval($_GET['course_id'] ?? 0);
    
    if ($courseId === 0) {
        echo json_encode(['assessments' => []]);
        exit;
    }
    
    // Get all assessment types for this course
    $stmt = db()->prepare(
        'SELECT id, assessment_name FROM course_assessments WHERE course_id = ? ORDER BY assessment_name'
    );
    $stmt->execute([$courseId]);
    $assessments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['assessments' => $assessments]);
    exit;
}

$courses = db()->query('SELECT id, name FROM courses ORDER BY name')->fetchAll();
$focalsStmt = db()->prepare('SELECT u.id, u.full_name FROM users u JOIN roles r ON u.role_id = r.id WHERE r.name = ? ORDER BY u.full_name');
$focalsStmt->execute(['focal']);
$focals = $focalsStmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $studentIdsRaw = $_POST['student_ids'] ?? [];
    $courseId = intval($_POST['course_id'] ?? 0);
    $courseAssessmentId = intval($_POST['course_assessment_id'] ?? 0);
    $focalId = intval($_POST['focal_id'] ?? 0);
    $email = trim($_POST['email'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    
    // Convert comma-separated student IDs into integers and filter
    if (is_string($studentIdsRaw)) {
        $studentIds = array_filter(array_map('trim', explode(',', $studentIdsRaw)), 'strlen');
    } else {
        $studentIds = (array)$studentIdsRaw;
    }
    $studentIds = array_map('intval', $studentIds);
    $studentIds = array_filter($studentIds);

    if (!$email) {
        $error = 'Please enter an email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (empty($studentIds) || !$courseId || !$courseAssessmentId || !$focalId) {
        $error = 'Please select at least one student, course, assessment type, focal officer, and enter email.';
    } else {
        // Verify course, assessment type, and focal officer
        $verifyCourse = db()->prepare('SELECT COUNT(*) FROM courses WHERE id = ?');
        $verifyCourse->execute([$courseId]);
        $verifyAssessment = db()->prepare('SELECT COUNT(*) FROM course_assessments WHERE id = ? AND course_id = ?');
        $verifyAssessment->execute([$courseAssessmentId, $courseId]);
        $verifyFocal = db()->prepare('SELECT COUNT(*) FROM users u JOIN roles r ON u.role_id = r.id WHERE u.id = ? AND r.name = ?');
        $verifyFocal->execute([$focalId, 'focal']);

        if ($verifyCourse->fetchColumn() === '0' || $verifyAssessment->fetchColumn() === '0' || $verifyFocal->fetchColumn() === '0') {
            $error = 'Please provide valid request details and try again.';
        } else {
            // Verify all selected students exist and belong to the selected course
            $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
            $verifyStudents = db()->prepare(
                "SELECT s.id, s.curriculum_id
                 FROM students s
                 INNER JOIN curriculums cur ON s.curriculum_id = cur.id
                 WHERE s.id IN ($placeholders) AND cur.course_id = ?"
            );
            $verifyStudents->execute(array_merge($studentIds, [$courseId]));
            $selectedStudents = $verifyStudents->fetchAll(PDO::FETCH_ASSOC);

            if (count($selectedStudents) !== count($studentIds)) {
                $error = 'One or more selected students are not valid for this course.';
            } else {
                // Insert requests for all selected students using their curriculum IDs
                $insert = db()->prepare(
                    'INSERT INTO requests (student_id, coordinator_id, focal_id, curriculum_id, course_id, course_assessment_id, email, status, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $successCount = 0;
                
                foreach ($selectedStudents as $student) {
                    $insert->execute([
                        $student['id'], 
                        current_user()['id'], 
                        $focalId, 
                        $student['curriculum_id'], 
                        $courseId, 
                        $courseAssessmentId, 
                        $email,
                        'Pending', 
                        $notes
                    ]);
                    $successCount++;
                }
                
                $message = $successCount . ' request(s) submitted successfully.';
            }
        }
    }
}

render_head('Submit Request');
render_sidebar('request.php');
render_header('Submit Request', 'Create a new assessment request for a student.');
?>
<?php if ($message): ?><div class="alert"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<div class="card">
    <form method="post" id="requestForm">
        <div class="form-row">
            <label for="course_id">Course *</label>
            <select id="course_id" name="course_id" required>
                <option value="">Select course</option>
                <?php foreach ($courses as $course): ?>
                    <option value="<?= $course['id'] ?>" <?= intval($_POST['course_id'] ?? 0) === intval($course['id']) ? 'selected' : '' ?>><?= htmlspecialchars($course['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-row">
            <label for="course_assessment_id">Assessment Type *</label>
            <select id="course_assessment_id" name="course_assessment_id" required>
                <option value="">Select assessment type</option>
            </select>
        </div>

        <div class="form-row">
            <label>Students <span id="studentCount"></span></label>
            <div id="studentContainer">
                <p>Select a course and assessment type to display students</p>
            </div>
            <input type="hidden" id="hiddenStudentIds" name="student_ids" value="">
        </div>

        <div class="form-row">
            <label for="focal_id">Focal Officer *</label>
            <select id="focal_id" name="focal_id" required>
                <option value="">Select focal officer</option>
                <?php foreach ($focals as $focal): ?>
                    <option value="<?= $focal['id'] ?>" <?= intval($_POST['focal_id'] ?? 0) === intval($focal['id']) ? 'selected' : '' ?>><?= htmlspecialchars($focal['full_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-row">            <label for="email">Email *</label>
            <input id="email" type="email" name="email" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
        </div>

        <div class="form-row">            <label for="notes">Notes</label>
            <textarea id="notes" name="notes" rows="4"><?= htmlspecialchars($_POST['notes'] ?? '') ?></textarea>
        </div>

        <div class="form-actions">
            <button class="button primary" type="submit" id="submitBtn">Submit Requests</button>
        </div>
    </form>
</div>

<style>
.student-checkbox-item {
    display: flex;
    align-items: center;
    padding: 12px 10px;
    border-bottom: 1px solid #e0e0e0;
    background-color: #fff;
}
.student-checkbox-item:hover {
    background-color: #f5f5f5;
}
.student-checkbox-item:last-child {
    border-bottom: none;
}
.student-checkbox-item input[type="checkbox"] {
    margin: 0 12px 0 0;
    width: 18px;
    height: 18px;
    cursor: pointer;
    flex-shrink: 0;
}
.student-info {
    flex: 1;
    cursor: pointer;
}
.student-info label {
    display: block;
    margin: 0;
    font-weight: 500;
    cursor: pointer;
    color: #333;
}
.student-info small {
    display: block;
    color: #666;
    font-size: 0.85em;
    margin-top: 3px;
}
.select-all-item {
    padding: 12px 10px;
    border-bottom: 2px solid #0066cc;
    margin-bottom: 0;
    background-color: #e3f2fd;
    display: flex;
    align-items: center;
}
.select-all-item input[type="checkbox"] {
    margin: 0 12px 0 0;
    width: 18px;
    height: 18px;
    cursor: pointer;
    flex-shrink: 0;
}
.select-all-item label {
    font-weight: 600;
    cursor: pointer;
    margin: 0;
    color: #0066cc;
}
#studentContainer {
    border: 1px solid #ddd;
    border-radius: 4px;
    padding: 0;
    max-height: 400px;
    overflow-y: auto;
    background-color: #f9f9f9;
}
#studentContainer p {
    color: #666;
    text-align: center;
    padding: 30px 20px;
    margin: 0;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const courseSelect = document.getElementById('course_id');
    const assessmentSelect = document.getElementById('course_assessment_id');
    const studentContainer = document.getElementById('studentContainer');
    const studentCount = document.getElementById('studentCount');
    const hiddenStudentIds = document.getElementById('hiddenStudentIds');
    const requestForm = document.getElementById('requestForm');
    let currentStudents = [];

    // Fetch assessment types when course changes
    courseSelect.addEventListener('change', async function() {
        const courseId = this.value;
        
        // Reset assessment type dropdown
        assessmentSelect.innerHTML = '<option value="">Select assessment type</option>';
        studentContainer.innerHTML = '<p>Select a course and assessment type to display students</p>';
        studentCount.textContent = '';
        updateStudentIds();
        
        if (!courseId) {
            return;
        }

        try {
            const response = await fetch('?fetch_assessments=1&course_id=' + courseId);
            const data = await response.json();
            
            if (data.assessments.length === 0) {
                assessmentSelect.innerHTML = '<option value="">No assessment types available</option>';
            } else {
                data.assessments.forEach(assessment => {
                    const option = document.createElement('option');
                    option.value = assessment.id;
                    option.textContent = assessment.assessment_name;
                    assessmentSelect.appendChild(option);
                });
            }
        } catch (error) {
            console.error('Error fetching assessment types:', error);
            assessmentSelect.innerHTML = '<option value="">Error loading assessment types</option>';
        }
    });

    // Fetch students when assessment type changes
    assessmentSelect.addEventListener('change', async function() {
        const courseId = courseSelect.value;
        const assessmentId = this.value;
        
        if (!courseId || !assessmentId) {
            studentContainer.innerHTML = '<p>Select a course and assessment type to display students</p>';
            studentCount.textContent = '';
            updateStudentIds();
            return;
        }

        try {
            const response = await fetch('?fetch_students=1&course_id=' + courseId);
            const data = await response.json();
            currentStudents = data.students;
            renderStudents(currentStudents);
        } catch (error) {
            console.error('Error fetching students:', error);
            studentContainer.innerHTML = '<p style="color: #d32f2f;">Error loading students</p>';
        }
    });

    function renderStudents(students) {
        if (students.length === 0) {
            studentContainer.innerHTML = '<p>No students found for this course</p>';
            studentCount.textContent = '(0)';
            updateStudentIds();
            return;
        }

        let html = '<div class="select-all-item"><input type="checkbox" id="selectAllCheckbox"><label for="selectAllCheckbox">Select All Students</label></div>';
        
        students.forEach(student => {
            html += `<div class="student-checkbox-item">
                    <input type="checkbox" class="student-checkbox" value="${student.id}" data-student-id="${student.id}">
                    <div class="student-info" onclick="this.parentElement.querySelector('input[type=checkbox]').click()">
                        <label>${student.student_no} — ${student.name}</label>
                        <small>Section: ${student.section} | Curriculum: ${student.curriculum_name}</small>
                    </div>
                </div>`;
        });

        studentContainer.innerHTML = html;
        studentCount.textContent = '(' + students.length + ')';

        // Setup event listeners
        const selectAllCheckbox = document.getElementById('selectAllCheckbox');
        const studentCheckboxes = document.querySelectorAll('.student-checkbox');

        selectAllCheckbox.addEventListener('change', function() {
            studentCheckboxes.forEach(cb => cb.checked = this.checked);
            updateStudentIds();
        });

        studentCheckboxes.forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                const allChecked = Array.from(studentCheckboxes).every(cb => cb.checked);
                const someChecked = Array.from(studentCheckboxes).some(cb => cb.checked);
                selectAllCheckbox.checked = allChecked;
                selectAllCheckbox.indeterminate = someChecked && !allChecked;
                updateStudentIds();
            });
        });
    }

    function updateStudentIds() {
        const checked = document.querySelectorAll('.student-checkbox:checked');
        const ids = Array.from(checked).map(cb => cb.value).join(',');
        hiddenStudentIds.value = ids;
    }

    // Form validation
    requestForm.addEventListener('submit', function(e) {
        const selectedStudents = document.querySelectorAll('.student-checkbox:checked').length;
        const courseId = courseSelect.value;
        const assessmentId = assessmentSelect.value;
        const focalId = document.getElementById('focal_id').value;
        const email = document.getElementById('email').value.trim();

        if (!courseId || !assessmentId || !focalId || !email || selectedStudents === 0) {
            e.preventDefault();
            alert('Please select at least one student, course, assessment type, focal officer, and enter a valid email.');
            return false;
        }
    });
});
</script>
<?php render_footer();
