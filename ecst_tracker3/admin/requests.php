<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');

$message = '';
$error = '';
$user = current_user();

// Handle batch approval/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['batch_action'])) {
    $batchAction = $_POST['batch_action'];
    $requestIds = isset($_POST['request_ids']) && is_array($_POST['request_ids']) ? $_POST['request_ids'] : [];
    $requestIds = array_map('intval', array_filter($requestIds));
    $allowedActions = ['Approve', 'Reject'];
    $allowedStatuses = ['Approved', 'Rejected'];
    
    if (empty($requestIds) || !in_array($batchAction, $allowedActions, true)) {
        $error = 'Invalid batch action or no requests selected.';
    } else {
        $status = $allowedStatuses[array_search($batchAction, $allowedActions)];
        $placeholders = implode(',', array_fill(0, count($requestIds), '?'));
        
        // Verify all selected requests are pending and have schedule requests
        $verifyStmt = db()->prepare(
            "SELECT COUNT(*) FROM requests r
            WHERE r.id IN ($placeholders) 
            AND r.status = 'Pending'
            AND EXISTS (
                SELECT 1 FROM assessments a
                JOIN schedules sch ON sch.assessment_id = a.id
                WHERE a.student_id = r.student_id
                  AND a.course_id = r.course_id
                  AND a.curriculum_id = r.curriculum_id
                  AND a.course_assessment_id = r.course_assessment_id
                  AND sch.approval_status = 'Pending'
            )"
        );
        $verifyStmt->execute($requestIds);
        $validCount = intval($verifyStmt->fetchColumn());
        
        if ($validCount === count($requestIds)) {
            // Update all selected requests
            $updateStmt = db()->prepare(
                "UPDATE requests SET status = ?, updated_at = current_timestamp() 
                 WHERE id IN ($placeholders) AND status = 'Pending'"
            );
            $updateParams = array_merge([$status], $requestIds);
            $updateStmt->execute($updateParams);
            $updatedCount = $updateStmt->rowCount();
            
            if ($updatedCount > 0) {
                $message = $updatedCount . ' request(s) successfully ' . strtolower($batchAction) . 'ed.';
            } else {
                $error = 'Unable to update the selected requests. Please refresh and try again.';
            }
        } else {
            $error = 'One or more selected requests cannot be approved right now. They must be pending and have a focal schedule request.';
        }
    }
}

// Handle single approval/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_id'], $_POST['action']) && empty($_POST['batch_action'])) {
    $requestId = intval($_POST['request_id']);
    $action = $_POST['action'];
    $allowedStatuses = ['Approved', 'Rejected'];

    if ($requestId <= 0 || !in_array($action, $allowedStatuses, true)) {
        $error = 'Invalid request action.';
    } else {
        $verifyStmt = db()->prepare('SELECT COUNT(*) FROM requests r
            JOIN assessments a ON a.student_id = r.student_id
                AND a.course_id = r.course_id
                AND a.curriculum_id = r.curriculum_id
                AND a.course_assessment_id = r.course_assessment_id
            JOIN schedules sch ON sch.assessment_id = a.id
            WHERE r.id = ? AND r.status = ? AND sch.approval_status = ?');
        $verifyStmt->execute([$requestId, 'Pending', 'Pending']);

        if ($verifyStmt->fetchColumn() === 0) {
            $error = 'Cannot change this request right now. The focal officer must first submit a schedule request.';
        } else {
            $updateStmt = db()->prepare('UPDATE requests SET status = ?, updated_at = current_timestamp() WHERE id = ? AND status = ?');
            $updateStmt->execute([$action, $requestId, 'Pending']);
            if ($updateStmt->rowCount() > 0) {
                $message = 'Request status updated to ' . htmlspecialchars($action) . '.';
            } else {
                $error = 'Unable to update the request status. Please refresh and try again.';
            }
        }
    }
}

