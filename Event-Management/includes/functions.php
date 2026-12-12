<?php
/**
 * Common Reusable Helper Functions
 *
 * Includes HTML escaping, flash alerts, pagination, activity logging,
 * notifications, project progress computation, and conflict detection.
 */

/**
 * Safely escape output for HTML contexts to prevent XSS.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Store a one-time flash message in session.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash_messages'][] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Retrieve and clear all queued flash messages.
 */
function get_flash_messages(): array
{
    $messages = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return $messages;
}

/**
 * Format dates and datetimes consistently across the UI.
 */
function format_date(?string $date): string
{
    if (empty($date)) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts ? date('M d, Y', $ts) : e($date);
}

function format_datetime(?string $datetime): string
{
    if (empty($datetime)) {
        return '—';
    }
    $ts = strtotime($datetime);
    return $ts ? date('M d, Y h:i A', $ts) : e($datetime);
}

/**
 * Map statuses and priorities to Bootstrap badge classes.
 */
function priority_badge_class(string $priority): string
{
    return match ($priority) {
        'High'   => 'bg-danger-subtle text-danger border border-danger-subtle',
        'Medium' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
        default  => 'bg-info-subtle text-info-emphasis border border-info-subtle',
    };
}

function status_badge_class(string $status): string
{
    return match ($status) {
        'Completed', 'Available', 'active' => 'bg-success-subtle text-success border border-success-subtle',
        'In Progress', 'Active', 'In Use'  => 'bg-primary-subtle text-primary border border-primary-subtle',
        'Planning'                         => 'bg-info-subtle text-info-emphasis border border-info-subtle',
        'On Hold', 'Maintenance'           => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
        'inactive'                         => 'bg-secondary-subtle text-secondary border border-secondary-subtle',
        default                            => 'bg-secondary-subtle text-secondary border border-secondary-subtle',
    };
}

/**
 * Build pagination metadata and render Bootstrap pagination links.
 */
function paginate_meta(int $totalItems, int $currentPage, int $perPage = ITEMS_PER_PAGE): array
{
    $totalPages = max(1, (int) ceil($totalItems / $perPage));
    $page       = max(1, min($currentPage, $totalPages));
    $offset     = ($page - 1) * $perPage;

    return [
        'total_items'  => $totalItems,
        'total_pages'  => $totalPages,
        'current_page' => $page,
        'per_page'     => $perPage,
        'offset'       => $offset,
    ];
}

function render_pagination(array $meta, array $queryParams = []): string
{
    if ($meta['total_pages'] <= 1) {
        return '';
    }

    $current = $meta['current_page'];
    $total   = $meta['total_pages'];

    $buildLink = function (int $p) use ($queryParams): string {
        $params = array_merge($queryParams, ['page' => $p]);
        return '?' . http_build_query($params);
    };

    $html = '<nav aria-label="Pagination"><ul class="pagination pagination-sm justify-content-end mb-0">';

    // Previous
    $prevDisabled = $current <= 1 ? ' disabled' : '';
    $html .= '<li class="page-item' . $prevDisabled . '"><a class="page-link" href="' . e($buildLink(max(1, $current - 1))) . '">&laquo;</a></li>';

    $start = max(1, $current - 2);
    $end   = min($total, $current + 2);
    for ($i = $start; $i <= $end; $i++) {
        $active = $i === $current ? ' active' : '';
        $html .= '<li class="page-item' . $active . '"><a class="page-link" href="' . e($buildLink($i)) . '">' . $i . '</a></li>';
    }

    // Next
    $nextDisabled = $current >= $total ? ' disabled' : '';
    $html .= '<li class="page-item' . $nextDisabled . '"><a class="page-link" href="' . e($buildLink(min($total, $current + 1))) . '">&raquo;</a></li>';

    $html .= '</ul></nav>';
    return $html;
}

/**
 * Record an entry in activity_logs using a prepared statement.
 */
