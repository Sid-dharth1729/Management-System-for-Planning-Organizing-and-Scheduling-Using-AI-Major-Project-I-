<?php
/**
 * Admin Event Scheduling Management (with Overlap Conflict Detection)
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
        $eventId   = (int) ($_POST['event_id'] ?? 0);
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $title     = trim($_POST['title'] ?? '');
        $desc      = trim($_POST['description'] ?? '');
        $location  = trim($_POST['location'] ?? '');
        $startDt   = str_replace('T', ' ', trim($_POST['start_datetime'] ?? ''));
        $endDt     = str_replace('T', ' ', trim($_POST['end_datetime'] ?? ''));
        $allowOverlap = !empty($_POST['allow_overlap']);

        if (strlen($startDt) === 16) {
            $startDt .= ':00';
        }
        if (strlen($endDt) === 16) {
            $endDt .= ':00';
        }

        if ($projectId <= 0 || $title === '' || $startDt === '' || $endDt === '' || $startDt >= $endDt) {
            set_flash('danger', 'Project, event title, and a valid start/end date-time range are required.');
            redirect_to('admin/events.php');
        }

        $conflicts = find_event_conflicts($conn, $startDt, $endDt, $location, $action === 'update' ? $eventId : null);
        if (!empty($conflicts) && !$allowOverlap) {
            $first = $conflicts[0];
            set_flash(
                'warning',
                'Schedule conflict detected with "' . $first['title'] . '" (' . format_datetime($first['start_datetime']) . ' - ' . format_datetime($first['end_datetime']) . '). Tick "Allow overlapping schedule" to save anyway, or choose a different time/venue.'
            );
            redirect_to('admin/events.php');
        }

        $conn->begin_transaction();
        try {
            if ($action === 'create') {
                $stmt = $conn->prepare(
                    'INSERT INTO events (project_id, title, description, start_datetime, end_datetime, location, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->bind_param('isssssi', $projectId, $title, $desc, $startDt, $endDt, $location, $adminId);
                $stmt->execute();
                $eventId = (int) $conn->insert_id;
                $stmt->close();
                log_activity($conn, $adminId, 'Scheduled Event', 'event', $eventId, "Scheduled \"{$title}\" at " . ($location ?: 'TBD') . '.');
                $notifTitle = 'New Event Scheduled';
                $notifMsg   = "Event \"{$title}\" scheduled for " . format_datetime($startDt) . '.';
                $flashMsg   = 'Event scheduled successfully.';
            } else {
                $stmt = $conn->prepare(
                    'UPDATE events SET project_id = ?, title = ?, description = ?, start_datetime = ?, end_datetime = ?, location = ? WHERE id = ?'
                );
                $stmt->bind_param('isssssi', $projectId, $title, $desc, $startDt, $endDt, $location, $eventId);
                $stmt->execute();
                $stmt->close();
                log_activity($conn, $adminId, 'Updated Event', 'event', $eventId, "Updated event \"{$title}\".");
                $notifTitle = 'Event Schedule Updated';
                $notifMsg   = "Schedule changed for \"{$title}\" (" . format_datetime($startDt) . ').';
                $flashMsg   = 'Event updated successfully.';
            }

            // Notify project team members about schedule changes
            $pmStmt = $conn->prepare('SELECT user_id FROM project_members WHERE project_id = ?');
            $pmStmt->bind_param('i', $projectId);
            $pmStmt->execute();
            $pmRows = $pmStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $pmStmt->close();
            foreach ($pmRows as $pm) {
                create_notification($conn, (int) $pm['user_id'], $notifTitle, $notifMsg, 'event', 'member/calendar.php');
            }

            $conn->commit();
            set_flash('success', $flashMsg);
        } catch (Throwable $e) {
            $conn->rollback();
            set_flash('danger', 'Failed to save event schedule.');
        }

        redirect_to('admin/events.php');
    }

    if ($action === 'delete') {
        $eventId = (int) ($_POST['event_id'] ?? 0);
        $stmt = $conn->prepare('DELETE FROM events WHERE id = ?');
        $stmt->bind_param('i', $eventId);
        $stmt->execute();
        $stmt->close();
        log_activity($conn, $adminId, 'Deleted Event', 'event', $eventId, "Deleted event #{$eventId}.");
        set_flash('success', 'Event deleted.');
        redirect_to('admin/events.php');
    }
}

$search = trim($_GET['search'] ?? '');
$page   = max(1, (int) ($_GET['page'] ?? 1));

$whereSql = '';
$types = '';
$params = [];
if ($search !== '') {
    $whereSql = 'WHERE (e.title LIKE ? OR e.location LIKE ? OR p.name LIKE ?)';
    $like = '%' . $search . '%';
    $types = 'sss';
    $params = [$like, $like, $like];
}

$countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM events e INNER JOIN projects p ON p.id = e.project_id {$whereSql}");
if ($types !== '') {
    $countStmt->bind_param($types, ...$params);
}
$countStmt->execute();
$totalItems = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
$countStmt->close();

$meta = paginate_meta($totalItems, $page, ITEMS_PER_PAGE);

$listSql = "SELECT e.*, p.name AS project_name
            FROM events e
            INNER JOIN projects p ON p.id = e.project_id
            {$whereSql}
            ORDER BY e.start_datetime ASC
            LIMIT ? OFFSET ?";
$listStmt = $conn->prepare($listSql);
$listTypes = $types . 'ii';
$listParams = array_merge($params, [$meta['per_page'], $meta['offset']]);
$listStmt->bind_param($listTypes, ...$listParams);
$listStmt->execute();
$events = $listStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$listStmt->close();

$projects = $conn->query('SELECT id, name FROM projects ORDER BY name ASC')->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Event Schedules';
$activeNav = 'events';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <form method="GET" action="" class="d-flex gap-2">
        <input type="text" name="search" class="form-control form-control-sm" style="width: 240px;" placeholder="Search events, venues, projects..." value="<?= e($search) ?>">
        <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-search me-1"></i>Search</button>
        <?php if ($search !== ''): ?>
            <a href="<?= e(app_url('admin/events.php')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
        <?php endif; ?>
    </form>

    <div class="d-flex gap-2">
        <a href="<?= e(app_url('admin/calendar.php')) ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-calendar3 me-1"></i>Open Calendar
        </a>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#eventModal" onclick="openEventModal()">
            <i class="bi bi-plus-lg me-1"></i>Schedule Event
        </button>
    </div>
</div>

<div class="card card-modern">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Event Title</th>
                    <th>Project</th>
                    <th>Location / Venue</th>
                    <th>Start & End</th>
                    <th>Conflict Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($events)): ?>
                    <tr><td colspan="6" class="text-center py-4 text-muted">No events scheduled.</td></tr>
                <?php else: ?>
                    <?php foreach ($events as $ev): ?>
                        <?php $rowConflicts = find_event_conflicts($conn, $ev['start_datetime'], $ev['end_datetime'], (string) $ev['location'], (int) $ev['id']); ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($ev['title']) ?></div>
                                <div class="small text-muted text-truncate" style="max-width: 240px;"><?= e($ev['description']) ?></div>
                            </td>
                            <td class="small"><?= e($ev['project_name']) ?></td>
                            <td class="small"><?= e($ev['location'] ?: 'TBD') ?></td>
                            <td class="small">
                                <div><?= e(format_datetime($ev['start_datetime'])) ?></div>
                                <div class="text-muted">to <?= e(format_datetime($ev['end_datetime'])) ?></div>
                            </td>
                            <td>
                                <?php if (!empty($rowConflicts)): ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                        <i class="bi bi-exclamation-triangle me-1"></i>Overlaps (<?= count($rowConflicts) ?>)
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">Clear</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-primary"
                                        data-bs-toggle="modal" data-bs-target="#eventModal"
                                        onclick='openEventModal(<?= json_encode($ev, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="POST" action="" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="event_id" value="<?= (int) $ev['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Delete this scheduled event?">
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
            <?= render_pagination($meta, ['search' => $search]) ?>
        </div>
    <?php endif; ?>
</div>

<!-- Event Modal -->
<div class="modal fade" id="eventModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="" class="modal-content needs-single-submit">
            <?= csrf_field() ?>
            <input type="hidden" name="action" id="evAction" value="create">
            <input type="hidden" name="event_id" id="evId" value="0">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold" id="eventModalTitle">Schedule New Event</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="eventConflictBanner" class="alert alert-warning d-none small"></div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-medium">Project *</label>
                        <select name="project_id" id="evProject" class="form-select" required>
                            <option value="">Select Project...</option>
                            <?php foreach ($projects as $pr): ?>
                                <option value="<?= (int) $pr['id'] ?>"><?= e($pr['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-medium">Location / Venue</label>
                        <input type="text" name="location" id="evLocation" class="form-control ev-conflict-trigger" placeholder="e.g. Main Auditorium">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-medium">Event Title *</label>
                        <input type="text" name="title" id="evTitle" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-medium">Start Date & Time *</label>
                        <input type="datetime-local" name="start_datetime" id="evStart" class="form-control ev-conflict-trigger" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-medium">End Date & Time *</label>
                        <input type="datetime-local" name="end_datetime" id="evEnd" class="form-control ev-conflict-trigger" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-medium">Description</label>
                        <textarea name="description" id="evDesc" rows="3" class="form-control"></textarea>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="allow_overlap" id="evAllowOverlap" value="1">
                            <label class="form-check-label small text-muted" for="evAllowOverlap">
                                Allow saving even if an overlapping event conflict is detected
                            </label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Event</button>
            </div>
        </form>
    </div>
</div>

<?php
$extraFooterHtml = '<script>
function toDatetimeLocal(mysqlDt) {
    return mysqlDt ? mysqlDt.replace(" ", "T").slice(0, 16) : "";
}

function openEventModal(ev = null) {
    document.getElementById("eventConflictBanner").classList.add("d-none");
    document.getElementById("evAllowOverlap").checked = false;

    if (!ev) {
        document.getElementById("eventModalTitle").textContent = "Schedule New Event";
        document.getElementById("evAction").value = "create";
        document.getElementById("evId").value = "0";
        document.getElementById("evProject").value = "";
        document.getElementById("evLocation").value = "";
        document.getElementById("evTitle").value = "";
        document.getElementById("evStart").value = "";
        document.getElementById("evEnd").value = "";
        document.getElementById("evDesc").value = "";
        return;
    }

    document.getElementById("eventModalTitle").textContent = "Edit Scheduled Event";
    document.getElementById("evAction").value = "update";
    document.getElementById("evId").value = ev.id;
    document.getElementById("evProject").value = ev.project_id;
    document.getElementById("evLocation").value = ev.location || "";
    document.getElementById("evTitle").value = ev.title;
    document.getElementById("evStart").value = toDatetimeLocal(ev.start_datetime);
    document.getElementById("evEnd").value = toDatetimeLocal(ev.end_datetime);
    document.getElementById("evDesc").value = ev.description || "";
}

async function checkEventOverlap() {
    const start = document.getElementById("evStart").value;
    const end   = document.getElementById("evEnd").value;
    const loc   = document.getElementById("evLocation").value;
    const exId  = document.getElementById("evId").value;
    const banner = document.getElementById("eventConflictBanner");

    if (!start || !end) {
        banner.classList.add("d-none");
        return;
    }

    try {
        const url = "' . e(app_url('api/conflict_check.php')) . '?type=event&start=" + encodeURIComponent(start)
            + "&end=" + encodeURIComponent(end)
            + "&location=" + encodeURIComponent(loc)
            + "&exclude_id=" + encodeURIComponent(exId);
        const res = await fetch(url);
        const data = await res.json();
        if (data.has_conflict && data.conflicts.length > 0) {
            const first = data.conflicts[0];
            banner.classList.remove("d-none");
            banner.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-1"></i><strong>Conflict Warning:</strong> Overlaps with "${first.title}" (${first.start_datetime} - ${first.end_datetime}) at ${first.location || "same venue"}.`;
        } else {
            banner.classList.add("d-none");
        }
    } catch (err) {
        console.error(err);
    }
}

document.querySelectorAll(".ev-conflict-trigger").forEach(el => {
    el.addEventListener("change", checkEventOverlap);
});
</script>';
require_once __DIR__ . '/../includes/footer.php';
?>
