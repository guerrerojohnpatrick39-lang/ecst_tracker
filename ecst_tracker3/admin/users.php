<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');

$message = trim($_GET['message'] ?? '');
$error = '';
$updateUser = null;
$roles = db()->query('SELECT id, name FROM roles ORDER BY id')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $username = trim($_POST['username'] ?? '');
    $full_name = trim($_POST['full_name'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $role_id = intval($_POST['role_id'] ?? 0);
    $email = trim($_POST['email'] ?? '');

    if ($action === 'create') {
        if ($username && $full_name && $password && $role_id) {
            $stmt = db()->prepare('INSERT INTO users (username, password, full_name, role_id, email) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$username, $password, $full_name, $role_id, $email]);
            header('Location: users.php?message=' . urlencode('User created successfully.'));
            exit;
        }
        $error = 'Please complete all required fields.';
    }
    if ($action === 'update') {
        $id = isset($_POST['id']) && $_POST['id'] !== '' ? filter_var($_POST['id'], FILTER_VALIDATE_INT) : null;
        if ($id !== false && $id !== null && $id >= 0 && $username && $full_name && $role_id) {
            if ($password) {
                db()->prepare('UPDATE users SET username = ?, password = ?, full_name = ?, role_id = ?, email = ? WHERE id = ?')
                    ->execute([$username, $password, $full_name, $role_id, $email, $id]);
            } else {
                db()->prepare('UPDATE users SET username = ?, full_name = ?, role_id = ?, email = ? WHERE id = ?')
                    ->execute([$username, $full_name, $role_id, $email, $id]);
            }
            header('Location: users.php?message=' . urlencode('User updated successfully.'));
            exit;
        }
        $error = 'Please complete all required fields.';
        $updateUser = [
            'id' => $id,
            'username' => $username,
            'full_name' => $full_name,
            'role_id' => $role_id,
            'email' => $email,
        ];
    }
}

if (isset($_GET['action']) && $_GET['action'] === 'edit') {
    $id = isset($_GET['id']) && $_GET['id'] !== '' ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : null;
    if ($id !== false && $id !== null && $id >= 0) {
        $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $updateUser = $stmt->fetch();
    }
}
if (isset($_GET['action']) && $_GET['action'] === 'delete') {
    $id = isset($_GET['id']) && $_GET['id'] !== '' ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : null;
    if ($id !== false && $id !== null && $id >= 0) {
        db()->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
        header('Location: users.php');
        exit;
    }
}

$users = db()->query('SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON u.role_id = r.id ORDER BY u.id')->fetchAll();

render_head('Manage Users');
render_sidebar('users.php');
render_header('Manage Users', 'Create, edit, and delete application users.');
?>
<?php if ($message): ?><div class="alert"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert" style="background:#ffe6e6; border-color:#dd5c5c; color:#7a1b1b;"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<div class="card">
    <form method="post">
        <input type="hidden" name="action" value="<?= $updateUser ? 'update' : 'create' ?>">
        <?php if ($updateUser): ?><input type="hidden" name="id" value="<?= $updateUser['id'] ?>"><?php endif; ?>
        <div class="form-row"><label>Username</label><input name="username" value="<?= htmlspecialchars($updateUser['username'] ?? '') ?>"></div>
        <div class="form-row"><label>Full Name</label><input name="full_name" value="<?= htmlspecialchars($updateUser['full_name'] ?? '') ?>"></div>
        <div class="form-row"><label>Password <?= $updateUser ? '(leave blank to keep)' : '' ?></label><input type="password" name="password"></div>
        <div class="form-row"><label>Role</label><select name="role_id">
            <option value="">Select role</option>
            <?php foreach ($roles as $role): ?>
                <option value="<?= $role['id'] ?>" <?= ($updateUser['role_id'] ?? '') == $role['id'] ? 'selected' : '' ?>><?= htmlspecialchars($role['name']) ?></option>
            <?php endforeach; ?>
        </select></div>
        <div class="form-row"><label>Email</label><input name="email" value="<?= htmlspecialchars($updateUser['email'] ?? '') ?>"></div>
        <div class="form-actions"><button type="submit" class="button primary"><?= $updateUser ? 'Update User' : 'Add User' ?></button></div>
    </form>
</div>
<div class="card" style="margin-top: 20px;">
    <table>
        <thead><tr><th>ID</th><th>Username</th><th>Full Name</th><th>Role</th><th>Email</th><th>Actions</th></tr></thead>
        <tbody>
            <?php foreach ($users as $user): ?>
                <tr>
                    <td><?= htmlspecialchars($user['id']) ?></td>
                    <td><?= htmlspecialchars($user['username']) ?></td>
                    <td><?= htmlspecialchars($user['full_name']) ?></td>
                    <td><?= htmlspecialchars($user['role_name']) ?></td>
                    <td><?= htmlspecialchars($user['email']) ?></td>
                    <td class="table-actions">
                        <a href="users.php?action=edit&id=<?= $user['id'] ?>" class="button secondary">Edit</a>
                        <a href="users.php?action=delete&id=<?= $user['id'] ?>" class="button danger" onclick="return confirm('Delete user?')">Delete</a>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php render_footer();
