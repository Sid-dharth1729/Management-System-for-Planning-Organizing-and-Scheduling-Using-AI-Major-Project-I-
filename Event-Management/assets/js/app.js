/**
 * EventAI Planner - Shared Frontend Behavior
 * - Prevents duplicate form submissions
 * - Handles confirmation prompts
 * - Handles quick "Mark all notifications read" via Fetch + CSRF
 */
document.addEventListener('DOMContentLoaded', () => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const appBase = document.querySelector('meta[name="app-base"]')?.getAttribute('content') || '';

    // 1. Prevent duplicate form submissions
    document.querySelectorAll('form[data-prevent-double-submit="true"], form.needs-single-submit').forEach((form) => {
        form.addEventListener('submit', (e) => {
            if (form.dataset.submitted === 'true') {
                e.preventDefault();
                return;
            }
            if (!form.checkValidity()) {
                return;
            }
            form.dataset.submitted = 'true';
            const submitBtns = form.querySelectorAll('button[type="submit"], input[type="submit"]');
            submitBtns.forEach((btn) => {
                btn.disabled = true;
                if (btn.tagName === 'BUTTON' && !btn.dataset.noSpinner) {
                    btn.dataset.originalText = btn.innerHTML;
                    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Processing...';
                }
            });
        });
    });

    // 2. Confirmation prompts for destructive actions
    document.querySelectorAll('[data-confirm]').forEach((el) => {
        el.addEventListener('click', (e) => {
            const msg = el.getAttribute('data-confirm') || 'Are you sure you want to proceed?';
            if (!window.confirm(msg)) {
                e.preventDefault();
            }
        });
    });

    // 3. Header quick "Mark all read" button
    const markAllBtn = document.getElementById('markAllReadQuickBtn');
    if (markAllBtn) {
        markAllBtn.addEventListener('click', async () => {
            try {
                const res = await fetch(`${appBase}/api/notifications.php`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrfToken
                    },
                    body: JSON.stringify({ action: 'mark_all_read', csrf_token: csrfToken })
                });
                const data = await res.json();
                if (data.success) {
                    const badge = document.getElementById('headerNotifBadge');
                    if (badge) {
                        badge.classList.add('d-none');
                        badge.textContent = '0';
                    }
                    document.querySelectorAll('#headerNotifList .list-group-item').forEach((item) => {
                        item.classList.remove('bg-primary-subtle', 'bg-opacity-25');
                        item.querySelectorAll('.badge.bg-primary').forEach((dot) => dot.remove());
                    });
                    markAllBtn.remove();
                }
            } catch (err) {
                console.error('Failed to mark notifications read:', err);
            }
        });
    }
});
