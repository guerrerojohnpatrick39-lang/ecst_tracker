<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');

$message = trim($_GET['message'] ?? '');
$error = '';
$updateAssessment = null;
$formValues = [];
$courses = db()->query('SELECT id, name FROM courses ORDER BY name')->fetchAll();
$filterCourse = intval($_GET['course'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $course_id = intval($_POST['course_id'] ?? 0);
    $assessment_name = trim($_POST['assessment_name'] ?? '');
    $certificate = trim($_POST['certificate'] ?? '');

    if ($action === 'create') {
        if ($course_id && $assessment_name) {
            db()->prepare('INSERT INTO course_assessments (course_id, assessment_name, certificate) VALUES (?, ?, ?)')
                ->execute([$course_id, $assessment_name, $certificate ?: null]);
            header('Location: assessments.php?message=' . urlencode('Assessment created successfully.'));
            exit;
        }
        $error = 'Course and assessment name are required.';
        $formValues = [
            'course_id' => $course_id,
            'assessment_name' => $assessment_name,
            'certificate' => $certificate,
        ];
    }

    if ($action === 'update') {
        $id = isset($_POST['id']) && $_POST['id'] !== '' ? filter_var($_POST['id'], FILTER_VALIDATE_INT) : null;
        if ($id !== false && $id !== null && $id >= 0 && $course_id && $assessment_name) {
            $stmt = db()->prepare('UPDATE course_assessments SET course_id = ?, assessment_name = ?, certificate = ? WHERE id = ?');
            $stmt->execute([$course_id, $assessment_name, $certificate === '' ? null : $certificate, $id]);
            header('Location: assessments.php?message=' . urlencode('Assessment updated successfully.'));
            exit;
        } else {
            $error = 'Course and assessment name are required for update.';
        }
        $updateAssessment = [
            'id' => $id,
            'course_id' => $course_id,
            'assessment_name' => $assessment_name,
            'certificate' => $certificate,
        ];
    }
}

if (isset($_GET['action']) && $_GET['action'] === 'edit') {
    $id = isset($_GET['id']) && $_GET['id'] !== '' ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : null;
    if ($id !== false && $id !== null && $id >= 0) {
        $stmt = db()->prepare('SELECT * FROM course_assessments WHERE id = ?');
        $stmt->execute([$id]);
        $updateAssessment = $stmt->fetch();
    }
}

if (isset($_GET['action']) && $_GET['action'] === 'delete') {
    $id = isset($_GET['id']) && $_GET['id'] !== '' ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : null;
    if ($id !== false && $id !== null && $id >= 0) {
        db()->prepare('DELETE FROM course_assessments WHERE id = ?')->execute([$id]);
        header('Location: assessments.php');
        exit;
    }
}

$sql = 'SELECT ca.id, ca.assessment_name, ca.certificate, c.name AS course_name, c.id AS course_id
        FROM course_assessments ca
        JOIN courses c ON ca.course_id = c.id';
$params = [];
if ($filterCourse) {
    $sql .= ' WHERE ca.course_id = ?';
    $params[] = $filterCourse;
}
$sql .= ' ORDER BY c.name, ca.id';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$assessments = $stmt->fetchAll();

$message = $message ?: trim($_GET['message'] ?? '');

render_head('Manage Assessments');
render_sidebar('assessments.php');
render_header('Manage Assessments', 'Create, edit, and delete course assessment definitions.');
?>
<?php if ($message): ?><div class="alert"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert" style="background:#ffe6e6; border-color:#dd5c5c; color:#7a1b1b;">
    <?= htmlspecialchars($error) ?>
</div><?php endif; ?>
<div class="card">
    <form method="post">
        <input type="hidden" name="action" value="<?= isset($updateAssessment['id']) ? 'update' : 'create' ?>">
        <?php if (isset($updateAssessment['id'])): ?><input type="hidden" name="id" value="<?= $updateAssessment['id'] ?>"><?php endif; ?>

        <div class="form-row"><label>Course</label><select name="course_id">
            <option value="">Select a course</option>
            <?php foreach ($courses as $course): ?>
                <option value="<?= $course['id'] ?>" <?= ((($updateAssessment['course_id'] ?? $formValues['course_id'] ?? '') == $course['id'])) ? 'selected' : '' ?>><?= htmlspecialchars($course['name']) ?></option>
            <?php endforeach; ?>
        </select></div>
        <div class="form-row"><label>Assessment Name</label><input name="assessment_name" value="<?= htmlspecialchars($updateAssessment['assessment_name'] ?? $formValues['assessment_name'] ?? '') ?>"></div>
        <div class="form-row"><label>Certificate</label><input type="text" name="certificate" value="<?= htmlspecialchars($updateAssessment['certificate'] ?? $formValues['certificate'] ?? '') ?>"></div>
        <div class="form-actions"><button class="button primary" type="submit"><?= $updateAssessment ? 'Update Assessment' : 'Create Assessment' ?></button></div>
    </form>
</div>
<div class="card" style="margin-top: 20px;">
    <div class="filter-bar">
        <label for="course">Filter by course:</label>
        <form method="get">
            <select id="course" name="course" onchange="this.form.submit()">
                <option value="" <?= $filterCourse === 0 ? 'selected' : '' ?>>All courses</option>
                <?php foreach ($courses as $course): ?>
                    <option value="<?= $course['id'] ?>" <?= $filterCourse === $course['id'] ? 'selected' : '' ?>><?= htmlspecialchars($course['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Course</th>
                <th>Assessment Name</th>
                <th>Certificate</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($assessments)): ?>
                <tr><td colspan="5">No assessment definitions found.</td></tr>
            <?php endif; ?>
            <?php foreach ($assessments as $assessment): ?>
                <tr>
                    <td><?= htmlspecialchars($assessment['id']) ?></td>
                    <td><?= htmlspecialchars($assessment['course_name']) ?></td>
                    <td><?= htmlspecialchars($assessment['assessment_name']) ?></td>
                    <td><?= htmlspecialchars($assessment['certificate'] ?: 'N/A') ?></td>
                    <td class="table-actions">
                        <a class="button secondary" href="assessments.php?action=edit&id=<?= $assessment['id'] ?>">Edit</a>
                        <a class="button danger" href="assessments.php?action=delete&id=<?= $assessment['id'] ?>" onclick="return confirm('Delete assessment?')">Delete</a>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php render_footer();
