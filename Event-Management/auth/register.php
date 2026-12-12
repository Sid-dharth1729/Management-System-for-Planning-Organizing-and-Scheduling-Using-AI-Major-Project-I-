<?php
/**
 * Team Member Registration Page
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

if (is_logged_in()) {
    redirect_to(is_admin() ? 'admin/dashboard.php' : 'member/dashboard.php');
}

$errors = [];
$form = [
    'full_name'  => '',
    'email'      => '',
    'department' => '',
    'phone'      => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();

    $form['full_name']  = trim($_POST['full_name'] ?? '');
    $form['email']      = trim($_POST['email'] ?? '');
    $form['department'] = trim($_POST['department'] ?? '');
    $form['phone']      = trim($_POST['phone'] ?? '');
    $password           = (string) ($_POST['password'] ?? '');
    $confirmPassword    = (string) ($_POST['confirm_password'] ?? '');

    if ($form['full_name'] === '' || strlen($form['full_name']) < 2) {
        $errors[] = 'Full name must be at least 2 characters.';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters long.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Password confirmation does not match.';
    }

    if (empty($errors)) {
        $checkStmt = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $checkStmt->bind_param('s', $form['email']);
        $checkStmt->execute();
        $exists = $checkStmt->get_result()->fetch_assoc();
        $checkStmt->close();

        if ($exists) {
            $errors[] = 'An account with this email address already exists.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $role = 'member';
            $status = 'active';

            $conn->begin_transaction();
            try {
                $stmt = $conn->prepare(
                    'INSERT INTO users (full_name, email, password_hash, role, department, phone, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->bind_param(
                    'sssssss',
                    $form['full_name'],
                    $form['email'],
                    $hash,
                    $role,
                    $form['department'],
                    $form['phone'],
                    $status
                );
                $stmt->execute();
                $newUserId = (int) $conn->insert_id;
                $stmt->close();

                create_notification(
                    $conn,
                    $newUserId,
                    'Welcome to ' . APP_NAME,
                    'Your Team Member account is ready. Check your dashboard for assigned projects and tasks.',
                    'system',
                    'member/dashboard.php'
                );
                log_activity($conn, $newUserId, 'Member Registered', 'user', $newUserId, 'Self-registered team member account.');
                $conn->commit();

                set_flash('success', 'Registration successful! You can now sign in with your credentials.');
                redirect_to('auth/login.php');
            } catch (Throwable $e) {
                $conn->rollback();
                error_log('Registration error: ' . $e->getMessage());
                $errors[] = 'Unable to complete registration. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register — <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(app_url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="auth-bg d-flex align-items-center py-4">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-12 col-md-9 col-lg-6">
            <div class="card border-0 shadow-lg rounded-4">
                <div class="card-body p-4 p-sm-5">
                    <div class="text-center mb-4">
                        <h1 class="h4 fw-bold mb-1">Team Member Registration</h1>
                        <p class="text-muted small mb-0">Join <?= e(APP_NAME) ?> to collaborate on projects & schedules</p>
                    </div>

                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger py-2 small">
                            <ul class="mb-0 ps-3">
                                <?php foreach ($errors as $err): ?>
                                    <li><?= e($err) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="" class="needs-single-submit" novalidate>
                        <?= csrf_field() ?>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-medium">Full Name *</label>
                                <input type="text" name="full_name" class="form-control" value="<?= e($form['full_name']) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-medium">Email Address *</label>
                                <input type="email" name="email" class="form-control" value="<?= e($form['email']) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-medium">Department</label>
                                <input type="text" name="department" class="form-control" placeholder="e.g. Logistics, AV Crew" value="<?= e($form['department']) ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-medium">Phone</label>
                                <input type="text" name="phone" class="form-control" placeholder="+1-555-0199" value="<?= e($form['phone']) ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-medium">Password *</label>
                                <input type="password" name="password" class="form-control" minlength="6" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-medium">Confirm Password *</label>
                                <input type="password" name="confirm_password" class="form-control" minlength="6" required>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold mt-4">
                            <i class="bi bi-person-plus me-1"></i>Create Member Account
                        </button>
                    </form>

                    <div class="text-center mt-3 small">
                        Already have an account? <a href="<?= e(app_url('auth/login.php')) ?>" class="text-decoration-none fw-medium">Sign in</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(app_url('assets/js/app.js')) ?>"></script>
</body>
</html>
