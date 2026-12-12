<?php
/**
 * Admin Project Detailed Overview
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

$projectId = (int) ($_GET['id'] ?? 0);
$stmt = $conn->prepare('SELECT * FROM projects WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $projectId);
$stmt->execute();
$project = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$project) {
    set_flash('warning', 'Project not found.');
    redirect_to('admin/projects.php');
}

$progress = get_project_progress($conn, $projectId);

// Assigned team
$mStmt = $conn->prepare(
    'SELECT u.full_name, u.email, u.department, pm.role_in_project
     FROM project_members pm
     INNER JOIN users u ON u.id = pm.user_id
     WHERE pm.project_id = ?
     ORDER BY u.full_name ASC'
);
$mStmt->bind_param('i', $projectId);
$mStmt->execute();
$members = $mStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$mStmt->close();

// Tasks
$tStmt = $conn->prepare(
    'SELECT t.*, u.full_name AS assignee_name
     FROM tasks t
     LEFT JOIN users u ON u.id = t.assigned_to
     WHERE t.project_id = ?
     ORDER BY t.due_date ASC'
);
$tStmt->bind_param('i', $projectId);
$tStmt->execute();
$tasks = $tStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$tStmt->close();

// Events
$eStmt = $conn->prepare('SELECT * FROM events WHERE project_id = ? ORDER BY start_datetime ASC');
$eStmt->bind_param('i', $projectId);
$eStmt->execute();
$events = $eStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$eStmt->close();

// Assigned Resources
$rStmt = $conn->prepare(
    'SELECT ra.*, r.name AS resource_name, r.type AS resource_type
     FROM resource_assignments ra
     INNER JOIN resources r ON r.id = ra.resource_id
     WHERE ra.project_id = ?
     ORDER BY ra.start_datetime ASC'
);
$rStmt->bind_param('i', $projectId);
$rStmt->execute();
$resources = $rStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$rStmt->close();

$pageTitle = 'Project Details: ' . $project['name'];
$activeNav = 'projects';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mb-3">
    <a href="<?= e(app_url('admin/projects.php')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i>Back to Projects
    </a>
</div>

<div class="card card-modern mb-4">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <h2 class="h4 fw-bold mb-0"><?= e($project['name']) ?></h2>
                    <span class="badge <?= status_badge_class($project['status']) ?>"><?= e($project['status']) ?></span>
                </div>
                <p class="text-muted mb-2"><?= e($project['description'] ?: 'No description provided.') ?></p>
                <div class="small text-muted">
                    <i class="bi bi-calendar-range me-1"></i>
                    <?= e(format_date($project['start_date'])) ?> — <?= e(format_date($project['end_date'])) ?>
                </div>
            </div>
            <div style="min-width: 220px;">
                <div class="d-flex justify-content-between small fw-semibold mb-1">
                    <span>Overall Progress</span>
                    <span><?= $progress ?>%</span>
                </div>
                <div class="progress" style="height: 10px;">
                    <div class="progress-bar bg-primary" style="width: <?= $progress ?>%"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card card-modern mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h3 class="h6 mb-0 fw-semibold">Tasks (<?= count($tasks) ?>)</h3>
                <a href="<?= e(app_url('admin/tasks.php?project_id=' . $projectId)) ?>" class="btn btn-sm btn-outline-primary">Manage Tasks</a>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr><th>Task</th><th>Assignee</th><th>Due</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($tasks)): ?>
                            <tr><td colspan="4" class="text-center py-3 text-muted small">No tasks created yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($tasks as $t): ?>
                                <tr>
                                    <td>
                                        <div class="fw-medium small"><?= e($t['title']) ?></div>
                                        <span class="badge <?= priority_badge_class($t['priority']) ?>" style="font-size:0.68rem;"><?= e($t['priority']) ?></span>
                                    </td>
                                    <td class="small"><?= e($t['assignee_name'] ?: 'Unassigned') ?></td>
                                    <td class="small"><?= e(format_date($t['due_date'])) ?></td>
                                    <td><span class="badge <?= status_badge_class($t['status']) ?>"><?= e($t['status']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card card-modern">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h3 class="h6 mb-0 fw-semibold">Scheduled Events (<?= count($events) ?>)</h3>
                <a href="<?= e(app_url('admin/events.php')) ?>" class="btn btn-sm btn-outline-primary">Schedule Event</a>
            </div>
            <div class="list-group list-group-flush">
                <?php if (empty($events)): ?>
                    <div class="p-3 text-muted small">No events scheduled for this project.</div>
                <?php else: ?>
                    <?php foreach ($events as $ev): ?>
                        <div class="list-group-item">
                            <div class="fw-semibold small"><?= e($ev['title']) ?></div>
                            <div class="text-muted small">
                                <?= e(format_datetime($ev['start_datetime'])) ?> to <?= e(format_datetime($ev['end_datetime'])) ?>
                                &bull; <?= e($ev['location'] ?: 'TBD') ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card card-modern mb-4">
            <div class="card-header bg-white py-3">
                <h3 class="h6 mb-0 fw-semibold">Assigned Team (<?= count($members) ?>)</h3>
            </div>
            <div class="list-group list-group-flush">
                <?php if (empty($members)): ?>
                    <div class="p-3 text-muted small">No team members assigned.</div>
                <?php else: ?>
                    <?php foreach ($members as $m): ?>
                        <div class="list-group-item">
                            <div class="fw-semibold small"><?= e($m['full_name']) ?></div>
                            <div class="text-muted small"><?= e($m['role_in_project']) ?> &bull; <?= e($m['department'] ?: 'General') ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="card card-modern">
            <div class="card-header bg-white py-3">
                <h3 class="h6 mb-0 fw-semibold">Allocated Resources (<?= count($resources) ?>)</h3>
            </div>
            <div class="list-group list-group-flush">
                <?php if (empty($resources)): ?>
                    <div class="p-3 text-muted small">No resources allocated.</div>
                <?php else: ?>
                    <?php foreach ($resources as $r): ?>
                        <div class="list-group-item">
                            <div class="fw-semibold small"><?= e($r['resource_name']) ?> (Qty: <?= (int) $r['assigned_quantity'] ?>)</div>
                            <div class="text-muted small"><?= e($r['resource_type']) ?> &bull; <?= e(format_datetime($r['start_datetime'])) ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
