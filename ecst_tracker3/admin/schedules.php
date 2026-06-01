<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');

$message = '';
$error = '';

// Handle schedule approval/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['approval_action'])) {
    $approvalAction = $_POST['approval_action'];
    $allowedApprovals = ['Approved', 'Rejected'];

    if (!in_array($approvalAction, $allowedApprovals, true)) {
        $error = 'Invalid approval action.';
    } elseif (isset($_POST['schedule_ids']) && is_array($_POST['schedule_ids'])) {
        $scheduleIds = array_map('intval', $_POST['schedule_ids']);
        $scheduleIds = array_filter($scheduleIds, fn($id) => $id > 0);

        if (empty($scheduleIds)) {
            $error = 'Please select at least one pending schedule to update.';
        } else {
            $placeholders = implode(',', array_fill(0, count($scheduleIds), '?'));
            $updateStmt = db()->prepare("UPDATE schedules SET approval_status = ? WHERE id IN ($placeholders) AND approval_status = ?");
            $params = array_merge([$approvalAction], $scheduleIds, ['Pending']);
            $updateStmt->execute($params);
            if ($updateStmt->rowCount() > 0) {
                $message = 'Schedule approval status updated to ' . htmlspecialchars($approvalAction) . ' for selected schedules.';
            } else {
                $error = 'Unable to update selected schedule approval statuses. Only pending schedule requests can be approved or rejected.';
            }
        }
    } elseif (isset($_POST['schedule_id'])) {
        $scheduleId = intval($_POST['schedule_id']);

        if ($scheduleId <= 0) {
            $error = 'Invalid approval action.';
        } else {
            $updateStmt = db()->prepare('UPDATE schedules SET approval_status = ? WHERE id = ? AND approval_status = ?');
            $updateStmt->execute([$approvalAction, $scheduleId, 'Pending']);
            if ($updateStmt->rowCount() > 0) {
                $message = 'Schedule approval status updated to ' . htmlspecialchars($approvalAction) . '.';
            } else {
                $error = 'Unable to update schedule approval status. Only pending schedule requests can be approved or rejected.';
            }
        }
    }
}

// Handle schedule status change (Scheduled, Completed, Cancelled)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['schedule_id'], $_POST['action']) && !isset($_POST['approval_action'])) {
    $scheduleId = intval($_POST['schedule_id']);
    $action = $_POST['action'];
    $allowedStatuses = ['Scheduled', 'Completed', 'Cancelled'];

    if ($scheduleId <= 0 || !in_array($action, $allowedStatuses, true)) {
        $error = 'Invalid schedule action.';
    } else {
        $updateStmt = db()->prepare('UPDATE schedules SET status = ? WHERE id = ? AND approval_status = ?');
        $updateStmt->execute([$action, $scheduleId, 'Approved']);
        if ($updateStmt->rowCount() > 0) {
            $message = 'Schedule status updated to ' . htmlspecialchars($action) . '.';
        } else {
            $error = 'Unable to update schedule status. Only admin-approved schedules can change status.';
        }
    }
}

