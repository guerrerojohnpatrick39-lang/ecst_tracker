<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('focal');

ensure_notification_field();
$user = current_user();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $allowedStatuses = ['Approved', 'Rejected'];

    $requestIds = [];
    if (!empty($_POST['request_ids'])) {
        $requestIds = array_filter(array_map('intval', (array)$_POST['request_ids']));
    } elseif (!empty($_POST['request_id'])) {
        $requestIds = [intval($_POST['request_id'])];
    }

    if (empty($requestIds) || !in_array($action, $allowedStatuses, true)) {
        $error = 'Invalid request action or no requests selected.';
    } else {
        $placeholders = implode(',', array_fill(0, count($requestIds), '?'));
        $notePrefix = $action === 'Approved' ? 'Focal approved request for ' : 'Focal rejected request for ';
        $approvalMessage = $action === 'Approved' ? 'Approved' : 'Rejected';
        $updateStmt = db()->prepare(
            'UPDATE requests r
             JOIN students s ON r.student_id = s.id
             SET r.status = ?, r.updated_at = current_timestamp(),
                 r.coordinator_notification = 1,
                 r.notes = CASE
                     WHEN COALESCE(r.notes, "") = "" THEN CONCAT(?, s.name, ". Message: ", ?)
                     ELSE CONCAT(r.notes, " | ", ?, s.name, ". Message: ", ?)
                 END
             WHERE r.id IN (' . $placeholders . ') AND r.focal_id = ? AND r.status = ?'
        );
        $params = array_merge([
            $action,
            $notePrefix,
            $approvalMessage,
            $notePrefix,
            $approvalMessage,
        ], $requestIds, [$user['id'], 'Pending']);
        $updateStmt->execute($params);
        if ($updateStmt->rowCount() > 0) {
            $updatedCount = $updateStmt->rowCount();
            $message = $updatedCount . ' request' . ($updatedCount === 1 ? '' : 's') . ' updated to ' . htmlspecialchars($action) . '.';
        } else {
            $error = 'Unable to update the selected request status(es). Make sure the selected pending requests are assigned to you.';
        }
    }
}

// Get filter parameters
$statusFilter = trim($_GET['status'] ?? '');
$courseFilter = intval($_GET['course'] ?? 0);
$dateFilter = trim($_GET['date'] ?? '');
$monthFilter = trim($_GET['month'] ?? '');
$yearFilter = trim($_GET['year'] ?? '');
$studentSearch = trim($_GET['student_search'] ?? '');

// Get courses list
$coursesStmt = db()->query('SELECT DISTINCT q.id, q.name FROM courses q ORDER BY q.name');
$courses = $coursesStmt->fetchAll();

// Get available years, months, and dates from requests
$datesStmt = db()->prepare('SELECT DISTINCT YEAR(r.updated_at) as year, MONTH(r.updated_at) as month, DAY(r.updated_at) as day
    FROM requests r
    WHERE r.focal_id = ?
    ORDER BY year DESC, month DESC, day DESC');
$datesStmt->execute([$user['id']]);
$datesData = $datesStmt->fetchAll();

$years = [];
$months = [];
$days = [];
foreach ($datesData as $date) {
    $year = $date['year'];
    $month = $date['month'];
    $day = $date['day'];
    if (!in_array($year, $years)) $years[] = $year;
    if (!in_array($month, $months)) $months[] = $month;
    if (!in_array($day, $days)) $days[] = $day;
}
sort($years);
rsort($years);
sort($months);
sort($days);

// Build filter query
$where = ['r.focal_id = ?'];
$params = [$user['id']];

if ($statusFilter) {
    $where[] = 'r.status = ?';
    $params[] = $statusFilter;
}

if ($courseFilter) {
    $where[] = 'q.id = ?';
    $params[] = $courseFilter;
}

if ($dayFilter = intval($dateFilter)) {
    $where[] = 'DAY(r.updated_at) = ?';
    $params[] = $dayFilter;
}

if ($monthFilter) {
    $where[] = 'MONTH(r.updated_at) = ?';
    $params[] = intval($monthFilter);
}

if ($yearFilter) {
    $where[] = 'YEAR(r.updated_at) = ?';
    $params[] = intval($yearFilter);
}

if ($studentSearch) {
    $where[] = '(s.name LIKE ? OR s.student_no LIKE ?)';
    $params[] = '%' . $studentSearch . '%';
    $params[] = '%' . $studentSearch . '%';
}

$whereSql = implode(' AND ', $where);

$requestsStmt = db()->prepare("SELECT r.id, s.name AS student_name, s.section AS student_section, q.name AS course_name, cu.name AS curriculum_name, r.status, r.notes, r.updated_at
    FROM requests r
    JOIN students s ON r.student_id = s.id
    JOIN curriculums cu ON r.curriculum_id = cu.id
    JOIN courses q ON r.course_id = q.id
    WHERE $whereSql
    ORDER BY r.updated_at DESC");
$requestsStmt->execute($params);
$requests = $requestsStmt->fetchAll();

render_head('Coordinator Requests');
render_sidebar('requests.php');
render_header('Coordinator Requests', 'Review and manage assessment requests assigned to you.');
?>
<?php if ($message): ?><div class="alert"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<style>
    .requests-page .filter-card {
        margin-bottom: 24px;
    }
    .requests-page .filter-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
        gap: 14px;
        align-items: end;
    }
    .requests-page .filter-grid label {
        display: block;
        margin-bottom: 6px;
        font-weight: 600;
        color: #23304f;
        font-size: 0.93rem;
    }
    .requests-page .filter-grid input,
    .requests-page .filter-grid select {
        width: 100%;
        padding: 10px 12px;
        border: 1px solid rgba(27, 113, 255, 0.15);
        border-radius: 14px;
        background: rgba(255,255,255,0.98);
        box-shadow: inset 0 2px 6px rgba(18, 45, 88, 0.05);
        color: #1f2954;
        font-size: 0.95rem;
    }
    .requests-page .filter-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
        justify-content: flex-end;
    }
    .requests-page .filter-actions a.button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 110px;
    }
    .requests-page .batch-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        align-items: center;
        margin-bottom: 16px;
    }
    .requests-page .table-wrapper {
        overflow-x: auto;
        padding-bottom: 4px;
    }
    .requests-page table {
        min-width: 900px;
    }
    .requests-page th,
    .requests-page td {
        white-space: nowrap;
    }
    .requests-page td {
        vertical-align: middle;
    }
    .requests-page .actions-cell {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        align-items: center;
    }
    .requests-page .actions-cell form {
        margin: 0;
    }