$statusFilter = trim($_GET['status'] ?? '');
$courseFilter = intval($_GET['course'] ?? 0);
$courses = db()->query('SELECT id, name FROM courses ORDER BY name')->fetchAll();
$where = [];
$params = [];
if ($statusFilter) {
    $where[] = 'r.status = ?';
    $params[] = $statusFilter;
}
if ($courseFilter) {
    $where[] = 'r.course_id = ?';
    $params[] = $courseFilter;
}
$sql = 'SELECT r.id, s.name AS student_name, s.section AS student_section, q.name AS course_name, cu.name AS curriculum_name, 
        ca.assessment_name, u1.full_name AS coordinator_name, u2.full_name AS focal_name, r.status, r.notes, r.created_at, r.updated_at,
        EXISTS (
            SELECT 1 FROM assessments a
            JOIN schedules sch ON sch.assessment_id = a.id
            WHERE a.student_id = r.student_id
              AND a.course_id = r.course_id
              AND a.curriculum_id = r.curriculum_id
              AND a.course_assessment_id = r.course_assessment_id
              AND sch.approval_status = ?
        ) AS has_schedule_request
    FROM requests r
    JOIN students s ON r.student_id = s.id
    JOIN courses q ON r.course_id = q.id
    JOIN curriculums cu ON r.curriculum_id = cu.id
    JOIN course_assessments ca ON r.course_assessment_id = ca.id
    JOIN users u1 ON r.coordinator_id = u1.id
    JOIN users u2 ON r.focal_id = u2.id';
if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY r.created_at DESC';
$requestsStmt = db()->prepare($sql);
array_unshift($params, 'Pending');
$requestsStmt->execute($params);
$requests = $requestsStmt->fetchAll();

render_head('Request Monitor');
render_sidebar('requests.php');
render_header('Request Monitor', 'Monitor coordinator requests and update approval status.');
?>
<?php if ($message): ?><div class="alert"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<div class="card">
    <div class="filter-bar">
        <form method="get" style="display: flex; gap: 15px; align-items: flex-end;">
            <div style="flex: 1;">
                <label for="status">Filter by status:</label>
                <select id="status" name="status">
                    <option value="">All statuses</option>
                    <option value="Pending" <?= $statusFilter === 'Pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="Approved" <?= $statusFilter === 'Approved' ? 'selected' : '' ?>>Approved</option>
                    <option value="Rejected" <?= $statusFilter === 'Rejected' ? 'selected' : '' ?>>Rejected</option>
                    <option value="Completed" <?= $statusFilter === 'Completed' ? 'selected' : '' ?>>Completed</option>
                </select>
            </div>
            <div style="flex: 1;">
                <label for="course">Course:</label>
                <select id="course" name="course">
                    <option value="">All courses</option>
                    <?php foreach ($courses as $course): ?>
                        <option value="<?= $course['id'] ?>" <?= $courseFilter === intval($course['id']) ? 'selected' : '' ?>><?= htmlspecialchars($course['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="button secondary" type="submit">Filter</button>
        </form>
    </div>

    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Student</th>
                <th>Section</th>
                <th>Course</th>
                <th>Assessment Type</th>
                <th>Curriculum</th>
                <th>Coordinator</th>
                <th>Focal</th>
                <th>Status</th>
                <th>Notes</th>
                <th>Updated</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($requests as $request): ?>
                <tr>
                        <td><?= htmlspecialchars($request['id']) ?></td>
                    <td><?= htmlspecialchars($request['student_name']) ?></td>
                    <td><?= htmlspecialchars($request['student_section'] ?? '') ?></td>
                    <td><?= htmlspecialchars($request['course_name']) ?></td>
                    <td><?= htmlspecialchars($request['assessment_name']) ?></td>
                    <td><?= htmlspecialchars($request['curriculum_name']) ?></td>
                    <td><?= htmlspecialchars($request['coordinator_name']) ?></td>
                    <td><?= htmlspecialchars($request['focal_name']) ?></td>
                    <td><?= htmlspecialchars($request['status']) ?></td>
                    <td><?= htmlspecialchars($request['notes']) ?></td>
                    <td><?= htmlspecialchars($request['updated_at'] ?? $request['created_at']) ?></td>
                    <td>
                        <?php if ($request['status'] === 'Pending' && $request['has_schedule_request']): ?>
                            <form method="post" style="display:inline-block; margin-right:6px;">
                                <input type="hidden" name="request_id" value="<?= htmlspecialchars($request['id']) ?>">
                                <input type="hidden" name="action" value="Approved">
                                <button class="button primary" type="submit">Approve</button>
                            </form>
                            <form method="post" style="display:inline-block;">
                                <input type="hidden" name="request_id" value="<?= htmlspecialchars($request['id']) ?>">
                                <input type="hidden" name="action" value="Rejected">
                                <button class="button danger" type="submit">Reject</button>
                            </form>
                        <?php elseif ($request['status'] === 'Pending'): ?>
                            <span style="color:#55606f; font-size:0.95rem;">Awaiting focal schedule request</span>
                        <?php else: ?>
                            <span style="color:#55606f; font-size:0.95rem;">No actions</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($requests)): ?><tr><td colspan="12">No requests found.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>


<?php render_footer();
