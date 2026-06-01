<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('coordinator');

ensure_notification_field();
$user = current_user();
$approvalInboxCountStmt = db()->prepare('SELECT COUNT(*) FROM requests WHERE coordinator_id = ? AND coordinator_notification = 1');
$approvalInboxCountStmt->execute([$user['id']]);
$approvalInboxCount = $approvalInboxCountStmt->fetchColumn();

$messageInboxCountStmt = db()->prepare('SELECT COUNT(*) FROM messages WHERE recipient_id = ? AND message_notification = 1');
$messageInboxCountStmt->execute([$user['id']]);
$messageInboxCount = $messageInboxCountStmt->fetchColumn();

db()->prepare('UPDATE requests SET coordinator_notification = 0 WHERE coordinator_id = ? AND coordinator_notification = 1')->execute([$user['id']]);
db()->prepare('UPDATE messages SET message_notification = 0 WHERE recipient_id = ? AND message_notification = 1')->execute([$user['id']]);

$requestsStmt = db()->prepare('SELECT r.id, s.name AS student_name, s.section AS student_section, q.name AS course_name, ca.assessment_name, cu.name AS curriculum_name, u.full_name AS focal_name, r.status, r.notes, r.updated_at, "request" AS msg_type
    FROM requests r
    JOIN students s ON r.student_id = s.id
    JOIN courses q ON r.course_id = q.id
    JOIN curriculums cu ON r.curriculum_id = cu.id
    LEFT JOIN course_assessments ca ON r.course_assessment_id = ca.id
    JOIN users u ON r.focal_id = u.id
    WHERE r.coordinator_id = ?
    ORDER BY r.updated_at DESC');
$requestsStmt->execute([$user['id']]);
$requests = $requestsStmt->fetchAll();
$messagesStmt = db()->prepare('SELECT m.id, COALESCE(m.external_sender, u.full_name) AS sender_name, m.subject, m.body, m.created_at, "message" AS msg_type
    FROM messages m
    LEFT JOIN users u ON m.sender_id = u.id
    WHERE m.recipient_id = ?
    ORDER BY m.created_at DESC');
$messagesStmt->execute([$user['id']]);
$messages = $messagesStmt->fetchAll();

function format_message_body($text) {
    $escaped = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $linked = preg_replace(
        '/((?:https?:\/\/|\.\.\/uploads\/|\/uploads\/)[^\s<]+)/i',
        '<a href="$1" target="_blank" rel="noreferrer noopener">$1</a>',
        $escaped
    );
    return nl2br($linked);
}

$allItems = array_merge($requests, $messages);
usort($allItems, function($a, $b) {
    $dateA = strtotime($a['updated_at'] ?? $a['created_at']);
    $dateB = strtotime($b['updated_at'] ?? $b['created_at']);
    return $dateB - $dateA;
});

$totalInboxCount = intval($approvalInboxCount) + intval($messageInboxCount);

render_head('Coordinator Inbox');
render_sidebar('inbox.php');
render_header('Inbox', 'View your request updates and pending items.');
?>
<div class="card">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Student</th>
                <th>Section</th>
                <th>Course</th>
                <th>Request Type</th>
                <th>Curriculum</th>
                <th>Focal</th>
                <th>Status</th>
                <th>Notes</th>
                <th>Updated</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($allItems as $item): ?>
                <tr>
                    <?php if ($item['msg_type'] === 'request'): ?>
                        <td><?= htmlspecialchars($item['id']) ?></td>
                        <td><?= htmlspecialchars($item['student_name']) ?></td>
                        <td><?= htmlspecialchars($item['student_section'] ?? '') ?></td>
                        <td><?= htmlspecialchars($item['course_name']) ?></td>
                        <td><?= htmlspecialchars($item['assessment_name'] ?? '') ?></td>
                        <td><?= htmlspecialchars($item['curriculum_name']) ?></td>
                        <td><?= htmlspecialchars($item['focal_name']) ?></td>
                        <td><?= htmlspecialchars($item['status']) ?></td>
                        <td><?= htmlspecialchars($item['notes']) ?></td>
                        <td><?= htmlspecialchars($item['updated_at'] ?? '') ?></td>
                    <?php else: ?>
                        <td><?= htmlspecialchars($item['id']) ?></td>
                        <td colspan="5"><?= htmlspecialchars($item['sender_name']) ?></td>
                        <td colspan="2"><strong><?= htmlspecialchars($item['subject']) ?></strong></td>
                        <td><?= format_message_body($item['body']) ?></td>
                        <td><?= htmlspecialchars($item['created_at']) ?></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($allItems)): ?><tr><td colspan="10">No inbox messages found.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php render_footer();
