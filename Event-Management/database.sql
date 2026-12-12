-- ============================================================================
-- Management System for Planning, Organizing and Scheduling Using AI
-- Database Schema & Sample Data (MySQL / MariaDB - XAMPP Compatible)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `event_management`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `event_management`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `activity_logs`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `resource_assignments`;
DROP TABLE IF EXISTS `resources`;
DROP TABLE IF EXISTS `events`;
DROP TABLE IF EXISTS `tasks`;
DROP TABLE IF EXISTS `project_members`;
DROP TABLE IF EXISTS `projects`;
DROP TABLE IF EXISTS `users`;

SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. Users Table
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'member') NOT NULL DEFAULT 'member',
  `department` VARCHAR(100) DEFAULT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role_status` (`role`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Projects / Events Master Table
-- ----------------------------------------------------------------------------
CREATE TABLE `projects` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(160) NOT NULL,
  `description` TEXT,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `status` ENUM('Planning', 'Active', 'On Hold', 'Completed') NOT NULL DEFAULT 'Planning',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_projects_status_dates` (`status`, `start_date`, `end_date`),
  KEY `fk_projects_created_by` (`created_by`),
  CONSTRAINT `fk_projects_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Project Members (Many-to-Many: Projects <-> Users)
-- ----------------------------------------------------------------------------
CREATE TABLE `project_members` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `role_in_project` VARCHAR(80) NOT NULL DEFAULT 'Coordinator',
  `assigned_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_project_member` (`project_id`, `user_id`),
  KEY `idx_pm_user` (`user_id`),
  CONSTRAINT `fk_pm_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pm_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Tasks Table
-- ----------------------------------------------------------------------------
CREATE TABLE `tasks` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(180) NOT NULL,
  `description` TEXT,
  `assigned_to` INT UNSIGNED DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `priority` ENUM('Low', 'Medium', 'High') NOT NULL DEFAULT 'Medium',
  `status` ENUM('Pending', 'In Progress', 'Completed') NOT NULL DEFAULT 'Pending',
  `progress` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `due_date` DATE NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tasks_project` (`project_id`),
  KEY `idx_tasks_assigned_status` (`assigned_to`, `status`),
  KEY `idx_tasks_status_priority_due` (`status`, `priority`, `due_date`),
  KEY `fk_tasks_created_by` (`created_by`),
  CONSTRAINT `fk_tasks_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tasks_assigned_to` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tasks_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Scheduled Events Table
-- ----------------------------------------------------------------------------
CREATE TABLE `events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(180) NOT NULL,
  `description` TEXT,
  `start_datetime` DATETIME NOT NULL,
  `end_datetime` DATETIME NOT NULL,
  `location` VARCHAR(160) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_events_project` (`project_id`),
  KEY `idx_events_range` (`start_datetime`, `end_datetime`),
  KEY `fk_events_created_by` (`created_by`),
  CONSTRAINT `fk_events_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_events_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Resources Table (Venues, Equipment, Staff, Other)
-- ----------------------------------------------------------------------------
CREATE TABLE `resources` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `type` ENUM('Venue', 'Equipment', 'Staff', 'Other') NOT NULL DEFAULT 'Equipment',
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `availability_status` ENUM('Available', 'In Use', 'Maintenance') NOT NULL DEFAULT 'Available',
  `description` TEXT,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_resource_name_type` (`name`, `type`),
  KEY `idx_resources_type_status` (`type`, `availability_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Resource Assignments Table
