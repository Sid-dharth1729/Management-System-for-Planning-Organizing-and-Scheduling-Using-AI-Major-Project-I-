<?php
/**
 * AI-Assisted Planning and Scheduling Engine (Rule-Based Heuristic Module)
 *
 * NOTE FOR ARCHITECTURE & VIVA TRANSPARENCY:
 * This module implements a deterministic, rule-based decision-support engine
 * using live MySQL data (task deadlines, priorities, progress, team workloads,
 * event time overlaps, and resource quantities). It does NOT pretend to be a
 * trained machine-learning neural model. It runs locally with zero external
 * API dependency and is isolated so that core modules remain functional even
 * if no recommendations are needed or if an exception occurs.
 */

/**
 * Score and rank all open tasks by urgency and risk.
 */
function ai_analyze_task_priorities(mysqli $conn): array
{
    $sql = "SELECT t.id, t.project_id, t.title, t.priority, t.status, t.progress, t.due_date,
                   t.assigned_to, p.name AS project_name, p.status AS project_status,
                   u.full_name AS assignee_name
            FROM tasks t
            INNER JOIN projects p ON p.id = t.project_id
            LEFT JOIN users u ON u.id = t.assigned_to
            WHERE t.status <> 'Completed'
            ORDER BY t.due_date ASC";

    $rows = $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
    $today = new DateTimeImmutable('today');
    $scored = [];

    foreach ($rows as $task) {
        $dueDate = new DateTimeImmutable($task['due_date']);
        $daysDiff = (int) $today->diff($dueDate)->format('%r%a'); // negative = overdue

        $score = 0;
        $reasons = [];

        // Priority weight
        if ($task['priority'] === 'High') {
            $score += 35;
        } elseif ($task['priority'] === 'Medium') {
            $score += 20;
        } else {
            $score += 10;
        }

        // Deadline proximity & overdue scoring
        $isOverdue = false;
        if ($daysDiff < 0) {
            $isOverdue = true;
            $overdueDays = abs($daysDiff);
            $score += min(65, 45 + ($overdueDays * 3));
            $reasons[] = "Overdue by {$overdueDays} day(s)";
        } elseif ($daysDiff === 0) {
            $score += 38;
            $reasons[] = 'Due today';
        } elseif ($daysDiff <= 2) {
            $score += 30;
            $reasons[] = "Due in {$daysDiff} day(s)";
        } elseif ($daysDiff <= 5) {
            $score += 18;
            $reasons[] = "Due within {$daysDiff} days";
        } else {
            $score += 5;
        }

        // Low progress near deadline
        if ($daysDiff <= 3 && (int) $task['progress'] < 40) {
            $score += 15;
            $reasons[] = 'Progress is only ' . (int) $task['progress'] . '% near deadline';
        }

        // Unassigned penalty
        if (empty($task['assigned_to'])) {
            $score += 12;
            $reasons[] = 'Currently unassigned';
        }

        // Active project boost
        if ($task['project_status'] === 'Active') {
            $score += 8;
        }

        // Suggest priority upgrade if urgency is high but priority is Low/Medium
        $suggestedPriority = null;
        if (($isOverdue || $daysDiff <= 2) && $task['priority'] !== 'High') {
            $suggestedPriority = 'High';
        } elseif ($daysDiff <= 5 && $task['priority'] === 'Low') {
            $suggestedPriority = 'Medium';
        }

        $scored[] = [
            'task'               => $task,
            'score'              => $score,
            'days_diff'          => $daysDiff,
            'is_overdue'         => $isOverdue,
            'reasons'            => $reasons,
            'suggested_priority' => $suggestedPriority,
        ];
    }

    usort($scored, fn(array $a, array $b) => $b['score'] <=> $a['score']);

    return $scored;
}

/**
 * Detect overlapping event schedules (same venue OR overlapping time slots)
 * and compute suggested conflict-free rescheduling windows.
 */
