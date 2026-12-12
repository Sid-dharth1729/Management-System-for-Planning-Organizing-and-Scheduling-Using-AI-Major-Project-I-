<?php
/**
 * Admin Team Member Management
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

$adminId = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $fullName   = trim($_POST['full_name'] ?? '');
        $email      = trim($_POST['email'] ?? '');
        $department = trim($_POST['department'] ?? '');
        $phone      = trim($_POST['phone'] ?? '');
        $role       = ($_POST['role'] ?? 'member') === 'admin' ? 'admin' : 'member';
        $password   = (string) ($_POST['password'] ?? '');

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            set_flash('danger', 'Valid name, email, and a password (min 6 chars) are required.');
            redirect_to('admin/team.php');
        }

        $chk = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $chk->bind_param('s', $email);
        $chk->execute();
        $exists = $chk->get_result()->fetch_assoc();
        $chk->close();

        if ($exists) {
            set_flash('danger', 'A user with this email already exists.');
            redirect_to('admin/team.php');
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $status = 'active';
        $stmt = $conn->prepare(
            'INSERT INTO users (full_name, email, password_hash, role, department, phone, status)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param('sssssss', $fullName, $email, $hash, $role, $department, $phone, $status);
        $stmt->execute();
        $newId = (int) $conn->insert_id;
        $stmt->close();

        create_notification($conn, $newId, 'Account Created', 'An administrator created your account. Welcome to ' . APP_NAME . '!', 'system');
        log_activity($conn, $adminId, 'Created User', 'user', $newId, "Added user {$fullName} ({$role}).");
        set_flash('success', 'Team member account created successfully.');
        redirect_to('admin/team.php');
    }

    if ($action === 'update') {
        $memberId   = (int) ($_POST['user_id'] ?? 0);
        $fullName   = trim($_POST['full_name'] ?? '');
        $department = trim($_POST['department'] ?? '');
        $phone      = trim($_POST['phone'] ?? '');
        $role       = ($_POST['role'] ?? 'member') === 'admin' ? 'admin' : 'member';
        $status     = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

        if ($memberId === $adminId && $status === 'inactive') {
            set_flash('danger', 'You cannot deactivate your own active admin account.');
            redirect_to('admin/team.php');
        }

        $stmt = $conn->prepare('UPDATE users SET full_name = ?, department = ?, phone = ?, role = ?, status = ? WHERE id = ?');
        $stmt->bind_param('sssssi', $fullName, $department, $phone, $role, $status, $memberId);
        $stmt->execute();
        $stmt->close();

        log_activity($conn, $adminId, 'Updated User', 'user', $memberId, "Updated user {$fullName}.");
        set_flash('success', 'User details updated.');
        redirect_to('admin/team.php');
    }

    if ($action === 'delete') {
        $memberId = (int) ($_POST['user_id'] ?? 0);
        if ($memberId === $adminId) {
            set_flash('danger', 'You cannot delete your own account.');
        } else {
            $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
            $stmt->bind_param('i', $memberId);
            $stmt->execute();
            $stmt->close();
            log_activity($conn, $adminId, 'Deleted User', 'user', $memberId, "Deleted user #{$memberId}.");
            set_flash('success', 'User removed.');
        }
        redirect_to('admin/team.php');
    }
}

$search = trim($_GET['search'] ?? '');
$page   = max(1, (int) ($_GET['page'] ?? 1));

$whereSql = '';
$types = '';
$params = [];
if ($search !== '') {
    $whereSql = 'WHERE (u.full_name LIKE ? OR u.email LIKE ? OR u.department LIKE ?)';
    $like = '%' . $search . '%';
    $types = 'sss';
    $params = [$like, $like, $like];
}

$countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM users u {$whereSql}");
if ($types !== '') {
    $countStmt->bind_param($types, ...$params);
}
$countStmt->execute();
$totalItems = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
$countStmt->close();

$meta = paginate_meta($totalItems, $page, ITEMS_PER_PAGE);

$listSql = "SELECT u.id, u.full_name, u.email, u.role, u.department, u.phone, u.status, u.created_at,
                   COUNT(DISTINCT pm.project_id) AS project_count,
                   SUM(CASE WHEN t.status <> 'Completed' AND t.id IS NOT NULL THEN 1 ELSE 0 END) AS open_tasks
            FROM users u
            LEFT JOIN project_members pm ON pm.user_id = u.id
            LEFT JOIN tasks t ON t.assigned_to = u.id
            {$whereSql}
            GROUP BY u.id
            ORDER BY u.role ASC, u.full_name ASC
            LIMIT ? OFFSET ?";

$listStmt = $conn->prepare($listSql);
$listTypes = $types . 'ii';
$listParams = array_merge($params, [$meta['per_page'], $meta['offset']]);
$listStmt->bind_param($listTypes, ...$listParams);
$listStmt->execute();
$users = $listStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$listStmt->close();

$pageTitle = 'Team Management';
$activeNav = 'team';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <form method="GET" action="" class="d-flex gap-2">
        <input type="text" name="search" class="form-control form-control-sm" style="width: 240px;" placeholder="Search name, email, department..." value="<?= e($search) ?>">
        <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-search me-1"></i>Search</button>
        <?php if ($search !== ''): ?>
            <a href="<?= e(app_url('admin/team.php')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
        <?php endif; ?>
    </form>

    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#memberModal" onclick="openMemberModal()">
        <i class="bi bi-person-plus me-1"></i>Add Team Member
    </button>
</div>

<div class="card card-modern">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Member</th>
                    <th>Department & Phone</th>
                    <th>Role</th>
                    <th>Projects / Open Tasks</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($users)): ?>
                    <tr><td colspan="6" class="text-center py-4 text-muted">No users found.</td></tr>
                <?php else: ?>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($u['full_name']) ?></div>
                                <div class="small text-muted"><?= e($u['email']) ?></div>
                            </td>
                            <td class="small">
                                <div><?= e($u['department'] ?: '—') ?></div>
                                <div class="text-muted"><?= e($u['phone'] ?: '') ?></div>
                            </td>
                            <td>
                                <span class="badge <?= $u['role'] === 'admin' ? 'bg-primary-subtle text-primary' : 'bg-secondary-subtle text-secondary' ?>">
                                    <?= e(ucfirst($u['role'])) ?>
                                </span>
                            </td>
                            <td class="small">
                                <?= (int) $u['project_count'] ?> project(s) &bull; <?= (int) $u['open_tasks'] ?> open task(s)
                            </td>
                            <td>
                                <span class="badge <?= status_badge_class($u['status']) ?>"><?= e(ucfirst($u['status'])) ?></span>
                            </td>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-primary"
                                        data-bs-toggle="modal" data-bs-target="#memberModal"
                                        onclick='openMemberModal(<?= json_encode($u, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <?php if ((int) $u['id'] !== $adminId): ?>
                                    <form method="POST" action="" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Remove this user account?">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($meta['total_pages'] > 1): ?>
        <div class="card-footer bg-white py-3">
            <?= render_pagination($meta, ['search' => $search]) ?>
        </div>
    <?php endif; ?>
</div>

<!-- Add / Edit Member Modal -->
<div class="modal fade" id="memberModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="" class="modal-content needs-single-submit">
            <?= csrf_field() ?>
            <input type="hidden" name="action" id="memAction" value="create">
            <input type="hidden" name="user_id" id="memId" value="0">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold" id="memberModalTitle">Add Team Member</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-medium">Full Name *</label>
                    <input type="text" name="full_name" id="memName" class="form-control" required>
                </div>
                <div class="mb-3" id="memEmailGroup">
                    <label class="form-label small fw-medium">Email *</label>
                    <input type="email" name="email" id="memEmail" class="form-control" required>
                </div>
                <div class="mb-3" id="memPwdGroup">
                    <label class="form-label small fw-medium">Initial Password * (min 6 chars)</label>
                    <input type="password" name="password" id="memPwd" class="form-control" minlength="6" required>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-medium">Department</label>
                        <input type="text" name="department" id="memDept" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-medium">Phone</label>
                        <input type="text" name="phone" id="memPhone" class="form-control">
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-medium">Role</label>
                        <select name="role" id="memRole" class="form-select">
                            <option value="member">Team Member</option>
                            <option value="admin">Administrator</option>
                        </select>
                    </div>
                    <div class="col-md-6 d-none" id="memStatusGroup">
                        <label class="form-label small fw-medium">Status</label>
                        <select name="status" id="memStatus" class="form-select">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save User</button>
            </div>
        </form>
    </div>
</div>

<?php
$extraFooterHtml = '<script>
function openMemberModal(user = null) {
    const emailGroup = document.getElementById("memEmailGroup");
    const emailInput = document.getElementById("memEmail");
    const pwdGroup = document.getElementById("memPwdGroup");
    const pwdInput = document.getElementById("memPwd");
    const statusGroup = document.getElementById("memStatusGroup");

    if (!user) {
        document.getElementById("memberModalTitle").textContent = "Add Team Member";
        document.getElementById("memAction").value = "create";
        document.getElementById("memId").value = "0";
        document.getElementById("memName").value = "";
        emailInput.value = "";
        emailInput.required = true;
        emailGroup.classList.remove("d-none");
        pwdInput.value = "";
        pwdInput.required = true;
        pwdGroup.classList.remove("d-none");
        statusGroup.classList.add("d-none");
        document.getElementById("memDept").value = "";
        document.getElementById("memPhone").value = "";
        document.getElementById("memRole").value = "member";
        return;
    }

    document.getElementById("memberModalTitle").textContent = "Edit User";
    document.getElementById("memAction").value = "update";
    document.getElementById("memId").value = user.id;
    document.getElementById("memName").value = user.full_name;
    emailInput.required = false;
    emailGroup.classList.add("d-none");
    pwdInput.required = false;
    pwdGroup.classList.add("d-none");
    statusGroup.classList.remove("d-none");
    document.getElementById("memDept").value = user.department || "";
    document.getElementById("memPhone").value = user.phone || "";
    document.getElementById("memRole").value = user.role;
    document.getElementById("memStatus").value = user.status;
}
</script>';
require_once __DIR__ . '/../includes/footer.php';
?>
