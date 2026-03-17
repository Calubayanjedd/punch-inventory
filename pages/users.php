<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
requireSuperAdmin(); // Only superadmin can manage users

define('PAGE_TITLE', 'User Management');
$db      = getDB();
$admin   = getCurrentAdmin();
$action  = $_GET['action'] ?? 'list';
$id      = (int)($_GET['id'] ?? 0);

// ── TOGGLE ACTIVE ──
if ($action === 'toggle' && $id) {
    if ($id === (int)$admin['id']) {
        setFlash('danger', 'You cannot deactivate your own account.');
    } else {
        $cur = $db->prepare("SELECT is_active FROM admins WHERE id = ?");
        $cur->execute([$id]);
        $row = $cur->fetch();
        if ($row) {
            $db->prepare("UPDATE admins SET is_active = ? WHERE id = ?")->execute([($row['is_active'] ? 0 : 1), $id]);
            setFlash('success', 'User status updated.');
        }
    }
    redirect(getBaseUrl() . '/pages/users.php');
}

// ── DELETE ──
if ($action === 'delete' && $id) {
    if ($id === (int)$admin['id']) {
        setFlash('danger', 'You cannot delete your own account.');
    } else {
        // Check if superadmin — prevent deleting last superadmin
        $saCount = $db->query("SELECT COUNT(*) FROM admins WHERE role = 'superadmin' AND is_active = 1")->fetchColumn();
        $target  = $db->prepare("SELECT role FROM admins WHERE id = ?"); $target->execute([$id]); $tRow = $target->fetch();
        if ($tRow && $tRow['role'] === 'superadmin' && $saCount <= 1) {
            setFlash('danger', 'Cannot delete the only active Superadmin account.');
        } else {
            $db->prepare("DELETE FROM admins WHERE id = ?")->execute([$id]);
            setFlash('success', 'User deleted successfully.');
        }
    }
    redirect(getBaseUrl() . '/pages/users.php');
}

// ── SAVE (add / edit) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username  = trim($_POST['username'] ?? '');
    $fullName  = trim($_POST['full_name'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $role      = $_POST['role'] ?? 'staff';
    $isActive  = isset($_POST['is_active']) ? 1 : 0;
    $password  = $_POST['password'] ?? '';
    $password2 = $_POST['password2'] ?? '';

    $errors = [];
    if (!$username) $errors[] = 'Username is required.';
    if (!in_array($role, ['superadmin','admin','staff'])) $errors[] = 'Invalid role.';
    if (!$id && !$password) $errors[] = 'Password is required for new users.';
    if ($password && strlen($password) < 6) $errors[] = 'Password must be at least 6 characters.';
    if ($password && $password !== $password2) $errors[] = 'Passwords do not match.';

    // Prevent removing last superadmin role
    if ($id && $id === (int)$admin['id'] && $role !== 'superadmin') {
        $saCount = $db->query("SELECT COUNT(*) FROM admins WHERE role='superadmin'")->fetchColumn();
        if ($saCount <= 1) $errors[] = 'Cannot change role — you are the only Superadmin.';
    }

    if ($errors) {
        foreach ($errors as $e) setFlash('danger', $e);
        redirect(getBaseUrl() . '/pages/users.php?action=' . ($id ? "edit&id=$id" : 'add'));
    }

    try {
        if ($id) {
            // UPDATE
            if ($password) {
                $db->prepare("UPDATE admins SET username=?, full_name=?, email=?, role=?, is_active=?, password=? WHERE id=?")
                   ->execute([$username, $fullName, $email, $role, $isActive, password_hash($password, PASSWORD_DEFAULT), $id]);
            } else {
                $db->prepare("UPDATE admins SET username=?, full_name=?, email=?, role=?, is_active=? WHERE id=?")
                   ->execute([$username, $fullName, $email, $role, $isActive, $id]);
            }
            setFlash('success', "User \"{$username}\" updated successfully.");
        } else {
            // INSERT
            $db->prepare("INSERT INTO admins (username, password, full_name, email, role, is_active) VALUES (?,?,?,?,?,?)")
               ->execute([$username, password_hash($password, PASSWORD_DEFAULT), $fullName, $email, $role, $isActive]);
            setFlash('success', "User \"{$username}\" created successfully.");
        }
        redirect(getBaseUrl() . '/pages/users.php');
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            setFlash('danger', 'Username already exists. Please choose a different one.');
        } else {
            setFlash('danger', 'Error: ' . $e->getMessage());
        }
        redirect(getBaseUrl() . '/pages/users.php?action=' . ($id ? "edit&id=$id" : 'add'));
    }
}