function ai_detect_schedule_conflicts(mysqli $conn): array
{
    $sql = "SELECT e.id, e.project_id, e.title, e.start_datetime, e.end_datetime, e.location,
                   p.name AS project_name
            FROM events e
            INNER JOIN projects p ON p.id = e.project_id
            WHERE e.end_datetime >= NOW()
            ORDER BY e.start_datetime ASC";

    $events = $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
    $conflicts = [];
    $n = count($events);

    for ($i = 0; $i < $n; $i++) {
        for ($j = $i + 1; $j < $n; $j++) {
            $a = $events[$i];
            $b = $events[$j];

            if ($a['start_datetime'] < $b['end_datetime'] && $a['end_datetime'] > $b['start_datetime']) {
                $sameLocation = (trim((string) $a['location']) !== '' &&
                    strcasecmp(trim((string) $a['location']), trim((string) $b['location'])) === 0);
                $sameProject = ((int) $a['project_id'] === (int) $b['project_id']);

                if ($sameLocation || $sameProject) {
                    // Suggest moving the second event right after the first ends + 30 min buffer
                    $aEnd = new DateTimeImmutable($a['end_datetime']);
                    $bStart = new DateTimeImmutable($b['start_datetime']);
                    $bEnd = new DateTimeImmutable($b['end_datetime']);
                    $durationSeconds = max(3600, $bEnd->getTimestamp() - $bStart->getTimestamp());

                    $suggestedStart = $aEnd->modify('+30 minutes');
                    $suggestedEnd   = $suggestedStart->modify('+' . $durationSeconds . ' seconds');

                    $conflicts[] = [
                        'event_a'         => $a,
                        'event_b'         => $b,
                        'conflict_type'   => $sameLocation ? 'Venue & Time Overlap' : 'Same-Project Time Overlap',
                        'suggested_start' => $suggestedStart->format('Y-m-d H:i:s'),
                        'suggested_end'   => $suggestedEnd->format('Y-m-d H:i:s'),
                        'recommendation'  => sprintf(
                            'Reschedule "%s" to %s – %s to eliminate the overlap.',
                            $b['title'],
                            $suggestedStart->format('M d, h:i A'),
                            $suggestedEnd->format('h:i A')
                        ),
                    ];
                }
            }
        }
    }

    return $conflicts;
}

/**
 * Find an alternative Available resource of the same type with enough free units.
 */
function ai_find_alternative_resource(mysqli $conn, string $type, int $excludeResourceId, int $neededQty, string $startDatetime, string $endDatetime): ?array
{
    $stmt = $conn->prepare(
        "SELECT id, name, quantity
         FROM resources
         WHERE type = ? AND id <> ? AND availability_status = 'Available'
         ORDER BY quantity DESC"
    );
    $stmt->bind_param('si', $type, $excludeResourceId);
    $stmt->execute();
    $candidates = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($candidates as $cand) {
        $candId = (int) $cand['id'];
        if (function_exists('check_resource_conflict')) {
            $chk = check_resource_conflict($conn, $candId, $neededQty, $startDatetime, $endDatetime);
            if (!$chk['has_conflict']) {
                return ['id' => $candId, 'name' => $cand['name'], 'free_qty' => $chk['available_qty']];
            }
        } elseif ((int) $cand['quantity'] >= $neededQty) {
            return ['id' => $candId, 'name' => $cand['name'], 'free_qty' => (int) $cand['quantity']];
        }
    }

    return null;
}

/**
 * Detect resource over-allocations or assignments to Maintenance resources
 * and suggest alternative free resources or conflict-free time windows.
 */
