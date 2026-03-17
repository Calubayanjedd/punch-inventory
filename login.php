<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn()) {
    redirect(getBaseUrl() . '/pages/dashboard.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username && $password) {
        $db   = getDB();
        $stmt = $db->prepare("SELECT * FROM admins WHERE username = ?");
        $stmt->execute([$username]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($password, $admin['password'])) {
            $_SESSION['admin_id']        = $admin['id'];
            $_SESSION['admin_username']  = $admin['username'];
            $_SESSION['admin_full_name'] = $admin['full_name'];
            $_SESSION['admin_role']      = $admin['role'] ?? 'admin';

            // Update last_login
            $db->prepare('UPDATE admins SET last_login = NOW() WHERE id = ?')->execute([$admin['id']]);
            redirect(getBaseUrl() . '/pages/dashboard.php');
        } else {
            $error = 'Invalid username or password.';
        }
    } else {
        $error = 'Please fill in all fields.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login — Punch Inventory System</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<style>
:root { --primary:#1a3a5c; --accent:#e05c1a; }
* { box-sizing: border-box; }
body {
    font-family: 'Sora', sans-serif;
    min-height: 100vh;
    background: linear-gradient(135deg, #0f2035 0%, #1a3a5c 50%, #0f2035 100%);
    display: flex; align-items: center; justify-content: center;
    position: relative; overflow: hidden;
}
body::before {
    content: '';
    position: fixed; inset: 0;
    background-image:
        radial-gradient(circle at 20% 20%, rgba(224,92,26,.15) 0%, transparent 50%),
        radial-gradient(circle at 80% 80%, rgba(26,58,92,.3) 0%, transparent 50%);
    pointer-events: none;
}

/* Grid pattern */
body::after {
    content: '';
    position: fixed; inset: 0;
    background-image: linear-gradient(rgba(255,255,255,.03) 1px, transparent 1px),
                      linear-gradient(90deg, rgba(255,255,255,.03) 1px, transparent 1px);
    background-size: 40px 40px;
    pointer-events: none;
}

.login-card {
    background: #fff;
    border-radius: 20px;
    padding: 48px 44px;
    width: 100%; max-width: 420px;
    box-shadow: 0 24px 80px rgba(0,0,0,.4);
    position: relative; z-index: 1;
    animation: slideUp .5s ease;
}
@keyframes slideUp {
    from { transform: translateY(30px); opacity: 0; }
    to   { transform: translateY(0);    opacity: 1; }
}
.brand-logo {
    width: 64px; height: 64px; background: var(--accent);
    border-radius: 16px; display: grid; place-items: center; font-size: 2rem;
    margin: 0 auto 16px; box-shadow: 0 8px 24px rgba(224,92,26,.35);
}
h1 { font-size: 1.5rem; font-weight: 800; color: var(--primary); }
.subtitle { color: #6b8399; font-size: .875rem; }
.form-control {
    border-radius: 10px; border: 1.5px solid #d8e0ec;
    padding: 11px 14px; font-family: 'Sora', sans-serif; font-size: .9rem;
    transition: all .2s;
}
.form-control:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgba(224,92,26,.12); }
.input-group-text {
    background: #f4f6fb; border-color: #d8e0ec; color: #7a8fa6;
    border-radius: 10px 0 0 10px;
}
.btn-login {
    background: var(--accent); border: none; color: #fff;
    font-weight: 700; font-size: .95rem; padding: 12px;
    border-radius: 10px; width: 100%; letter-spacing: .03em;
    transition: all .2s; position: relative; overflow: hidden;
}
.btn-login:hover { background: #c44d12; transform: translateY(-1px); box-shadow: 0 6px 20px rgba(224,92,26,.35); }
.hint-box {
    background: #f4f6fb; border-radius: 10px; padding: 12px 14px;
    font-size: .78rem; color: #5a7a9a; font-family: 'JetBrains Mono', monospace;
}
</style>
</head>
<body>
<div class="login-card">
    <div class="text-center mb-4">
        <div class="brand-logo">🔩</div>
        <h1>Punch Inventory</h1>
        <p class="subtitle">Management System — Admin Portal</p>
    </div>

    <?php if ($error): ?>
    <div class="alert alert-danger d-flex align-items-center gap-2 py-2 mb-3" style="border-radius:10px;font-size:.875rem;">
        <i class="bi bi-exclamation-circle-fill"></i> <?= sanitize($error) ?>
    </div>
    <?php endif; ?>

    <form method="POST">
        <div class="mb-3">
            <label class="form-label fw-semibold text-secondary small">Username</label>
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-person"></i></span>
                <input type="text" name="username" class="form-control" placeholder="Enter username"
                    value="<?= sanitize($_POST['username'] ?? '') ?>" required autofocus
                    style="border-radius:0 10px 10px 0;">
            </div>
        </div>
        <div class="mb-4">
            <label class="form-label fw-semibold text-secondary small">Password</label>
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                <input type="password" name="password" id="passInput" class="form-control" placeholder="Enter password" required
                    style="border-radius:0 10px 10px 0;">
                <button type="button" class="btn btn-outline-secondary" style="border-radius:0 10px 10px 0;border-left:none;"
                    onclick="const i=document.getElementById('passInput');i.type=i.type==='password'?'text':'password';this.querySelector('i').className='bi bi-eye'+(i.type==='password'?'':'-slash')">
                    <i class="bi bi-eye"></i>
                </button>
            </div>
        </div>
        <button type="submit" class="btn-login">
            <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
        </button>
    </form>

    <div class="hint-box mt-4">
        <div class="fw-semibold mb-1" style="font-family:'Sora',sans-serif;color:#3a5a7a;">Default Credentials</div>
        Username: <strong>admin</strong> &nbsp;|&nbsp; Password: <strong>password</strong>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
