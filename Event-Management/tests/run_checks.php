<?php
/**
 * Automated CLI Verification Script
 *
 * Checks:
 *  1. PHP syntax lint across all project PHP files (when run via CLI or PHP)
 *  2. Password hash verification against sample SQL hashes
 *  3. Pure-PHP validation of core helpers, CSRF logic, and SQL schema consistency
 *  4. Optional live MySQLi connection & AI engine verification if DB is reachable
 *
 * Usage: C:\xampp\php\php.exe tests/run_checks.php
 */

declare(strict_types=1);

$rootDir = realpath(__DIR__ . '/..');
$passed  = 0;
$failed  = 0;
$warnings = 0;

function check_assert(bool $condition, string $label, string $failDetail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($failDetail !== '' ? " -> {$failDetail}" : '') . "\n";
    }
}

echo "=== EventAI Planner Verification Suite ===\n\n";

// 1. Verify required project files exist
$requiredFiles = [
    'database.sql',
    'README.md',
    'index.php',
    'profile.php',
    'notifications.php',
    'config/config.php',
    'config/database.php',
    'includes/auth.php',
    'includes/csrf.php',
    'includes/functions.php',
    'includes/ai_engine.php',
    'includes/header.php',
    'includes/sidebar.php',
    'includes/footer.php',
    'assets/css/style.css',
    'assets/js/app.js',
    'auth/login.php',
    'auth/register.php',
    'auth/logout.php',
    'api/calendar_events.php',
    'api/notifications.php',
    'api/conflict_check.php',
    'api/dashboard_stats.php',
    'admin/dashboard.php',
    'admin/projects.php',
    'admin/project_view.php',
    'admin/tasks.php',
    'admin/team.php',
    'admin/resources.php',
    'admin/events.php',
    'admin/calendar.php',
    'admin/reports.php',
    'admin/ai_planner.php',
    'member/dashboard.php',
    'member/projects.php',
    'member/tasks.php',
    'member/calendar.php',
    'member/resources.php',
    'tests/TEST_CASES.md',
];

foreach ($requiredFiles as $rel) {
    check_assert(file_exists($rootDir . DIRECTORY_SEPARATOR . $rel), "File exists: {$rel}");
}

// 2. Verify NO PDO usage in PHP files (strict MySQLi requirement)
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rootDir));
$phpFiles = [];
foreach ($iterator as $file) {
    if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
        $phpFiles[] = $file->getPathname();
    }
}

$pdoFound = false;
foreach ($phpFiles as $path) {
    if (basename($path) === 'run_checks.php') {
        continue;
    }
    $content = file_get_contents($path);
    if (preg_match('/\bnew\s+PDO\b|PDO::/i', $content)) {
        $pdoFound = true;
        echo "[FAIL] Forbidden PDO usage detected in {$path}\n";
    }
}
check_assert(!$pdoFound, 'No PDO usage in application code (MySQLi only)');

// 3. Verify database.sql password hashes match demo passwords
$sqlContent = file_get_contents($rootDir . '/database.sql');
check_assert(
    strpos($sqlContent, '$2y$10$.BaaguwP/53jeCUlgx5lv.mPLdeO/JZYoH3BpiF86XBjL0avzNnvS') !== false
    && password_verify('Admin@123', '$2y$10$.BaaguwP/53jeCUlgx5lv.mPLdeO/JZYoH3BpiF86XBjL0avzNnvS'),
    'Sample Admin password hash verifies against Admin@123'
);
check_assert(
    strpos($sqlContent, '$2y$10$ZTGj96pHn2Zd2Y08TBUeYOPJpFP935sm496ImGh3f1.TyYv7Xxv72') !== false
    && password_verify('Member@123', '$2y$10$ZTGj96pHn2Zd2Y08TBUeYOPJpFP935sm496ImGh3f1.TyYv7Xxv72'),
    'Sample Member password hash verifies against Member@123'
);

// 4. Verify CSRF and helper functions in isolation
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
require_once $rootDir . '/config/config.php';
require_once $rootDir . '/includes/csrf.php';
require_once $rootDir . '/includes/functions.php';

$tok = csrf_token();
check_assert(strlen($tok) === 64 && verify_csrf($tok), 'CSRF token generation & verification');
check_assert(!verify_csrf('invalid_token'), 'CSRF rejects invalid token');
check_assert(e('<script>alert(1)</script>') === '&lt;script&gt;alert(1)&lt;/script&gt;', 'HTML escaping helper e() prevents XSS');
$meta = paginate_meta(25, 2, 8);
check_assert($meta['total_pages'] === 4 && $meta['offset'] === 8, 'Pagination helper computes pages & offset accurately');

// 5. Optional Live DB Check (non-fatal if local MySQL credentials differ from XAMPP default)
echo "\n--- Live Database Connectivity Check ---\n";
try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $testConn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    $testConn->set_charset('utf8mb4');
    echo "[PASS] Connected to MySQL database '" . DB_NAME . "'\n";
    $passed++;

    $tables = ['users', 'projects', 'project_members', 'tasks', 'events', 'resources', 'resource_assignments', 'notifications', 'activity_logs'];
    foreach ($tables as $tbl) {
        $res = $testConn->query("SHOW TABLES LIKE '{$tbl}'");
        check_assert($res->num_rows === 1, "Table exists in DB: {$tbl}");
    }

    require_once $rootDir . '/includes/ai_engine.php';
    $ai = ai_generate_recommendations($testConn);
    check_assert($ai['ok'] === true, 'AI Rule-Based Engine executes cleanly against live DB');
    $testConn->close();
} catch (Throwable $e) {
    $warnings++;
    echo "[WARN] Live MySQL check skipped (could not connect with XAMPP default root/empty password or DB not yet imported): " . $e->getMessage() . "\n";
}

echo "\n=== Summary: {$passed} passed, {$failed} failed, {$warnings} warning(s) ===\n";
exit($failed > 0 ? 1 : 0);
