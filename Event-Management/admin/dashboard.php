<?php
/**
 * Admin Dashboard
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ai_engine.php';

require_admin();

// Summary KPIs in single efficient aggregate queries
$projectStats = $conn->query(
    "SELECT COUNT(*) AS total_projects,
            SUM(CASE WHEN status = 'Active' THEN 1 ELSE 0 END) AS active_projects
     FROM projects"
)->fetch_assoc();

$taskStats = $conn->query(
    "SELECT COUNT(*) AS total_tasks,
            SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_tasks,
            SUM(CASE WHEN status = 'In Progress' THEN 1 ELSE 0 END) AS in_progress_tasks,
            SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed_tasks,
            SUM(CASE WHEN status <> 'Completed' AND due_date < CURDATE() THEN 1 ELSE 0 END) AS overdue_tasks
     FROM tasks"
)->fetch_assoc();

$upcomingEventCount = (int) ($conn->query(
    'SELECT COUNT(*) AS cnt FROM events WHERE end_datetime >= NOW()'
)->fetch_assoc()['cnt'] ?? 0);

// Project progress overview
$projects = $conn->query(
    'SELECT p.id, p.name, p.status, p.start_date, p.end_date,
            COUNT(t.id) AS total_tasks,
            COALESCE(ROUND(AVG(t.progress)), 0) AS avg_progress
     FROM projects p
     LEFT JOIN tasks t ON t.project_id = p.id
     GROUP BY p.id, p.name, p.status, p.start_date, p.end_date
     ORDER BY p.end_date ASC
     LIMIT 6'
)->fetch_all(MYSQLI_ASSOC);

// Upcoming scheduled events
$upcomingEvents = $conn->query(
    'SELECT e.id, e.title, e.start_datetime, e.end_datetime, e.location, p.name AS project_name
     FROM events e
     INNER JOIN projects p ON p.id = e.project_id
     WHERE e.end_datetime >= NOW()
     ORDER BY e.start_datetime ASC
     LIMIT 5'
)->fetch_all(MYSQLI_ASSOC);

// Recent team activity
$recentActivities = $conn->query(
    'SELECT a.action, a.details, a.created_at, u.full_name
     FROM activity_logs a
     LEFT JOIN users u ON u.id = a.user_id
     ORDER BY a.created_at DESC
     LIMIT 7'
)->fetch_all(MYSQLI_ASSOC);

// AI quick summary (fails safely if unavailable)
$aiSummary = ai_generate_recommendations($conn);

$pageTitle = 'Admin Dashboard';
$activeNav = 'dashboard';
$extraFooterHtml = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>'
    . '<script>
document.addEventListener("DOMContentLoaded", async () => {
    try {
        const res = await fetch("' . e(app_url('api/dashboard_stats.php')) . '");
        const data = await res.json();

        const statusCtx = document.getElementById("taskStatusChart");
        if (statusCtx && data.task_status) {
            new Chart(statusCtx, {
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

        const progCtx = document.getElementById("projectProgressChart");
        if (progCtx && Array.isArray(data.project_progress)) {
            new Chart(progCtx, {
                type: "bar",
                data: {
                    labels: data.project_progress.map(p => p.name.length > 20 ? p.name.slice(0, 20) + "..." : p.name),
                    datasets: [{
                        label: "Completion %",
                        data: data.project_progress.map(p => Number(p.avg_progress)),
                        backgroundColor: "#4f46e5",
                        borderRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: { y: { beginAtZero: true, max: 100 } },
                    plugins: { legend: { display: false } }
                }
            });
        }
    } catch (err) {
        console.error("Chart initialization error:", err);
    }
});
</script>';

require_once __DIR__ . '/../includes/header.php';
?>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small fw-medium">Total Projects</span>
                    <div class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-kanban"></i></div>
                </div>
                <div class="h3 fw-bold mb-0"><?= (int) ($projectStats['total_projects'] ?? 0) ?></div>
                <div class="text-muted small"><?= (int) ($projectStats['active_projects'] ?? 0) ?> active</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small fw-medium">Total Tasks</span>
                    <div class="kpi-icon bg-info-subtle text-info-emphasis"><i class="bi bi-list-task"></i></div>
                </div>
                <div class="h3 fw-bold mb-0"><?= (int) ($taskStats['total_tasks'] ?? 0) ?></div>
                <div class="text-danger small"><?= (int) ($taskStats['overdue_tasks'] ?? 0) ?> overdue</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small fw-medium">Pending</span>
                    <div class="kpi-icon bg-warning-subtle text-warning-emphasis"><i class="bi bi-hourglass-split"></i></div>
                </div>
                <div class="h3 fw-bold mb-0"><?= (int) ($taskStats['pending_tasks'] ?? 0) ?></div>
                <div class="text-muted small">Awaiting start</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small fw-medium">In Progress</span>
                    <div class="kpi-icon bg-indigo-subtle text-primary bg-primary-subtle"><i class="bi bi-arrow-repeat"></i></div>
                </div>
                <div class="h3 fw-bold mb-0"><?= (int) ($taskStats['in_progress_tasks'] ?? 0) ?></div>
                <div class="text-muted small">Active work</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small fw-medium">Completed</span>
                    <div class="kpi-icon bg-success-subtle text-success"><i class="bi bi-check2-circle"></i></div>
                </div>
                <div class="h3 fw-bold mb-0"><?= (int) ($taskStats['completed_tasks'] ?? 0) ?></div>
                <div class="text-muted small">Finished tasks</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small fw-medium">Upcoming Events</span>
                    <div class="kpi-icon bg-danger-subtle text-danger"><i class="bi bi-calendar-event"></i></div>
                </div>
                <div class="h3 fw-bold mb-0"><?= $upcomingEventCount ?></div>
                <div class="text-muted small">Scheduled</div>
            </div>
        </div>
    </div>
</div>

<!-- AI Smart Alert Banner -->
<?php
$conflictCount = count($aiSummary['schedule_conflicts']) + count($aiSummary['resource_conflicts']);
$overdueCount  = count($aiSummary['overdue_tasks']);
?>
<div class="card card-modern border-start border-4 border-primary mb-4">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="fw-semibold text-dark d-flex align-items-center gap-2">
                <i class="bi bi-stars text-primary"></i>
                AI Planning & Scheduling Assistant
            </div>
            <div class="small text-muted mt-1">
                Detected <strong><?= $conflictCount ?></strong> schedule/resource conflict(s),
                <strong><?= $overdueCount ?></strong> overdue task(s), and
                <strong><?= count($aiSummary['priority_suggestions']) ?></strong> priority recommendation(s).
            </div>
        </div>
        <a href="<?= e(app_url('admin/ai_planner.php')) ?>" class="btn btn-primary btn-sm">
            <i class="bi bi-magic me-1"></i>Review AI Recommendations
        </a>
    </div>
</div>

<!-- Charts Row -->
<div class="row g-4 mb-4">
    <div class="col-lg-5">
        <div class="card card-modern h-100">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-semibold">Task Status Breakdown</h2>
                <a href="<?= e(app_url('admin/tasks.php')) ?>" class="small text-decoration-none">Manage Tasks</a>
            </div>
            <div class="card-body" style="height: 270px;">
                <canvas id="taskStatusChart"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card card-modern h-100">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-semibold">Project Completion Progress (%)</h2>
                <a href="<?= e(app_url('admin/reports.php')) ?>" class="small text-decoration-none">Full Reports</a>
            </div>
            <div class="card-body" style="height: 270px;">
                <canvas id="projectProgressChart"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Details Row: Project Progress, Upcoming Events, Activity Feed -->
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card card-modern h-100">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-semibold">Project Progress</h2>
                <a href="<?= e(app_url('admin/projects.php')) ?>" class="small text-decoration-none">View All</a>
            </div>
            <div class="card-body">
                <?php if (empty($projects)): ?>
                    <p class="text-muted small mb-0">No projects found.</p>
                <?php else: ?>
                    <?php foreach ($projects as $p): ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center small mb-1">
                                <a href="<?= e(app_url('admin/project_view.php?id=' . (int) $p['id'])) ?>" class="fw-semibold text-decoration-none text-dark">
                                    <?= e($p['name']) ?>
                                </a>
                                <span class="text-muted"><?= (int) $p['avg_progress'] ?>%</span>
                            </div>
                            <div class="progress" style="height: 7px;">
                                <div class="progress-bar bg-primary" style="width: <?= (int) $p['avg_progress'] ?>%"></div>
                            </div>
                            <div class="text-muted mt-1" style="font-size: 0.72rem;">
                                <?= e($p['status']) ?> &bull; Ends <?= e(format_date($p['end_date'])) ?>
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
                <h2 class="h6 mb-0 fw-semibold">Upcoming Events</h2>
                <a href="<?= e(app_url('admin/calendar.php')) ?>" class="small text-decoration-none">Calendar</a>
            </div>
            <div class="list-group list-group-flush">
                <?php if (empty($upcomingEvents)): ?>
                    <div class="p-3 text-muted small">No upcoming events scheduled.</div>
                <?php else: ?>
                    <?php foreach ($upcomingEvents as $ev): ?>
                        <div class="list-group-item py-2 px-3">
                            <div class="fw-semibold small text-dark"><?= e($ev['title']) ?></div>
                            <div class="text-muted" style="font-size: 0.78rem;">
                                <i class="bi bi-clock me-1"></i><?= e(format_datetime($ev['start_datetime'])) ?>
                            </div>
                            <div class="text-muted" style="font-size: 0.75rem;">
                                <i class="bi bi-geo-alt me-1"></i><?= e($ev['location'] ?: 'TBD') ?> &bull; <?= e($ev['project_name']) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card card-modern h-100">
            <div class="card-header bg-white border-bottom py-3">
                <h2 class="h6 mb-0 fw-semibold">Recent Team Activity</h2>
            </div>
            <div class="list-group list-group-flush">
                <?php if (empty($recentActivities)): ?>
                    <div class="p-3 text-muted small">No activity logged yet.</div>
                <?php else: ?>
                    <?php foreach ($recentActivities as $act): ?>
                        <div class="list-group-item py-2 px-3">
                            <div class="d-flex justify-content-between small">
                                <span class="fw-semibold text-dark"><?= e($act['action']) ?></span>
                                <span class="text-muted" style="font-size: 0.72rem;"><?= e(format_date($act['created_at'])) ?></span>
                            </div>
                            <div class="small text-muted"><?= e($act['details']) ?></div>
                            <div class="text-muted" style="font-size: 0.72rem;">By <?= e($act['full_name'] ?: 'System') ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
