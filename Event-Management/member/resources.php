<?php
/**
 * Team Member Assigned Project Resources (Read-Only)
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_member();

$userId = current_user_id();

$stmt = $conn->prepare(
    'SELECT DISTINCT ra.id, ra.assigned_quantity, ra.start_datetime, ra.end_datetime, ra.notes,
            r.name AS resource_name, r.type AS resource_type, r.availability_status,
            p.name AS project_name, e.title AS event_title
     FROM resource_assignments ra
     INNER JOIN resources r ON r.id = ra.resource_id
     INNER JOIN projects p ON p.id = ra.project_id
     INNER JOIN project_members pm ON pm.project_id = p.id
     LEFT JOIN events e ON e.id = ra.event_id
     WHERE pm.user_id = ?
     ORDER BY ra.start_datetime ASC'
);
$stmt->bind_param('i', $userId);
$stmt->execute();
$resources = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = 'Assigned Resources';
$activeNav = 'resources';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="card card-modern">
    <div class="card-header bg-white py-3">
        <h2 class="h6 mb-0 fw-semibold">Resources Allocated to Your Assigned Projects</h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Resource</th>
                    <th>Type</th>
                    <th>Project / Event</th>
                    <th>Qty</th>
                    <th>Booking Window</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($resources)): ?>
                    <tr><td colspan="6" class="text-center py-4 text-muted">No resources assigned to your projects yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($resources as $r): ?>
                        <tr>
                            <td class="fw-semibold small"><?= e($r['resource_name']) ?></td>
                            <td><span class="badge bg-light text-dark border"><?= e($r['resource_type']) ?></span></td>
                            <td class="small">
                                <div><?= e($r['project_name']) ?></div>
                                <div class="text-muted"><?= e($r['event_title'] ?: 'General Allocation') ?></div>
                            </td>
                            <td class="small fw-semibold"><?= (int) $r['assigned_quantity'] ?></td>
                            <td class="small">
                                <div><?= e(format_datetime($r['start_datetime'])) ?></div>
                                <div class="text-muted">to <?= e(format_datetime($r['end_datetime'])) ?></div>
                            </td>
                            <td><span class="badge <?= status_badge_class($r['availability_status']) ?>"><?= e($r['availability_status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
