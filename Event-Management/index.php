<?php
/**
 * Application Entry Point
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    if (is_admin()) {
        redirect_to('admin/dashboard.php');
    }
    redirect_to('member/dashboard.php');
}

redirect_to('auth/login.php');
