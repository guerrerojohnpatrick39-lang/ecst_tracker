<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('coordinator');

ensure_notification_field();

$totalStudents = db()->query('SELECT COUNT(*) FROM students')->fetchColumn();
$totalRequestsStmt = db()->prepare('SELECT COUNT(*) FROM requests WHERE coordinator_id = ?');
$totalRequestsStmt->execute([current_user()['id']]);
$totalRequests = $totalRequestsStmt->fetchColumn();
$approvalInboxCountStmt = db()->prepare('SELECT COUNT(*) FROM requests WHERE coordinator_id = ? AND coordinator_notification = 1');
$approvalInboxCountStmt->execute([current_user()['id']]);
$approvalInboxCount = $approvalInboxCountStmt->fetchColumn();
$messageInboxCountStmt = db()->prepare('SELECT COUNT(*) FROM messages WHERE recipient_id = ? AND message_notification = 1');
$messageInboxCountStmt->execute([current_user()['id']]);
$messageInboxCount = $messageInboxCountStmt->fetchColumn();
$totalInboxCount = intval($approvalInboxCount) + intval($messageInboxCount);
$courseCounts = db()->query('SELECT q.name AS course_name, COUNT(s.id) AS student_count
    FROM students s
    JOIN curriculums c ON s.curriculum_id = c.id
    JOIN courses q ON c.course_id = q.id
    GROUP BY q.id
    ORDER BY q.name')->fetchAll();

$requestsStmt = db()->prepare('SELECT r.id, s.name AS student_name, s.section AS student_section, q.name AS course_name, r.status
    FROM requests r
    JOIN students s ON r.student_id = s.id
    JOIN courses q ON r.course_id = q.id
    WHERE r.coordinator_id = ?
    ORDER BY r.created_at DESC');
$requestsStmt->execute([current_user()['id']]);
$requests = $requestsStmt->fetchAll();
?>
<?php
$headerActions = '<a href="inbox.php" class="inbox-icon" title="Inbox">✉️' .
    ($totalInboxCount > 0 ? '<span class="badge">' . $totalInboxCount . '</span>' : '') .
    '</a>';
render_head('Coordinator Dashboard');
render_sidebar('dashboard.php');
render_header('Coordinator Dashboard', 'View your student counts and request progress.', $headerActions);
?>
<div class="cards">
    <div class="card"><strong>Total Students</strong><div class="value"><?= htmlspecialchars($totalStudents) ?></div></div>
    <div class="card"><strong>My Requests</strong><div class="value"><?= htmlspecialchars($totalRequests) ?></div></div>
</div>

<div class="card" style="margin-top:24px;">
    <h2>Students by Course</h2>
    <table>
        <thead><tr><th>Course</th><th>Total Students</th></tr></thead>
        <tbody>
            <?php foreach ($courseCounts as $course): ?>
                <tr>
                    <td><?= htmlspecialchars($course['course_name']) ?></td>
                    <td><?= htmlspecialchars($course['student_count']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($courseCounts)): ?><tr><td colspan="2">No student data available.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>

<div class="card" style="margin-top:24px;">
    <h2>My Assessment Requests</h2>
    <table>
        <thead><tr><th>ID</th><th>Student</th><th>Section</th><th>Course</th><th>Status</th></tr></thead>
        <tbody>
            <?php foreach ($requests as $request): ?>
                <tr>
                    <td><?= htmlspecialchars($request['id']) ?></td>
                    <td><?= htmlspecialchars($request['student_name']) ?></td>
                    <td><?= htmlspecialchars($request['student_section'] ?? '') ?></td>
                    <td><?= htmlspecialchars($request['course_name']) ?></td>
                    <td><?= htmlspecialchars($request['status']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($requests)): ?><tr><td colspan="4">No requests submitted yet.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php render_footer();
