<?php
// ============================================
// setup.php — First-Time Installation Wizard
// ============================================

// Session MUST start at the very top — before any output or logic
session_start();

$lockFile = __DIR__ . '/installed.lock';

// If already installed, block access
if (file_exists($lockFile)) {
    ?><!DOCTYPE html>
    <html lang="en"><head><meta charset="UTF-8"><title>Already Installed</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700&display=swap" rel="stylesheet">
    <style>body{font-family:'Sora',sans-serif;background:#f4f6fb;display:flex;align-items:center;justify-content:center;min-height:100vh;}</style>
    </head><body>
    <div class="text-center p-5">
        <div style="font-size:4rem;">🔒</div>
        <h2 class="mt-3 fw-700" style="color:#1a3a5c;">Setup Already Complete</h2>
        <p class="text-muted">The system has already been installed. Setup is locked for security.</p>
        <p class="text-muted small">To re-run setup, delete the <code>installed.lock</code> file from your server.</p>
        <a href="login.php" class="btn btn-primary mt-2">Go to Login</a>
    </div>
    </body></html>
    <?php exit;
}

$step    = (int)($_GET['step'] ?? 1);
$errors  = [];
$success = false;

// ── STEP 2 POST: Test DB connection and save credentials to session ──
if ($step === 2 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $dbHost = trim($_POST['db_host'] ?? 'localhost');
    $dbPort = trim($_POST['db_port'] ?? '3306');
    $dbUser = trim($_POST['db_user'] ?? '');
    $dbPass = $_POST['db_pass'] ?? '';
    $dbName = trim($_POST['db_name'] ?? 'punch_inventory');

    if (!$dbUser) $errors[] = 'Database username is required.';
    if (!$dbName) $errors[] = 'Database name is required.';

    if (!$errors) {
        try {
            $dsn = "mysql:host={$dbHost};port={$dbPort};charset=utf8mb4";
            $pdo = new PDO($dsn, $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

            // Save DB credentials to session — session already started at top
            $_SESSION['setup'] = compact('dbHost', 'dbPort', 'dbUser', 'dbPass', 'dbName');

            header('Location: setup.php?step=3');
            exit;
        } catch (PDOException $e) {
            $errors[] = 'Connection failed: ' . $e->getMessage();
        }
    }
}

// ── STEP 3 POST: Create tables and superadmin account ──
if ($step === 3 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Check session has DB credentials from step 2
    if (empty($_SESSION['setup'])) {
        header('Location: setup.php?step=2');
        exit;
    }
    $s = $_SESSION['setup'];

    $adminUser  = trim($_POST['admin_username'] ?? '');
    $adminPass  = $_POST['admin_password'] ?? '';
    $adminPass2 = $_POST['admin_password2'] ?? '';
    $adminName  = trim($_POST['admin_name'] ?? '');
    $adminEmail = trim($_POST['admin_email'] ?? '');

    if (!$adminUser)              $errors[] = 'Admin username is required.';
    if (strlen($adminPass) < 6)   $errors[] = 'Password must be at least 6 characters.';
    if ($adminPass !== $adminPass2) $errors[] = 'Passwords do not match.';

    if (!$errors) {
        try {
            $dsn = "mysql:host={$s['dbHost']};port={$s['dbPort']};dbname={$s['dbName']};charset=utf8mb4";
            $pdo = new PDO($dsn, $s['dbUser'], $s['dbPass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

            // Create all tables
            $pdo->exec("
CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(150),
    email VARCHAR(150),
    role ENUM('superadmin','admin','staff') NOT NULL DEFAULT 'admin',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS punch_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code_no VARCHAR(100) NOT NULL UNIQUE,
    type_precision VARCHAR(100),
    material VARCHAR(50),
    punch_type VARCHAR(50),
    shape CHAR(2),
    b_size DECIMAL(8,3),
    d_size DECIMAL(8,3),
    l_size DECIMAL(8,3),
    p_size DECIMAL(8,3),
    r_size DECIMAL(8,3),
    h_size DECIMAL(8,3),
    hardness VARCHAR(50),
    coating VARCHAR(50),
    quantity INT NOT NULL DEFAULT 0,
    min_stock INT DEFAULT 5,
    unit_price DECIMAL(12,2) DEFAULT 0.00,
    location VARCHAR(100),
    remarks TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    punch_item_id INT NOT NULL,
    transaction_type ENUM('IN','OUT','ADJUST') NOT NULL,
    quantity INT NOT NULL,
    reference_no VARCHAR(100),
    notes TEXT,
    admin_id INT,
    transaction_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (punch_item_id) REFERENCES punch_items(id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS deliveries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    delivery_no VARCHAR(100) NOT NULL UNIQUE,
    recipient VARCHAR(200),
    destination VARCHAR(200),
    delivery_date DATE,
    status ENUM('Pending','In Transit','Delivered','Cancelled') DEFAULT 'Pending',
    notes TEXT,
    admin_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS delivery_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    delivery_id INT NOT NULL,
    punch_item_id INT NOT NULL,
    quantity INT NOT NULL,
    FOREIGN KEY (delivery_id) REFERENCES deliveries(id) ON DELETE CASCADE,
    FOREIGN KEY (punch_item_id) REFERENCES punch_items(id) ON DELETE CASCADE
);
            ");

            // Insert superadmin account
            $hash = password_hash($adminPass, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO admins (username, password, full_name, email, role) VALUES (?,?,?,?,'superadmin')");
            $stmt->execute([$adminUser, $hash, $adminName, $adminEmail]);

            // Write config.php with real credentials
            $configContent = "<?php\ndefine('DB_HOST', " . var_export($s['dbHost'], true) . ");\ndefine('DB_USER', " . var_export($s['dbUser'], true) . ");\ndefine('DB_PASS', " . var_export($s['dbPass'], true) . ");\ndefine('DB_NAME', " . var_export($s['dbName'], true) . ");\n\ndefine('APP_NAME', 'Punch Inventory System');\ndefine('APP_VERSION', '1.0.0');\n\ndefine('MOVING_DAYS', 30);\ndefine('SLOW_MOVING_DAYS', 90);\n\nfunction getDB() {\n    static \$pdo = null;\n    if (\$pdo === null) {\n        try {\n            \$dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';\n            \$pdo = new PDO(\$dsn, DB_USER, DB_PASS, [\n                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,\n                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,\n                PDO::ATTR_EMULATE_PREPARES   => false,\n            ]);\n        } catch (PDOException \$e) {\n            die('<div style=\"font-family:monospace;padding:20px;background:#fee;\"><strong>DB Error:</strong> ' . htmlspecialchars(\$e->getMessage()) . '</div>');\n        }\n    }\n    return \$pdo;\n}\n";

            file_put_contents(__DIR__ . '/config.php', $configContent);

            // Create lock file to prevent re-running setup
            file_put_contents($lockFile, date('Y-m-d H:i:s') . ' - Installed by: ' . $adminUser);

            // Clear setup session data
            unset($_SESSION['setup']);

            $success = true;

        } catch (PDOException $e) {
            $errors[] = 'Database error: ' . $e->getMessage();
        }
    }
}

// ── STEP 3 GET: Guard — must have come through step 2 ──
if ($step === 3 && $_SERVER['REQUEST_METHOD'] === 'GET') {
    if (empty($_SESSION['setup'])) {
        header('Location: setup.php?step=2');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Setup — Punch Inventory System</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<style>
:root { --primary:#1a3a5c; --accent:#e05c1a; }
* { box-sizing: border-box; }
body {
    font-family: 'Sora', sans-serif; min-height: 100vh;
    background: linear-gradient(135deg, #0f2035 0%, #1a3a5c 60%, #0f2035 100%);
    display: flex; align-items: flex-start; justify-content: center; padding: 40px 16px;
}
body::after {
    content: ''; position: fixed; inset: 0;
    background-image: linear-gradient(rgba(255,255,255,.03) 1px, transparent 1px),
                      linear-gradient(90deg, rgba(255,255,255,.03) 1px, transparent 1px);
    background-size: 40px 40px; pointer-events: none;
}
.setup-card { background:#fff; border-radius:20px; padding:40px 44px; width:100%; max-width:560px; box-shadow:0 24px 80px rgba(0,0,0,.4); position:relative; z-index:1; animation:slideUp .5s ease; }
@keyframes slideUp { from{transform:translateY(24px);opacity:0} to{transform:translateY(0);opacity:1} }
.step-indicator { display:flex; gap:0; margin-bottom:32px; }
.step-item { flex:1; text-align:center; position:relative; }
.step-item::before { content:''; position:absolute; top:18px; left:50%; right:-50%; height:2px; background:#e0e7f0; z-index:0; }
.step-item:last-child::before { display:none; }
.step-circle { width:36px; height:36px; border-radius:50%; display:inline-flex; align-items:center; justify-content:center; font-weight:700; font-size:.85rem; position:relative; z-index:1; transition:all .3s; }
.step-circle.done { background:var(--accent); color:#fff; }
.step-circle.active { background:var(--primary); color:#fff; box-shadow:0 0 0 4px rgba(26,58,92,.2); }
.step-circle.pending { background:#e0e7f0; color:#9ab; }
.step-label { font-size:.72rem; font-weight:600; color:#7a8fa6; margin-top:4px; }
.step-label.active-lbl { color:var(--primary); }
.form-label { font-size:.83rem; font-weight:600; color:#3a5a7a; }
.form-control, .form-select { border-radius:10px; border:1.5px solid #d8e0ec; font-size:.9rem; padding:10px 13px; font-family:'Sora',sans-serif; }
.form-control:focus, .form-select:focus { border-color:var(--accent); box-shadow:0 0 0 3px rgba(224,92,26,.12); }
.btn-setup { background:var(--accent); border:none; color:#fff; font-weight:700; padding:12px 28px; border-radius:10px; transition:all .2s; }
.btn-setup:hover { background:#c44d12; transform:translateY(-1px); }
.req-check { display:flex; align-items:center; gap:8px; padding:8px 12px; border-radius:8px; font-size:.85rem; margin-bottom:6px; }
.req-check.ok   { background:#d1f5e3; color:#1a5a3a; }
.req-check.fail { background:#fde8e8; color:#7a1a1a; }
</style>
</head>
<body>
<div class="setup-card">

    <!-- Brand -->
    <div class="text-center mb-4">
        <div style="width:56px;height:56px;background:var(--accent);border-radius:14px;display:grid;place-items:center;font-size:1.8rem;margin:0 auto 12px;box-shadow:0 8px 24px rgba(224,92,26,.35);">🔩</div>
        <h1 style="font-size:1.4rem;font-weight:800;color:var(--primary);">Punch Inventory Setup</h1>
        <p class="text-muted" style="font-size:.85rem;">One-time installation wizard</p>
    </div>

    <!-- Step Indicator -->
    <div class="step-indicator">
        <?php
        $stepLabels = ['Welcome','Database','Admin Account','Complete'];
        $currentDisplayStep = $success ? 4 : $step;
        for ($i = 1; $i <= 4; $i++):
            $cls    = $i < $currentDisplayStep ? 'done' : ($i == $currentDisplayStep ? 'active' : 'pending');
            $lblCls = $i == $currentDisplayStep ? 'active-lbl' : '';
        ?>
        <div class="step-item">
            <div class="step-circle <?= $cls ?>">
                <?= $i < $currentDisplayStep ? '<i class="bi bi-check-lg"></i>' : $i ?>
            </div>
            <div class="step-label <?= $lblCls ?>"><?= $stepLabels[$i-1] ?></div>
        </div>
        <?php endfor; ?>
    </div>

    <!-- Errors -->
    <?php if ($errors): ?>
    <div class="alert alert-danger mb-3" style="border-radius:10px;font-size:.875rem;">
        <?php foreach ($errors as $e): ?>
        <div><i class="bi bi-exclamation-circle me-1"></i><?= htmlspecialchars($e) ?></div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- ══ STEP 1: Welcome & Requirements ══ -->
    <?php if ($step === 1 && !$success): ?>
    <h5 class="fw-700 mb-3" style="color:var(--primary);">System Requirements Check</h5>
    <?php
    $checks = [
        ['PHP >= 7.4',              version_compare(PHP_VERSION, '7.4.0', '>='), 'PHP ' . PHP_VERSION],
        ['PDO Extension',           extension_loaded('pdo'),       extension_loaded('pdo')       ? 'Loaded'         : 'Missing — enable in php.ini'],
        ['PDO MySQL Driver',        extension_loaded('pdo_mysql'), extension_loaded('pdo_mysql') ? 'Loaded'         : 'Missing — enable pdo_mysql'],
        ['config.php writable',     is_writable(__DIR__ . '/config.php') || !file_exists(__DIR__ . '/config.php'), is_writable(__DIR__) ? 'Writable' : 'Not writable — chmod 755'],
        ['Root directory writable', is_writable(__DIR__),          is_writable(__DIR__)          ? 'Writable'       : 'Not writable — chmod 755'],
    ];
    $allOk = true;
    foreach ($checks as [$label, $ok, $detail]):
        if (!$ok) $allOk = false;
    ?>
    <div class="req-check <?= $ok ? 'ok' : 'fail' ?>">
        <i class="bi bi-<?= $ok ? 'check-circle-fill' : 'x-circle-fill' ?>"></i>
        <span class="flex-fill fw-semibold"><?= $label ?></span>
        <span style="font-size:.75rem;opacity:.8;font-family:'JetBrains Mono',monospace;"><?= htmlspecialchars($detail) ?></span>
    </div>
    <?php endforeach; ?>
    <div class="mt-4 d-flex justify-content-end">
        <?php if ($allOk): ?>
        <a href="setup.php?step=2" class="btn btn-setup"><i class="bi bi-arrow-right me-1"></i>Continue</a>
        <?php else: ?>
        <span class="text-danger small me-2 align-self-center">Fix the issues above first.</span>
        <a href="setup.php?step=1" class="btn btn-outline-secondary">Re-check</a>
        <?php endif; ?>
    </div>

    <!-- ══ STEP 2: Database ══ -->
    <?php elseif ($step === 2 && !$success): ?>
    <h5 class="fw-700 mb-1" style="color:var(--primary);">Database Connection</h5>
    <p class="text-muted mb-3" style="font-size:.83rem;">Enter your MySQL credentials. The database will be created automatically if it doesn't exist.</p>
    <form method="POST" action="setup.php?step=2">
        <div class="row g-3">
            <div class="col-8">
                <label class="form-label">Database Host</label>
                <input type="text" name="db_host" class="form-control" value="<?= htmlspecialchars($_POST['db_host'] ?? 'localhost') ?>" required>
            </div>
            <div class="col-4">
                <label class="form-label">Port</label>
                <input type="text" name="db_port" class="form-control" value="<?= htmlspecialchars($_POST['db_port'] ?? '3306') ?>">
            </div>
            <div class="col-6">
                <label class="form-label">Username <span class="text-danger">*</span></label>
                <input type="text" name="db_user" class="form-control" value="<?= htmlspecialchars($_POST['db_user'] ?? 'root') ?>" required autocomplete="off">
            </div>
            <div class="col-6">
                <label class="form-label">Password</label>
                <input type="password" name="db_pass" class="form-control" placeholder="(leave blank if none)" autocomplete="off">
            </div>
            <div class="col-12">
                <label class="form-label">Database Name <span class="text-danger">*</span></label>
                <input type="text" name="db_name" class="form-control" value="<?= htmlspecialchars($_POST['db_name'] ?? 'punch_inventory') ?>" required>
                <div class="form-text">Will be created automatically if it doesn't exist.</div>
            </div>
        </div>
        <div class="d-flex justify-content-between mt-4">
            <a href="setup.php?step=1" class="btn btn-outline-secondary">Back</a>
            <button type="submit" class="btn btn-setup"><i class="bi bi-database me-1"></i>Test & Continue</button>
        </div>
    </form>

    <!-- ══ STEP 3: Admin Account ══ -->
    <?php elseif ($step === 3 && !$success): ?>
    <h5 class="fw-700 mb-1" style="color:var(--primary);">Create Admin Account</h5>
    <p class="text-muted mb-3" style="font-size:.83rem;">This will be your superadmin account. You can add more users inside the system after setup.</p>
    <form method="POST" action="setup.php?step=3">
        <div class="row g-3">
            <div class="col-6">
                <label class="form-label">Username <span class="text-danger">*</span></label>
                <input type="text" name="admin_username" class="form-control" value="<?= htmlspecialchars($_POST['admin_username'] ?? '') ?>" required autocomplete="off">
            </div>
            <div class="col-6">
                <label class="form-label">Full Name</label>
                <input type="text" name="admin_name" class="form-control" value="<?= htmlspecialchars($_POST['admin_name'] ?? '') ?>" placeholder="e.g. Juan dela Cruz">
            </div>
            <div class="col-12">
                <label class="form-label">Email Address</label>
                <input type="email" name="admin_email" class="form-control" value="<?= htmlspecialchars($_POST['admin_email'] ?? '') ?>" placeholder="optional">
            </div>
            <div class="col-6">
                <label class="form-label">Password <span class="text-danger">*</span></label>
                <input type="password" name="admin_password" class="form-control" id="pw1" required minlength="6">
                <div class="form-text">Minimum 6 characters.</div>
            </div>
            <div class="col-6">
                <label class="form-label">Confirm Password <span class="text-danger">*</span></label>
                <input type="password" name="admin_password2" class="form-control" id="pw2" required>
                <div id="pwMsg" class="form-text"></div>
            </div>
        </div>

        <?php if (!empty($_SESSION['setup'])): ?>
        <div class="mt-3 p-3 rounded-3 d-flex gap-2 align-items-center" style="background:#d1f5e3;font-size:.8rem;color:#1a5a3a;">
            <i class="bi bi-check-circle-fill"></i>
            <span>Database connection verified: <strong><?= htmlspecialchars($_SESSION['setup']['dbName']) ?></strong> on <strong><?= htmlspecialchars($_SESSION['setup']['dbHost']) ?></strong></span>
        </div>
        <?php endif; ?>

        <div class="d-flex justify-content-between mt-4">
            <a href="setup.php?step=2" class="btn btn-outline-secondary">Back</a>
            <button type="submit" class="btn btn-setup"><i class="bi bi-person-check me-1"></i>Create & Install</button>
        </div>
    </form>

    <!-- ══ STEP 4: Complete ══ -->
    <?php elseif ($success): ?>
    <div class="text-center py-2">
        <div style="font-size:3.5rem;">🎉</div>
        <h4 class="fw-700 mt-3" style="color:var(--primary);">Installation Complete!</h4>
        <p class="text-muted" style="font-size:.875rem;">Your Punch Inventory System is ready.<br>The setup wizard is now locked for security.</p>
        <div class="p-3 rounded-3 mt-3 mb-4 text-start" style="background:#f4f6fb;font-family:'JetBrains Mono',monospace;font-size:.8rem;">
            <div><span style="color:#7a8fa6;">Status:</span>  <strong style="color:#1a7a4a;">✓ Installed & Configured</strong></div>
            <div class="mt-1"><span style="color:#7a8fa6;">config.php:</span> Updated automatically</div>
            <div class="mt-1"><span style="color:#7a8fa6;">Lock file:</span> installed.lock created</div>
        </div>
        <a href="login.php" class="btn btn-setup w-100" style="font-size:1rem;">
            <i class="bi bi-box-arrow-in-right me-2"></i>Go to Login
        </a>
    </div>
    <?php endif; ?>

</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const pw1 = document.getElementById('pw1');
const pw2 = document.getElementById('pw2');
if (pw1 && pw2) {
    function checkPw() {
        const msg = document.getElementById('pwMsg');
        if (!pw2.value) { msg.textContent = ''; pw2.style.borderColor = ''; return; }
        if (pw1.value === pw2.value) {
            msg.textContent = '✓ Passwords match';
            msg.style.color = '#1a7a4a';
            pw2.style.borderColor = '#1a7a4a';
        } else {
            msg.textContent = '✗ Passwords do not match';
            msg.style.color = '#c0392b';
            pw2.style.borderColor = '#c0392b';
        }
    }
    pw1.addEventListener('input', checkPw);
    pw2.addEventListener('input', checkPw);
}
</script>
</body>
</html>
