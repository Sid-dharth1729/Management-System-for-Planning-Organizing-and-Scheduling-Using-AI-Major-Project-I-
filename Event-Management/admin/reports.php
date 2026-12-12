<?php
/**
 * Admin Analytical Reports & Chart.js Visualizations
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

// Task priority breakdown
$priorityCounts = ['High' => 0, 'Medium' => 0, 'Low' => 0];
$res = $conn->query('SELECT priority, COUNT(*) AS cnt FROM tasks GROUP BY priority');
while ($row = $res->fetch_assoc()) {
    $priorityCounts[$row['priority']] = (int) $row['cnt'];
}

// Task status breakdown
$statusCounts = ['Pending' => 0, 'In Progress' => 0, 'Completed' => 0];
$res = $conn->query('SELECT status, COUNT(*) AS cnt FROM tasks GROUP BY status');
while ($row = $res->fetch_assoc()) {
    $statusCounts[$row['status']] = (int) $row['cnt'];
}

// Team workload breakdown
$workload = $conn->query(
    "SELECT u.full_name,
            SUM(CASE WHEN t.status = 'Pending' THEN 1 ELSE 0 END) AS pending_cnt,
            SUM(CASE WHEN t.status = 'In Progress' THEN 1 ELSE 0 END) AS in_progress_cnt,
            SUM(CASE WHEN t.status = 'Completed' THEN 1 ELSE 0 END) AS completed_cnt
     FROM users u
     LEFT JOIN tasks t ON t.assigned_to = u.id
     WHERE u.role = 'member'
     GROUP BY u.id, u.full_name
     ORDER BY u.full_name ASC"
)->fetch_all(MYSQLI_ASSOC);

// Project summary table
$projectReport = $conn->query(
    "SELECT p.id, p.name, p.status, p.start_date, p.end_date,
            COUNT(DISTINCT t.id) AS total_tasks,
            SUM(CASE WHEN t.status = 'Completed' THEN 1 ELSE 0 END) AS completed_tasks,
            COALESCE(ROUND(AVG(t.progress)), 0) AS avg_progress,
            COUNT(DISTINCT e.id) AS event_count
     FROM projects p
     LEFT JOIN tasks t ON t.project_id = p.id
     LEFT JOIN events e ON e.project_id = p.id
     GROUP BY p.id
     ORDER BY p.start_date DESC"
)->fetch_all(MYSQLI_ASSOC);

// Resource utilization summary
$resourceSummary = $conn->query(
    'SELECT r.name, r.type, r.quantity, r.availability_status,
            COUNT(ra.id) AS booking_count,
            COALESCE(SUM(ra.assigned_quantity), 0) AS total_units_booked
     FROM resources r
     LEFT JOIN resource_assignments ra ON ra.resource_id = r.id
     GROUP BY r.id
     ORDER BY booking_count DESC, r.name ASC'
)->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Reports & Analytics';
$activeNav = 'reports';
$extraFooterHtml = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>'
    . '<script>
document.addEventListener("DOMContentLoaded", () => {
    const statusData = ' . json_encode(array_values($statusCounts)) . ';
    const priorityData = ' . json_encode(array_values($priorityCounts)) . ';
    const workloadLabels = ' . json_encode(array_column($workload, 'full_name')) . ';
    const workloadPending = ' . json_encode(array_map('intval', array_column($workload, 'pending_cnt'))) . ';
    const workloadActive  = ' . json_encode(array_map('intval', array_column($workload, 'in_progress_cnt'))) . ';
    const workloadDone    = ' . json_encode(array_map('intval', array_column($workload, 'completed_cnt'))) . ';

    new Chart(document.getElementById("repStatusChart"), {
        type: "pie",
        data: {
            labels: ["Pending", "In Progress", "Completed"],
            datasets: [{ data: statusData, backgroundColor: ["#f59e0b", "#4f46e5", "#16a34a"], borderWidth: 0 }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: "bottom" } } }
    });

    new Chart(document.getElementById("repPriorityChart"), {
        type: "doughnut",
        data: {
            labels: ["High", "Medium", "Low"],
            datasets: [{ data: priorityData, backgroundColor: ["#dc2626", "#f59e0b", "#0ea5e9"], borderWidth: 0 }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: "bottom" } } }
    });

    new Chart(document.getElementById("repWorkloadChart"), {
        type: "bar",
        data: {
            labels: workloadLabels,
            datasets: [
                { label: "Pending", data: workloadPending, backgroundColor: "#f59e0b" },
                { label: "In Progress", data: workloadActive, backgroundColor: "#4f46e5" },
                { label: "Completed", data: workloadDone, backgroundColor: "#16a34a" }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true, ticks: { stepSize: 1 } } },
            plugins: { legend: { position: "bottom" } }
        }
    });
});
</script>';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <p class="text-muted small mb-0">Live operational metrics across projects, tasks, team workload, and resource bookings.</p>
    <button type="button" class="btn btn-outline-secondary btn-sm d-print-none" onclick="window.print()">
        <i class="bi bi-printer me-1"></i>Print Report
    </button>
</div>

<div class="row g-4 mb-4">
    <div class="col-md-6 col-lg-3">
        <div class="card card-modern h-100">
            <div class="card-header bg-white py-3"><h2 class="h6 mb-0 fw-semibold">Tasks by Status</h2></div>
            <div class="card-body" style="height: 240px;"><canvas id="repStatusChart"></canvas></div>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="card card-modern h-100">
            <div class="card-header bg-white py-3"><h2 class="h6 mb-0 fw-semibold">Tasks by Priority</h2></div>
            <div class="card-body" style="height: 240px;"><canvas id="repPriorityChart"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card card-modern h-100">
            <div class="card-header bg-white py-3"><h2 class="h6 mb-0 fw-semibold">Team Workload Distribution</h2></div>
            <div class="card-body" style="height: 240px;"><canvas id="repWorkloadChart"></canvas></div>
        </div>
    </div>
</div>

<div class="card card-modern mb-4">
    <div class="card-header bg-white py-3">
        <h2 class="h6 mb-0 fw-semibold">Project Performance Summary</h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Project</th>
                    <th>Timeline</th>
                    <th>Status</th>
                    <th>Tasks (Done / Total)</th>
                    <th>Events</th>
                    <th>Completion</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($projectReport as $p): ?>
                    <tr>
                        <td class="fw-semibold small"><?= e($p['name']) ?></td>
                        <td class="small"><?= e(format_date($p['start_date'])) ?> — <?= e(format_date($p['end_date'])) ?></td>
                        <td><span class="badge <?= status_badge_class($p['status']) ?>"><?= e($p['status']) ?></span></td>
                        <td class="small"><?= (int) $p['completed_tasks'] ?> / <?= (int) $p['total_tasks'] ?></td>
                        <td class="small"><?= (int) $p['event_count'] ?></td>
                        <td style="min-width: 140px;">
                            <div class="d-flex align-items-center gap-2">
                                <div class="progress flex-grow-1" style="height: 6px;">
                                    <div class="progress-bar bg-primary" style="width: <?= (int) $p['avg_progress'] ?>%"></div>
                                </div>
                                <span class="small fw-semibold"><?= (int) $p['avg_progress'] ?>%</span>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card card-modern">
    <div class="card-header bg-white py-3">
        <h2 class="h6 mb-0 fw-semibold">Resource Utilization Report</h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Resource</th>
                    <th>Type</th>
                    <th>Inventory Qty</th>
                    <th>Status</th>
                    <th>Total Bookings</th>
                    <th>Cumulative Units Booked</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($resourceSummary as $r): ?>
                    <tr>
                        <td class="fw-semibold small"><?= e($r['name']) ?></td>
                        <td class="small"><?= e($r['type']) ?></td>
                        <td class="small"><?= (int) $r['quantity'] ?></td>
                        <td><span class="badge <?= status_badge_class($r['availability_status']) ?>"><?= e($r['availability_status']) ?></span></td>
                        <td class="small"><?= (int) $r['booking_count'] ?></td>
                        <td class="small"><?= (int) $r['total_units_booked'] ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
