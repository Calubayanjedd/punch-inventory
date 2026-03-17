<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
define('PAGE_TITLE', 'My Profile');

$db    = getDB();
$admin = getCurrentAdmin();

// Fetch fresh data
$stmt = $db->prepare("SELECT * FROM admins WHERE id = ?");
$stmt->execute([$admin['id']]);
$me = $stmt->fetch();

// ── SAVE PROFILE ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $section = $_POST['section'] ?? '';

    if ($section === 'profile') {
        $fullName = trim($_POST['full_name'] ?? '');
        $email    = trim($_POST['email'] ?? '');

        $db->prepare("UPDATE admins SET full_name = ?, email = ? WHERE id = ?")
           ->execute([$fullName, $email, $admin['id']]);

        // Refresh session name
        $_SESSION['admin_full_name'] = $fullName;

        setFlash('success', 'Profile updated successfully.');
        redirect(getBaseUrl() . '/pages/profile.php');
    }

    if ($section === 'password') {
        $current  = $_POST['current_password'] ?? '';
        $new      = $_POST['new_password'] ?? '';
        $confirm  = $_POST['confirm_password'] ?? '';

        if (!password_verify($current, $me['password'])) {
            setFlash('danger', 'Current password is incorrect.');
        } elseif (strlen($new) < 6) {
            setFlash('danger', 'New password must be at least 6 characters.');
        } elseif ($new !== $confirm) {
            setFlash('danger', 'New passwords do not match.');
        } else {
            $db->prepare("UPDATE admins SET password = ? WHERE id = ?")
               ->execute([password_hash($new, PASSWORD_DEFAULT), $admin['id']]);
            setFlash('success', 'Password changed successfully. Please use your new password next time you log in.');
        }
        redirect(getBaseUrl() . '/pages/profile.php');
    }
}

$initials = strtoupper(substr($me['full_name'] ?: $me['username'], 0, 1));
$avatarBg = match($me['role']) { 'superadmin'=>'#1a3a5c', 'admin'=>'#1a7a4a', default=>'#6c757d' };

// Activity summary
$txCount  = $db->prepare("SELECT COUNT(*) FROM transactions WHERE admin_id = ?"); $txCount->execute([$me['id']]); $txCount = $txCount->fetchColumn();
$delCount = $db->prepare("SELECT COUNT(*) FROM deliveries WHERE admin_id = ?");   $delCount->execute([$me['id']]); $delCount = $delCount->fetchColumn();

require_once __DIR__ . '/../includes/header.php';
?>

<?= renderFlash() ?>

<div class="row g-4 justify-content-center">
<div class="col-xl-4 col-lg-5">

    <!-- Profile Card -->
    <div class="card text-center mb-3">
        <div class="card-body py-4 px-4">
            <div id="profileAvatar" style="width:80px;height:80px;border-radius:50%;background:<?= $avatarBg ?>;display:grid;place-items:center;color:#fff;font-weight:800;font-size:2rem;margin:0 auto 12px;box-shadow:0 6px 20px <?= $avatarBg ?>55;">
                <?= $initials ?>
            </div>
            <h5 class="fw-700 mb-1" style="color:var(--primary);"><?= sanitize($me['full_name'] ?: $me['username']) ?></h5>
            <div class="mb-2"><?= getRoleBadge($me['role']) ?></div>
            <div style="font-size:.83rem;color:#7a8fa6;"><i class="bi bi-at me-1"></i><?= sanitize($me['username']) ?></div>
            <?php if ($me['email']): ?>
            <div style="font-size:.83rem;color:#7a8fa6;"><i class="bi bi-envelope me-1"></i><?= sanitize($me['email']) ?></div>
            <?php endif; ?>

            <hr style="border-color:#edf0f7;">
            <div class="row g-2 text-center">
                <div class="col-6">
                    <div style="font-size:1.4rem;font-weight:800;color:var(--primary);"><?= $txCount ?></div>
                    <div style="font-size:.75rem;color:#7a8fa6;">Transactions</div>
                </div>
                <div class="col-6">
                    <div style="font-size:1.4rem;font-weight:800;color:var(--primary);"><?= $delCount ?></div>
                    <div style="font-size:.75rem;color:#7a8fa6;">Deliveries</div>
                </div>
            </div>

            <div class="mt-3 p-2 rounded-3 text-start" style="background:#f4f6fb;font-size:.78rem;">
                <div class="text-muted">Member since: <strong><?= date('F j, Y', strtotime($me['created_at'])) ?></strong></div>
                <div class="text-muted mt-1">Last login: <strong><?= $me['last_login'] ? date('M j, Y g:i A', strtotime($me['last_login'])) : 'N/A' ?></strong></div>
            </div>
        </div>
    </div>

    <!-- Quick Links -->
    <?php if (isSuperAdmin()): ?>
    <div class="card">
        <div class="card-header py-3 px-4"><span class="fw-600" style="font-weight:600;">Quick Links</span></div>
        <div class="card-body px-3 py-2">
            <a href="<?= getBaseUrl() ?>/pages/users.php" class="nav-link-item" style="color:#1c2b3a;">
                <i class="bi bi-people text-primary"></i> User Management
            </a>
            <a href="<?= getBaseUrl() ?>/pages/dashboard.php" class="nav-link-item" style="color:#1c2b3a;">
                <i class="bi bi-speedometer2 text-primary"></i> Dashboard
            </a>
        </div>
    </div>
    <?php endif; ?>
