<?php
/**
 * Dashboard & Reports Chart.js JSON Data API
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$userId = current_user_id();

if (is_admin()) {
    $statusCounts = ['Pending' => 0, 'In Progress' => 0, 'Completed' => 0];
    $res = $conn->query('SELECT status, COUNT(*) AS cnt FROM tasks GROUP BY status');
    while ($row = $res->fetch_assoc()) {
        $statusCounts[$row['status']] = (int) $row['cnt'];
    }

    $projRows = $conn->query(
        'SELECT p.name, COALESCE(ROUND(AVG(t.progress)), 0) AS avg_progress
         FROM projects p
         LEFT JOIN tasks t ON t.project_id = p.id
         GROUP BY p.id, p.name
         ORDER BY p.start_date DESC
         LIMIT 6'
    )->fetch_all(MYSQLI_ASSOC);

    echo json_encode([
        'task_status'      => $statusCounts,
        'project_progress' => $projRows,
    ]);
    exit;
}

// Team Member Chart Data
$statusCounts = ['Pending' => 0, 'In Progress' => 0, 'Completed' => 0];
$stmt = $conn->prepare('SELECT status, COUNT(*) AS cnt FROM tasks WHERE assigned_to = ? GROUP BY status');
$stmt->bind_param('i', $userId);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $statusCounts[$row['status']] = (int) $row['cnt'];
}
$stmt->close();

echo json_encode([
    'task_status' => $statusCounts,
]);
