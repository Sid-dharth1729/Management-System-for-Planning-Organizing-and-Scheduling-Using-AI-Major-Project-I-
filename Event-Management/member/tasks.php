<?php
/**
 * Team Member Assigned Tasks & Progress Update
 * Strictly enforces ownership: Team Members can only view and update tasks assigned to them.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

require_member();

$userId = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_progress') {
        $taskId   = (int) ($_POST['task_id'] ?? 0);
        $status   = $_POST['status'] ?? 'Pending';
        $progress = max(0, min(100, (int) ($_POST['progress'] ?? 0)));

        if (!in_array($status, ['Pending', 'In Progress', 'Completed'], true)) {
            $status = 'Pending';
        }
        if ($status === 'Completed') {
            $progress = 100;
        } elseif ($progress === 100) {
            $status = 'Completed';
        } elseif ($status === 'Pending' && $progress > 0) {
            $status = 'In Progress';
        }

        // Verify ownership strictly before updating
        $chk = $conn->prepare('SELECT id, title FROM tasks WHERE id = ? AND assigned_to = ? LIMIT 1');
        $chk->bind_param('ii', $taskId, $userId);
        $chk->execute();
        $ownedTask = $chk->get_result()->fetch_assoc();
        $chk->close();

        if (!$ownedTask) {
            set_flash('danger', 'Unauthorized action: You can only update tasks assigned to you.');
            redirect_to('member/tasks.php');
        }

        $conn->begin_transaction();
        try {
            $upd = $conn->prepare('UPDATE tasks SET status = ?, progress = ? WHERE id = ? AND assigned_to = ?');
            $upd->bind_param('siii', $status, $progress, $taskId, $userId);
            $upd->execute();
            $upd->close();

            $taskTitle = $ownedTask['title'];
            log_activity($conn, $userId, 'Updated Task Progress', 'task', $taskId, "Updated \"{$taskTitle}\" to {$status} ({$progress}%).");
            notify_admins(
                $conn,
                'Task Progress Updated',
                current_user_name() . " updated \"{$taskTitle}\" to {$status} ({$progress}%).",
                'task',
                'admin/tasks.php'
            );

            $conn->commit();
            set_flash('success', 'Task progress updated.');
        } catch (Throwable $e) {
            $conn->rollback();
            set_flash('danger', 'Failed to update task progress.');
        }

        redirect_to('member/tasks.php');
    }
}

$search        = trim($_GET['search'] ?? '');
$statusFilter  = $_GET['status'] ?? '';
$projectFilter = (int) ($_GET['project_id'] ?? 0);
$page          = max(1, (int) ($_GET['page'] ?? 1));

$where  = ['t.assigned_to = ?'];
$types  = 'i';
$params = [$userId];

if ($search !== '') {
    $where[] = '(t.title LIKE ? OR t.description LIKE ?)';
    $like = '%' . $search . '%';
    $types .= 'ss';
    $params[] = $like;
    $params[] = $like;
}
if ($statusFilter !== '') {
    $where[] = 't.status = ?';
    $types .= 's';
    $params[] = $statusFilter;
}
if ($projectFilter > 0) {
    $where[] = 't.project_id = ?';
    $types .= 'i';
    $params[] = $projectFilter;
}

$whereSql = 'WHERE ' . implode(' AND ', $where);

$countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM tasks t {$whereSql}");
$countStmt->bind_param($types, ...$params);
$countStmt->execute();
$totalItems = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
$countStmt->close();

$meta = paginate_meta($totalItems, $page, ITEMS_PER_PAGE);

$listSql = "SELECT t.*, p.name AS project_name
            FROM tasks t
            INNER JOIN projects p ON p.id = t.project_id
            {$whereSql}
            ORDER BY FIELD(t.status, 'Pending', 'In Progress', 'Completed'), t.due_date ASC
            LIMIT ? OFFSET ?";

$listStmt = $conn->prepare($listSql);
$listTypes = $types . 'ii';
$listParams = array_merge($params, [$meta['per_page'], $meta['offset']]);
$listStmt->bind_param($listTypes, ...$listParams);
$listStmt->execute();
$tasks = $listStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$listStmt->close();

$pageTitle = 'My Tasks';
$activeNav = 'tasks';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <form method="GET" action="" class="d-flex flex-wrap gap-2">
        <input type="text" name="search" class="form-control form-control-sm" style="width: 210px;" placeholder="Search my tasks..." value="<?= e($search) ?>">
        <select name="status" class="form-select form-select-sm" style="width: 150px;">
            <option value="">All Statuses</option>
            <?php foreach (['Pending', 'In Progress', 'Completed'] as $st): ?>
                <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-funnel me-1"></i>Filter</button>
        <?php if ($search !== '' || $statusFilter !== '' || $projectFilter > 0): ?>
            <a href="<?= e(app_url('member/tasks.php')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
        <?php endif; ?>
    </form>
</div>

<div class="card card-modern">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Task</th>
                    <th>Project</th>
                    <th>Priority</th>
                    <th>Progress</th>
                    <th>Due Date</th>
                    <th>Status</th>
                    <th class="text-end">Update</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($tasks)): ?>
                    <tr><td colspan="7" class="text-center py-4 text-muted">No tasks assigned to you matching this filter.</td></tr>
                <?php else: ?>
                    <?php $today = date('Y-m-d'); ?>
                    <?php foreach ($tasks as $t): ?>
                        <?php $isOverdue = ($t['status'] !== 'Completed' && $t['due_date'] < $today); ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($t['title']) ?></div>
                                <div class="small text-muted text-truncate" style="max-width: 260px;"><?= e($t['description']) ?></div>
                            </td>
                            <td class="small"><?= e($t['project_name']) ?></td>
                            <td><span class="badge <?= priority_badge_class($t['priority']) ?>"><?= e($t['priority']) ?></span></td>
                            <td style="min-width: 120px;">
                                <div class="small fw-medium mb-1"><?= (int) $t['progress'] ?>%</div>
                                <div class="progress" style="height: 5px;">
                                    <div class="progress-bar bg-primary" style="width: <?= (int) $t['progress'] ?>%"></div>
                                </div>
                            </td>
                            <td class="small <?= $isOverdue ? 'text-danger fw-semibold' : '' ?>">
                                <?= e(format_date($t['due_date'])) ?>
                                <?= $isOverdue ? '<span class="badge bg-danger ms-1">Overdue</span>' : '' ?>
                            </td>
                            <td><span class="badge <?= status_badge_class($t['status']) ?>"><?= e($t['status']) ?></span></td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-outline-primary"
                                        data-bs-toggle="modal" data-bs-target="#memberTaskModal"
                                        onclick='openMemberTaskModal(<?= json_encode($t, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                    <i class="bi bi-sliders me-1"></i>Update
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($meta['total_pages'] > 1): ?>
        <div class="card-footer bg-white py-3">
            <?= render_pagination($meta, ['search' => $search, 'status' => $statusFilter, 'project_id' => $projectFilter]) ?>
        </div>
    <?php endif; ?>
</div>

<!-- Update Task Progress Modal -->
<div class="modal fade" id="memberTaskModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="" class="modal-content needs-single-submit">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_progress">
            <input type="hidden" name="task_id" id="mtId" value="0">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Update Task Progress</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <div class="fw-semibold" id="mtTitle"></div>
                    <div class="small text-muted" id="mtDesc"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-medium">Status</label>
                    <select name="status" id="mtStatus" class="form-select">
                        <option value="Pending">Pending</option>
                        <option value="In Progress">In Progress</option>
                        <option value="Completed">Completed</option>
                    </select>
                </div>
                <div class="mb-0">
                    <label class="form-label small fw-medium">Progress: <span id="mtProgLabel">0</span>%</label>
                    <input type="range" name="progress" id="mtProgress" class="form-range" min="0" max="100" step="5" oninput="document.getElementById('mtProgLabel').textContent = this.value">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Progress</button>
            </div>
        </form>
    </div>
</div>

<?php
$extraFooterHtml = '<script>
function openMemberTaskModal(task) {
    document.getElementById("mtId").value = task.id;
    document.getElementById("mtTitle").textContent = task.title;
    document.getElementById("mtDesc").textContent = task.description || "";
    document.getElementById("mtStatus").value = task.status;
    document.getElementById("mtProgress").value = task.progress;
    document.getElementById("mtProgLabel").textContent = task.progress;
}
</script>';
require_once __DIR__ . '/../includes/footer.php';
?>
