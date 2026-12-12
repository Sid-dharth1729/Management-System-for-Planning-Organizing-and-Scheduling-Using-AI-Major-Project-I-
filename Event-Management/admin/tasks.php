<?php
/**
 * Admin Task Management (CRUD, Assignment, Search, Filters, Pagination)
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

$adminId = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'update') {
        $taskId      = (int) ($_POST['task_id'] ?? 0);
        $projectId   = (int) ($_POST['project_id'] ?? 0);
        $title       = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $assignedTo  = (int) ($_POST['assigned_to'] ?? 0);
        $priority    = $_POST['priority'] ?? 'Medium';
        $status      = $_POST['status'] ?? 'Pending';
        $progress    = max(0, min(100, (int) ($_POST['progress'] ?? 0)));
        $dueDate     = trim($_POST['due_date'] ?? '');

        if ($status === 'Completed') {
            $progress = 100;
        } elseif ($status === 'Pending' && $progress === 100) {
            $status = 'Completed';
        }

        if ($projectId <= 0 || $title === '' || $dueDate === '') {
            set_flash('danger', 'Project, task title, and due date are required.');
            redirect_to('admin/tasks.php');
        }
        if (!in_array($priority, ['Low', 'Medium', 'High'], true)) {
            $priority = 'Medium';
        }
        if (!in_array($status, ['Pending', 'In Progress', 'Completed'], true)) {
            $status = 'Pending';
        }

        $assigneeVal = $assignedTo > 0 ? $assignedTo : null;

        $conn->begin_transaction();
        try {
            if ($action === 'create') {
                $stmt = $conn->prepare(
                    'INSERT INTO tasks (project_id, title, description, assigned_to, created_by, priority, status, progress, due_date)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->bind_param('issiissis', $projectId, $title, $description, $assigneeVal, $adminId, $priority, $status, $progress, $dueDate);
                $stmt->execute();
                $newId = (int) $conn->insert_id;
                $stmt->close();

                if ($assigneeVal !== null) {
                    create_notification(
                        $conn,
                        $assigneeVal,
                        'New Task Assigned',
                        "You were assigned \"{$title}\" (Priority: {$priority}, Due: " . format_date($dueDate) . ').',
                        'task',
                        'member/tasks.php'
                    );
                }
                log_activity($conn, $adminId, 'Created Task', 'task', $newId, "Created task \"{$title}\".");
                $msg = 'Task created successfully.';
            } else {
                $stmt = $conn->prepare(
                    'UPDATE tasks
                     SET project_id = ?, title = ?, description = ?, assigned_to = ?, priority = ?, status = ?, progress = ?, due_date = ?
                     WHERE id = ?'
                );
                $stmt->bind_param('ississisi', $projectId, $title, $description, $assigneeVal, $priority, $status, $progress, $dueDate, $taskId);
                $stmt->execute();
                $stmt->close();

                if ($assigneeVal !== null) {
                    create_notification(
                        $conn,
                        $assigneeVal,
                        'Task Updated',
                        "Task \"{$title}\" was updated (Status: {$status}, Due: " . format_date($dueDate) . ').',
                        'task',
                        'member/tasks.php'
                    );
                }
                log_activity($conn, $adminId, 'Updated Task', 'task', $taskId, "Updated task \"{$title}\".");
                $msg = 'Task updated successfully.';
            }

            $conn->commit();
            set_flash('success', $msg);
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('Task save error: ' . $e->getMessage());
            set_flash('danger', 'Unable to save task. Please verify all inputs.');
        }

        redirect_to('admin/tasks.php');
    }

    if ($action === 'delete') {
        $taskId = (int) ($_POST['task_id'] ?? 0);
        $stmt = $conn->prepare('DELETE FROM tasks WHERE id = ?');
        $stmt->bind_param('i', $taskId);
        $stmt->execute();
        $stmt->close();

        log_activity($conn, $adminId, 'Deleted Task', 'task', $taskId, "Deleted task #{$taskId}.");
        set_flash('success', 'Task deleted.');
        redirect_to('admin/tasks.php');
    }
}

// Search & Filter Parameters
$search        = trim($_GET['search'] ?? '');
$statusFilter  = $_GET['status'] ?? '';
$priorityFilter = $_GET['priority'] ?? '';
$projectFilter = (int) ($_GET['project_id'] ?? 0);
$page          = max(1, (int) ($_GET['page'] ?? 1));

$where  = [];
$types  = '';
$params = [];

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
if ($priorityFilter !== '') {
    $where[] = 't.priority = ?';
    $types .= 's';
    $params[] = $priorityFilter;
}
if ($projectFilter > 0) {
    $where[] = 't.project_id = ?';
    $types .= 'i';
    $params[] = $projectFilter;
}

$whereSql = empty($where) ? '' : ('WHERE ' . implode(' AND ', $where));

$countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM tasks t {$whereSql}");
if ($types !== '') {
    $countStmt->bind_param($types, ...$params);
}
$countStmt->execute();
$totalItems = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
$countStmt->close();

$meta = paginate_meta($totalItems, $page, ITEMS_PER_PAGE);

$listSql = "SELECT t.*, p.name AS project_name, u.full_name AS assignee_name
            FROM tasks t
            INNER JOIN projects p ON p.id = t.project_id
            LEFT JOIN users u ON u.id = t.assigned_to
            {$whereSql}
            ORDER BY FIELD(t.status, 'Pending', 'In Progress', 'Completed'), t.due_date ASC
            LIMIT ? OFFSET ?";

$listTypes  = $types . 'ii';
$listParams = array_merge($params, [$meta['per_page'], $meta['offset']]);
$listStmt   = $conn->prepare($listSql);
$listStmt->bind_param($listTypes, ...$listParams);
$listStmt->execute();
$tasks = $listStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$listStmt->close();

$projects = $conn->query('SELECT id, name FROM projects ORDER BY name ASC')->fetch_all(MYSQLI_ASSOC);
$members  = $conn->query("SELECT id, full_name FROM users WHERE role = 'member' AND status = 'active' ORDER BY full_name ASC")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Task Management';
$activeNav = 'tasks';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <form method="GET" action="" class="d-flex flex-wrap gap-2">
        <input type="text" name="search" class="form-control form-control-sm" style="width: 190px;" placeholder="Search tasks..." value="<?= e($search) ?>">
        <select name="project_id" class="form-select form-select-sm" style="width: 170px;">
            <option value="0">All Projects</option>
            <?php foreach ($projects as $pr): ?>
                <option value="<?= (int) $pr['id'] ?>" <?= $projectFilter === (int) $pr['id'] ? 'selected' : '' ?>><?= e($pr['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="priority" class="form-select form-select-sm" style="width: 130px;">
            <option value="">All Priorities</option>
            <?php foreach (['High', 'Medium', 'Low'] as $prio): ?>
                <option value="<?= e($prio) ?>" <?= $priorityFilter === $prio ? 'selected' : '' ?>><?= e($prio) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="status" class="form-select form-select-sm" style="width: 140px;">
            <option value="">All Statuses</option>
            <?php foreach (['Pending', 'In Progress', 'Completed'] as $st): ?>
                <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-funnel me-1"></i>Filter</button>
        <?php if ($search !== '' || $statusFilter !== '' || $priorityFilter !== '' || $projectFilter > 0): ?>
            <a href="<?= e(app_url('admin/tasks.php')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
        <?php endif; ?>
    </form>

    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#taskModal" onclick="openTaskModal()">
        <i class="bi bi-plus-lg me-1"></i>Create Task
    </button>
</div>

<div class="card card-modern">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Task</th>
                    <th>Project</th>
                    <th>Assigned To</th>
                    <th>Priority</th>
                    <th>Progress</th>
                    <th>Due Date</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($tasks)): ?>
                    <tr><td colspan="8" class="text-center py-4 text-muted">No tasks found.</td></tr>
                <?php else: ?>
                    <?php $today = date('Y-m-d'); ?>
                    <?php foreach ($tasks as $t): ?>
                        <?php $isOverdue = ($t['status'] !== 'Completed' && $t['due_date'] < $today); ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($t['title']) ?></div>
                                <div class="small text-muted text-truncate" style="max-width: 240px;"><?= e($t['description']) ?></div>
                            </td>
                            <td class="small"><?= e($t['project_name']) ?></td>
                            <td class="small"><?= e($t['assignee_name'] ?: 'Unassigned') ?></td>
                            <td><span class="badge <?= priority_badge_class($t['priority']) ?>"><?= e($t['priority']) ?></span></td>
                            <td style="min-width: 110px;">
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
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-primary" title="Edit"
                                        data-bs-toggle="modal" data-bs-target="#taskModal"
                                        onclick='openTaskModal(<?= json_encode($t, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="POST" action="" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="task_id" value="<?= (int) $t['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete" data-confirm="Delete this task?">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($meta['total_pages'] > 1): ?>
        <div class="card-footer bg-white py-3">
            <?= render_pagination($meta, [
                'search'     => $search,
                'project_id' => $projectFilter,
                'priority'   => $priorityFilter,
                'status'     => $statusFilter,
            ]) ?>
        </div>
    <?php endif; ?>
</div>

<!-- Task Modal -->
<div class="modal fade" id="taskModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="" class="modal-content needs-single-submit">
            <?= csrf_field() ?>
            <input type="hidden" name="action" id="taskAction" value="create">
            <input type="hidden" name="task_id" id="taskId" value="0">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold" id="taskModalTitle">Create New Task</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-medium">Project *</label>
                        <select name="project_id" id="taskProjectId" class="form-select" required>
                            <option value="">Select Project...</option>
                            <?php foreach ($projects as $pr): ?>
                                <option value="<?= (int) $pr['id'] ?>"><?= e($pr['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-medium">Assign To</label>
                        <select name="assigned_to" id="taskAssignee" class="form-select">
                            <option value="0">Unassigned</option>
                            <?php foreach ($members as $m): ?>
                                <option value="<?= (int) $m['id'] ?>"><?= e($m['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-medium">Task Title *</label>
                        <input type="text" name="title" id="taskTitle" class="form-control" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-medium">Description</label>
                        <textarea name="description" id="taskDesc" rows="3" class="form-control"></textarea>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-medium">Priority</label>
                        <select name="priority" id="taskPriority" class="form-select">
                            <option value="Low">Low</option>
                            <option value="Medium" selected>Medium</option>
                            <option value="High">High</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-medium">Status</label>
                        <select name="status" id="taskStatus" class="form-select">
                            <option value="Pending">Pending</option>
                            <option value="In Progress">In Progress</option>
                            <option value="Completed">Completed</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-medium">Progress (%)</label>
                        <input type="number" name="progress" id="taskProgress" class="form-control" min="0" max="100" value="0">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-medium">Due Date *</label>
                        <input type="date" name="due_date" id="taskDueDate" class="form-control" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Task</button>
            </div>
        </form>
    </div>
</div>

<?php
$extraFooterHtml = '<script>
function openTaskModal(task = null) {
    if (!task) {
        document.getElementById("taskModalTitle").textContent = "Create New Task";
        document.getElementById("taskAction").value = "create";
        document.getElementById("taskId").value = "0";
        document.getElementById("taskProjectId").value = "";
        document.getElementById("taskAssignee").value = "0";
        document.getElementById("taskTitle").value = "";
        document.getElementById("taskDesc").value = "";
        document.getElementById("taskPriority").value = "Medium";
        document.getElementById("taskStatus").value = "Pending";
        document.getElementById("taskProgress").value = "0";
        document.getElementById("taskDueDate").value = "";
        return;
    }

    document.getElementById("taskModalTitle").textContent = "Edit Task";
    document.getElementById("taskAction").value = "update";
    document.getElementById("taskId").value = task.id;
    document.getElementById("taskProjectId").value = task.project_id;
    document.getElementById("taskAssignee").value = task.assigned_to || "0";
    document.getElementById("taskTitle").value = task.title;
    document.getElementById("taskDesc").value = task.description || "";
    document.getElementById("taskPriority").value = task.priority;
    document.getElementById("taskStatus").value = task.status;
    document.getElementById("taskProgress").value = task.progress;
    document.getElementById("taskDueDate").value = task.due_date;
}
</script>';
require_once __DIR__ . '/../includes/footer.php';
?>
