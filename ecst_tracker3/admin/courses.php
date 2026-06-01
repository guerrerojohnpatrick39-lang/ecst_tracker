<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');

$message = trim($_GET['message'] ?? '');
$error = '';
$updateCourse = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $name = trim($_POST['name'] ?? '');
    $code = trim($_POST['code'] ?? '');
    $description = trim($_POST['description'] ?? '');
    if ($action === 'create') {
        if ($name && $code) {
            db()->prepare('INSERT INTO courses (name, code, description) VALUES (?, ?, ?)')->execute([$name, $code, $description]);
            header('Location: courses.php?message=' . urlencode('Course added successfully.'));
            exit;
        }
        $error = 'Please complete the course name and code.';
    }
    if ($action === 'update') {
        $id = isset($_POST['id']) && $_POST['id'] !== '' ? filter_var($_POST['id'], FILTER_VALIDATE_INT) : null;
        if ($id !== false && $id !== null && $id >= 0 && $name && $code) {
            db()->prepare('UPDATE courses SET name = ?, code = ?, description = ? WHERE id = ?')->execute([$name, $code, $description, $id]);
            header('Location: courses.php?message=' . urlencode('Course updated successfully.'));
            exit;
        }
        $error = 'Please complete the course name and code.';
        $updateCourse = [
            'id' => $id,
            'name' => $name,
            'code' => $code,
            'description' => $description,
        ];
    }
}
if (isset($_GET['action']) && $_GET['action'] === 'edit') {
    $id = isset($_GET['id']) && $_GET['id'] !== '' ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : null;
    if ($id !== false && $id !== null && $id >= 0) {
        $stmt = db()->prepare('SELECT * FROM courses WHERE id = ?'); $stmt->execute([$id]);
        $updateCourse = $stmt->fetch();
    }
}
if (isset($_GET['action']) && $_GET['action'] === 'delete') {
    $id = isset($_GET['id']) && $_GET['id'] !== '' ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : null;
    if ($id !== false && $id !== null && $id >= 0) {
        db()->prepare('DELETE FROM courses WHERE id = ?')->execute([$id]);
        header('Location: courses.php'); exit;
    }
}
$courses = db()->query('SELECT * FROM courses ORDER BY id')->fetchAll();

render_head('Manage Courses');
render_sidebar('courses.php');
render_header('Manage Courses', 'Add and maintain available courses.');
?>
<?php if ($message): ?><div class="alert"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert" style="background:#ffe6e6; border-color:#dd5c5c; color:#7a1b1b;"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<div class="card">
    <form method="post">
        <input type="hidden" name="action" value="<?= $updateCourse ? 'update' : 'create' ?>">
        <?php if ($updateCourse): ?><input type="hidden" name="id" value="<?= $updateCourse['id'] ?>"><?php endif; ?>
        <div class="form-row"><label>Name</label><input name="name" value="<?= htmlspecialchars($updateCourse['name'] ?? '') ?>"></div>
        <div class="form-row"><label>Code</label><input name="code" value="<?= htmlspecialchars($updateCourse['code'] ?? '') ?>"></div>
        <div class="form-row"><label>Description</label><textarea name="description"><?= htmlspecialchars($updateCourse['description'] ?? '') ?></textarea></div>
        <div class="form-actions"><button class="button primary" type="submit"><?= $updateCourse ? 'Update Course' : 'Create Course' ?></button></div>
    </form>
</div>
<div class="card" style="margin-top: 20px;">
    <table>
        <thead><tr><th>ID</th><th>Name</th><th>Code</th><th>Description</th><th>Actions</th></tr></thead>
        <tbody>
            <?php foreach ($courses as $course): ?>
                <tr>
                    <td><?= htmlspecialchars($course['id']) ?></td>
                    <td><?= htmlspecialchars($course['name']) ?></td>
                    <td><?= htmlspecialchars($course['code']) ?></td>
                    <td><?= htmlspecialchars($course['description']) ?></td>
                    <td class="table-actions">
                        <a class="button secondary" href="courses.php?action=edit&id=<?= $course['id'] ?>">Edit</a>
                        <a class="button danger" href="courses.php?action=delete&id=<?= $course['id'] ?>" onclick="return confirm('Delete course?')">Delete</a>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php render_footer();