</div>

<div class="col-xl-7 col-lg-7">

    <!-- Edit Profile -->
    <div class="card mb-4">
        <div class="card-header d-flex align-items-center gap-2 py-3 px-4">
            <div style="width:34px;height:34px;background:var(--primary-light);border-radius:8px;display:grid;place-items:center;color:var(--primary);">
                <i class="bi bi-person-circle"></i>
            </div>
            <span class="fw-700" style="font-weight:700;">Edit Profile</span>
        </div>
        <div class="card-body px-4 py-4">
            <form method="POST">
                <input type="hidden" name="section" value="profile">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label">Username</label>
                        <input type="text" class="form-control bg-light" value="<?= sanitize($me['username']) ?>" readonly>
                        <div class="form-text">Username cannot be changed. Contact a superadmin if needed.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Full Name</label>
                        <input type="text" name="full_name" class="form-control" id="profileName"
                            value="<?= sanitize($me['full_name'] ?? '') ?>" placeholder="Your full name">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Email Address</label>
                        <input type="email" name="email" class="form-control"
                            value="<?= sanitize($me['email'] ?? '') ?>" placeholder="your@email.com">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Role</label>
                        <div class="d-flex align-items-center gap-2 mt-1">
                            <?= getRoleBadge($me['role']) ?>
                            <small class="text-muted">Role can only be changed by a Superadmin.</small>
                        </div>
                    </div>
                </div>
                <div class="mt-3 pt-2 border-top">
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="bi bi-check-lg me-1"></i>Save Profile
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Change Password -->
    <div class="card">
        <div class="card-header d-flex align-items-center gap-2 py-3 px-4">
            <div style="width:34px;height:34px;background:#fdf0e8;border-radius:8px;display:grid;place-items:center;color:var(--accent);">
                <i class="bi bi-shield-lock"></i>
            </div>
            <span class="fw-700" style="font-weight:700;">Change Password</span>
        </div>
        <div class="card-body px-4 py-4">
            <form method="POST">
                <input type="hidden" name="section" value="password">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label">Current Password <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="password" name="current_password" class="form-control" id="curPw" required placeholder="Enter current password">
                            <button type="button" class="btn btn-outline-secondary" onclick="togglePw('curPw',this)">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">New Password <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="password" name="new_password" class="form-control" id="newPw" required minlength="6" placeholder="Min. 6 characters">
                            <button type="button" class="btn btn-outline-secondary" onclick="togglePw('newPw',this)">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Confirm New Password <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="password" name="confirm_password" class="form-control" id="confPw" required placeholder="Repeat new password" oninput="checkMatch()">
                            <button type="button" class="btn btn-outline-secondary" onclick="togglePw('confPw',this)">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        <div id="pwFeedback" class="form-text"></div>
                    </div>
                </div>

                <!-- Password strength meter -->
                <div class="mt-2">
                    <div class="d-flex gap-1 mt-1" id="strengthBars">
                        <?php for($i=0;$i<4;$i++): ?>
                        <div class="flex-fill" style="height:4px;border-radius:2px;background:#e0e7f0;transition:background .3s;" id="sb<?=$i?>"></div>
                        <?php endfor; ?>
                    </div>
                    <div id="strengthLabel" class="form-text mt-1"></div>
                </div>

                <div class="mt-3 pt-2 border-top">
                    <button type="submit" class="btn btn-accent px-4">
                        <i class="bi bi-shield-check me-1"></i>Update Password
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
</div>

<script>
function togglePw(id, btn) {
    const inp = document.getElementById(id);
    inp.type = inp.type === 'password' ? 'text' : 'password';
    btn.querySelector('i').className = 'bi bi-eye' + (inp.type === 'text' ? '-slash' : '');
}

function checkMatch() {
    const n = document.getElementById('newPw').value;
    const c = document.getElementById('confPw').value;
    const fb = document.getElementById('pwFeedback');
    if (!c) { fb.textContent = ''; return; }
    if (n === c) { fb.textContent = '✓ Passwords match'; fb.style.color = '#1a7a4a'; }
    else { fb.textContent = '✗ Passwords do not match'; fb.style.color = '#c0392b'; }
}

document.getElementById('newPw')?.addEventListener('input', function() {
    const v = this.value;
    let score = 0;
    if (v.length >= 6)  score++;
    if (v.length >= 10) score++;
    if (/[A-Z]/.test(v) && /[a-z]/.test(v)) score++;
    if (/[0-9]/.test(v) || /[^A-Za-z0-9]/.test(v)) score++;

    const colors = ['#c0392b','#e05c1a','#b87000','#1a7a4a'];
    const labels = ['Weak','Fair','Good','Strong'];
    for (let i=0; i<4; i++) {
        document.getElementById('sb'+i).style.background = i < score ? colors[score-1] : '#e0e7f0';
    }
    const lbl = document.getElementById('strengthLabel');
    lbl.textContent = v ? labels[score-1] || 'Weak' : '';
    lbl.style.color = colors[score-1] || '#c0392b';
});

// Live avatar update
document.getElementById('profileName')?.addEventListener('input', function() {
    const av = document.getElementById('profileAvatar');
    av.textContent = (this.value || '?').trim().charAt(0).toUpperCase();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
