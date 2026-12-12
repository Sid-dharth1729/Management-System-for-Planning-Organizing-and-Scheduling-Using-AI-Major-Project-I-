<?php
/**
 * User Profile & Password Management (Shared: Admin & Team Member)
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

    if ($action === 'update_profile') {
        $fullName   = trim($_POST['full_name'] ?? '');
        $department = trim($_POST['department'] ?? '');
        $phone      = trim($_POST['phone'] ?? '');

        if ($fullName === '' || strlen($fullName) < 2) {
            set_flash('danger', 'Full name must be at least 2 characters.');
        } else {
            $stmt = $conn->prepare('UPDATE users SET full_name = ?, department = ?, phone = ? WHERE id = ?');
            $stmt->bind_param('sssi', $fullName, $department, $phone, $userId);
            $stmt->execute();
            $stmt->close();

            $_SESSION['user_name'] = $fullName;
            log_activity($conn, $userId, 'Updated Profile', 'user', $userId, 'Updated profile contact details.');
            set_flash('success', 'Your profile has been updated.');
        }
        redirect_to('profile.php');
    }

    if ($action === 'change_password') {
        $currentPwd = (string) ($_POST['current_password'] ?? '');
        $newPwd     = (string) ($_POST['new_password'] ?? '');
        $confirmPwd = (string) ($_POST['confirm_password'] ?? '');

        $stmt = $conn->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || !password_verify($currentPwd, $row['password_hash'])) {
            set_flash('danger', 'Current password is incorrect.');
        } elseif (strlen($newPwd) < 6) {
            set_flash('danger', 'New password must be at least 6 characters long.');
        } elseif ($newPwd !== $confirmPwd) {
            set_flash('danger', 'New password and confirmation do not match.');
        } else {
            $newHash = password_hash($newPwd, PASSWORD_DEFAULT);
            $upd = $conn->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $upd->bind_param('si', $newHash, $userId);
            $upd->execute();
            $upd->close();

            log_activity($conn, $userId, 'Changed Password', 'user', $userId, 'Updated account password.');
            set_flash('success', 'Password changed successfully.');
        }
        redirect_to('profile.php');
    }
}

$stmt = $conn->prepare('SELECT id, full_name, email, role, department, phone, status, created_at FROM users WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

$pageTitle = 'My Profile';
$activeNav = 'profile';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="card card-modern h-100">
            <div class="card-header bg-white border-bottom py-3">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-person-lines-fill me-2 text-primary"></i>Profile Information</h2>
            </div>
            <div class="card-body">
                <form method="POST" action="" class="needs-single-submit">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_profile">
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Full Name *</label>
                        <input type="text" name="full_name" class="form-control" value="<?= e($user['full_name']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Email Address</label>
                        <input type="email" class="form-control bg-light" value="<?= e($user['email']) ?>" disabled>
                        <div class="form-text">Email cannot be changed directly. Contact Admin if needed.</div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-medium">Department</label>
                            <input type="text" name="department" class="form-control" value="<?= e($user['department']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-medium">Phone</label>
                            <input type="text" name="phone" class="form-control" value="<?= e($user['phone']) ?>">
                        </div>
                    </div>
                    <div class="mb-3 small text-muted">
                        Role: <span class="badge bg-primary-subtle text-primary"><?= e(ucfirst($user['role'])) ?></span>
                        &bull; Member since <?= e(format_date($user['created_at'])) ?>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i>Save Profile Changes
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card card-modern h-100">
            <div class="card-header bg-white border-bottom py-3">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-shield-lock me-2 text-warning"></i>Change Password</h2>
            </div>
            <div class="card-body">
                <form method="POST" action="" class="needs-single-submit">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="change_password">
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Current Password *</label>
                        <input type="password" name="current_password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-medium">New Password * (min 6 chars)</label>
                        <input type="password" name="new_password" class="form-control" minlength="6" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-medium">Confirm New Password *</label>
                        <input type="password" name="confirm_password" class="form-control" minlength="6" required>
                    </div>
                    <button type="submit" class="btn btn-warning">
                        <i class="bi bi-key me-1"></i>Update Password
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