-- ----------------------------------------------------------------------------
CREATE TABLE `resource_assignments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `resource_id` INT UNSIGNED NOT NULL,
  `project_id` INT UNSIGNED DEFAULT NULL,
  `event_id` INT UNSIGNED DEFAULT NULL,
  `assigned_quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `start_datetime` DATETIME NOT NULL,
  `end_datetime` DATETIME NOT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ra_resource_range` (`resource_id`, `start_datetime`, `end_datetime`),
  KEY `idx_ra_project` (`project_id`),
  KEY `idx_ra_event` (`event_id`),
  CONSTRAINT `fk_ra_resource` FOREIGN KEY (`resource_id`) REFERENCES `resources` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ra_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ra_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Notifications Table
-- ----------------------------------------------------------------------------
CREATE TABLE `notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(160) NOT NULL,
  `message` VARCHAR(500) NOT NULL,
  `type` ENUM('task', 'project', 'event', 'deadline', 'resource', 'system') NOT NULL DEFAULT 'system',
  `link` VARCHAR(255) DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notifications_user_read` (`user_id`, `is_read`, `created_at`),
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. Activity Logs Table
-- ----------------------------------------------------------------------------
CREATE TABLE `activity_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `action` VARCHAR(120) NOT NULL,
  `entity_type` VARCHAR(60) NOT NULL,
  `entity_id` INT UNSIGNED DEFAULT NULL,
  `details` VARCHAR(500) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_logs_created` (`created_at`),
  KEY `idx_logs_entity` (`entity_type`, `entity_id`),
  CONSTRAINT `fk_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Sample Seed Data
-- Admin login:  admin@eventai.local  / Admin@123
-- Member login: sarah@eventai.local  / Member@123
-- ============================================================================

INSERT INTO `users` (`id`, `full_name`, `email`, `password_hash`, `role`, `department`, `phone`, `status`) VALUES
(1, 'Alex Morgan (Admin)', 'admin@eventai.local', '$2y$10$.BaaguwP/53jeCUlgx5lv.mPLdeO/JZYoH3BpiF86XBjL0avzNnvS', 'admin', 'Event Operations', '+1-555-0100', 'active'),
(2, 'Sarah Jenkins', 'sarah@eventai.local', '$2y$10$ZTGj96pHn2Zd2Y08TBUeYOPJpFP935sm496ImGh3f1.TyYv7Xxv72', 'member', 'Logistics & Venues', '+1-555-0102', 'active'),
(3, 'Ali Raza', 'ali@eventai.local', '$2y$10$ZTGj96pHn2Zd2Y08TBUeYOPJpFP935sm496ImGh3f1.TyYv7Xxv72', 'member', 'AV & Technical', '+1-555-0103', 'active'),
(4, 'Priya Sharma', 'priya@eventai.local', '$2y$10$ZTGj96pHn2Zd2Y08TBUeYOPJpFP935sm496ImGh3f1.TyYv7Xxv72', 'member', 'Marketing & Guest Relations', '+1-555-0104', 'active'),
(5, 'David Chen', 'david@eventai.local', '$2y$10$ZTGj96pHn2Zd2Y08TBUeYOPJpFP935sm496ImGh3f1.TyYv7Xxv72', 'member', 'Catering & Hospitality', '+1-555-0105', 'active');

INSERT INTO `projects` (`id`, `name`, `description`, `start_date`, `end_date`, `status`, `created_by`) VALUES
(1, 'Annual Tech Summit 2026', 'Flagship two-day university & industry technology conference with keynotes, workshops, and project expo.', DATE_SUB(CURDATE(), INTERVAL 5 DAY), DATE_ADD(CURDATE(), INTERVAL 18 DAY), 'Active', 1),
(2, 'Campus Cultural Fest', 'Multi-stage cultural evening featuring music, drama, food stalls, and alumni networking.', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 28 DAY), 'Planning', 1),
(3, 'Spring Career Fair', 'Employer recruitment fair hosting 35 tech & business partners across the main convention hall.', DATE_SUB(CURDATE(), INTERVAL 20 DAY), DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'Completed', 1);

INSERT INTO `project_members` (`project_id`, `user_id`, `role_in_project`) VALUES
(1, 2, 'Venue Lead'),
(1, 3, 'AV & Stage Lead'),
(1, 4, 'Speaker & Registration Lead'),
(2, 2, 'Operations Coordinator'),
(2, 4, 'Publicity Lead'),
(2, 5, 'Hospitality Lead'),
(3, 3, 'Booth Tech Support'),
(3, 5, 'Refreshments Coordinator');

