<?php
/**
 * User Login Page
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

if (is_logged_in()) {
    redirect_to(is_admin() ? 'admin/dashboard.php' : 'member/dashboard.php');
}

$error = '';
$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();

    $emailValue = trim($_POST['email'] ?? '');
    $password   = (string) ($_POST['password'] ?? '');

    if ($emailValue === '' || $password === '') {
        $error = 'Please enter both your email address and password.';
    } elseif (!filter_var($emailValue, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $stmt = $conn->prepare(
            'SELECT id, full_name, email, password_hash, role, status
             FROM users
             WHERE email = ?
             LIMIT 1'
        );
        $stmt->bind_param('s', $emailValue);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = 'Invalid email or password.';
        } elseif ($user['status'] !== 'active') {
            $error = 'Your account is currently inactive. Please contact an administrator.';
        } else {
            login_user_session($user);
            log_activity($conn, (int) $user['id'], 'User Login', 'user', (int) $user['id'], 'Signed into ' . $user['role'] . ' portal.');
            set_flash('success', 'Welcome back, ' . $user['full_name'] . '!');
            redirect_to($user['role'] === 'admin' ? 'admin/dashboard.php' : 'member/dashboard.php');
        }
    }
}

$flashMessages = get_flash_messages();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(app_url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="auth-bg d-flex align-items-center py-4">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-12 col-md-8 col-lg-5">
            <div class="card border-0 shadow-lg rounded-4 overflow-hidden">
                <div class="card-body p-4 p-sm-5">
                    <div class="text-center mb-4">
                        <div class="d-inline-flex align-items-center justify-content-center bg-primary text-white rounded-3 mb-3" style="width:52px;height:52px;">
                            <i class="bi bi-calendar2-check fs-3"></i>
                        </div>
                        <h1 class="h4 fw-bold mb-1"><?= e(APP_NAME) ?></h1>
                        <p class="text-muted small mb-0">AI-Assisted Event Planning, Organizing & Scheduling</p>
                    </div>

                    <?php foreach ($flashMessages as $flash): ?>
                        <div class="alert alert-<?= e($flash['type']) ?> py-2 small"><?= e($flash['message']) ?></div>
                    <?php endforeach; ?>

                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger py-2 small">
                            <i class="bi bi-exclamation-triangle me-1"></i><?= e($error) ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="" class="needs-single-submit" novalidate>
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label for="email" class="form-label fw-medium small">Email Address</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-envelope"></i></span>
                                <input type="email" class="form-control" id="email" name="email" value="<?= e($emailValue) ?>" placeholder="you@example.com" required autofocus>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label fw-medium small">Password</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-lock"></i></span>
                                <input type="password" class="form-control" id="password" name="password" placeholder="Enter your password" required>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                            <i class="bi bi-box-arrow-in-right me-1"></i>Sign In
                        </button>
                    </form>

                    <div class="text-center mt-3 small">
                        New team member? <a href="<?= e(app_url('auth/register.php')) ?>" class="text-decoration-none fw-medium">Create an account</a>
                    </div>

                    <hr class="my-4">

                    <div class="bg-light rounded-3 p-3 small">
                        <div class="fw-semibold text-dark mb-2"><i class="bi bi-info-circle me-1 text-primary"></i>Demo Accounts (Sample Data)</div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-outline-primary btn-sm" onclick="fillDemo('admin@eventai.local','Admin@123')">
                                Fill Admin Demo
                            </button>
                            <button type="button" class="btn btn-outline-success btn-sm" onclick="fillDemo('sarah@eventai.local','Member@123')">
                                Fill Member Demo
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(app_url('assets/js/app.js')) ?>"></script>
<script>
function fillDemo(email, password) {
    document.getElementById('email').value = email;
    document.getElementById('password').value = password;
}
</script>
</body>
</html>
