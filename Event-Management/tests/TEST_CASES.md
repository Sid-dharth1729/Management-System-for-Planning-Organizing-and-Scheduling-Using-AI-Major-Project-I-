# Functional & Security Test Cases

**Project:** Management System for Planning, Organizing and Scheduling Using AI  
**Database:** `event_management`

| ID | Module | Test Scenario | Preconditions / Input | Expected Result |
|---|---|---|---|---|
| TC-01 | Auth | Valid Admin Login | `admin@eventai.local` / `Admin@123` | Session created, `session_regenerate_id(true)` runs, redirects to `admin/dashboard.php`. |
| TC-02 | Auth | Valid Member Login | `sarah@eventai.local` / `Member@123` | Session created, redirects to `member/dashboard.php`. |
| TC-03 | Auth | Invalid Credentials | Wrong password or non-existent email | Shows generic `"Invalid email or password."` alert; no SQL errors or user enumeration. |
| TC-04 | Auth | Logout & Protected Route | Click Logout, then visit `admin/dashboard.php` | Session destroyed; unauthenticated access redirects to `auth/login.php`. |
| TC-05 | RBAC | Member Accessing Admin Page | Logged in as Member, visit `admin/projects.php` | Access denied flash message; redirected to `member/dashboard.php`. |
| TC-06 | RBAC | Member Modifying Another User's Task | POST `member/tasks.php` with another member's `task_id` | Ownership check (`WHERE id = ? AND assigned_to = ?`) rejects update with `"Unauthorized action"`. |
| TC-07 | Security | CSRF Protection | Submit any POST form with missing/tampered `csrf_token` | HTTP 403 returned; database remains unchanged. |
| TC-08 | Projects | Project CRUD & Team Assignment | Admin creates, edits, assigns members, and deletes a project | Project saved in `projects`, members synced in `project_members`, notifications sent, progress calculated from tasks. |
| TC-09 | Tasks | Task CRUD, Search, Filter & Pagination | Admin creates task, assigns to Sarah, filters by priority/status | Task saved, notification created for Sarah, pagination and filters return accurate subset. |
| TC-10 | Member Tasks | Member Status & Progress Update | Sarah updates assigned task to `In Progress (75%)` or `Completed` | Task progress updates; Admins receive notification; `activity_logs` records update. |
| TC-11 | Calendar & Conflicts | Event Creation & Overlap Warning | Create event in `Main Auditorium` overlapping an existing event | Real-time AJAX warning fires; server blocks accidental overlap unless override checked; calendar highlights conflict in red. |
| TC-12 | Resources | Resource Allocation & Stock Conflict | Allocate 2 units when only 1 free in time window, or Maintenance item | Conflict check blocks over-allocation and displays free quantity message. |
| TC-13 | Notifications | Unread Count & Mark Read | Receive task notification, view header badge, click Mark Read | Unread count decrements accurately; persists on page reload. |
| TC-14 | AI Planner | Rule-Based Recommendations & Review | Visit `admin/ai_planner.php` with seed data | Displays overdue task alert, `Main Auditorium` overlap suggestion, priority upgrades, and workload balance; changes apply only after Admin clicks Apply. |
