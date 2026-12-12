<?php
/**
 * Logout Handler
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (is_logged_in()) {
    log_activity($conn, current_user_id(), 'User Logout', 'user', current_user_id(), 'Signed out.');
}

logout_user_session();

session_start();
set_flash('info', 'You have been signed out safely.');
redirect_to('auth/login.php');