$approvalFilter = trim($_GET['approval'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$courseFilter = intval($_GET['course'] ?? 0);
date_default_timezone_set('UTC');
$scheduledDate = trim($_GET['date'] ?? '');
$courses = db()->query('SELECT id, name FROM courses ORDER BY name')->fetchAll();
$where = [];
$params = [];
if ($approvalFilter) {
    $where[] = 'sch.approval_status = ?';
    $params[] = $approvalFilter;
}
if ($statusFilter) {
    $where[] = 'sch.status = ?';
    $params[] = $statusFilter;
}
if ($courseFilter) {
    $where[] = 'q.id = ?';
    $params[] = $courseFilter;
}
if ($scheduledDate) {
    $where[] = 'sch.scheduled_date = ?';
    $params[] = $scheduledDate;
}

$sql = 'SELECT sch.id, sch.scheduled_date, sch.location, sch.status, sch.approval_status, s.name AS student_name, s.section AS student_section, q.name AS course_name, ca.assessment_name, cu.name AS curriculum_name, u1.full_name AS coordinator_name, u2.full_name AS focal_name
    FROM schedules sch
    JOIN assessments a ON sch.assessment_id = a.id
    LEFT JOIN course_assessments ca ON a.course_assessment_id = ca.id
    JOIN students s ON a.student_id = s.id
    JOIN courses q ON a.course_id = q.id
    JOIN curriculums cu ON a.curriculum_id = cu.id
    JOIN requests r ON r.student_id = a.student_id
        AND r.course_id = a.course_id
        AND r.curriculum_id = a.curriculum_id
    JOIN users u1 ON r.coordinator_id = u1.id
    JOIN users u2 ON r.focal_id = u2.id';

if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY sch.scheduled_date ASC';

$schedulesStmt = db()->prepare($sql);
$schedulesStmt->execute($params);
$schedules = $schedulesStmt->fetchAll();

render_head('Assessment Schedules');
render_sidebar('schedules.php');
render_header('Assessment Schedules', 'Manage assessment schedules and approvals.');
?>
<?php if ($message): ?><div class="alert"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<div class="card">
    <div class="filter-bar">
        <form method="get">
            <label for="approval">Approval Status:</label>
            <select id="approval" name="approval">
                <option value="">All approval statuses</option>
                <option value="Pending" <?= $approvalFilter === 'Pending' ? 'selected' : '' ?>>Pending</option>
                <option value="Approved" <?= $approvalFilter === 'Approved' ? 'selected' : '' ?>>Approved</option>
                <option value="Rejected" <?= $approvalFilter === 'Rejected' ? 'selected' : '' ?>>Rejected</option>
            </select>
            <label for="status">Schedule Status:</label>
            <select id="status" name="status">
                <option value="">All statuses</option>
                <option value="Scheduled" <?= $statusFilter === 'Scheduled' ? 'selected' : '' ?>>Scheduled</option>
                <option value="Completed" <?= $statusFilter === 'Completed' ? 'selected' : '' ?>>Completed</option>
                <option value="Cancelled" <?= $statusFilter === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
            </select>
            <label for="course">Course:</label>
            <select id="course" name="course">
                <option value="">All courses</option>
                <?php foreach ($courses as $course): ?>
                    <option value="<?= htmlspecialchars($course['id']) ?>" <?= $courseFilter === intval($course['id']) ? 'selected' : '' ?>><?= htmlspecialchars($course['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <label for="date">Date:</label>
            <input id="date" type="date" name="date" value="<?= htmlspecialchars($scheduledDate) ?>">
            <button class="button secondary" type="submit">Apply</button>
        </form>
    </div>
    <form method="post" id="batch-actions">
        <div class="batch-action-bar" style="margin-bottom: 1rem; display:flex; gap:0.75rem; align-items:center;">
            <button class="button primary" type="submit" name="approval_action" value="Approved">Batch Approve</button>
            <button class="button danger" type="submit" name="approval_action" value="Rejected">Batch Reject</button>
            <span style="color:#55606f; font-size:0.95rem;">Select pending schedules to update approval status.</span>
        </div>
    </form>
    <table>
        <thead>
            <tr>
                <th><input type="checkbox" id="select-all"></th>
                <th>ID</th>
                <th>Date</th>
                <th>Student</th>
                <th>Section</th>
                <th>Course</th>
                <th>Assessment</th>
                <th>Curriculum</th>
                <th>Focal</th>
                <th>Location</th>
                <th>Schedule Status</th>
                <th>Approval Status</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($schedules as $schedule): ?>
                <tr>
                    <td>
                        <?php if ($schedule['approval_status'] === 'Pending'): ?>
                            <input type="checkbox" name="schedule_ids[]" value="<?= htmlspecialchars($schedule['id']) ?>" form="batch-actions">
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($schedule['id']) ?></td>
                    <td><?= htmlspecialchars($schedule['scheduled_date']) ?></td>
                    <td><?= htmlspecialchars($schedule['student_name']) ?></td>
                    <td><?= htmlspecialchars($schedule['student_section'] ?? '') ?></td>
                    <td><?= htmlspecialchars($schedule['course_name']) ?></td>
                    <td><?= htmlspecialchars($schedule['assessment_name'] ?? '') ?></td>
                    <td><?= htmlspecialchars($schedule['curriculum_name']) ?></td>
                    <td><?= htmlspecialchars($schedule['focal_name']) ?></td>
                    <td><?= htmlspecialchars($schedule['location']) ?></td>
                    <td><?= htmlspecialchars($schedule['status']) ?></td>
                    <td>
                        <span style="padding: 4px 8px; border-radius: 4px; font-weight: bold;
                            <?php if ($schedule['approval_status'] === 'Approved'): ?>
                                background-color: #4caf50; color: white;
                            <?php elseif ($schedule['approval_status'] === 'Rejected'): ?>
                                background-color: #f44336; color: white;
                            <?php else: ?>
                                background-color: #ff9800; color: white;
                            <?php endif; ?>
                        ">
                            <?= htmlspecialchars($schedule['approval_status']) ?>
                        </span>
                    </td>
                    <td>
                        <?php if ($schedule['approval_status'] === 'Pending'): ?>
                            <form method="post" style="display:inline-block; margin-right:6px;">
                                <input type="hidden" name="schedule_id" value="<?= htmlspecialchars($schedule['id']) ?>">
                                <input type="hidden" name="approval_action" value="Approved">
                                <button class="button primary" type="submit">Approve</button>
                            </form>
                            <form method="post" style="display:inline-block;">
                                <input type="hidden" name="schedule_id" value="<?= htmlspecialchars($schedule['id']) ?>">
                                <input type="hidden" name="approval_action" value="Rejected">
                                <button class="button danger" type="submit">Reject</button>
                            </form>
                        <?php elseif ($schedule['approval_status'] === 'Approved' && $schedule['status'] === 'Scheduled'): ?>
                            <form method="post" style="display:inline-block; margin-right:6px;">
                                <input type="hidden" name="schedule_id" value="<?= htmlspecialchars($schedule['id']) ?>">
                                <input type="hidden" name="action" value="Completed">
                                <button class="button secondary" type="submit">Mark Completed</button>
                            </form>
                            <form method="post" style="display:inline-block;">
                                <input type="hidden" name="schedule_id" value="<?= htmlspecialchars($schedule['id']) ?>">
                                <input type="hidden" name="action" value="Cancelled">
                                <button class="button danger" type="submit">Cancel</button>
                            </form>
                        <?php else: ?>
                            <span style="color:#55606f; font-size:0.95rem;">No actions</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($schedules)): ?><tr><td colspan="13">No schedules found.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const selectAll = document.querySelector('#select-all');
        if (!selectAll) {
            return;
        }

        selectAll.addEventListener('change', function () {
            const checkboxes = document.querySelectorAll('input[name="schedule_ids[]"]');
            checkboxes.forEach(function (checkbox) {
                checkbox.checked = selectAll.checked;
            });
        });
    });
</script>
<?php render_footer();