</style>

<div class="card filter-card requests-page">
    <form method="get" style="padding-bottom: 12px; border-bottom: 1px solid rgba(34, 48, 79, 0.08);">
        <div class="filter-grid">
            <div>
                <label for="status">Status</label>
                <select id="status" name="status">
                    <option value="">All</option>
                    <option value="Pending" <?= $statusFilter === 'Pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="Approved" <?= $statusFilter === 'Approved' ? 'selected' : '' ?>>Approved</option>
                    <option value="Rejected" <?= $statusFilter === 'Rejected' ? 'selected' : '' ?>>Rejected</option>
                    <option value="Completed" <?= $statusFilter === 'Completed' ? 'selected' : '' ?>>Completed</option>
                </select>
            </div>
            <div>
                <label for="course">Course</label>
                <select id="course" name="course">
                    <option value="">All</option>
                    <?php foreach ($courses as $course): ?>
                        <option value="<?= $course['id'] ?>" <?= $courseFilter === intval($course['id']) ? 'selected' : '' ?>><?= htmlspecialchars($course['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="date">Date</label>
                <select id="date" name="date">
                    <option value="">All</option>
                    <?php foreach ($days as $day): ?>
                        <option value="<?= $day ?>" <?= $dateFilter == $day ? 'selected' : '' ?>><?= str_pad($day, 2, '0', STR_PAD_LEFT) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="month">Month</label>
                <select id="month" name="month">
                    <option value="">All</option>
                    <?php 
                    $monthNames = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
                    foreach ($months as $month): ?>
                        <option value="<?= $month ?>" <?= $monthFilter == $month ? 'selected' : '' ?>><?= $monthNames[intval($month)] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="year">Year</label>
                <select id="year" name="year">
                    <option value="">All</option>
                    <?php foreach ($years as $year): ?>
                        <option value="<?= $year ?>" <?= $yearFilter == $year ? 'selected' : '' ?>><?= $year ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="student_search">Search Student</label>
                <input type="text" id="student_search" name="student_search" placeholder="Name or ID" value="<?= htmlspecialchars($studentSearch) ?>">
            </div>
        </div>
        <div class="filter-actions">
            <button type="submit" class="button secondary">Filter</button>
            <a href="requests.php" class="button secondary">Clear</a>
        </div>
    </form>
</div>

<div class="card requests-page">
    <form method="post" id="batchForm" class="batch-actions">
        <button class="button primary" type="submit" name="action" value="Approved">Approve Selected</button>
        <button class="button danger" type="submit" name="action" value="Rejected">Reject Selected</button>
        <span class="note-text">Select pending requests to approve or reject them in batch.</span>
    </form>
    <div class="table-wrapper">
        <table>
        <thead>
            <tr><th><input type="checkbox" id="selectAllRequests"></th><th>ID</th><th>Student</th><th>Section</th><th>Course</th><th>Curriculum</th><th>Status</th><th>Notes</th><th>Updated At</th><th>Action</th></tr>
        </thead>
        <tbody>
            <?php foreach ($requests as $request): ?>
                <tr>
                    <td>
                        <input type="checkbox" name="request_ids[]" form="batchForm" value="<?= htmlspecialchars($request['id']) ?>" <?= $request['status'] === 'Pending' ? '' : 'disabled' ?> />
                    </td>
                    <td><?= htmlspecialchars($request['id']) ?></td>
                    <td><?= htmlspecialchars($request['student_name']) ?></td>
                    <td><?= htmlspecialchars($request['student_section'] ?? '') ?></td>
                    <td><?= htmlspecialchars($request['course_name']) ?></td>
                    <td><?= htmlspecialchars($request['curriculum_name']) ?></td>
                    <td><?= htmlspecialchars($request['status']) ?></td>
                    <td><?= htmlspecialchars($request['notes']) ?></td>
                    <td><?= htmlspecialchars($request['updated_at']) ?></td>
                    <td>
                        <?php if ($request['status'] === 'Pending'): ?>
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
                        <?php else: ?>
                            <span style="color:#55606f; font-size:0.95rem;">No actions</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($requests)): ?><tr><td colspan="10">No coordinator requests available.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const selectAll = document.getElementById('selectAllRequests');
    if (!selectAll) return;

    selectAll.addEventListener('change', function() {
        document.querySelectorAll('input[name="request_ids[]"][form="batchForm"]:not(:disabled)').forEach(function(checkbox) {
            checkbox.checked = selectAll.checked;
        });
    });
});
</script>
<?php render_footer();
