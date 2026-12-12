<?php
/**
 * Team Member Schedule Calendar (Scoped to Assigned Projects & Tasks)
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_member();

$pageTitle = 'Schedule Calendar';
$activeNav = 'calendar';
$extraFooterHtml = '<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js"></script>'
    . '<script>
document.addEventListener("DOMContentLoaded", () => {
    const calendarEl = document.getElementById("memberCalendar");
    const modal = new bootstrap.Modal(document.getElementById("mCalModal"));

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
            const p = info.event.extendedProps;
            document.getElementById("mCalTitle").textContent = info.event.title;
            let html = `<p class="mb-2"><strong>Project:</strong> ${p.project || "-"}</p>`;
            if (p.kind === "event") {
                html += `<p class="mb-2"><strong>Location:</strong> ${p.location || "TBD"}</p>`;
                html += `<p class="mb-2"><strong>Start:</strong> ${info.event.start ? info.event.start.toLocaleString() : "-"}</p>`;
                html += `<p class="mb-0"><strong>End:</strong> ${info.event.end ? info.event.end.toLocaleString() : "-"}</p>`;
            } else {
                html += `<p class="mb-0"><strong>Priority:</strong> ${p.priority} &bull; <strong>Status:</strong> ${p.status} (${p.progress}%)</p>`;
            }
            document.getElementById("mCalBody").innerHTML = html;
            modal.show();
        }
    });
    calendar.render();
});
</script>';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap gap-3 small mb-3">
    <span><span class="badge" style="background:#4f46e5;">&nbsp;</span> Project Event</span>
    <span><span class="badge bg-danger">&nbsp;</span> Conflicting Event</span>
    <span><span class="badge" style="background:#ea580c;">&nbsp;</span> High-Priority Task Deadline</span>
    <span><span class="badge bg-success">&nbsp;</span> Completed Task</span>
</div>

<div class="card card-modern">
    <div class="card-body">
        <div id="memberCalendar"></div>
    </div>
</div>

<div class="modal fade" id="mCalModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold" id="mCalTitle">Schedule Item</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small" id="mCalBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
