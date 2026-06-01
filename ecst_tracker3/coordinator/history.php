<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('coordinator');

$requests = db()->prepare('SELECT r.*, s.name AS student_name, s.section AS student_section, c.name AS course_name, cu.name AS curriculum_name, u.full_name AS focal_name FROM requests r JOIN students s ON r.student_id = s.id JOIN courses c ON r.course_id = c.id JOIN curriculums cu ON r.curriculum_id = cu.id JOIN users u ON r.focal_id = u.id WHERE r.coordinator_id = ? ORDER BY r.created_at DESC');
$requests->execute([current_user()['id']]);
$requests = $requests->fetchAll();

render_head('Request History');
render_sidebar('history.php');
render_header('Request History', 'Track request progress and notifications.');
?>
<div class="card">
    <table>
        <thead><tr><th>ID</th><th>Student</th><th>Section</th><th>Course</th><th>Curriculum</th><th>Focal</th><th>Status</th><th>Updated</th></tr></thead>
        <tbody>
            <?php foreach ($requests as $request): ?>
                <tr>
                    <td><?= htmlspecialchars($request['id']) ?></td>
                    <td><?= htmlspecialchars($request['student_name']) ?></td>
                    <td><?= htmlspecialchars($request['student_section'] ?? '') ?></td>
                    <td><?= htmlspecialchars($request['course_name']) ?></td>
                    <td><?= htmlspecialchars($request['curriculum_name']) ?></td>
                    <td><?= htmlspecialchars($request['focal_name']) ?></td>
                    <td><?= htmlspecialchars($request['status']) ?></td>
                    <td><?= htmlspecialchars($request['updated_at'] ?? $request['created_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($requests)): ?><tr><td colspan="7">No requests found.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php render_footer();
