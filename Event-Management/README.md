# Management System for Planning, Organizing and Scheduling Using AI

A complete, lightweight, secure web application built with **Core PHP (MySQLi)**, **MySQL**, **Bootstrap 5**, **FullCalendar.js**, and **Chart.js** for XAMPP on Windows.

---

## Key Features

1. **Role-Based Authentication & Security**
   - Login, Member self-registration, Logout, Profile & Password updates.
   - Bcrypt password hashing (`password_hash` / `password_verify`).
   - Session hardening (`httponly`, `samesite=Lax`, `session_regenerate_id`).
   - CSRF protection on forms and JSON API mutations.
   - MySQLi prepared statements and `htmlspecialchars()` escaping.

2. **Project / Event Management**
   - Create, edit, view, and delete projects/events.
   - Assign multiple team members (`project_members`).
   - Automatic project completion progress calculated from tasks.

3. **Task Management**
   - Full CRUD, priority (`Low`, `Medium`, `High`), status (`Pending`, `In Progress`, `Completed`), progress %, and due dates.
   - Search, multi-criteria filtering, and pagination.
   - Team Members can view and update only their own assigned tasks.

4. **Calendar, Scheduling & Conflict Detection**
   - FullCalendar.js integration fetching date-range-scoped events and task deadlines from `api/calendar_events.php`.
   - Real-time AJAX overlap check (`api/conflict_check.php`) and server-side overlap validation.

5. **Team & Resource Management**
   - Admin member directory with workload tracking.
   - Venue, equipment, and staff inventory (`resources`) with time-window booking (`resource_assignments`) and stock/maintenance conflict detection.

6. **Notifications & Dashboards**
   - In-app notifications for task assignments, updates, project changes, schedule updates, and system alerts.
   - Separate Admin and Team Member dashboards with Chart.js visualizations and printable Reports.

7. **AI-Assisted Planning & Scheduling Module (`includes/ai_engine.php`)**
   - **Rule-Based Decision-Support Engine** (transparent deterministic heuristics, no external API required and no false ML claims).
   - Scores and ranks open tasks by deadline proximity, overdue penalty, priority, and progress.
   - Detects overlapping events and recommends conflict-free time slots.
   - Detects resource over-allocations and maintenance conflicts.
   - Analyzes team workload imbalances and proposes task reassignments.
   - **User-in-the-loop:** Administrators review every recommendation before clicking Apply.

---

## Folder Structure

```text
Event-Management/
├── admin/          # Admin dashboard, CRUD pages, calendar, reports, AI planner
├── api/            # JSON endpoints (calendar_events, notifications, conflict_check, dashboard_stats)
├── assets/         # Custom CSS and JavaScript
├── auth/           # Login, registration, logout
├── config/         # App config and MySQLi database connection
├── includes/       # Auth, CSRF, shared helpers, layout templates, AI rule engine
├── member/         # Team Member dashboard, assigned projects, tasks, calendar, resources
├── tests/          # Test cases (TEST_CASES.md) and CLI verification script (run_checks.php)
├── database.sql    # Full schema, indexes, foreign keys, and relative-date sample data
├── notifications.php
├── profile.php
└── index.php
```

---

## Installation & Setup (XAMPP on Windows)

1. **Place Project in `htdocs`**
   - Ensure the project folder is located at `C:\xampp\htdocs\Event-Management`.

2. **Start XAMPP Services**
   - Open **XAMPP Control Panel** and start **Apache** and **MySQL**.
   - *(Note: If another standalone MySQL service like `MySQL80` is already running on port `3306`, either stop it or update `DB_PORT` / `DB_PASS` in `config/config.php` to match your active MySQL instance.)*

3. **Import the Database**
   - Open `http://localhost/phpmyadmin` in your browser.
   - Click **Import**, choose `database.sql`, and click **Go**.
   - This creates the `event_management` database, all 9 tables, indexes, foreign keys, and relative-date sample records.

4. **Launch the Application**
   - Open your browser and navigate to:
     `http://localhost/Event-Management/`

---

## Demo Accounts

| Role | Email | Password |
|---|---|---|
| **Administrator** | `admin@eventai.local` | `Admin@123` |
| **Team Member** | `sarah@eventai.local` | `Member@123` |
| **Team Member** | `ali@eventai.local` | `Member@123` |
| **Team Member** | `priya@eventai.local` | `Member@123` |
| **Team Member** | `david@eventai.local` | `Member@123` |

---

## Running Automated Checks

Run the included PHP verification script from Command Prompt / PowerShell:

```powershell
C:\xampp\php\php.exe tests/run_checks.php
```

For manual QA scenarios, see [tests/TEST_CASES.md](tests/TEST_CASES.md).