// ── FETCH for edit ──
$editUser = [];
if ($action === 'edit' && $id) {
    $stmt = $db->prepare("SELECT * FROM admins WHERE id = ?"); $stmt->execute([$id]);
    $editUser = $stmt->fetch();
    if (!$editUser) { setFlash('danger', 'User not found.'); redirect(getBaseUrl() . '/pages/users.php'); }
}

// ── LIST ──
$users = $db->query("SELECT *, (SELECT COUNT(*) FROM transactions WHERE admin_id = admins.id) AS tx_count FROM admins ORDER BY FIELD(role,'superadmin','admin','staff'), full_name")->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<?= renderFlash() ?>

<?php if ($action === 'add' || $action === 'edit'): ?>
<!-- ── USER FORM ── -->
<div class="row justify-content-center">
<div class="col-xl-6 col-lg-7">
<div class="card">
<div class="card-header d-flex align-items-center gap-2 py-3 px-4">
    <div style="width:36px;height:36px;background:<?= $action==='add'?'var(--accent)':'var(--primary)' ?>;border-radius:9px;display:grid;place-items:center;color:#fff;font-size:1rem;">
        <i class="bi bi-person-<?= $action==='add'?'plus':'gear' ?>"></i>
    </div>
    <div>
        <div class="fw-700" style="font-weight:700;"><?= $action==='add' ? 'Add New User' : 'Edit User' ?></div>
        <small class="text-muted"><?= $action==='add' ? 'Create a new system account' : 'Modify account details' ?></small>
    </div>
</div>
<div class="card-body px-4 py-4">
<form method="POST">
    <div class="row g-3">
        <!-- Avatar Preview -->
        <div class="col-12 text-center mb-2">
            <div id="avatarPreview" style="width:70px;height:70px;border-radius:50%;background:var(--primary);display:grid;place-items:center;color:#fff;font-weight:800;font-size:1.8rem;margin:0 auto;transition:background .3s;">
                <?= strtoupper(substr($editUser['full_name'] ?? $editUser['username'] ?? '?', 0, 1)) ?>
            </div>
        </div>

        <div class="col-md-6">
            <label class="form-label">Username <span class="text-danger">*</span></label>
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-at"></i></span>
                <input type="text" name="username" class="form-control" required
                    value="<?= sanitize($editUser['username'] ?? '') ?>"
                    placeholder="e.g. jdelacruz"
                    style="border-radius:0 10px 10px 0;"
                    <?= ($id && $id === (int)$admin['id']) ? 'readonly' : '' ?>>
            </div>
        </div>
        <div class="col-md-6">
            <label class="form-label">Full Name</label>
            <input type="text" name="full_name" id="fullNameInput" class="form-control"
                value="<?= sanitize($editUser['full_name'] ?? '') ?>" placeholder="Juan dela Cruz">
        </div>
        <div class="col-md-6">
            <label class="form-label">Email Address</label>
            <input type="email" name="email" class="form-control"
                value="<?= sanitize($editUser['email'] ?? '') ?>" placeholder="optional">
        </div>
        <div class="col-md-6">
            <label class="form-label">Role <span class="text-danger">*</span></label>
            <select name="role" class="form-select" id="roleSelect">
                <?php
                $roles = ['superadmin'=>'Superadmin','admin'=>'Admin','staff'=>'Staff'];
                foreach ($roles as $val => $lbl):
                    $sel = ($editUser['role'] ?? 'staff') === $val ? 'selected' : '';
                    // Don't allow non-superadmin to be shown in edit of own account if last SA
                    echo "<option value=\"{$val}\" {$sel}>{$lbl}</option>";
                endforeach;
                ?>
            </select>
            <div id="roleHint" class="form-text"></div>
        </div>

        <div class="col-12">
            <div class="p-3 rounded-3 mb-1" style="background:#f4f6fb;border:1.5px solid #e0e7f0;">
                <div class="fw-semibold mb-2" style="font-size:.83rem;color:#3a5a7a;">
                    <?= $id ? 'Change Password <span class="text-muted fw-normal">(leave blank to keep current)</span>' : 'Set Password <span class="text-danger">*</span>' ?>
                </div>
                <div class="row g-2">
                    <div class="col-6">
                        <input type="password" name="password" id="pw1" class="form-control"
                            placeholder="<?= $id ? 'New password' : 'Password' ?>" minlength="6"
                            <?= !$id ? 'required' : '' ?>>
                    </div>
                    <div class="col-6">
                        <input type="password" name="password2" id="pw2" class="form-control"
                            placeholder="Confirm password"
                            <?= !$id ? 'required' : '' ?>>
                        <div id="pwMatch" class="form-text"></div>
                    </div>
                </div>
                <div class="form-text mt-1">Minimum 6 characters.</div>
            </div>
        </div>

        <div class="col-12">
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" name="is_active" id="isActiveCheck"
                    <?= ($editUser['is_active'] ?? 1) ? 'checked' : '' ?>
                    <?= ($id && $id === (int)$admin['id']) ? 'disabled' : '' ?>>
                <label class="form-check-label fw-semibold" for="isActiveCheck">
                    Account Active
                    <small class="text-muted fw-normal ms-1">— inactive users cannot log in</small>
                </label>
            </div>
        </div>
    </div>

    <div class="d-flex gap-2 mt-4 pt-2 border-top">
        <button type="submit" class="btn btn-primary px-4">
            <i class="bi bi-check-lg me-1"></i><?= $action==='add' ? 'Create User' : 'Save Changes' ?>
        </button>
        <a href="<?= getBaseUrl() ?>/pages/users.php" class="btn btn-outline-secondary px-4">Cancel</a>
    </div>
