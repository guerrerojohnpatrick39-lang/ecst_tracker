<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');

$message = trim($_GET['message'] ?? '');
$error = '';
$updateCurriculum = null;
$courses = db()->query('SELECT id, name FROM courses ORDER BY name')->fetchAll();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $course_id = intval($_POST['course_id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $start_date = trim($_POST['start_date'] ?? '');
    $end_date = trim($_POST['end_date'] ?? '');
    if ($action === 'create') {
        if ($course_id && $name && $start_date && $end_date) {
            db()->prepare('INSERT INTO curriculums (course_id, name, start_date, end_date) VALUES (?, ?, ?, ?)')
                ->execute([$course_id, $name, $start_date, $end_date]);
            header('Location: curriculums.php?message=' . urlencode('Curriculum created successfully.'));
            exit;
        }
        $error = 'Please complete all curriculum fields.';
    }
    if ($action === 'update') {
        $id = isset($_POST['id']) && $_POST['id'] !== '' ? filter_var($_POST['id'], FILTER_VALIDATE_INT) : null;
        if ($id !== false && $id !== null && $id >= 0 && $course_id && $name && $start_date && $end_date) {
            db()->prepare('UPDATE curriculums SET course_id = ?, name = ?, start_date = ?, end_date = ? WHERE id = ?')
                ->execute([$course_id, $name, $start_date, $end_date, $id]);
            header('Location: curriculums.php?message=' . urlencode('Curriculum updated successfully.'));
            exit;
        }
        $error = 'Please complete all curriculum fields.';
        $updateCurriculum = [
            'id' => $id,
            'course_id' => $course_id,
            'name' => $name,
            'start_date' => $start_date,
            'end_date' => $end_date,
        ];
    }
}
if (isset($_GET['action']) && $_GET['action'] === 'edit') {
    $id = isset($_GET['id']) && $_GET['id'] !== '' ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : null;
    if ($id !== false && $id !== null && $id >= 0) {
        $stmt = db()->prepare('SELECT * FROM curriculums WHERE id = ?'); $stmt->execute([$id]);
        $updateCurriculum = $stmt->fetch();
    }
}
if (isset($_GET['action']) && $_GET['action'] === 'delete') {
    $id = isset($_GET['id']) && $_GET['id'] !== '' ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : null;
    if ($id !== false && $id !== null && $id >= 0) {
        db()->prepare('DELETE FROM curriculums WHERE id = ?')->execute([$id]);
        header('Location: curriculums.php'); exit;
    }
}
$curriculums = db()->query('SELECT cu.*, c.name AS course_name FROM curriculums cu JOIN courses c ON cu.course_id = c.id ORDER BY cu.id')->fetchAll();

render_head('Manage Curriculums');
render_sidebar('curriculums.php');
render_header('Manage Curriculums', 'Input curriculum batches with start and end dates.');
?>
<?php if ($message): ?><div class="alert"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert" style="background:#ffe6e6; border-color:#dd5c5c; color:#7a1b1b;"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<div class="card">
    <form method="post">
        <input type="hidden" name="action" value="<?= $updateCurriculum ? 'update' : 'create' ?>">
        <?php if ($updateCurriculum): ?><input type="hidden" name="id" value="<?= $updateCurriculum['id'] ?>"><?php endif; ?>
        <div class="form-row"><label>Course</label><select name="course_id">
            <option value="">Select a course</option>
            <?php foreach ($courses as $course): ?>
                <option value="<?= $course['id'] ?>" <?= ($updateCurriculum['course_id'] ?? '') == $course['id'] ? 'selected' : '' ?>><?= htmlspecialchars($course['name']) ?></option>
            <?php endforeach; ?>
        </select></div>
        <div class="form-row"><label>Curriculum Name</label><input name="name" value="<?= htmlspecialchars($updateCurriculum['name'] ?? '') ?>"></div>
        <div class="form-row"><label>Start Date</label><input type="date" name="start_date" value="<?= htmlspecialchars($updateCurriculum['start_date'] ?? '') ?>"></div>
        <div class="form-row"><label>End Date</label><input type="date" name="end_date" value="<?= htmlspecialchars($updateCurriculum['end_date'] ?? '') ?>"></div>
        <div class="form-actions"><button class="button primary" type="submit"><?= $updateCurriculum ? 'Update Curriculum' : 'Add Curriculum' ?></button></div>
    </form>
</div>
<div class="card" style="margin-top: 20px;">
    <table>
        <thead><tr><th>ID</th><th>Course</th><th>Name</th><th>Start</th><th>End</th><th>Actions</th></tr></thead>
        <tbody>
            <?php foreach ($curriculums as $item): ?>
                <tr>
                    <td><?= htmlspecialchars($item['id']) ?></td>
                    <td><?= htmlspecialchars($item['course_name']) ?></td>
                    <td><?= htmlspecialchars($item['name']) ?></td>
                    <td><?= htmlspecialchars($item['start_date']) ?></td>
                    <td><?= htmlspecialchars($item['end_date']) ?></td>
                    <td class="table-actions">
                        <a class="button secondary" href="curriculums.php?action=edit&id=<?= $item['id'] ?>">Edit</a>
                        <a class="button danger" href="curriculums.php?action=delete&id=<?= $item['id'] ?>" onclick="return confirm('Delete curriculum?')">Delete</a>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php render_footer();