function ai_detect_resource_issues(mysqli $conn): array
{
    $sql = "SELECT ra.id AS assignment_id, ra.resource_id, ra.project_id, ra.event_id,
                   ra.assigned_quantity, ra.start_datetime, ra.end_datetime,
                   r.name AS resource_name, r.type AS resource_type, r.quantity AS total_qty, r.availability_status,
                   p.name AS project_name, e.title AS event_title
            FROM resource_assignments ra
            INNER JOIN resources r ON r.id = ra.resource_id
            LEFT JOIN projects p ON p.id = ra.project_id
            LEFT JOIN events e ON e.id = ra.event_id
            WHERE ra.end_datetime >= NOW()
            ORDER BY ra.resource_id, ra.start_datetime";

    $assignments = $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
    $issues = [];

    // Check maintenance assignments
    foreach ($assignments as $asgn) {
        if ($asgn['availability_status'] === 'Maintenance') {
            $alt = ai_find_alternative_resource(
                $conn,
                $asgn['resource_type'],
                (int) $asgn['resource_id'],
                (int) $asgn['assigned_quantity'],
                $asgn['start_datetime'],
                $asgn['end_datetime']
            );
            $suggestion = 'Reassign a different ' . $asgn['resource_type'] . ' resource or delay the event.';
            if ($alt) {
                $suggestion = sprintf(
                    'Switch booking to available %s "%s" (%d unit(s) free in this time window).',
                    $asgn['resource_type'],
                    $alt['name'],
                    $alt['free_qty']
                );
            }

            $issues[] = [
                'severity'          => 'High',
                'assignment_id'     => (int) $asgn['assignment_id'],
                'resource_name'     => $asgn['resource_name'],
                'context'           => $asgn['event_title'] ?: ($asgn['project_name'] ?: 'Scheduled Booking'),
                'problem'           => 'Resource is marked under Maintenance during scheduled booking.',
                'suggestion'        => $suggestion,
                'suggested_start'   => null,
                'suggested_end'     => null,
                'alt_resource_id'   => $alt['id'] ?? null,
                'alt_resource_name' => $alt['name'] ?? null,
            ];
        }
    }

    // Group by resource_id and check concurrent overlap totals
    $byResource = [];
    foreach ($assignments as $asgn) {
        $byResource[(int) $asgn['resource_id']][] = $asgn;
    }

    foreach ($byResource as $resId => $items) {
        $count = count($items);
        $reportedPairs = [];

        for ($i = 0; $i < $count; $i++) {
            $overlapQty = (int) $items[$i]['assigned_quantity'];
            $overlappingNames = [$items[$i]['event_title'] ?: ($items[$i]['project_name'] ?: 'Booking #' . $items[$i]['assignment_id'])];
            $laterBooking = $items[$i];
            $latestOverlapEnd = $items[$i]['end_datetime'];

            for ($j = $i + 1; $j < $count; $j++) {
                if ($items[$i]['start_datetime'] < $items[$j]['end_datetime'] &&
                    $items[$i]['end_datetime'] > $items[$j]['start_datetime']) {
                    $overlapQty += (int) $items[$j]['assigned_quantity'];
                    $overlappingNames[] = $items[$j]['event_title'] ?: ($items[$j]['project_name'] ?: 'Booking #' . $items[$j]['assignment_id']);
                    $laterBooking = $items[$j];
                    if ($items[$j]['end_datetime'] > $latestOverlapEnd) {
                        $latestOverlapEnd = $items[$j]['end_datetime'];
                    }
                }
            }

            $totalQty = (int) $items[$i]['total_qty'];
            if ($overlapQty > $totalQty) {
                $targetId = (int) $laterBooking['assignment_id'];
                if (isset($reportedPairs[$targetId])) {
                    continue;
                }
                $reportedPairs[$targetId] = true;

                // Suggest shifting the later booking to +30 mins after the first ends
                $anchorEnd = new DateTimeImmutable($items[$i]['end_datetime']);
                $bStart    = new DateTimeImmutable($laterBooking['start_datetime']);
                $bEnd      = new DateTimeImmutable($laterBooking['end_datetime']);
                $duration  = max(3600, $bEnd->getTimestamp() - $bStart->getTimestamp());

                $sugStart = $anchorEnd->modify('+30 minutes');
                $sugEnd   = $sugStart->modify('+' . $duration . ' seconds');

                $alt = ai_find_alternative_resource(
                    $conn,
                    $laterBooking['resource_type'],
                    (int) $laterBooking['resource_id'],
                    (int) $laterBooking['assigned_quantity'],
                    $laterBooking['start_datetime'],
                    $laterBooking['end_datetime']
                );

                $suggestion = sprintf(
                    'Reschedule booking #%d (%s) to %s – %s to eliminate the overlap.',
                    $targetId,
                    $laterBooking['event_title'] ?: ($laterBooking['project_name'] ?: 'Project Booking'),
                    $sugStart->format('M d, h:i A'),
                    $sugEnd->format('h:i A')
                );
                if ($alt) {
                    $suggestion .= sprintf(' Or switch it to available %s "%s".', $laterBooking['resource_type'], $alt['name']);
                }

                $issues[] = [
                    'severity'          => 'High',
                    'assignment_id'     => $targetId,
                    'resource_name'     => $items[$i]['resource_name'],
                    'context'           => implode(' & ', array_unique($overlappingNames)),
                    'problem'           => "Over-allocated: {$overlapQty} unit(s) booked concurrently, only {$totalQty} available.",
                    'suggestion'        => $suggestion,
                    'suggested_start'   => $sugStart->format('Y-m-d H:i:s'),
                    'suggested_end'     => $sugEnd->format('Y-m-d H:i:s'),
                    'alt_resource_id'   => $alt['id'] ?? null,
                    'alt_resource_name' => $alt['name'] ?? null,
                ];
            }
        }
    }

    return $issues;
}

