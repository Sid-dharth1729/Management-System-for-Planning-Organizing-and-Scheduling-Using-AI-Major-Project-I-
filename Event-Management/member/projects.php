<?php
/**
 * Team Member Assigned Projects View
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_member();

$userId = current_user_id();

$stmt = $conn->prepare(
    'SELECT p.*, pm.role_in_project,
            COUNT(t.id) AS total_tasks,
            COALESCE(ROUND(AVG(t.progress)), 0) AS avg_progress
     FROM project_members pm
     INNER JOIN projects p ON p.id = pm.project_id
     LEFT JOIN tasks t ON t.project_id = p.id
     WHERE pm.user_id = ?
     GROUP BY p.id, pm.role_in_project
     ORDER BY p.end_date ASC'
);
$stmt->bind_param('i', $userId);
$stmt->execute();
$projects = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = 'Assigned Projects';
$activeNav = 'projects';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row g-4">
    <?php if (empty($projects)): ?>
        <div class="col-12">
            <div class="card card-modern p-5 text-center text-muted">
                <i class="bi bi-kanban fs-2 d-block mb-2"></i>
                You have not been assigned to any projects yet.
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($projects as $p): ?>
            <div class="col-md-6 col-xl-4">
                <div class="card card-modern h-100">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <h2 class="h6 fw-bold mb-0"><?= e($p['name']) ?></h2>
                            <span class="badge <?= status_badge_class($p['status']) ?>"><?= e($p['status']) ?></span>
                        </div>
                        <p class="small text-muted flex-grow-1"><?= e($p['description'] ?: 'No description provided.') ?></p>
                        <div class="small mb-2">
                            <strong>Your Role:</strong> <?= e($p['role_in_project']) ?>
                        </div>
                        <div class="small text-muted mb-3">
                            <i class="bi bi-calendar-range me-1"></i><?= e(format_date($p['start_date'])) ?> — <?= e(format_date($p['end_date'])) ?>
                        </div>
                        <div class="d-flex justify-content-between small mb-1">
                            <span>Project Progress</span>
                            <span class="fw-semibold"><?= (int) $p['avg_progress'] ?>%</span>
                        </div>
                        <div class="progress mb-3" style="height: 7px;">
                            <div class="progress-bar bg-primary" style="width: <?= (int) $p['avg_progress'] ?>%"></div>
                        </div>
                        <a href="<?= e(app_url('member/tasks.php?project_id=' . (int) $p['id'])) ?>" class="btn btn-sm btn-outline-primary w-100">
                            View My Tasks in Project
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