</form>
</div>
</div>
</div>
</div>

<script>
const roleColors = { superadmin:'#1a3a5c', admin:'#224e7a', staff:'#6c757d' };
const roleHints  = {
    superadmin: '⚠️ Full access — can manage users, all settings.',
    admin: 'Can manage inventory, transactions, and deliveries.',
    staff: 'View-only access to inventory and reports.'
};
function updateRoleUI() {
    const role = document.getElementById('roleSelect').value;
    document.getElementById('avatarPreview').style.background = roleColors[role] || '#1a3a5c';
    document.getElementById('roleHint').textContent = roleHints[role] || '';
}
document.getElementById('roleSelect')?.addEventListener('change', updateRoleUI);
document.getElementById('fullNameInput')?.addEventListener('input', function() {
    const av = document.getElementById('avatarPreview');
    av.textContent = (this.value || '?').trim().charAt(0).toUpperCase();
});
updateRoleUI();

// Password match indicator
const pw1 = document.getElementById('pw1');
const pw2 = document.getElementById('pw2');
const pwMatch = document.getElementById('pwMatch');
[pw1,pw2].forEach(el => el?.addEventListener('input', function() {
    if (!pw1.value && !pw2.value) { pwMatch.textContent=''; return; }
    if (pw1.value === pw2.value) {
        pwMatch.textContent = '✓ Passwords match';
        pwMatch.style.color = '#1a7a4a';
        pw2.style.borderColor = '#1a7a4a';
    } else {
        pwMatch.textContent = '✗ Passwords do not match';
        pwMatch.style.color = '#c0392b';
        pw2.style.borderColor = '#c0392b';
    }
}));
</script>

<?php else: ?>
<!-- ── USER LIST ── -->

<!-- Stats row -->
<div class="row g-3 mb-4">
    <?php
    $roleCounts = ['superadmin'=>0,'admin'=>0,'staff'=>0,'inactive'=>0];
    foreach ($users as $u) {
        if (!$u['is_active']) $roleCounts['inactive']++;
        else $roleCounts[$u['role']] = ($roleCounts[$u['role']] ?? 0) + 1;
    }
    $statItems = [
        ['Total Users', count($users), 'bi-people-fill', '#1a3a5c'],
        ['Superadmins', $roleCounts['superadmin'], 'bi-shield-fill', '#e05c1a'],
        ['Admins', $roleCounts['admin'], 'bi-person-badge-fill', '#1a7a4a'],
        ['Staff', $roleCounts['staff'], 'bi-person-fill', '#b87000'],
        ['Inactive', $roleCounts['inactive'], 'bi-person-x-fill', '#c0392b'],
    ];
    foreach ($statItems as [$lbl, $val, $ico, $clr]):
    ?>
    <div class="col-6 col-xl">
        <div class="card stat-card" style="background:#fff;border-top:3px solid <?= $clr ?>;">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="stat-value" style="color:<?= $clr ?>;font-size:1.5rem;"><?= $val ?></div>
                    <div class="stat-label"><?= $lbl ?></div>
                </div>
                <div class="stat-icon" style="background:<?= $clr ?>22;color:<?= $clr ?>;"><i class="bi <?= $ico ?>"></i></div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="card">
<div class="card-header d-flex align-items-center justify-content-between py-3 px-4">
    <div>
        <span class="fw-700" style="font-weight:700;">System Users</span>
        <span class="badge bg-primary ms-2"><?= count($users) ?></span>
    </div>
    <a href="?action=add" class="btn btn-sm btn-accent">
        <i class="bi bi-person-plus-fill me-1"></i>Add User
    </a>
</div>
<div class="table-responsive">
<table class="table table-custom mb-0">
<thead><tr>
    <th>User</th>
    <th>Username</th>
    <th>Email</th>
    <th>Role</th>
    <th>Status</th>
    <th>Last Login</th>
    <th>Transactions</th>
    <th>Member Since</th>
    <th class="text-end">Actions</th>
