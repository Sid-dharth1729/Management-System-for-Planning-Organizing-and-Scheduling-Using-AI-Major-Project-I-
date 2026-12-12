<?php
/**
 * Notifications Center (Shared: Admin & Team Member)
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/functions.php';

require_login();

$userId = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'mark_read') {
        $notifId = (int) ($_POST['notification_id'] ?? 0);
        $stmt = $conn->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?');
        $stmt->bind_param('ii', $notifId, $userId);
        $stmt->execute();
        $stmt->close();
        set_flash('success', 'Notification marked as read.');
    } elseif ($action === 'mark_all_read') {
        $stmt = $conn->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $stmt->close();
        set_flash('success', 'All notifications marked as read.');
    }

    redirect_to('notifications.php' . (isset($_GET['filter']) ? '?filter=' . urlencode($_GET['filter']) : ''));
}

$filter = $_GET['filter'] ?? 'all';
$page   = max(1, (int) ($_GET['page'] ?? 1));

$whereSql = 'WHERE user_id = ?';
if ($filter === 'unread') {
    $whereSql .= ' AND is_read = 0';
}

$countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM notifications {$whereSql}");
$countStmt->bind_param('i', $userId);
$countStmt->execute();
$totalItems = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
$countStmt->close();

$meta = paginate_meta($totalItems, $page, 10);

$listStmt = $conn->prepare(
    "SELECT id, title, message, type, link, is_read, created_at
     FROM notifications
     {$whereSql}
     ORDER BY is_read ASC, created_at DESC
     LIMIT ? OFFSET ?"
);
$listStmt->bind_param('iii', $userId, $meta['per_page'], $meta['offset']);
$listStmt->execute();
$notifications = $listStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$listStmt->close();

$pageTitle = 'Notifications';
$activeNav = 'notifications';
require_once __DIR__ . '/includes/header.php';
?>

<div class="card card-modern">
    <div class="card-header bg-white border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="btn-group btn-group-sm" role="group">
            <a href="<?= e(app_url('notifications.php?filter=all')) ?>" class="btn <?= $filter === 'all' ? 'btn-primary' : 'btn-outline-secondary' ?>">All</a>
            <a href="<?= e(app_url('notifications.php?filter=unread')) ?>" class="btn <?= $filter === 'unread' ? 'btn-primary' : 'btn-outline-secondary' ?>">Unread</a>
        </div>

        <form method="POST" action="" class="d-inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="mark_all_read">
            <button type="submit" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-check2-all me-1"></i>Mark All as Read
            </button>
        </form>
    </div>

    <div class="list-group list-group-flush">
        <?php if (empty($notifications)): ?>
            <div class="p-5 text-center text-muted">
                <i class="bi bi-bell-slash fs-2 d-block mb-2"></i>
                No notifications found for this filter.
            </div>
        <?php else: ?>
            <?php foreach ($notifications as $n): ?>
                <div class="list-group-item py-3 px-4 <?= $n['is_read'] ? '' : 'bg-primary-subtle bg-opacity-10' ?>">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <div>
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="badge bg-secondary-subtle text-secondary text-uppercase" style="font-size:0.68rem;"><?= e($n['type']) ?></span>
                                <span class="fw-semibold text-dark"><?= e($n['title']) ?></span>
                                <?php if (!$n['is_read']): ?>
                                    <span class="badge bg-primary">New</span>
                                <?php endif; ?>
                            </div>
                            <p class="mb-1 text-muted small"><?= e($n['message']) ?></p>
                            <div class="text-muted" style="font-size:0.75rem;"><?= e(format_datetime($n['created_at'])) ?></div>
                        </div>

                        <div class="d-flex align-items-center gap-2">
                            <?php if (!empty($n['link'])): ?>
                                <a href="<?= e(app_url($n['link'])) ?>" class="btn btn-sm btn-outline-secondary">Open</a>
                            <?php endif; ?>
                            <?php if (!$n['is_read']): ?>
                                <form method="POST" action="" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="mark_read">
                                    <input type="hidden" name="notification_id" value="<?= (int) $n['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-success">Mark Read</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <?php if ($meta['total_pages'] > 1): ?>
        <div class="card-footer bg-white py-3">
            <?= render_pagination($meta, ['filter' => $filter]) ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
