<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('coordinator');

$message = '';
$editStudent = null;
$courses = db()->query('SELECT id, name FROM courses ORDER BY name')->fetchAll();
$curriculums = db()->query('SELECT id, name, course_id FROM curriculums WHERE name <> \'\' ORDER BY name')->fetchAll();
$curriculumCourseMap = [];
foreach ($curriculums as $cur) {
    $curriculumCourseMap[$cur['id']] = $cur['course_id'];
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $student_no = trim($_POST['student_no'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $section = trim($_POST['section'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $curriculum_id = intval($_POST['curriculum_id'] ?? 0);
    $scholar = $_POST['scholar'] ?? 'No';
    if ($action === 'create' && $student_no && $name && $curriculum_id) {
        try {
            db()->query('SELECT email FROM students LIMIT 1');
        } catch (PDOException $e) {
            db()->exec("ALTER TABLE students ADD COLUMN email varchar(128) DEFAULT NULL AFTER name");
        }
        db()->prepare('INSERT INTO students (student_no, name, section, curriculum_id, scholar, email) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$student_no, $name, $section, $curriculum_id, $scholar, $email ?: null]);
        $message = 'Student created successfully.';
    }
    if ($action === 'update') {
        $id = intval($_POST['id']);
        if ($id && $student_no && $name && $curriculum_id) {
            try {
                db()->query('SELECT email FROM students LIMIT 1');
            } catch (PDOException $e) {
                db()->exec("ALTER TABLE students ADD COLUMN email varchar(128) DEFAULT NULL AFTER name");
            }
            db()->prepare('UPDATE students SET student_no = ?, name = ?, section = ?, curriculum_id = ?, scholar = ?, email = ? WHERE id = ?')
                ->execute([$student_no, $name, $section, $curriculum_id, $scholar, $email ?: null, $id]);
            $message = 'Student updated successfully.';
        }
    }
}
if (isset($_GET['action']) && $_GET['action'] === 'edit') {
    $id = intval($_GET['id'] ?? 0);
    $stmt = db()->prepare('SELECT * FROM students WHERE id = ?'); $stmt->execute([$id]);
    $editStudent = $stmt->fetch();
}
if (isset($_GET['action']) && $_GET['action'] === 'delete') {
    $id = intval($_GET['id'] ?? 0);
    if ($id) { db()->prepare('DELETE FROM students WHERE id = ?')->execute([$id]); header('Location: students.php'); exit; }
}
$students = db()->query('SELECT s.*, cu.name AS curriculum_name, c.name AS course_name FROM students s JOIN curriculums cu ON s.curriculum_id = cu.id JOIN courses c ON cu.course_id = c.id ORDER BY s.id')->fetchAll();

render_head('Manage Students');
render_sidebar('students.php');
render_header('Manage Students', 'Create, edit, and delete student records.');
?>
<?php if ($message): ?><div class="alert"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<div class="card">
    <form method="post">
        <input type="hidden" name="action" value="<?= $editStudent ? 'update' : 'create' ?>">
        <?php if ($editStudent): ?><input type="hidden" name="id" value="<?= $editStudent['id'] ?>"><?php endif; ?>
        <div class="form-row"><label>Student Number</label><input name="student_no" value="<?= htmlspecialchars($editStudent['student_no'] ?? '') ?>"></div>
        <div class="form-row"><label>Name</label><input name="name" value="<?= htmlspecialchars($editStudent['name'] ?? '') ?>"></div>
        <div class="form-row"><label>Email</label><input type="email" name="email" value="<?= htmlspecialchars($editStudent['email'] ?? '') ?>"></div>
        <div class="form-row"><label>Course *</label><select id="course_select" name="course_id">
            <option value="">Select course (optional - filters curriculum)</option>
            <?php foreach ($courses as $course): ?>
                <option value="<?= $course['id'] ?>"><?= htmlspecialchars($course['name']) ?></option>
            <?php endforeach; ?>
        </select></div>
        <div class="form-row"><label>Section</label><input name="section" value="<?= htmlspecialchars($editStudent['section'] ?? '') ?>"></div>
        <div class="form-row"><label>Curriculum *</label><select name="curriculum_id" id="curriculum_select" required>
            <option value="">Select curriculum</option>
            <?php foreach ($curriculums as $cur): ?>
                <option value="<?= $cur['id'] ?>" data-course-id="<?= $cur['course_id'] ?>"><?= htmlspecialchars($cur['name']) ?></option>
            <?php endforeach; ?>
        </select></div>
        <div class="form-row"><label>Scholar</label><select name="scholar">
            <option value="Yes" <?= ($editStudent['scholar'] ?? '') === 'Yes' ? 'selected' : '' ?>>Yes</option>
            <option value="No" <?= ($editStudent['scholar'] ?? '') === 'No' ? 'selected' : '' ?>>No</option>
        </select></div>
        <div class="form-actions"><button class="button primary" type="submit"><?= $editStudent ? 'Update Student' : 'Add Student' ?></button></div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const courseSelect = document.getElementById('course_select');
    const curriculumSelect = document.getElementById('curriculum_select');
    
    if (!courseSelect || !curriculumSelect) {
        console.error('Course or Curriculum select element not found');
        return;
    }

    // Store all curriculum options from PHP
    const allOptions = Array.from(curriculumSelect.querySelectorAll('option')).map(opt => ({
        value: opt.value,
        text: opt.textContent,
        courseId: opt.getAttribute('data-course-id')
    }));

    const initialCurriculumId = <?= isset($editStudent['curriculum_id']) ? intval($editStudent['curriculum_id']) : 'null' ?>;

    function updateCurriculumOptions() {
        const selectedCourseId = courseSelect.value;
        const currentValue = curriculumSelect.value;

        // Clear and rebuild options
        curriculumSelect.innerHTML = '';
        
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = 'Select curriculum';
        curriculumSelect.appendChild(placeholder);

        // Add filtered options
        allOptions.forEach(optData => {
            if (!optData.value) return; // Skip empty placeholder
            
            // Show all if no course selected, or matching course
            const shouldShow = !selectedCourseId || optData.courseId === selectedCourseId;
            
            if (shouldShow) {
                const opt = document.createElement('option');
                opt.value = optData.value;
                opt.textContent = optData.text;
                opt.setAttribute('data-course-id', optData.courseId);
                curriculumSelect.appendChild(opt);
            }
        });

        // Restore selection if possible
        if (Array.from(curriculumSelect.options).some(o => o.value === currentValue)) {
            curriculumSelect.value = currentValue;
        }
    }

    // When course changes, filter curriculum
    courseSelect.addEventListener('change', updateCurriculumOptions);

    // On load: if editing, set course based on curriculum
    if (initialCurriculumId) {
        const curriculumOption = allOptions.find(opt => opt.value === String(initialCurriculumId));
        if (curriculumOption && curriculumOption.courseId) {
            courseSelect.value = curriculumOption.courseId;
        }
    }

    // Initial population - show all curriculum options
    updateCurriculumOptions();
    
    // Restore curriculum selection if it was set
    if (initialCurriculumId) {
        curriculumSelect.value = initialCurriculumId;
    }
});
</script>

<div class="card" style="margin-top:20px;">
    <table>
        <thead><tr><th>ID</th><th>Student No</th><th>Name</th><th>Email</th><th>Course</th><th>Section</th><th>Curriculum</th><th>Scholar</th><th>Actions</th></tr></thead>
        <tbody>
            <?php foreach ($students as $student): ?>
                <tr>
                    <td><?= htmlspecialchars($student['id']) ?></td>
                    <td><?= htmlspecialchars($student['student_no']) ?></td>
                    <td><?= htmlspecialchars($student['name']) ?></td>
                    <td><?= htmlspecialchars($student['email'] ?? '') ?></td>
                    <td><?= htmlspecialchars($student['course_name']) ?></td>
                    <td><?= htmlspecialchars($student['section'] ?? '') ?></td>
                    <td><?= htmlspecialchars($student['curriculum_name']) ?></td>
                    <td><?= htmlspecialchars($student['scholar']) ?></td>
                    <td class="table-actions">
                        <a class="button secondary" href="students.php?action=edit&id=<?= $student['id'] ?>">Edit</a>
                        <a class="button danger" href="students.php?action=delete&id=<?= $student['id'] ?>" onclick="return confirm('Delete student?')">Delete</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($students)): ?><tr><td colspan="8">No students yet.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php render_footer();