</tr></thead>
<tbody>
<?php foreach ($users as $u):
    $isMe = $u['id'] === (int)$admin['id'];
    $initials = strtoupper(substr($u['full_name'] ?: $u['username'], 0, 1));
    $avatarBg = match($u['role']) { 'superadmin'=>'#1a3a5c', 'admin'=>'#1a7a4a', default=>'#6c757d' };
?>
<tr class="<?= !$u['is_active'] ? 'table-secondary' : '' ?>" style="<?= !$u['is_active'] ? 'opacity:.65;' : '' ?>">
    <td>
        <div class="d-flex align-items-center gap-2">
            <div style="width:38px;height:38px;border-radius:50%;background:<?= $avatarBg ?>;display:grid;place-items:center;color:#fff;font-weight:700;font-size:1rem;flex-shrink:0;">
                <?= $initials ?>
            </div>
            <div>
                <div class="fw-semibold" style="font-size:.875rem;">
                    <?= sanitize($u['full_name'] ?: $u['username']) ?>
                    <?php if ($isMe): ?><span class="badge bg-primary bg-opacity-15 text-primary ms-1" style="font-size:.68rem;">You</span><?php endif; ?>
                </div>
                <div style="font-size:.75rem;color:#7a8fa6;"><?= sanitize($u['full_name'] ? $u['username'] : '') ?></div>
            </div>
        </div>
    </td>
    <td><code><?= sanitize($u['username']) ?></code></td>
    <td><small class="text-muted"><?= sanitize($u['email'] ?: '—') ?></small></td>
    <td><?= getRoleBadge($u['role']) ?></td>
    <td>
        <?php if ($u['is_active']): ?>
            <span class="badge bg-success"><i class="bi bi-circle-fill me-1" style="font-size:.5rem;"></i>Active</span>
        <?php else: ?>
            <span class="badge bg-secondary"><i class="bi bi-circle me-1" style="font-size:.5rem;"></i>Inactive</span>
        <?php endif; ?>
    </td>
    <td>
        <small class="text-muted">
            <?= $u['last_login'] ? date('M j, Y g:i A', strtotime($u['last_login'])) : '<span class="text-muted fst-italic">Never</span>' ?>
        </small>
    </td>
    <td class="text-center">
        <span class="badge bg-primary bg-opacity-15 text-primary"><?= $u['tx_count'] ?></span>
    </td>
    <td><small class="text-muted"><?= date('M j, Y', strtotime($u['created_at'])) ?></small></td>
    <td class="text-end">
        <div class="d-flex gap-1 justify-content-end">
            <a href="?action=edit&id=<?= $u['id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit User">
                <i class="bi bi-pencil"></i>
            </a>
            <?php if (!$isMe): ?>
            <a href="?action=toggle&id=<?= $u['id'] ?>"
               class="btn btn-sm <?= $u['is_active'] ? 'btn-outline-warning' : 'btn-outline-success' ?>"
               title="<?= $u['is_active'] ? 'Deactivate' : 'Activate' ?>"
               onclick="return confirm('<?= $u['is_active'] ? 'Deactivate' : 'Activate' ?> this user?')">
                <i class="bi bi-<?= $u['is_active'] ? 'pause-circle' : 'play-circle' ?>"></i>
            </a>
            <a href="?action=delete&id=<?= $u['id'] ?>"
               class="btn btn-sm btn-outline-danger" title="Delete User"
               onclick="return confirm('Permanently delete user \"<?= sanitize($u['username']) ?>\"?\nThis cannot be undone.')">
                <i class="bi bi-trash"></i>
            </a>
            <?php else: ?>
            <button class="btn btn-sm btn-outline-secondary" disabled title="Cannot modify your own account here">
                <i class="bi bi-lock"></i>
            </button>
            <?php endif; ?>
        </div>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>

<!-- Role legend -->
<div class="px-4 py-3 border-top d-flex gap-4 flex-wrap" style="background:#fafcff;">
    <div style="font-size:.78rem;color:#5a7a9a;">
        <i class="bi bi-shield-fill me-1" style="color:#1a3a5c;"></i><strong>Superadmin</strong> — Full access including user management
    </div>
    <div style="font-size:.78rem;color:#5a7a9a;">
        <i class="bi bi-person-badge-fill me-1" style="color:#1a7a4a;"></i><strong>Admin</strong> — Full inventory & delivery access
    </div>
    <div style="font-size:.78rem;color:#5a7a9a;">
        <i class="bi bi-person-fill me-1" style="color:#6c757d;"></i><strong>Staff</strong> — View & transaction access only
    </div>
</div>
</div>

<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
