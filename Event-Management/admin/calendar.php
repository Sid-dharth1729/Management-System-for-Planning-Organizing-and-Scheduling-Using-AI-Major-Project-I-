<?php
/**
 * Admin Interactive FullCalendar View
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ai_engine.php';

require_admin();

$scheduleConflicts = ai_detect_schedule_conflicts($conn);

$pageTitle = 'Interactive Calendar';
$activeNav = 'calendar';
$extraFooterHtml = '<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js"></script>'
    . '<script>
document.addEventListener("DOMContentLoaded", () => {
    const calendarEl = document.getElementById("adminCalendar");
    const modal = new bootstrap.Modal(document.getElementById("calDetailModal"));

    const calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: "dayGridMonth",
        height: "auto",
        headerToolbar: {
            left: "prev,next today",
            center: "title",
            right: "dayGridMonth,timeGridWeek,listWeek"
        },
        events: "' . e(app_url('api/calendar_events.php')) . '",
        eventClick: function(info) {
            const props = info.event.extendedProps;
            document.getElementById("calModalTitle").textContent = info.event.title;
            let bodyHtml = `<p class="mb-2"><strong>Project:</strong> ${props.project || "-"}</p>`;

            if (props.kind === "event") {
                bodyHtml += `<p class="mb-2"><strong>Type:</strong> Scheduled Event</p>`;
                bodyHtml += `<p class="mb-2"><strong>Location:</strong> ${props.location || "TBD"}</p>`;
                bodyHtml += `<p class="mb-2"><strong>Start:</strong> ${info.event.start ? info.event.start.toLocaleString() : "-"}</p>`;
                bodyHtml += `<p class="mb-2"><strong>End:</strong> ${info.event.end ? info.event.end.toLocaleString() : "-"}</p>`;
                if (props.conflict) {
                    bodyHtml += `<div class="alert alert-danger py-2 small mb-2"><i class="bi bi-exclamation-triangle me-1"></i>This event overlaps with another scheduled event!</div>`;
                }
                if (props.description) {
                    bodyHtml += `<p class="mb-0 text-muted small">${props.description}</p>`;
                }
                document.getElementById("calModalAction").href = "' . e(app_url('admin/events.php')) . '";
            } else {
                bodyHtml += `<p class="mb-2"><strong>Type:</strong> Task Deadline</p>`;
                bodyHtml += `<p class="mb-2"><strong>Assignee:</strong> ${props.assignee}</p>`;
                bodyHtml += `<p class="mb-2"><strong>Priority:</strong> ${props.priority} &bull; <strong>Status:</strong> ${props.status} (${props.progress}%)</p>`;
                document.getElementById("calModalAction").href = "' . e(app_url('admin/tasks.php')) . '";
            }

            document.getElementById("calModalBody").innerHTML = bodyHtml;
            modal.show();
        }
    });
    calendar.render();
});
</script>';

require_once __DIR__ . '/../includes/header.php';
?>

<?php if (!empty($scheduleConflicts)): ?>
    <div class="alert alert-danger d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <i class="bi bi-exclamation-triangle-fill me-2"></i>
            <strong>Schedule Conflict Warning:</strong> <?= count($scheduleConflicts) ?> overlapping schedule conflict(s) detected (highlighted in red on the calendar).
        </div>
        <a href="<?= e(app_url('admin/ai_planner.php')) ?>" class="btn btn-sm btn-danger">Resolve in AI Planner</a>
    </div>
<?php endif; ?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex flex-wrap gap-3 small">
        <span><span class="badge" style="background:#4f46e5;">&nbsp;</span> Scheduled Event</span>
        <span><span class="badge bg-danger">&nbsp;</span> Conflicting Event</span>
        <span><span class="badge" style="background:#ea580c;">&nbsp;</span> High-Priority Task Due</span>
        <span><span class="badge" style="background:#0ea5e9;">&nbsp;</span> Standard Task Due</span>
        <span><span class="badge bg-success">&nbsp;</span> Completed Task</span>
    </div>
    <a href="<?= e(app_url('admin/events.php')) ?>" class="btn btn-primary btn-sm">
        <i class="bi bi-plus-lg me-1"></i>Manage / Add Events
    </a>
</div>

<div class="card card-modern">
    <div class="card-body">
        <div id="adminCalendar"></div>
    </div>
</div>

<!-- Calendar Detail Modal -->
<div class="modal fade" id="calDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold" id="calModalTitle">Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small" id="calModalBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>
                <a href="#" id="calModalAction" class="btn btn-primary btn-sm">Manage Record</a>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
