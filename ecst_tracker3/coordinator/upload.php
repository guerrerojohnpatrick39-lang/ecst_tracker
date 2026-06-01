<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('coordinator');

$user = current_user();
$message = '';
$error = '';

$students = db()->query('SELECT id, name, section FROM students ORDER BY name')->fetchAll();
$focalsStmt = db()->prepare('SELECT u.id, u.full_name FROM users u JOIN roles r ON u.role_id = r.id WHERE r.name = ? ORDER BY u.full_name');
$focalsStmt->execute(['focal']);
$focals = $focalsStmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $studentId = intval($_POST['student_id'] ?? 0);
    $focalId = intval($_POST['focal_id'] ?? 0);
    $description = trim($_POST['description'] ?? '');

    if (!$studentId) {
        $error = 'Please select a student.';
    } elseif (!$focalId) {
        $error = 'Please select a focal officer to notify.';
    } elseif (!isset($_FILES['document']) || $_FILES['document']['error'] !== UPLOAD_ERR_OK) {
        $error = 'Please choose a file to upload.';
    } else {
        $uploadsDir = __DIR__ . '/../uploads/';
        if (!is_dir($uploadsDir)) {
            mkdir($uploadsDir, 0755, true);
        }
        $originalName = basename($_FILES['document']['name']);
        $safeName = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $originalName);
        $targetName = uniqid('doc_', true) . '_' . $safeName;
        $targetPath = $uploadsDir . $targetName;

        if (move_uploaded_file($_FILES['document']['tmp_name'], $targetPath)) {
            db()->prepare('INSERT INTO documents (student_id, focal_id, file_name, description) VALUES (?, ?, ?, ?)')
                ->execute([$studentId, $user['id'], $targetName, $description]);

            $studentName = '';
            foreach ($students as $student) {
                if (intval($student['id']) === $studentId) {
                    $studentName = $student['name'];
                    break;
                }
            }

            $fileUrl = '../uploads/' . rawurlencode($targetName);
            $subject = 'New document uploaded for ' . ($studentName ?: 'student');
            $body = 'A new document has been uploaded for ' . ($studentName ?: 'student') . " (ID: $studentId).\n\n" .
                    'File: ' . $fileUrl . "\n" .
                    'Original file name: ' . $originalName . "\n" .
                    'Description: ' . ($description !== '' ? $description : '(none)') . "\n\n" .
                    'Uploaded by: ' . ($user['full_name'] ?? 'Coordinator');

            $messageStmt = db()->prepare('INSERT INTO messages (sender_id, recipient_id, subject, body, message_notification) VALUES (?, ?, ?, ?, 1)');
            $messageStmt->execute([$user['id'], $focalId, $subject, $body]);

            $message = 'Document uploaded successfully and sent to inbox.';
        } else {
            $error = 'Unable to move uploaded file.';
        }
    }
}

$documentsStmt = db()->prepare('SELECT d.id, d.file_name, d.description, d.uploaded_at, s.name AS student_name, s.section AS student_section
    FROM documents d
    JOIN students s ON d.student_id = s.id
    WHERE d.focal_id = ?
    ORDER BY d.uploaded_at DESC');
$documentsStmt->execute([$user['id']]);
$documents = $documentsStmt->fetchAll();

render_head('Upload Documents');
render_sidebar('upload.php');
render_header('Upload Documents', 'Upload student assessment documents and review your uploads.');
?>
<div class="card">
    <?php if ($message): ?><div class="alert" style="background:#e8f8ed;border-color:#b6e7c2;color:#1f6f3f;"><?= htmlspecialchars($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <form method="post" enctype="multipart/form-data">
        <div class="form-row">
            <label>Student</label>
            <select name="student_id" required>
                <option value="">Select a student</option>
                <?php foreach ($students as $student): ?>
                    <option value="<?= $student['id'] ?>" <?= intval($_POST['student_id'] ?? 0) === intval($student['id']) ? 'selected' : '' ?>><?= htmlspecialchars($student['name'] . ($student['section'] ? ' (' . $student['section'] . ')' : '')) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-row">
            <label>Focal Officer</label>
            <select name="focal_id" required>
                <option value="">Select a focal officer</option>
                <?php foreach ($focals as $focal): ?>
                    <option value="<?= $focal['id'] ?>" <?= intval($_POST['focal_id'] ?? 0) === intval($focal['id']) ? 'selected' : '' ?>><?= htmlspecialchars($focal['full_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-row">
            <label>Document</label>
            <input type="file" name="document" required>
        </div>
        <div class="form-row">
            <label>Description</label>
            <textarea name="description"></textarea>
        </div>
        <div class="form-actions">
            <button class="button primary" type="submit">Upload Document</button>
        </div>
    </form>
</div>

<div class="card" style="margin-top:24px;">
    <h2>Uploaded Documents</h2>
    <table>
        <thead><tr><th>ID</th><th>Student</th><th>Section</th><th>File</th><th>Description</th><th>Uploaded At</th></tr></thead>
        <tbody>
            <?php foreach ($documents as $doc): ?>
                <?php
                    $extension = strtolower(pathinfo($doc['file_name'], PATHINFO_EXTENSION));
                    $downloadAttr = in_array($extension, ['jpg', 'jpeg'], true) ? '' : ' download';
                ?>
                <tr>
                    <td><?= htmlspecialchars($doc['id']) ?></td>
                    <td><?= htmlspecialchars($doc['student_name']) ?></td>
                    <td><?= htmlspecialchars($doc['student_section'] ?? '') ?></td>
                    <td><a href="../uploads/<?= rawurlencode($doc['file_name']) ?>" target="_blank"<?= $downloadAttr ?>><?= htmlspecialchars($doc['file_name']) ?></a></td>
                    <td><?= htmlspecialchars($doc['description']) ?></td>
                    <td><?= htmlspecialchars($doc['uploaded_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($documents)): ?><tr><td colspan="5">No uploads yet.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php render_footer();
