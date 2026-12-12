<?php
/**
 * Admin Resources & Resource Assignments Management (with Conflict Detection)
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

    if ($action === 'save_resource') {
        $resId  = (int) ($_POST['resource_id'] ?? 0);
        $name   = trim($_POST['name'] ?? '');
        $type   = $_POST['type'] ?? 'Equipment';
        $qty    = max(1, (int) ($_POST['quantity'] ?? 1));
        $status = $_POST['availability_status'] ?? 'Available';
        $desc   = trim($_POST['description'] ?? '');

        if ($name === '') {
            set_flash('danger', 'Resource name is required.');
            redirect_to('admin/resources.php');
        }
        if (!in_array($type, ['Venue', 'Equipment', 'Staff', 'Other'], true)) {
            $type = 'Equipment';
        }
        if (!in_array($status, ['Available', 'In Use', 'Maintenance'], true)) {
            $status = 'Available';
        }

        try {
            if ($resId > 0) {
                $stmt = $conn->prepare(
                    'UPDATE resources SET name = ?, type = ?, quantity = ?, availability_status = ?, description = ? WHERE id = ?'
                );
                $stmt->bind_param('ssissi', $name, $type, $qty, $status, $desc, $resId);
                $stmt->execute();
                $stmt->close();
                log_activity($conn, $adminId, 'Updated Resource', 'resource', $resId, "Updated resource \"{$name}\".");
                set_flash('success', 'Resource updated successfully.');
            } else {
                $stmt = $conn->prepare(
                    'INSERT INTO resources (name, type, quantity, availability_status, description) VALUES (?, ?, ?, ?, ?)'
                );
                $stmt->bind_param('ssiss', $name, $type, $qty, $status, $desc);
                $stmt->execute();
                $newId = (int) $conn->insert_id;
                $stmt->close();
                log_activity($conn, $adminId, 'Added Resource', 'resource', $newId, "Added resource \"{$name}\".");
                set_flash('success', 'Resource added successfully.');
            }
        } catch (mysqli_sql_exception $e) {
            set_flash('danger', 'Could not save resource (duplicate name & type may already exist).');
        }
        redirect_to('admin/resources.php');
    }

    if ($action === 'delete_resource') {
        $resId = (int) ($_POST['resource_id'] ?? 0);
        $stmt = $conn->prepare('DELETE FROM resources WHERE id = ?');
        $stmt->bind_param('i', $resId);
        $stmt->execute();
        $stmt->close();
        log_activity($conn, $adminId, 'Deleted Resource', 'resource', $resId, "Deleted resource #{$resId}.");
        set_flash('success', 'Resource deleted.');
        redirect_to('admin/resources.php');
    }

    if ($action === 'assign_resource') {
        $resourceId = (int) ($_POST['resource_id'] ?? 0);
        $projectId  = (int) ($_POST['project_id'] ?? 0);
        $eventId    = (int) ($_POST['event_id'] ?? 0);
        $qty        = max(1, (int) ($_POST['assigned_quantity'] ?? 1));
        $startDt    = str_replace('T', ' ', trim($_POST['start_datetime'] ?? ''));
        $endDt      = str_replace('T', ' ', trim($_POST['end_datetime'] ?? ''));
        $notes      = trim($_POST['notes'] ?? '');
        $allowOverride = !empty($_POST['confirm_override']);

        if (strlen($startDt) === 16) {
            $startDt .= ':00';
        }
        if (strlen($endDt) === 16) {
            $endDt .= ':00';
        }

        if ($resourceId <= 0 || $startDt === '' || $endDt === '' || $startDt >= $endDt) {
            set_flash('danger', 'Select a resource and provide a valid start/end time window.');
            redirect_to('admin/resources.php');
        }

        $conflict = check_resource_conflict($conn, $resourceId, $qty, $startDt, $endDt);
        if ($conflict['has_conflict'] && !$allowOverride) {
            set_flash('danger', $conflict['message'] . ' Tick "Allow saving even if a resource conflict is detected" to save anyway for AI review.');
            redirect_to('admin/resources.php');
        }

        $projVal  = $projectId > 0 ? $projectId : null;
        $eventVal = $eventId > 0 ? $eventId : null;

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare(
                'INSERT INTO resource_assignments (resource_id, project_id, event_id, assigned_quantity, start_datetime, end_datetime, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->bind_param('iiiisss', $resourceId, $projVal, $eventVal, $qty, $startDt, $endDt, $notes);
            $stmt->execute();
            $asgnId = (int) $conn->insert_id;
            $stmt->close();

            log_activity($conn, $adminId, 'Allocated Resource', 'resource', $resourceId, "Assigned qty {$qty} for window {$startDt} - {$endDt}.");
            if ($conflict['has_conflict']) {
                notify_admins(
                    $conn,
                    'Resource Conflict Saved',
                    $conflict['message'] . ' Review resolution options in AI Planner.',
                    'resource',
                    'admin/ai_planner.php'
                );
            }
            $conn->commit();
            if ($conflict['has_conflict']) {
                set_flash('warning', 'Resource allocated with a conflict warning. Open AI Planner to review and resolve it.');
            } else {
                set_flash('success', 'Resource allocated successfully.');
            }
        } catch (Throwable $e) {
            $conn->rollback();
            set_flash('danger', 'Unable to allocate resource.');
        }
        redirect_to('admin/resources.php');
    }

    if ($action === 'delete_assignment') {
        $asgnId = (int) ($_POST['assignment_id'] ?? 0);
        $stmt = $conn->prepare('DELETE FROM resource_assignments WHERE id = ?');
        $stmt->bind_param('i', $asgnId);
        $stmt->execute();
        $stmt->close();
        set_flash('success', 'Resource booking removed.');
        redirect_to('admin/resources.php');
    }
}

$resources = $conn->query('SELECT * FROM resources ORDER BY type ASC, name ASC')->fetch_all(MYSQLI_ASSOC);

$assignments = $conn->query(
    'SELECT ra.*, r.name AS resource_name, r.type AS resource_type, r.quantity AS total_qty,
            p.name AS project_name, e.title AS event_title
     FROM resource_assignments ra
     INNER JOIN resources r ON r.id = ra.resource_id
     LEFT JOIN projects p ON p.id = ra.project_id
     LEFT JOIN events e ON e.id = ra.event_id
     ORDER BY ra.start_datetime DESC
     LIMIT 30'
)->fetch_all(MYSQLI_ASSOC);

$projects = $conn->query('SELECT id, name FROM projects ORDER BY name ASC')->fetch_all(MYSQLI_ASSOC);
$events   = $conn->query('SELECT id, title, start_datetime, end_datetime FROM events ORDER BY start_datetime DESC')->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Resource Management';
$activeNav = 'resources';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <p class="text-muted small mb-0">Manage venues, equipment, and crew availability with real-time overlap conflict checking.</p>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#assignModal">
            <i class="bi bi-calendar-plus me-1"></i>Allocate Resource
        </button>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#resourceModal" onclick="openResourceModal()">
            <i class="bi bi-plus-lg me-1"></i>Add Resource
        </button>
    </div>
</div>

<!-- Resource Inventory -->
<div class="card card-modern mb-4">
    <div class="card-header bg-white py-3">
        <h2 class="h6 mb-0 fw-semibold">Resource Inventory</h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Name</th>
                    <th>Type</th>
                    <th>Total Quantity</th>
                    <th>Status</th>
                    <th>Description</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($resources)): ?>
                    <tr><td colspan="6" class="text-center py-4 text-muted">No resources added yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($resources as $r): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($r['name']) ?></td>
                            <td><span class="badge bg-light text-dark border"><?= e($r['type']) ?></span></td>
                            <td><?= (int) $r['quantity'] ?></td>
                            <td><span class="badge <?= status_badge_class($r['availability_status']) ?>"><?= e($r['availability_status']) ?></span></td>
                            <td class="small text-muted"><?= e($r['description']) ?></td>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-primary"
                                        data-bs-toggle="modal" data-bs-target="#resourceModal"
                                        onclick='openResourceModal(<?= json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="POST" action="" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_resource">
                                    <input type="hidden" name="resource_id" value="<?= (int) $r['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Delete this resource and all its bookings?">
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
</div>

<!-- Resource Allocations -->
<div class="card card-modern">
    <div class="card-header bg-white py-3">
        <h2 class="h6 mb-0 fw-semibold">Recent & Upcoming Resource Allocations</h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Resource</th>
                    <th>Project / Event</th>
                    <th>Booked Qty</th>
                    <th>Schedule Window</th>
                    <th>Conflict Status</th>
                    <th>Notes</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($assignments)): ?>
                    <tr><td colspan="7" class="text-center py-4 text-muted">No resource allocations recorded.</td></tr>
                <?php else: ?>
                    <?php foreach ($assignments as $a): ?>
                        <?php $rowResConflict = check_resource_conflict($conn, (int) $a['resource_id'], (int) $a['assigned_quantity'], $a['start_datetime'], $a['end_datetime'], (int) $a['id']); ?>
                        <tr>
                            <td>
                                <div class="fw-semibold small"><?= e($a['resource_name']) ?></div>
                                <div class="text-muted" style="font-size:0.75rem;"><?= e($a['resource_type']) ?></div>
                            </td>
                            <td class="small">
                                <div><?= e($a['event_title'] ?: 'Project-level Booking') ?></div>
                                <div class="text-muted"><?= e($a['project_name'] ?: '') ?></div>
                            </td>
                            <td class="small fw-semibold"><?= (int) $a['assigned_quantity'] ?> / <?= (int) $a['total_qty'] ?></td>
                            <td class="small">
                                <div><?= e(format_datetime($a['start_datetime'])) ?></div>
                                <div class="text-muted">to <?= e(format_datetime($a['end_datetime'])) ?></div>
                            </td>
                            <td>
                                <?php if ($rowResConflict['has_conflict']): ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle" title="<?= e($rowResConflict['message']) ?>">
                                        <i class="bi bi-exclamation-triangle me-1"></i>Conflict
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">Clear</span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted"><?= e($a['notes'] ?: '—') ?></td>
                            <td class="text-end">
                                <form method="POST" action="" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_assignment">
                                    <input type="hidden" name="assignment_id" value="<?= (int) $a['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Cancel this resource allocation?">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add / Edit Resource Modal -->
<div class="modal fade" id="resourceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="" class="modal-content needs-single-submit">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_resource">
            <input type="hidden" name="resource_id" id="resId" value="0">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold" id="resourceModalTitle">Add Resource</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-medium">Resource Name *</label>
                    <input type="text" name="name" id="resName" class="form-control" required>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-medium">Type</label>
                        <select name="type" id="resType" class="form-select">
                            <option value="Venue">Venue</option>
                            <option value="Equipment">Equipment</option>
                            <option value="Staff">Staff</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-medium">Quantity</label>
                        <input type="number" name="quantity" id="resQty" class="form-control" min="1" value="1" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-medium">Status</label>
                        <select name="availability_status" id="resStatus" class="form-select">
                            <option value="Available">Available</option>
                            <option value="In Use">In Use</option>
                            <option value="Maintenance">Maintenance</option>
                        </select>
                    </div>
                </div>
                <div class="mb-0">
                    <label class="form-label small fw-medium">Description</label>
                    <textarea name="description" id="resDesc" rows="3" class="form-control"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Resource</button>
            </div>
        </form>
    </div>
</div>

<!-- Allocate Resource Modal -->
<div class="modal fade" id="assignModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="" class="modal-content needs-single-submit">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="assign_resource">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Allocate Resource to Project / Event</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="resConflictAlert" class="alert d-none small"></div>
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label small fw-medium">Resource *</label>
                        <select name="resource_id" id="asgnResId" class="form-select res-check-trigger" required>
                            <option value="">Select Resource...</option>
                            <?php foreach ($resources as $r): ?>
                                <option value="<?= (int) $r['id'] ?>"><?= e($r['name']) ?> (<?= e($r['type']) ?>, Qty: <?= (int) $r['quantity'] ?>, <?= e($r['availability_status']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-medium">Quantity *</label>
                        <input type="number" name="assigned_quantity" id="asgnQty" class="form-control res-check-trigger" min="1" value="1" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-medium">Project</label>
                        <select name="project_id" class="form-select">
                            <option value="0">Optional Project...</option>
                            <?php foreach ($projects as $pr): ?>
                                <option value="<?= (int) $pr['id'] ?>"><?= e($pr['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-medium">Event</label>
                        <select name="event_id" class="form-select">
                            <option value="0">Optional Event...</option>
                            <?php foreach ($events as $ev): ?>
                                <option value="<?= (int) $ev['id'] ?>"><?= e($ev['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-medium">Start Date & Time *</label>
                        <input type="datetime-local" name="start_datetime" id="asgnStart" class="form-control res-check-trigger" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-medium">End Date & Time *</label>
                        <input type="datetime-local" name="end_datetime" id="asgnEnd" class="form-control res-check-trigger" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-medium">Notes</label>
                        <input type="text" name="notes" class="form-control" placeholder="Setup notes or room requirements">
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="confirm_override" id="asgnConfirmOverride" value="1">
                            <label class="form-check-label small text-muted" for="asgnConfirmOverride">
                                Allow saving even if a resource conflict is detected (lets you inspect &amp; resolve it in AI Planner)
                            </label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="asgnSubmitBtn">Allocate Resource</button>
            </div>
        </form>
    </div>
</div>

<?php
$extraFooterHtml = '<script>
function openResourceModal(res = null) {
    if (!res) {
        document.getElementById("resourceModalTitle").textContent = "Add Resource";
        document.getElementById("resId").value = "0";
        document.getElementById("resName").value = "";
        document.getElementById("resType").value = "Equipment";
        document.getElementById("resQty").value = "1";
        document.getElementById("resStatus").value = "Available";
        document.getElementById("resDesc").value = "";
        return;
    }
    document.getElementById("resourceModalTitle").textContent = "Edit Resource";
    document.getElementById("resId").value = res.id;
    document.getElementById("resName").value = res.name;
    document.getElementById("resType").value = res.type;
    document.getElementById("resQty").value = res.quantity;
    document.getElementById("resStatus").value = res.availability_status;
    document.getElementById("resDesc").value = res.description || "";
}

document.querySelectorAll(".res-check-trigger").forEach(el => {
    el.addEventListener("change", async () => {
        const resId = document.getElementById("asgnResId").value;
        const qty   = document.getElementById("asgnQty").value;
        const start = document.getElementById("asgnStart").value;
        const end   = document.getElementById("asgnEnd").value;
        const alertBox = document.getElementById("resConflictAlert");

        if (!resId || !start || !end) {
            alertBox.classList.add("d-none");
            return;
        }
        try {
            const url = "' . e(app_url('api/conflict_check.php')) . '?type=resource&resource_id=" + encodeURIComponent(resId)
                + "&qty=" + encodeURIComponent(qty)
                + "&start=" + encodeURIComponent(start)
                + "&end=" + encodeURIComponent(end);
            const resp = await fetch(url);
            const data = await resp.json();
            alertBox.classList.remove("d-none", "alert-danger", "alert-success");
            if (data.has_conflict) {
                alertBox.classList.add("alert-danger");
                alertBox.textContent = data.message;
            } else if (data.message) {
                alertBox.classList.add("alert-success");
                alertBox.textContent = data.message;
            }
        } catch (err) {
            console.error(err);
        }
    });
});
</script>';
require_once __DIR__ . '/../includes/footer.php';
?>
