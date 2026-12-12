<?php
/**
 * Shared Navigation Sidebar (Desktop Fixed + Mobile Offcanvas)
 */

$role      = current_user_role();
$activeNav = $activeNav ?? '';

if ($role === 'admin') {
    $navItems = [
        ['key' => 'dashboard',     'label' => 'Dashboard',          'icon' => 'bi-speedometer2',      'href' => 'admin/dashboard.php'],
        ['key' => 'projects',      'label' => 'Projects / Events',  'icon' => 'bi-kanban',            'href' => 'admin/projects.php'],
        ['key' => 'tasks',         'label' => 'Tasks',              'icon' => 'bi-check2-square',     'href' => 'admin/tasks.php'],
        ['key' => 'events',        'label' => 'Event Schedules',    'icon' => 'bi-calendar-event',    'href' => 'admin/events.php'],
        ['key' => 'calendar',      'label' => 'Calendar View',      'icon' => 'bi-calendar3',         'href' => 'admin/calendar.php'],
        ['key' => 'team',          'label' => 'Team Members',       'icon' => 'bi-people',            'href' => 'admin/team.php'],
        ['key' => 'resources',     'label' => 'Resources',          'icon' => 'bi-box-seam',          'href' => 'admin/resources.php'],
        ['key' => 'ai_planner',    'label' => 'AI Planner',         'icon' => 'bi-stars',             'href' => 'admin/ai_planner.php'],
        ['key' => 'reports',       'label' => 'Reports & Charts',   'icon' => 'bi-bar-chart-line',    'href' => 'admin/reports.php'],
        ['key' => 'notifications', 'label' => 'Notifications',      'icon' => 'bi-bell',              'href' => 'notifications.php'],
        ['key' => 'profile',       'label' => 'Profile',            'icon' => 'bi-person-circle',     'href' => 'profile.php'],
    ];
} else {
    $navItems = [
        ['key' => 'dashboard',     'label' => 'My Dashboard',       'icon' => 'bi-speedometer2',      'href' => 'member/dashboard.php'],
        ['key' => 'projects',      'label' => 'Assigned Projects',  'icon' => 'bi-kanban',            'href' => 'member/projects.php'],
        ['key' => 'tasks',         'label' => 'My Tasks',           'icon' => 'bi-check2-square',     'href' => 'member/tasks.php'],
        ['key' => 'calendar',      'label' => 'Schedule Calendar',  'icon' => 'bi-calendar3',         'href' => 'member/calendar.php'],
        ['key' => 'resources',     'label' => 'Project Resources',  'icon' => 'bi-box-seam',          'href' => 'member/resources.php'],
        ['key' => 'notifications', 'label' => 'Notifications',      'icon' => 'bi-bell',              'href' => 'notifications.php'],
        ['key' => 'profile',       'label' => 'My Profile',         'icon' => 'bi-person-circle',     'href' => 'profile.php'],
    ];
}

$renderSidebarContent = function () use ($navItems, $activeNav, $role): void {
    ?>
    <div class="sidebar-brand d-flex align-items-center gap-2 px-3 py-3 border-bottom border-white border-opacity-10">
        <div class="brand-icon bg-primary text-white rounded-3 d-flex align-items-center justify-content-center">
            <i class="bi bi-calendar2-check fs-5"></i>
        </div>
        <div>
            <div class="fw-bold text-white lh-sm"><?= e(APP_NAME) ?></div>
            <div class="text-white-50" style="font-size: 0.7rem;">AI Event Scheduler</div>
        </div>
    </div>

    <nav class="nav flex-column p-2 gap-1 flex-grow-1">
        <?php foreach ($navItems as $item): ?>
            <?php $isActive = ($activeNav === $item['key']); ?>
            <a href="<?= e(app_url($item['href'])) ?>"
               class="nav-link sidebar-link d-flex align-items-center gap-2 px-3 py-2 rounded-2 <?= $isActive ? 'active' : '' ?>">
                <i class="bi <?= e($item['icon']) ?>"></i>
                <span><?= e($item['label']) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="p-3 border-top border-white border-opacity-10">
        <a href="<?= e(app_url('auth/logout.php')) ?>" class="btn btn-outline-light btn-sm w-100 d-flex align-items-center justify-content-center gap-2">
            <i class="bi bi-box-arrow-right"></i>
            <span>Sign Out</span>
        </a>
    </div>
    <?php
};
?>

<!-- Desktop Sidebar -->
<aside class="app-sidebar d-none d-lg-flex flex-column text-white">
    <?php $renderSidebarContent(); ?>
</aside>

<!-- Mobile Offcanvas Sidebar -->
<div class="offcanvas offcanvas-start app-sidebar text-white d-lg-none" tabindex="-1" id="mobileSidebar" aria-labelledby="mobileSidebarLabel">
    <div class="offcanvas-header border-bottom border-white border-opacity-10 py-2">
        <span class="fw-bold" id="mobileSidebarLabel"><?= e(APP_NAME) ?></span>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body p-0 d-flex flex-column">
        <?php $renderSidebarContent(); ?>
    </div>
</div>
