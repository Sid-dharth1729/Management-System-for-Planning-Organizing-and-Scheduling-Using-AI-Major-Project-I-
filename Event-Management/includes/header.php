<?php
/**
 * Shared Page Header & Top Navigation Bar
 *
 * Expects $conn (mysqli) and authenticated session.
 * Optional variables before include:
 *   $pageTitle (string)
 *   $activeNav (string)
 *   $extraHeadHtml (string)
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/functions.php';

$pageTitle = $pageTitle ?? APP_NAME;
$activeNav = $activeNav ?? '';
$userId    = current_user_id();
$userRole  = current_user_role();
$userName  = current_user_name();

$unreadCount         = $userId > 0 ? get_unread_notification_count($conn, $userId) : 0;
$recentNotifications = $userId > 0 ? get_recent_notifications($conn, $userId, 5) : [];
$flashMessages       = get_flash_messages();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="app-base" content="<?= e(BASE_URL) ?>">
    <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>

    <!-- Bootstrap 5 & Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <!-- Application Stylesheet -->
    <link href="<?= e(app_url('assets/css/style.css')) ?>" rel="stylesheet">
    <?= $extraHeadHtml ?? '' ?>
</head>
<body class="bg-body-tertiary">

<div class="app-wrapper d-flex">
    <?php include __DIR__ . '/sidebar.php'; ?>

    <!-- Main Content Area -->
    <div class="app-main flex-grow-1 d-flex flex-column min-vh-100">
        <!-- Top Navbar -->
        <header class="navbar navbar-expand-lg bg-white border-bottom sticky-top px-3 px-lg-4 py-2 shadow-xs">
            <div class="container-fluid px-0">
                <div class="d-flex align-items-center gap-2">
                    <button class="btn btn-outline-secondary btn-sm d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar" aria-controls="mobileSidebar" aria-label="Toggle navigation">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                    <div>
                        <h1 class="h5 mb-0 fw-semibold text-dark"><?= e($pageTitle) ?></h1>
                    </div>
                </div>

                <div class="d-flex align-items-center gap-3 ms-auto">
                    <!-- Role Badge -->
                    <span class="badge rounded-pill <?= $userRole === 'admin' ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-success-subtle text-success border border-success-subtle' ?> d-none d-sm-inline-flex align-items-center gap-1 px-2 py-1">
                        <i class="bi <?= $userRole === 'admin' ? 'bi-shield-check' : 'bi-person-badge' ?>"></i>
                        <?= $userRole === 'admin' ? 'Administrator' : 'Team Member' ?>
                    </span>

                    <!-- Notification Bell Dropdown -->
                    <div class="dropdown">
                        <button class="btn btn-light btn-sm position-relative rounded-circle p-2" type="button" id="notifDropdownBtn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications">
                            <i class="bi bi-bell fs-6"></i>
                            <span id="headerNotifBadge" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger <?= $unreadCount > 0 ? '' : 'd-none' ?>">
                                <?= $unreadCount > 99 ? '99+' : $unreadCount ?>
                            </span>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end shadow-lg border-0 p-0 notif-dropdown" aria-labelledby="notifDropdownBtn">
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom bg-light rounded-top">
                                <span class="fw-semibold small">Notifications</span>
                                <?php if ($unreadCount > 0): ?>
                                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none small" id="markAllReadQuickBtn">
                                        Mark all read
                                    </button>
                                <?php endif; ?>
                            </div>
                            <div class="list-group list-group-flush" id="headerNotifList">
                                <?php if (empty($recentNotifications)): ?>
                                    <div class="p-3 text-center text-muted small">No notifications yet.</div>
                                <?php else: ?>
                                    <?php foreach ($recentNotifications as $notif): ?>
                                        <a href="<?= e(app_url($notif['link'] ?: 'notifications.php')) ?>"
                                           class="list-group-item list-group-item-action py-2 px-3 <?= $notif['is_read'] ? '' : 'bg-primary-subtle bg-opacity-25' ?>">
                                            <div class="d-flex justify-content-between align-items-start gap-2">
                                                <div class="small fw-semibold text-dark"><?= e($notif['title']) ?></div>
                                                <?php if (!$notif['is_read']): ?>
                                                    <span class="badge bg-primary rounded-circle p-1" title="Unread"></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="small text-muted text-truncate-2"><?= e($notif['message']) ?></div>
                                            <div class="text-muted mt-1" style="font-size: 0.72rem;"><?= e(format_datetime($notif['created_at'])) ?></div>
                                        </a>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                            <div class="p-2 text-center border-top bg-light rounded-bottom">
                                <a href="<?= e(app_url('notifications.php')) ?>" class="small fw-medium text-decoration-none">View all notifications</a>
                            </div>
                        </div>
                    </div>

                    <!-- User Profile Dropdown -->
                    <div class="dropdown">
                        <button class="btn btn-light btn-sm d-flex align-items-center gap-2 rounded-pill px-2 py-1" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="avatar-circle bg-primary text-white small fw-bold">
                                <?= e(strtoupper(substr($userName, 0, 1))) ?>
                            </span>
                            <span class="d-none d-md-inline small fw-medium text-dark"><?= e($userName) ?></span>
                            <i class="bi bi-chevron-down small text-muted"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                            <li class="px-3 py-2 border-bottom">
                                <div class="fw-semibold small"><?= e($userName) ?></div>
                                <div class="text-muted" style="font-size: 0.75rem;"><?= e($_SESSION['user_email'] ?? '') ?></div>
                            </li>
                            <li><a class="dropdown-item py-2" href="<?= e(app_url('profile.php')) ?>"><i class="bi bi-person-gear me-2"></i>My Profile</a></li>
                            <li><a class="dropdown-item py-2" href="<?= e(app_url('notifications.php')) ?>"><i class="bi bi-bell me-2"></i>Notifications</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item py-2 text-danger" href="<?= e(app_url('auth/logout.php')) ?>"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                        </ul>
                    </div>
                </div>
            </div>
        </header>

        <!-- Main Page Content -->
        <main class="flex-grow-1 p-3 p-lg-4">
            <?php foreach ($flashMessages as $flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show shadow-xs" role="alert">
                    <?= e($flash['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endforeach; ?>