/**
 * Analyze team member workload and recommend balancing reassignments.
 */
function ai_analyze_team_workload(mysqli $conn): array
{
    $sql = "SELECT u.id, u.full_name, u.department,
                   COUNT(t.id) AS open_tasks,
                   SUM(CASE WHEN t.priority = 'High' THEN 1 ELSE 0 END) AS high_tasks,
                   SUM(CASE WHEN t.due_date < CURDATE() AND t.status <> 'Completed' THEN 1 ELSE 0 END) AS overdue_tasks
            FROM users u
            LEFT JOIN tasks t ON t.assigned_to = u.id AND t.status <> 'Completed'
            WHERE u.role = 'member' AND u.status = 'active'
            GROUP BY u.id, u.full_name, u.department
            ORDER BY open_tasks DESC, high_tasks DESC";

    $members = $conn->query($sql)->fetch_all(MYSQLI_ASSOC);

    $overloaded = [];
    $lightLoad  = [];

    foreach ($members as $m) {
        $open = (int) $m['open_tasks'];
        if ($open >= 3 || (int) $m['overdue_tasks'] >= 1) {
            $overloaded[] = $m;
        } elseif ($open <= 1) {
            $lightLoad[] = $m;
        }
    }

    $rebalanceSuggestions = [];
    if (!empty($overloaded) && !empty($lightLoad)) {
        // Find a Pending or In Progress task on the most loaded member that could be reassigned
        $topLoaded = $overloaded[0];
        $targetMember = $lightLoad[count($lightLoad) - 1];

        $stmt = $conn->prepare(
            "SELECT id, title, priority, due_date
             FROM tasks
             WHERE assigned_to = ? AND status = 'Pending'
             ORDER BY priority DESC, due_date ASC
             LIMIT 1"
        );
        $topId = (int) $topLoaded['id'];
        $stmt->bind_param('i', $topId);
        $stmt->execute();
        $candidateTask = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($candidateTask) {
            $rebalanceSuggestions[] = [
                'task_id'         => (int) $candidateTask['id'],
                'task_title'      => $candidateTask['title'],
                'from_user_id'    => (int) $topLoaded['id'],
                'from_user_name'  => $topLoaded['full_name'],
                'to_user_id'      => (int) $targetMember['id'],
                'to_user_name'    => $targetMember['full_name'],
                'reason'          => sprintf(
                    '%s has %d open task(s) while %s has %d open task(s).',
                    $topLoaded['full_name'],
                    (int) $topLoaded['open_tasks'],
                    $targetMember['full_name'],
                    (int) $targetMember['open_tasks']
                ),
            ];
        }
    }

    return [
        'members'     => $members,
        'suggestions' => $rebalanceSuggestions,
    ];
}

/**
 * Generate high-level project planning recommendations.
 */
