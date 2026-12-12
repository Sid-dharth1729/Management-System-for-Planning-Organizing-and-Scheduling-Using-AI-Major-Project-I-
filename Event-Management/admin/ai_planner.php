<?php
/**
 * AI-Assisted Planning & Scheduling Recommendations Center
 *
 * Uses a local rule-based heuristic recommendation engine (includes/ai_engine.php).
 * Users review recommendations and explicitly approve before any database change is applied.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ai_engine.php';

require_admin();

$adminId = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'apply_priority') {
        $taskId   = (int) ($_POST['task_id'] ?? 0);
        $priority = $_POST['suggested_priority'] ?? 'High';
        if (!in_array($priority, ['Low', 'Medium', 'High'], true)) {
            $priority = 'High';
        }

        $stmt = $conn->prepare('UPDATE tasks SET priority = ? WHERE id = ?');
        $stmt->bind_param('si', $priority, $taskId);
        $stmt->execute();
        $stmt->close();

        log_activity($conn, $adminId, 'AI Applied Priority', 'task', $taskId, "Applied AI-suggested priority ({$priority}) to task #{$taskId}.");
        set_flash('success', "Task priority updated to {$priority}.");
        redirect_to('admin/ai_planner.php');
    }

    if ($action === 'apply_reschedule') {
        $eventId = (int) ($_POST['event_id'] ?? 0);
        $newStart = trim($_POST['suggested_start'] ?? '');
        $newEnd   = trim($_POST['suggested_end'] ?? '');

        if ($eventId > 0 && $newStart !== '' && $newEnd !== '' && $newStart < $newEnd) {
            $conn->begin_transaction();
            try {
                $stmt = $conn->prepare('UPDATE events SET start_datetime = ?, end_datetime = ? WHERE id = ?');
                $stmt->bind_param('ssi', $newStart, $newEnd, $eventId);
                $stmt->execute();
                $stmt->close();

                log_activity($conn, $adminId, 'AI Applied Reschedule', 'event', $eventId, "Rescheduled event #{$eventId} to {$newStart} - {$newEnd}.");
                $conn->commit();
                set_flash('success', 'Event rescheduled to conflict-free time window.');
            } catch (Throwable $e) {
                $conn->rollback();
                set_flash('danger', 'Unable to apply reschedule recommendation.');
            }
        }
        redirect_to('admin/ai_planner.php');
    }

    if ($action === 'apply_rebalance') {
        $taskId     = (int) ($_POST['task_id'] ?? 0);
        $toUserId   = (int) ($_POST['to_user_id'] ?? 0);
        $toUserName = trim($_POST['to_user_name'] ?? 'Member');

        if ($taskId > 0 && $toUserId > 0) {
            $conn->begin_transaction();
            try {
                $stmt = $conn->prepare('UPDATE tasks SET assigned_to = ? WHERE id = ?');
                $stmt->bind_param('ii', $toUserId, $taskId);
                $stmt->execute();
                $stmt->close();

                create_notification(
                    $conn,
                    $toUserId,
                    'Task Reassigned (AI Workload Balance)',
                    "Task #{$taskId} has been reassigned to you to balance team workload.",
                    'task',
                    'member/tasks.php'
                );
                log_activity($conn, $adminId, 'AI Applied Reassignment', 'task', $taskId, "Reassigned task #{$taskId} to {$toUserName}.");
                $conn->commit();
                set_flash('success', "Task reassigned to {$toUserName} successfully.");
            } catch (Throwable $e) {
                $conn->rollback();
                set_flash('danger', 'Could not reassign task.');
            }
        }
        redirect_to('admin/ai_planner.php');
    }

    if ($action === 'apply_resource_reschedule') {
        $asgnId   = (int) ($_POST['assignment_id'] ?? 0);
        $newStart = trim($_POST['suggested_start'] ?? '');
        $newEnd   = trim($_POST['suggested_end'] ?? '');

        if ($asgnId > 0 && $newStart !== '' && $newEnd !== '' && $newStart < $newEnd) {
            $conn->begin_transaction();
            try {
                $stmt = $conn->prepare('UPDATE resource_assignments SET start_datetime = ?, end_datetime = ? WHERE id = ?');
                $stmt->bind_param('ssi', $newStart, $newEnd, $asgnId);
                $stmt->execute();
                $stmt->close();

                log_activity($conn, $adminId, 'AI Rescheduled Resource', 'resource_assignment', $asgnId, "Moved resource booking #{$asgnId} to {$newStart} - {$newEnd}.");
                $conn->commit();
                set_flash('success', 'Resource booking rescheduled to conflict-free time window.');
            } catch (Throwable $e) {
                $conn->rollback();
                set_flash('danger', 'Unable to reschedule resource booking.');
            }
        }
        redirect_to('admin/ai_planner.php');
    }

    if ($action === 'apply_resource_swap') {
        $asgnId    = (int) ($_POST['assignment_id'] ?? 0);
        $altResId  = (int) ($_POST['alt_resource_id'] ?? 0);
        $altName   = trim($_POST['alt_resource_name'] ?? 'Alternative Resource');

        if ($asgnId > 0 && $altResId > 0) {
            $conn->begin_transaction();
            try {
                $stmt = $conn->prepare('UPDATE resource_assignments SET resource_id = ? WHERE id = ?');
                $stmt->bind_param('ii', $altResId, $asgnId);
                $stmt->execute();
                $stmt->close();

                log_activity($conn, $adminId, 'AI Swapped Resource', 'resource_assignment', $asgnId, "Swapped booking #{$asgnId} to {$altName}.");
                $conn->commit();
                set_flash('success', "Resource booking switched to {$altName}.");
            } catch (Throwable $e) {
                $conn->rollback();
                set_flash('danger', 'Unable to switch resource.');
            }
        }
        redirect_to('admin/ai_planner.php');
    }
}

$ai = ai_generate_recommendations($conn);

$pageTitle = 'AI Planning & Scheduling Assistant';
$activeNav = 'ai_planner';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="alert alert-light border shadow-xs d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div class="small">
        <span class="badge bg-primary me-2"><i class="bi bi-cpu me-1"></i>Rule-Based Decision Engine</span>
        Analyzes live task deadlines, priorities, progress, event overlaps, team workload, and resource stock locally.
        <strong>Review each recommendation below before clicking Apply.</strong>
    </div>
    <a href="<?= e(app_url('admin/ai_planner.php')) ?>" class="btn btn-sm btn-outline-primary">
        <i class="bi bi-arrow-clockwise me-1"></i>Re-Analyze Now
    </a>
</div>

<?php if (!$ai['ok']): ?>
    <div class="alert alert-warning"><?= e($ai['error']) ?></div>
<?php endif; ?>

<!-- Summary Counters -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="small text-muted">Overdue Tasks</div>
                <div class="h3 fw-bold text-danger mb-0"><?= count($ai['overdue_tasks']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="small text-muted">Schedule Conflicts</div>
                <div class="h3 fw-bold text-warning-emphasis mb-0"><?= count($ai['schedule_conflicts']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="small text-muted">Resource Conflicts</div>
                <div class="h3 fw-bold text-danger mb-0"><?= count($ai['resource_conflicts']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="small text-muted">Priority & Workload Hints</div>
                <div class="h3 fw-bold text-primary mb-0"><?= count($ai['priority_suggestions']) + count($ai['workload']['suggestions']) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- 1. Schedule Conflicts & Smart Reschedule -->
<div class="card card-modern mb-4">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-calendar-x text-danger me-2"></i>Scheduling Conflict Detection & Resolution</h2>
    </div>
    <div class="card-body">
        <?php if (empty($ai['schedule_conflicts'])): ?>
            <div class="text-success small"><i class="bi bi-check-circle me-1"></i>No overlapping event schedule conflicts detected.</div>
        <?php else: ?>
            <?php foreach ($ai['schedule_conflicts'] as $c): ?>
                <div class="border rounded-3 p-3 mb-3 bg-danger-subtle bg-opacity-10">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <div>
                            <span class="badge bg-danger mb-1"><?= e($c['conflict_type']) ?></span>
                            <div class="fw-semibold">
                                "<?= e($c['event_a']['title']) ?>" overlaps with "<?= e($c['event_b']['title']) ?>"
                            </div>
                            <div class="small text-muted mt-1">
                                Location: <strong><?= e($c['event_a']['location'] ?: 'Same Project') ?></strong> &bull;
                                Event B current slot: <?= e(format_datetime($c['event_b']['start_datetime'])) ?> to <?= e(format_datetime($c['event_b']['end_datetime'])) ?>
                            </div>
                            <div class="small text-primary mt-2 fw-medium">
                                <i class="bi bi-lightbulb me-1"></i>AI Suggestion: <?= e($c['recommendation']) ?>
                            </div>
                        </div>
                        <form method="POST" action="" class="d-inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="apply_reschedule">
                            <input type="hidden" name="event_id" value="<?= (int) $c['event_b']['id'] ?>">
                            <input type="hidden" name="suggested_start" value="<?= e($c['suggested_start']) ?>">
                            <input type="hidden" name="suggested_end" value="<?= e($c['suggested_end']) ?>">
                            <button type="submit" class="btn btn-sm btn-primary" data-confirm="Apply AI reschedule to move '<?= e($c['event_b']['title']) ?>' to the suggested slot?">
                                <i class="bi bi-check2-circle me-1"></i>Apply Recommended Reschedule
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- 2. Resource Allocation Conflicts -->
<div class="card card-modern mb-4">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-box-seam text-warning me-2"></i>Resource Allocation & Availability Suggestions</h2>
        <a href="<?= e(app_url('admin/resources.php')) ?>" class="btn btn-sm btn-outline-secondary">Open Resources</a>
    </div>
    <div class="card-body">
        <?php if (empty($ai['resource_conflicts'])): ?>
            <div class="text-success small"><i class="bi bi-check-circle me-1"></i>All upcoming resource allocations are within stock limits and available status.</div>
        <?php else: ?>
            <?php foreach ($ai['resource_conflicts'] as $rc): ?>
                <div class="border rounded-3 p-3 mb-2 bg-warning-subtle bg-opacity-10">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <div>
                            <div class="fw-semibold text-danger small"><?= e($rc['resource_name']) ?> — <?= e($rc['context']) ?></div>
                            <div class="small text-dark mt-1"><?= e($rc['problem']) ?></div>
                            <div class="small text-primary mt-1 fw-medium"><i class="bi bi-lightbulb me-1"></i>AI Suggestion: <?= e($rc['suggestion']) ?></div>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <?php if (!empty($rc['suggested_start']) && !empty($rc['suggested_end'])): ?>
                                <form method="POST" action="" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="apply_resource_reschedule">
                                    <input type="hidden" name="assignment_id" value="<?= (int) $rc['assignment_id'] ?>">
                                    <input type="hidden" name="suggested_start" value="<?= e($rc['suggested_start']) ?>">
                                    <input type="hidden" name="suggested_end" value="<?= e($rc['suggested_end']) ?>">
                                    <button type="submit" class="btn btn-sm btn-primary" data-confirm="Move resource booking #<?= (int) $rc['assignment_id'] ?> to the suggested conflict-free slot?">
                                        <i class="bi bi-check2-circle me-1"></i>Apply Reschedule
                                    </button>
                                </form>
                            <?php endif; ?>
                            <?php if (!empty($rc['alt_resource_id'])): ?>
                                <form method="POST" action="" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="apply_resource_swap">
                                    <input type="hidden" name="assignment_id" value="<?= (int) $rc['assignment_id'] ?>">
                                    <input type="hidden" name="alt_resource_id" value="<?= (int) $rc['alt_resource_id'] ?>">
                                    <input type="hidden" name="alt_resource_name" value="<?= e($rc['alt_resource_name']) ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-primary" data-confirm="Switch this booking to <?= e($rc['alt_resource_name']) ?>?">
                                        <i class="bi bi-arrow-left-right me-1"></i>Use <?= e($rc['alt_resource_name']) ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- 3. Task Prioritization & Overdue Identification -->
<div class="card card-modern mb-4">
    <div class="card-header bg-white py-3">
        <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-sort-numeric-down text-primary me-2"></i>AI Task Prioritization & Overdue Risk Ranking</h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Urgency Score</th>
                    <th>Task & Project</th>
                    <th>Assignee</th>
                    <th>Due Date</th>
                    <th>Current Priority</th>
                    <th>AI Reasoning</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($ai['ranked_tasks'])): ?>
                    <tr><td colspan="7" class="text-center py-4 text-muted">All tasks are completed!</td></tr>
                <?php else: ?>
                    <?php foreach ($ai['ranked_tasks'] as $item): ?>
                        <?php $t = $item['task']; ?>
                        <tr>
                            <td><span class="badge bg-dark"><?= (int) $item['score'] ?></span></td>
                            <td>
                                <div class="fw-semibold small"><?= e($t['title']) ?></div>
                                <div class="text-muted" style="font-size:0.75rem;"><?= e($t['project_name']) ?> &bull; <?= (int) $t['progress'] ?>% done</div>
                            </td>
                            <td class="small"><?= e($t['assignee_name'] ?: 'Unassigned') ?></td>
                            <td class="small <?= $item['is_overdue'] ? 'text-danger fw-semibold' : '' ?>">
                                <?= e(format_date($t['due_date'])) ?>
                            </td>
                            <td><span class="badge <?= priority_badge_class($t['priority']) ?>"><?= e($t['priority']) ?></span></td>
                            <td class="small text-muted">
                                <?= e(!empty($item['reasons']) ? implode('; ', $item['reasons']) : 'On track') ?>
                            </td>
                            <td class="text-end">
                                <?php if ($item['suggested_priority'] !== null): ?>
                                    <form method="POST" action="" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="apply_priority">
                                        <input type="hidden" name="task_id" value="<?= (int) $t['id'] ?>">
                                        <input type="hidden" name="suggested_priority" value="<?= e($item['suggested_priority']) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-primary" data-confirm="Upgrade priority to <?= e($item['suggested_priority']) ?>?">
                                            Set <?= e($item['suggested_priority']) ?>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted small">Aligned</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- 4. Team Workload Balance & Project Planning Insights -->
<div class="row g-4">
    <div class="col-lg-6">
        <div class="card card-modern h-100">
            <div class="card-header bg-white py-3">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-people text-info me-2"></i>Team Workload Balancing Suggestions</h2>
            </div>
            <div class="card-body">
                <?php if (empty($ai['workload']['suggestions'])): ?>
                    <p class="text-muted small">Team task distribution is currently balanced.</p>
                <?php else: ?>
                    <?php foreach ($ai['workload']['suggestions'] as $sug): ?>
                        <div class="border rounded-3 p-3 mb-3 bg-light">
                            <div class="small fw-semibold">Rebalance Task: "<?= e($sug['task_title']) ?>"</div>
                            <div class="small text-muted mt-1"><?= e($sug['reason']) ?></div>
                            <div class="small text-primary mt-1">Recommend reassigning from <strong><?= e($sug['from_user_name']) ?></strong> to <strong><?= e($sug['to_user_name']) ?></strong>.</div>
                            <form method="POST" action="" class="mt-2">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="apply_rebalance">
                                <input type="hidden" name="task_id" value="<?= (int) $sug['task_id'] ?>">
                                <input type="hidden" name="to_user_id" value="<?= (int) $sug['to_user_id'] ?>">
                                <input type="hidden" name="to_user_name" value="<?= e($sug['to_user_name']) ?>">
                                <button type="submit" class="btn btn-sm btn-primary" data-confirm="Reassign this task to <?= e($sug['to_user_name']) ?>?">
                                    Apply Reassignment
                                </button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <h3 class="small fw-semibold text-muted text-uppercase mt-3">Current Member Open Tasks</h3>
                <ul class="list-group list-group-flush">
                    <?php foreach ($ai['workload']['members'] as $m): ?>
                        <li class="list-group-item px-0 d-flex justify-content-between small">
                            <span><?= e($m['full_name']) ?> <span class="text-muted">(<?= e($m['department'] ?: 'General') ?>)</span></span>
                            <span><strong><?= (int) $m['open_tasks'] ?></strong> open (<?= (int) $m['high_tasks'] ?> high, <?= (int) $m['overdue_tasks'] ?> overdue)</span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card card-modern h-100">
            <div class="card-header bg-white py-3">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-compass text-success me-2"></i>Project Planning Insights</h2>
            </div>
            <div class="card-body">
                <?php if (empty($ai['project_insights'])): ?>
                    <div class="text-success small"><i class="bi bi-check-circle me-1"></i>All active projects have healthy staffing, tasks, and scheduled milestones.</div>
                <?php else: ?>
                    <?php foreach ($ai['project_insights'] as $ins): ?>
                        <div class="alert alert-<?= e($ins['type']) ?> py-2 px-3 small mb-2">
                            <div class="fw-semibold"><?= e($ins['project']) ?> — <?= e($ins['title']) ?></div>
                            <div><?= e($ins['message']) ?></div>
                            <a href="<?= e(app_url($ins['link'])) ?>" class="alert-link">Inspect &rarr;</a>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
