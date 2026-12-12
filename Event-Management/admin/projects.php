<?php
/**
 * Admin Project / Event Master Management (CRUD + Team Member Assignment)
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
        $projectId   = (int) ($_POST['project_id'] ?? 0);
        $name        = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $startDate   = trim($_POST['start_date'] ?? '');
        $endDate     = trim($_POST['end_date'] ?? '');
        $status      = $_POST['status'] ?? 'Planning';
        $memberIds   = array_map('intval', $_POST['member_ids'] ?? []);
        $allowedStatuses = ['Planning', 'Active', 'On Hold', 'Completed'];

        if ($name === '' || $startDate === '' || $endDate === '') {
            set_flash('danger', 'Project name, start date, and end date are required.');
            redirect_to('admin/projects.php');
        }
        if ($startDate > $endDate) {
            set_flash('danger', 'End date must be on or after the start date.');
            redirect_to('admin/projects.php');
        }
        if (!in_array($status, $allowedStatuses, true)) {
            $status = 'Planning';
        }

        $conn->begin_transaction();
        try {
            if ($action === 'create') {
                $stmt = $conn->prepare(
                    'INSERT INTO projects (name, description, start_date, end_date, status, created_by)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $stmt->bind_param('sssssi', $name, $description, $startDate, $endDate, $status, $adminId);
                $stmt->execute();
                $projectId = (int) $conn->insert_id;
                $stmt->close();

                log_activity($conn, $adminId, 'Created Project', 'project', $projectId, "Created project \"{$name}\".");
                $flashMsg = 'Project created successfully.';
            } else {
                $stmt = $conn->prepare(
                    'UPDATE projects SET name = ?, description = ?, start_date = ?, end_date = ?, status = ? WHERE id = ?'
                );
                $stmt->bind_param('sssssi', $name, $description, $startDate, $endDate, $status, $projectId);
                $stmt->execute();
                $stmt->close();

                // Notify existing members of project update
                $existingMembersStmt = $conn->prepare('SELECT user_id FROM project_members WHERE project_id = ?');
                $existingMembersStmt->bind_param('i', $projectId);
                $existingMembersStmt->execute();
                $existingRows = $existingMembersStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $existingMembersStmt->close();

                foreach ($existingRows as $em) {
                    create_notification(
                        $conn,
                        (int) $em['user_id'],
                        'Project Updated',
                        "Project \"{$name}\" details or status ({$status}) were updated.",
                        'project',
                        'member/projects.php'
                    );
                }

                // Replace team assignments cleanly
                $delStmt = $conn->prepare('DELETE FROM project_members WHERE project_id = ?');
                $delStmt->bind_param('i', $projectId);
                $delStmt->execute();
                $delStmt->close();

                log_activity($conn, $adminId, 'Updated Project', 'project', $projectId, "Updated project \"{$name}\".");
                $flashMsg = 'Project updated successfully.';
            }

            if (!empty($memberIds)) {
                $pmStmt = $conn->prepare(
                    'INSERT INTO project_members (project_id, user_id, role_in_project) VALUES (?, ?, ?)'
                );
                $defaultRole = 'Coordinator';
                foreach (array_unique($memberIds) as $mId) {
                    if ($mId > 0) {
                        $pmStmt->bind_param('iis', $projectId, $mId, $defaultRole);
                        $pmStmt->execute();
                        if ($action === 'create') {
                            create_notification(
                                $conn,
                                $mId,
                                'New Project Assignment',
                                "You have been assigned to project \"{$name}\".",
                                'project',
                                'member/projects.php'
                            );
                        }
                    }
                }
                $pmStmt->close();
            }

            $conn->commit();
            set_flash('success', $flashMsg);
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('Project save error: ' . $e->getMessage());
            set_flash('danger', 'Failed to save project. Please try again.');
        }

        redirect_to('admin/projects.php');
    }

    if ($action === 'delete') {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare('DELETE FROM projects WHERE id = ?');
            $stmt->bind_param('i', $projectId);
            $stmt->execute();
            $stmt->close();

            log_activity($conn, $adminId, 'Deleted Project', 'project', $projectId, "Deleted project #{$projectId}.");
            $conn->commit();
            set_flash('success', 'Project and related records deleted.');
        } catch (Throwable $e) {
            $conn->rollback();
            set_flash('danger', 'Could not delete project.');
        }
        redirect_to('admin/projects.php');
    }
}

// Filters & Pagination
$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = [];
$types = '';
$params = [];

if ($search !== '') {
    $where[] = '(p.name LIKE ? OR p.description LIKE ?)';
    $like = '%' . $search . '%';
    $types .= 'ss';
    $params[] = $like;
    $params[] = $like;
}
if ($statusFilter !== '') {
    $where[] = 'p.status = ?';
    $types .= 's';
    $params[] = $statusFilter;
}

$whereSql = empty($where) ? '' : ('WHERE ' . implode(' AND ', $where));

$countSql = "SELECT COUNT(*) AS total FROM projects p {$whereSql}";
$countStmt = $conn->prepare($countSql);
if ($types !== '') {
    $countStmt->bind_param($types, ...$params);
}
$countStmt->execute();
$totalItems = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
$countStmt->close();

$meta = paginate_meta($totalItems, $page, ITEMS_PER_PAGE);

$listSql = "SELECT p.*,
                   COUNT(DISTINCT t.id) AS task_count,
                   COALESCE(ROUND(AVG(t.progress)), 0) AS avg_progress,
                   GROUP_CONCAT(DISTINCT pm.user_id) AS member_id_csv,
                   GROUP_CONCAT(DISTINCT u.full_name ORDER BY u.full_name SEPARATOR ', ') AS member_names
            FROM projects p
            LEFT JOIN tasks t ON t.project_id = p.id
            LEFT JOIN project_members pm ON pm.project_id = p.id
            LEFT JOIN users u ON u.id = pm.user_id
            {$whereSql}
            GROUP BY p.id
            ORDER BY p.created_at DESC
            LIMIT ? OFFSET ?";

$listTypes  = $types . 'ii';
$listParams = array_merge($params, [$meta['per_page'], $meta['offset']]);
$listStmt   = $conn->prepare($listSql);
$listStmt->bind_param($listTypes, ...$listParams);
$listStmt->execute();
$projects = $listStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$listStmt->close();

// Active team members for modal multiselect
$teamMembers = $conn->query(
    "SELECT id, full_name, department FROM users WHERE role = 'member' AND status = 'active' ORDER BY full_name ASC"
)->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Projects & Events';
$activeNav = 'projects';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <form method="GET" action="" class="d-flex flex-wrap gap-2">
        <input type="text" name="search" class="form-control form-control-sm" style="width: 220px;" placeholder="Search projects..." value="<?= e($search) ?>">
        <select name="status" class="form-select form-select-sm" style="width: 150px;">
            <option value="">All Statuses</option>
            <?php foreach (['Planning', 'Active', 'On Hold', 'Completed'] as $st): ?>
                <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-search me-1"></i>Filter</button>
        <?php if ($search !== '' || $statusFilter !== ''): ?>
            <a href="<?= e(app_url('admin/projects.php')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
        <?php endif; ?>
    </form>

    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#projectModal" onclick="openProjectModal()">
        <i class="bi bi-plus-lg me-1"></i>New Project
    </button>
</div>

<div class="card card-modern">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Project Name</th>
                    <th>Timeline</th>
                    <th>Assigned Team</th>
                    <th>Progress</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($projects)): ?>
                    <tr><td colspan="6" class="text-center py-4 text-muted">No projects found matching your criteria.</td></tr>
                <?php else: ?>
                    <?php foreach ($projects as $p): ?>
                        <tr>
                            <td>
                                <a href="<?= e(app_url('admin/project_view.php?id=' . (int) $p['id'])) ?>" class="fw-semibold text-decoration-none text-dark">
                                    <?= e($p['name']) ?>
                                </a>
                                <div class="small text-muted text-truncate" style="max-width: 280px;"><?= e($p['description']) ?></div>
                            </td>
                            <td class="small">
                                <div><?= e(format_date($p['start_date'])) ?></div>
                                <div class="text-muted">to <?= e(format_date($p['end_date'])) ?></div>
                            </td>
                            <td class="small">
                                <?= e($p['member_names'] ?: 'No members assigned') ?>
                            </td>
                            <td style="min-width: 140px;">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span><?= (int) $p['avg_progress'] ?>%</span>
                                    <span class="text-muted"><?= (int) $p['task_count'] ?> task(s)</span>
                                </div>
                                <div class="progress" style="height: 6px;">
                                    <div class="progress-bar bg-primary" style="width: <?= (int) $p['avg_progress'] ?>%"></div>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= status_badge_class($p['status']) ?>"><?= e($p['status']) ?></span>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(app_url('admin/project_view.php?id=' . (int) $p['id'])) ?>" class="btn btn-sm btn-outline-secondary" title="View Details">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <button type="button" class="btn btn-sm btn-outline-primary" title="Edit"
                                        data-bs-toggle="modal" data-bs-target="#projectModal"
                                        onclick='openProjectModal(<?= json_encode($p, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="POST" action="" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="project_id" value="<?= (int) $p['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete" data-confirm="Delete this project and all its tasks/events?">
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
            <?= render_pagination($meta, ['search' => $search, 'status' => $statusFilter]) ?>
        </div>
    <?php endif; ?>
</div>

<!-- Create / Edit Project Modal -->
<div class="modal fade" id="projectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="" class="modal-content needs-single-submit">
            <?= csrf_field() ?>
            <input type="hidden" name="action" id="projAction" value="create">
            <input type="hidden" name="project_id" id="projId" value="0">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold" id="projectModalTitle">Create New Project</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label small fw-medium">Project / Event Name *</label>
                        <input type="text" name="name" id="projName" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-medium">Status</label>
                        <select name="status" id="projStatus" class="form-select">
                            <option value="Planning">Planning</option>
                            <option value="Active">Active</option>
                            <option value="On Hold">On Hold</option>
                            <option value="Completed">Completed</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-medium">Start Date *</label>
                        <input type="date" name="start_date" id="projStart" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-medium">End Date *</label>
                        <input type="date" name="end_date" id="projEnd" class="form-control" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-medium">Description</label>
                        <textarea name="description" id="projDesc" rows="3" class="form-control"></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-medium">Assign Team Members (Hold Ctrl/Cmd for multiple)</label>
                        <select name="member_ids[]" id="projMembers" class="form-select" multiple size="5">
                            <?php foreach ($teamMembers as $tm): ?>
                                <option value="<?= (int) $tm['id'] ?>">
                                    <?= e($tm['full_name']) ?> <?= $tm['department'] ? '(' . e($tm['department']) . ')' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Project</button>
            </div>
        </form>
    </div>
</div>

<?php
$extraFooterHtml = '<script>
function openProjectModal(proj = null) {
    const membersSelect = document.getElementById("projMembers");
    Array.from(membersSelect.options).forEach(opt => opt.selected = false);

    if (!proj) {
        document.getElementById("projectModalTitle").textContent = "Create New Project";
        document.getElementById("projAction").value = "create";
        document.getElementById("projId").value = "0";
        document.getElementById("projName").value = "";
        document.getElementById("projDesc").value = "";
        document.getElementById("projStart").value = "";
        document.getElementById("projEnd").value = "";
        document.getElementById("projStatus").value = "Planning";
        return;
    }

    document.getElementById("projectModalTitle").textContent = "Edit Project";
    document.getElementById("projAction").value = "update";
    document.getElementById("projId").value = proj.id;
    document.getElementById("projName").value = proj.name;
    document.getElementById("projDesc").value = proj.description || "";
    document.getElementById("projStart").value = proj.start_date;
    document.getElementById("projEnd").value = proj.end_date;
    document.getElementById("projStatus").value = proj.status;

    if (proj.member_id_csv) {
        const ids = proj.member_id_csv.split(",").map(s => s.trim());
        Array.from(membersSelect.options).forEach(opt => {
            if (ids.includes(opt.value)) opt.selected = true;
        });
    }
}
</script>';
require_once __DIR__ . '/../includes/footer.php';
?>