function ai_project_planning_insights(mysqli $conn): array
{
    $sql = "SELECT p.id, p.name, p.status, p.start_date, p.end_date,
                   COUNT(t.id) AS total_tasks,
                   COALESCE(ROUND(AVG(t.progress)), 0) AS avg_progress,
                   (SELECT COUNT(*) FROM events e WHERE e.project_id = p.id) AS event_count,
                   (SELECT COUNT(*) FROM project_members pm WHERE pm.project_id = p.id) AS member_count
            FROM projects p
            LEFT JOIN tasks t ON t.project_id = p.id
            WHERE p.status <> 'Completed'
            GROUP BY p.id, p.name, p.status, p.start_date, p.end_date
            ORDER BY p.end_date ASC";

    $projects = $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
    $insights = [];
    $today = new DateTimeImmutable('today');

    foreach ($projects as $proj) {
        $endDate  = new DateTimeImmutable($proj['end_date']);
        $daysLeft = (int) $today->diff($endDate)->format('%r%a');
        $avgProg  = (int) $proj['avg_progress'];

        if ($daysLeft <= 7 && $avgProg < 60) {
            $insights[] = [
                'type'    => 'warning',
                'project' => $proj['name'],
                'title'   => 'At-Risk Project Timeline',
                'message' => "Ends in {$daysLeft} day(s) with only {$avgProg}% average task completion. Recommend daily check-ins or scope review.",
                'link'    => 'admin/project_view.php?id=' . (int) $proj['id'],
            ];
        }
        if ((int) $proj['member_count'] === 0) {
            $insights[] = [
                'type'    => 'info',
                'project' => $proj['name'],
                'title'   => 'No Team Assigned',
                'message' => 'This project currently has 0 assigned team members. Assign coordinators to distribute tasks.',
                'link'    => 'admin/projects.php',
            ];
        }
        if ((int) $proj['event_count'] === 0 && $proj['status'] === 'Active') {
            $insights[] = [
                'type'    => 'info',
                'project' => $proj['name'],
                'title'   => 'Missing Scheduled Milestones',
                'message' => 'Active project has no calendar events yet. Schedule a kickoff or rehearsal milestone.',
                'link'    => 'admin/events.php',
            ];
        }
        if ((int) $proj['total_tasks'] === 0) {
            $insights[] = [
                'type'    => 'info',
                'project' => $proj['name'],
                'title'   => 'No Tasks Defined',
                'message' => 'Break down this project into actionable tasks with owners and deadlines.',
                'link'    => 'admin/tasks.php',
            ];
        }
    }

    return $insights;
}

/**
 * Aggregate all AI planning & scheduling recommendations safely.
 */
function ai_generate_recommendations(mysqli $conn): array
{
    try {
        $taskScores      = ai_analyze_task_priorities($conn);
        $overdueTasks    = array_values(array_filter($taskScores, fn(array $item) => $item['is_overdue']));
        $priorityAlerts  = array_values(array_filter($taskScores, fn(array $item) => $item['suggested_priority'] !== null));
        $scheduleIssues  = ai_detect_schedule_conflicts($conn);
        $resourceIssues  = ai_detect_resource_issues($conn);
        $workload        = ai_analyze_team_workload($conn);
        $projectInsights = ai_project_planning_insights($conn);

        return [
            'ok'                   => true,
            'ranked_tasks'         => array_slice($taskScores, 0, 8),
            'overdue_tasks'        => $overdueTasks,
            'priority_suggestions' => $priorityAlerts,
            'schedule_conflicts'   => $scheduleIssues,
            'resource_conflicts'   => $resourceIssues,
            'workload'             => $workload,
            'project_insights'     => $projectInsights,
        ];
    } catch (Throwable $e) {
        error_log('AI Planner Engine fallback error: ' . $e->getMessage());
        return [
            'ok'                   => false,
            'error'                => 'AI Recommendation module encountered a temporary issue. Core project operations remain unaffected.',
            'ranked_tasks'         => [],
            'overdue_tasks'        => [],
            'priority_suggestions' => [],
            'schedule_conflicts'   => [],
            'resource_conflicts'   => [],
            'workload'             => ['members' => [], 'suggestions' => []],
            'project_insights'     => [],
        ];
    }
}
