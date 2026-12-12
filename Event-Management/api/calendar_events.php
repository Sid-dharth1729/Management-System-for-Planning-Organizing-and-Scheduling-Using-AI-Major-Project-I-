<?php
/**
 * FullCalendar Events & Task Deadlines API Endpoint
 *
 * Loads ONLY the events and task deadlines overlapping the requested
 * ?start=YYYY-MM-DD&end=YYYY-MM-DD date range for performance efficiency.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode([]);
    exit;
}

$userId = current_user_id();
$admin  = is_admin();

// Parse FullCalendar start/end range (or default to +/- 30 days)
$startParam = $_GET['start'] ?? date('Y-m-d', strtotime('-30 days'));
$endParam   = $_GET['end'] ?? date('Y-m-d', strtotime('+60 days'));

$rangeStartDt = date('Y-m-d 00:00:00', strtotime($startParam));
$rangeEndDt   = date('Y-m-d 23:59:59', strtotime($endParam));
$rangeStartD  = date('Y-m-d', strtotime($startParam));
$rangeEndD    = date('Y-m-d', strtotime($endParam));

$calendarItems = [];

// 1. Fetch Scheduled Events in Date Range
if ($admin) {
    $evStmt = $conn->prepare(
        'SELECT e.id, e.project_id, e.title, e.description, e.start_datetime, e.end_datetime, e.location, p.name AS project_name
         FROM events e
         INNER JOIN projects p ON p.id = e.project_id
         WHERE e.start_datetime <= ? AND e.end_datetime >= ?
         ORDER BY e.start_datetime ASC'
    );
    $evStmt->bind_param('ss', $rangeEndDt, $rangeStartDt);
} else {
    $evStmt = $conn->prepare(
        'SELECT DISTINCT e.id, e.project_id, e.title, e.description, e.start_datetime, e.end_datetime, e.location, p.name AS project_name
         FROM events e
         INNER JOIN projects p ON p.id = e.project_id
         INNER JOIN project_members pm ON pm.project_id = p.id
         WHERE pm.user_id = ?
           AND e.start_datetime <= ?
           AND e.end_datetime >= ?
         ORDER BY e.start_datetime ASC'
    );
    $evStmt->bind_param('iss', $userId, $rangeEndDt, $rangeStartDt);
}

$evStmt->execute();
$events = $evStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$evStmt->close();

// Precompute conflict IDs among loaded events for visual warning badge
$conflictIds = [];
$evCount = count($events);
for ($i = 0; $i < $evCount; $i++) {
    for ($j = $i + 1; $j < $evCount; $j++) {
        $a = $events[$i];
        $b = $events[$j];
        if ($a['start_datetime'] < $b['end_datetime'] && $a['end_datetime'] > $b['start_datetime']) {
            $sameLoc = trim((string) $a['location']) !== '' && strcasecmp(trim((string) $a['location']), trim((string) $b['location'])) === 0;
            if ($sameLoc || (int) $a['project_id'] === (int) $b['project_id']) {
                $conflictIds[(int) $a['id']] = true;
                $conflictIds[(int) $b['id']] = true;
            }
        }
    }
}

foreach ($events as $ev) {
    $hasConflict = isset($conflictIds[(int) $ev['id']]);
    $calendarItems[] = [
        'id'    => 'event_' . $ev['id'],
        'title' => ($hasConflict ? '[CONFLICT] ' : '') . $ev['title'],
        'start' => str_replace(' ', 'T', $ev['start_datetime']),
        'end'   => str_replace(' ', 'T', $ev['end_datetime']),
        'color' => $hasConflict ? '#dc3545' : '#4f46e5',
        'extendedProps' => [
            'kind'        => 'event',
            'record_id'   => (int) $ev['id'],
            'project'     => $ev['project_name'],
            'location'    => $ev['location'] ?: 'TBD',
            'description' => $ev['description'] ?: '',
            'conflict'    => $hasConflict,
        ],
    ];
}

// 2. Fetch Task Deadlines in Date Range
if ($admin) {
    $taskStmt = $conn->prepare(
        'SELECT t.id, t.title, t.due_date, t.priority, t.status, t.progress, p.name AS project_name, u.full_name AS assignee
         FROM tasks t
         INNER JOIN projects p ON p.id = t.project_id
         LEFT JOIN users u ON u.id = t.assigned_to
         WHERE t.due_date BETWEEN ? AND ?
         ORDER BY t.due_date ASC'
    );
    $taskStmt->bind_param('ss', $rangeStartD, $rangeEndD);
} else {
    $taskStmt = $conn->prepare(
        'SELECT t.id, t.title, t.due_date, t.priority, t.status, t.progress, p.name AS project_name, u.full_name AS assignee
         FROM tasks t
         INNER JOIN projects p ON p.id = t.project_id
         LEFT JOIN users u ON u.id = t.assigned_to
         WHERE t.assigned_to = ?
           AND t.due_date BETWEEN ? AND ?
         ORDER BY t.due_date ASC'
    );
    $taskStmt->bind_param('iss', $userId, $rangeStartD, $rangeEndD);
}

$taskStmt->execute();
$tasks = $taskStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$taskStmt->close();

foreach ($tasks as $t) {
    $color = '#0ea5e9';
    if ($t['status'] === 'Completed') {
        $color = '#16a34a';
    } elseif ($t['priority'] === 'High') {
        $color = '#ea580c';
    }

    $calendarItems[] = [
        'id'     => 'task_' . $t['id'],
        'title'  => 'Due: ' . $t['title'],
        'start'  => $t['due_date'],
        'allDay' => true,
        'color'  => $color,
        'extendedProps' => [
            'kind'      => 'task',
            'record_id' => (int) $t['id'],
            'project'   => $t['project_name'],
            'priority'  => $t['priority'],
            'status'    => $t['status'],
            'progress'  => (int) $t['progress'],
            'assignee'  => $t['assignee'] ?: 'Unassigned',
        ],
    ];
}

echo json_encode($calendarItems);