function log_activity(mysqli $conn, ?int $userId, string $action, string $entityType, ?int $entityId, string $details): void
{
    $stmt = $conn->prepare(
        'INSERT INTO activity_logs (user_id, action, entity_type, entity_id, details) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('issis', $userId, $action, $entityType, $entityId, $details);
    $stmt->execute();
    $stmt->close();
}

/**
 * Create an in-app notification for a target user.
 */
function create_notification(mysqli $conn, int $userId, string $title, string $message, string $type = 'system', ?string $link = null): void
{
    $allowedTypes = ['task', 'project', 'event', 'deadline', 'resource', 'system'];
    if (!in_array($type, $allowedTypes, true)) {
        $type = 'system';
    }

    $stmt = $conn->prepare(
        'INSERT INTO notifications (user_id, title, message, type, link) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('issss', $userId, $title, $message, $type, $link);
    $stmt->execute();
    $stmt->close();
}

/**
 * Notify all active administrators.
 */
function notify_admins(mysqli $conn, string $title, string $message, string $type = 'system', ?string $link = null): void
{
    $res = $conn->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'");
    while ($row = $res->fetch_assoc()) {
        create_notification($conn, (int) $row['id'], $title, $message, $type, $link);
    }
}

/**
 * Count unread notifications for a user.
 */
function get_unread_notification_count(mysqli $conn, int $userId): int
{
    $stmt = $conn->prepare('SELECT COUNT(*) AS cnt FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int) ($row['cnt'] ?? 0);
}

/**
 * Fetch recent unread notifications for header dropdown.
 */
function get_recent_notifications(mysqli $conn, int $userId, int $limit = 5): array
{
    $stmt = $conn->prepare(
        'SELECT id, title, message, type, link, is_read, created_at
         FROM notifications
         WHERE user_id = ?
         ORDER BY is_read ASC, created_at DESC
         LIMIT ?'
    );
    $stmt->bind_param('ii', $userId, $limit);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/**
 * Calculate project progress percentage (0-100) from its tasks.
 */
function get_project_progress(mysqli $conn, int $projectId): int
{
    $stmt = $conn->prepare(
        'SELECT COALESCE(ROUND(AVG(progress)), 0) AS avg_progress FROM tasks WHERE project_id = ?'
    );
    $stmt->bind_param('i', $projectId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int) ($row['avg_progress'] ?? 0);
}

/**
 * Detect overlapping scheduled events (same location OR same project window overlap).
 */
function find_event_conflicts(mysqli $conn, string $startDatetime, string $endDatetime, string $location = '', ?int $excludeEventId = null): array
{
    $sql = 'SELECT e.id, e.title, e.start_datetime, e.end_datetime, e.location, p.name AS project_name
            FROM events e
            INNER JOIN projects p ON p.id = e.project_id
            WHERE e.start_datetime < ? AND e.end_datetime > ?';

    $types  = 'ss';
    $params = [$endDatetime, $startDatetime];

    if ($excludeEventId !== null && $excludeEventId > 0) {
        $sql .= ' AND e.id <> ?';
        $types .= 'i';
        $params[] = $excludeEventId;
    }

    if (trim($location) !== '') {
        $sql .= ' AND LOWER(TRIM(e.location)) = LOWER(TRIM(?))';
        $types .= 's';
        $params[] = $location;
    }

    $sql .= ' ORDER BY e.start_datetime ASC';

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $conflicts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $conflicts;
}

/**
 * Check if assigning quantity of a resource in [start, end] exceeds available stock.
 */
function check_resource_conflict(mysqli $conn, int $resourceId, int $requestedQty, string $startDatetime, string $endDatetime, ?int $excludeAssignmentId = null): array
{
    $stmt = $conn->prepare('SELECT id, name, quantity, availability_status FROM resources WHERE id = ?');
    $stmt->bind_param('i', $resourceId);
    $stmt->execute();
    $resource = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$resource) {
        return ['has_conflict' => true, 'message' => 'Resource not found.', 'available_qty' => 0];
    }

    if ($resource['availability_status'] === 'Maintenance') {
        return [
            'has_conflict'  => true,
            'message'       => $resource['name'] . ' is currently marked under Maintenance.',
            'available_qty' => 0,
        ];
    }

    $sql = 'SELECT COALESCE(SUM(assigned_quantity), 0) AS used_qty
            FROM resource_assignments
            WHERE resource_id = ?
              AND start_datetime < ?
              AND end_datetime > ?';
    $types  = 'iss';
    $params = [$resourceId, $endDatetime, $startDatetime];

    if ($excludeAssignmentId !== null && $excludeAssignmentId > 0) {
        $sql .= ' AND id <> ?';
        $types .= 'i';
        $params[] = $excludeAssignmentId;
    }

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $usedQty      = (int) ($row['used_qty'] ?? 0);
    $totalQty     = (int) $resource['quantity'];
    $availableQty = max(0, $totalQty - $usedQty);

    if ($requestedQty > $availableQty) {
        return [
            'has_conflict'  => true,
            'message'       => sprintf(
                'Resource conflict: "%s" only has %d unit(s) free during this time window (%d of %d already booked).',
                $resource['name'],
                $availableQty,
                $usedQty,
                $totalQty
            ),
            'available_qty' => $availableQty,
        ];
    }

    return [
        'has_conflict'  => false,
        'message'       => sprintf('%s is available (%d unit(s) free in this time window).', $resource['name'], $availableQty),
        'available_qty' => $availableQty,
    ];
}