INSERT INTO `tasks` (`id`, `project_id`, `title`, `description`, `assigned_to`, `created_by`, `priority`, `status`, `progress`, `due_date`) VALUES
(1, 1, 'Confirm Keynote Speaker Travel & Slides', 'Collect final slide decks and confirm airport pickup for keynote guests.', 4, 1, 'High', 'In Progress', 65, DATE_ADD(CURDATE(), INTERVAL 2 DAY)),
(2, 1, 'Finalize Main Auditorium Audio Setup', 'Test wireless lapel mics, stage monitors, and live stream encoder.', 3, 1, 'High', 'Pending', 20, DATE_SUB(CURDATE(), INTERVAL 1 DAY)),
(3, 1, 'Print Event Badges & Lanyards', 'Prepare 450 attendee and VIP badges with QR check-in codes.', 2, 1, 'Medium', 'Completed', 100, DATE_SUB(CURDATE(), INTERVAL 2 DAY)),
(4, 1, 'Publish Workshop Room Schedule', 'Update attendee portal with breakout room assignments.', 4, 1, 'High', 'Pending', 10, DATE_ADD(CURDATE(), INTERVAL 1 DAY)),
(5, 1, 'Coordinate Sponsor Booth Power Strips', 'Ensure every sponsor table has surge-protected power and Wi-Fi.', 3, 1, 'Medium', 'In Progress', 50, DATE_ADD(CURDATE(), INTERVAL 4 DAY)),
(6, 2, 'Reserve Outdoor Amphitheatre Permit', 'Submit campus safety and noise clearance paperwork.', 2, 1, 'High', 'In Progress', 40, DATE_ADD(CURDATE(), INTERVAL 5 DAY)),
(7, 2, 'Design Social Media Countdown Posters', 'Create Instagram & campus digital signage series for the fest.', 4, 1, 'Low', 'Pending', 0, DATE_ADD(CURDATE(), INTERVAL 10 DAY)),
(8, 2, 'Finalize Food Vendor Menu & Hygiene Check', 'Confirm 8 food stalls and dietary allergen labeling.', 5, 1, 'Medium', 'Pending', 15, DATE_ADD(CURDATE(), INTERVAL 7 DAY)),
(9, 3, 'Post-Event Employer Feedback Survey', 'Send wrap-up form and compile attendance metrics.', 3, 1, 'Low', 'Completed', 100, DATE_SUB(CURDATE(), INTERVAL 3 DAY)),
(10, 3, 'Settle Catering Vendor Invoices', 'Verify final headcount receipts and close purchase order.', 5, 1, 'Medium', 'Completed', 100, DATE_SUB(CURDATE(), INTERVAL 4 DAY));

INSERT INTO `events` (`id`, `project_id`, `title`, `description`, `start_datetime`, `end_datetime`, `location`, `created_by`) VALUES
(1, 1, 'Tech Summit Technical Rehearsal', 'Full stage lighting, mic check, and speaker slide walkthrough.', CONCAT(DATE_ADD(CURDATE(), INTERVAL 3 DAY), ' 10:00:00'), CONCAT(DATE_ADD(CURDATE(), INTERVAL 3 DAY), ' 13:00:00'), 'Main Auditorium', 1),
(2, 2, 'Cultural Fest Stage Blocking Session', 'Overlapping rehearsal window to demonstrate schedule conflict detection.', CONCAT(DATE_ADD(CURDATE(), INTERVAL 3 DAY), ' 11:30:00'), CONCAT(DATE_ADD(CURDATE(), INTERVAL 3 DAY), ' 14:00:00'), 'Main Auditorium', 1),
(3, 1, 'Tech Summit Opening Keynote & Expo', 'Opening ceremony followed by AI & Cloud workshops.', CONCAT(DATE_ADD(CURDATE(), INTERVAL 6 DAY), ' 09:00:00'), CONCAT(DATE_ADD(CURDATE(), INTERVAL 6 DAY), ' 17:00:00'), 'Main Auditorium', 1),
(4, 2, 'Cultural Fest Vendor Briefing', 'Briefing for stall owners, security marshals, and volunteers.', CONCAT(DATE_ADD(CURDATE(), INTERVAL 12 DAY), ' 15:00:00'), CONCAT(DATE_ADD(CURDATE(), INTERVAL 12 DAY), ' 17:00:00'), 'Seminar Hall B', 1);

