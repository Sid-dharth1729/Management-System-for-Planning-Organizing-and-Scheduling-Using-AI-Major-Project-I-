<?php
/**
 * Real-Time Schedule & Resource Conflict Check API
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_admin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$type = $_GET['type'] ?? '';

if ($type === 'event') {
    $start     = str_replace('T', ' ', trim($_GET['start'] ?? ''));
    $end       = str_replace('T', ' ', trim($_GET['end'] ?? ''));
    $location  = trim($_GET['location'] ?? '');
    $excludeId = (int) ($_GET['exclude_id'] ?? 0);

    if ($start === '' || $end === '' || $start >= $end) {
        echo json_encode(['has_conflict' => false, 'conflicts' => []]);
        exit;
    }

    $conflicts = find_event_conflicts($conn, $start, $end, $location, $excludeId ?: null);
    echo json_encode([
        'has_conflict' => !empty($conflicts),
        'conflicts'    => $conflicts,
    ]);
    exit;
}

if ($type === 'resource') {
    $resourceId = (int) ($_GET['resource_id'] ?? 0);
    $qty        = max(1, (int) ($_GET['qty'] ?? 1));
    $start      = str_replace('T', ' ', trim($_GET['start'] ?? ''));
    $end        = str_replace('T', ' ', trim($_GET['end'] ?? ''));
    $excludeId  = (int) ($_GET['exclude_id'] ?? 0);

    if ($resourceId <= 0 || $start === '' || $end === '' || $start >= $end) {
        echo json_encode(['has_conflict' => false, 'message' => '']);
        exit;
    }

    echo json_encode(check_resource_conflict($conn, $resourceId, $qty, $start, $end, $excludeId ?: null));
    exit;
}

echo json_encode(['error' => 'Invalid check type.']);
