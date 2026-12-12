<?php
/**
 * Team Member Dashboard
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_member();

$userId = current_user_id();

// Personal task summary
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS total_tasks,
            SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_tasks,
            SUM(CASE WHEN status = 'In Progress' THEN 1 ELSE 0 END) AS in_progress_tasks,
            SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed_tasks,
            COALESCE(ROUND(AVG(progress)), 0) AS avg_progress
     FROM tasks
     WHERE assigned_to = ?"
);
$stmt->bind_param('i', $userId);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Assigned projects count
$pStmt = $conn->prepare('SELECT COUNT(*) AS cnt FROM project_members WHERE user_id = ?');
$pStmt->bind_param('i', $userId);
$pStmt->execute();
$assignedProjectsCount = (int) ($pStmt->get_result()->fetch_assoc()['cnt'] ?? 0);
$pStmt->close();

// Upcoming deadlines for this member
$dStmt = $conn->prepare(
    "SELECT t.id, t.title, t.priority, t.status, t.progress, t.due_date, p.name AS project_name
     FROM tasks t
     INNER JOIN projects p ON p.id = t.project_id
     WHERE t.assigned_to = ? AND t.status <> 'Completed'
     ORDER BY t.due_date ASC
     LIMIT 6"
);
$dStmt->bind_param('i', $userId);
$dStmt->execute();
$upcomingDeadlines = $dStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$dStmt->close();

// Upcoming events for member's assigned projects
$eStmt = $conn->prepare(
    'SELECT DISTINCT e.title, e.start_datetime, e.location, p.name AS project_name
     FROM events e
     INNER JOIN projects p ON p.id = e.project_id
     INNER JOIN project_members pm ON pm.project_id = p.id
     WHERE pm.user_id = ? AND e.end_datetime >= NOW()
     ORDER BY e.start_datetime ASC
     LIMIT 5'
);
$eStmt->bind_param('i', $userId);
$eStmt->execute();
$upcomingEvents = $eStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$eStmt->close();

$pageTitle = 'My Dashboard';
$activeNav = 'dashboard';
$extraFooterHtml = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>'
    . '<script>
document.addEventListener("DOMContentLoaded", async () => {
    try {
        const res = await fetch("' . e(app_url('api/dashboard_stats.php')) . '");
        const data = await res.json();
        const ctx = document.getElementById("memberTaskChart");
        if (ctx && data.task_status) {
            new Chart(ctx, {
                type: "doughnut",
                data: {
                    labels: ["Pending", "In Progress", "Completed"],
                    datasets: [{
                        data: [data.task_status["Pending"] || 0, data.task_status["In Progress"] || 0, data.task_status["Completed"] || 0],
                        backgroundColor: ["#f59e0b", "#4f46e5", "#16a34a"],
                        borderWidth: 0
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { position: "bottom" } }
                }
            });
        }
    } catch (err) {
        console.error(err);
    }
});
</script>';

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Member KPIs -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small fw-medium">Assigned Tasks</span>
                    <div class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-check2-square"></i></div>
                </div>
                <div class="h3 fw-bold mb-0"><?= (int) ($stats['total_tasks'] ?? 0) ?></div>
                <div class="text-muted small"><?= $assignedProjectsCount ?> assigned project(s)</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small fw-medium">Pending / Active</span>
                    <div class="kpi-icon bg-warning-subtle text-warning-emphasis"><i class="bi bi-hourglass-split"></i></div>
                </div>
                <div class="h3 fw-bold mb-0"><?= (int) ($stats['pending_tasks'] ?? 0) + (int) ($stats['in_progress_tasks'] ?? 0) ?></div>
                <div class="text-muted small"><?= (int) ($stats['pending_tasks'] ?? 0) ?> pending, <?= (int) ($stats['in_progress_tasks'] ?? 0) ?> in progress</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small fw-medium">Completed Tasks</span>
                    <div class="kpi-icon bg-success-subtle text-success"><i class="bi bi-check2-circle"></i></div>
                </div>
                <div class="h3 fw-bold mb-0"><?= (int) ($stats['completed_tasks'] ?? 0) ?></div>
                <div class="text-muted small">Great work!</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small fw-medium">Personal Progress</span>
                    <div class="kpi-icon bg-info-subtle text-info-emphasis"><i class="bi bi-graph-up-arrow"></i></div>
                </div>
                <div class="h3 fw-bold mb-1"><?= (int) ($stats['avg_progress'] ?? 0) ?>%</div>
                <div class="progress" style="height: 6px;">
                    <div class="progress-bar bg-primary" style="width: <?= (int) ($stats['avg_progress'] ?? 0) ?>%"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card card-modern h-100">
            <div class="card-header bg-white border-bottom py-3">
                <h2 class="h6 mb-0 fw-semibold">My Task Breakdown</h2>
            </div>
            <div class="card-body" style="height: 280px;">
                <canvas id="memberTaskChart"></canvas>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card card-modern h-100">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-semibold">Upcoming Deadlines</h2>
                <a href="<?= e(app_url('member/tasks.php')) ?>" class="small text-decoration-none">My Tasks</a>
            </div>
            <div class="list-group list-group-flush">
                <?php if (empty($upcomingDeadlines)): ?>
                    <div class="p-3 text-muted small">No open task deadlines.</div>
                <?php else: ?>
                    <?php $today = date('Y-m-d'); ?>
                    <?php foreach ($upcomingDeadlines as $t): ?>
                        <?php $overdue = ($t['due_date'] < $today); ?>
                        <div class="list-group-item py-2 px-3">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div class="fw-semibold small"><?= e($t['title']) ?></div>
                                <span class="badge <?= priority_badge_class($t['priority']) ?>" style="font-size:0.68rem;"><?= e($t['priority']) ?></span>
                            </div>
                            <div class="small text-muted"><?= e($t['project_name']) ?> &bull; <?= (int) $t['progress'] ?>%</div>
                            <div class="small <?= $overdue ? 'text-danger fw-semibold' : 'text-muted' ?>">
                                Due: <?= e(format_date($t['due_date'])) ?> <?= $overdue ? '(Overdue)' : '' ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card card-modern h-100">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-semibold">Upcoming Project Events</h2>
                <a href="<?= e(app_url('member/calendar.php')) ?>" class="small text-decoration-none">Calendar</a>
            </div>
            <div class="list-group list-group-flush">
                <?php if (empty($upcomingEvents)): ?>
                    <div class="p-3 text-muted small">No upcoming events in your assigned projects.</div>
                <?php else: ?>
                    <?php foreach ($upcomingEvents as $ev): ?>
                        <div class="list-group-item py-2 px-3">
                            <div class="fw-semibold small"><?= e($ev['title']) ?></div>
                            <div class="text-muted small"><i class="bi bi-clock me-1"></i><?= e(format_datetime($ev['start_datetime'])) ?></div>
                            <div class="text-muted" style="font-size:0.75rem;"><i class="bi bi-geo-alt me-1"></i><?= e($ev['location'] ?: 'TBD') ?> &bull; <?= e($ev['project_name']) ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