INSERT INTO `resources` (`id`, `name`, `type`, `quantity`, `availability_status`, `description`) VALUES
(1, 'Main Auditorium', 'Venue', 1, 'Available', '500-seat auditorium with dual projection screens and acoustic panels.'),
(2, 'Seminar Hall B', 'Venue', 1, 'Available', '120-seat breakout hall suitable for workshops and briefings.'),
(3, '4K Laser Projector Kit', 'Equipment', 3, 'Available', 'High-lumen projectors with HDMI/SDI wireless transmitters.'),
(4, 'Wireless Microphone Set', 'Equipment', 4, 'Available', 'Dual-channel UHF handheld and lapel microphone kits.'),
(5, 'On-Site AV Technician Crew', 'Staff', 2, 'Available', 'Trained audio-visual support specialists for live events.'),
(6, 'Portable PA Sound System', 'Equipment', 2, 'Maintenance', 'Currently undergoing amplifier inspection.');

INSERT INTO `resource_assignments` (`resource_id`, `project_id`, `event_id`, `assigned_quantity`, `start_datetime`, `end_datetime`, `notes`) VALUES
(1, 1, 1, 1, CONCAT(DATE_ADD(CURDATE(), INTERVAL 3 DAY), ' 10:00:00'), CONCAT(DATE_ADD(CURDATE(), INTERVAL 3 DAY), ' 13:00:00'), 'Tech Summit Rehearsal'),
(1, 2, 2, 1, CONCAT(DATE_ADD(CURDATE(), INTERVAL 3 DAY), ' 11:30:00'), CONCAT(DATE_ADD(CURDATE(), INTERVAL 3 DAY), ' 14:00:00'), 'Cultural Fest Blocking (Intentional overlap demo)'),
(4, 1, 3, 2, CONCAT(DATE_ADD(CURDATE(), INTERVAL 6 DAY), ' 09:00:00'), CONCAT(DATE_ADD(CURDATE(), INTERVAL 6 DAY), ' 17:00:00'), 'Keynote & Breakout Stages'),
(2, 2, 4, 1, CONCAT(DATE_ADD(CURDATE(), INTERVAL 12 DAY), ' 15:00:00'), CONCAT(DATE_ADD(CURDATE(), INTERVAL 12 DAY), ' 17:00:00'), 'Vendor Briefing');

INSERT INTO `notifications` (`user_id`, `title`, `message`, `type`, `link`, `is_read`) VALUES
(2, 'New Project Assignment', 'You were assigned as Venue Lead for Annual Tech Summit 2026.', 'project', 'member/projects.php', 0),
(3, 'Overdue Task Alert', 'Task "Finalize Main Auditorium Audio Setup" passed its deadline.', 'deadline', 'member/tasks.php', 0),
(4, 'Upcoming Deadline', 'Task "Publish Workshop Room Schedule" is due tomorrow.', 'deadline', 'member/tasks.php', 0),
(1, 'Schedule Conflict Detected', 'Two events overlap in Main Auditorium in 3 days. Review in AI Planner.', 'event', 'admin/ai_planner.php', 0);

INSERT INTO `activity_logs` (`user_id`, `action`, `entity_type`, `entity_id`, `details`) VALUES
(1, 'Created Project', 'project', 1, 'Initialized Annual Tech Summit 2026 and assigned 3 team members.'),
(1, 'Assigned Task', 'task', 1, 'Assigned "Confirm Keynote Speaker Travel & Slides" to Priya Sharma.'),
(2, 'Completed Task', 'task', 3, 'Marked "Print Event Badges & Lanyards" as 100% Completed.'),
(1, 'Scheduled Event', 'event', 3, 'Scheduled Tech Summit Opening Keynote & Expo at Main Auditorium.');
