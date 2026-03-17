<?php
// includes/header.php
if (!defined('PAGE_TITLE')) define('PAGE_TITLE', APP_NAME);
$admin = getCurrentAdmin();
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= sanitize(PAGE_TITLE) ?> — <?= APP_NAME ?></title>
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🔩</text></svg>">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<style>
:root {
    --primary:     #1a3a5c;
    --primary-light:#e8f0f9;
    --accent:      #e05c1a;
    --accent-light:#fdf0e8;
    --success:     #1a7a4a;
    --warning:     #b87000;
    --danger:      #c0392b;
    --sidebar-w:   260px;
    --sidebar-bg:  #0f2035;
    --sidebar-hover: #1a3a5c;
    --topbar-h:    62px;
    --body-bg:     #f4f6fb;
    --card-radius: 12px;
    --font-main:   'Sora', sans-serif;
    --font-mono:   'JetBrains Mono', monospace;
}
*, *::before, *::after { box-sizing: border-box; }
body { font-family: var(--font-main); background: var(--body-bg); color: #1c2b3a; }

/* ── Sidebar ── */
.sidebar {
    position: fixed; top: 0; left: 0;
    width: var(--sidebar-w); height: 100vh;
    background: var(--sidebar-bg);
    display: flex; flex-direction: column;
    z-index: 1040; transition: transform .3s ease;
    overflow-y: auto;
}
.sidebar-brand {
    padding: 20px 20px 16px;
    border-bottom: 1px solid rgba(255,255,255,.08);
    display: flex; align-items: center; gap: 12px;
}
.sidebar-brand .brand-icon {
    width: 40px; height: 40px; background: var(--accent);
    border-radius: 10px; display: grid; place-items: center; font-size: 20px; flex-shrink: 0;
}
.sidebar-brand .brand-text { color: #fff; font-weight: 700; font-size: .95rem; line-height: 1.25; }
.sidebar-brand .brand-sub  { color: rgba(255,255,255,.45); font-size: .72rem; }

.sidebar-section { padding: 18px 12px 4px; }
.sidebar-section-label {
    font-size: .68rem; font-weight: 600; letter-spacing: .12em;
    text-transform: uppercase; color: rgba(255,255,255,.3);
    padding: 0 8px; margin-bottom: 4px;
}
.nav-link-item {
    display: flex; align-items: center; gap: 10px;
    padding: 10px 12px; border-radius: 8px; color: rgba(255,255,255,.65);
    text-decoration: none; font-size: .875rem; font-weight: 500;
    transition: all .2s; margin-bottom: 2px;
}
.nav-link-item:hover  { background: var(--sidebar-hover); color: #fff; }
.nav-link-item.active { background: var(--accent); color: #fff; }
.nav-link-item i { font-size: 1.05rem; width: 20px; text-align: center; }
.sidebar-footer {
    margin-top: auto; padding: 14px 16px;
    border-top: 1px solid rgba(255,255,255,.08);
}

/* ── Topbar ── */
.topbar {
    position: fixed; top: 0; left: var(--sidebar-w); right: 0;
    height: var(--topbar-h); background: #fff;
    border-bottom: 1px solid #e4e9f0;
    display: flex; align-items: center; justify-content: space-between;
    padding: 0 24px; z-index: 1030;
    box-shadow: 0 1px 4px rgba(0,0,0,.05);
}
.topbar-title { font-size: 1.05rem; font-weight: 700; color: var(--primary); }
.topbar-title small { font-size: .75rem; font-weight: 400; color: #7a8fa6; display: block; }

/* ── Main content ── */
.main-content {
    margin-left: var(--sidebar-w);
    padding-top: calc(var(--topbar-h) + 24px);
    padding-left: 24px; padding-right: 24px; padding-bottom: 32px;
    min-height: 100vh;
}

/* ── Cards ── */
.card { border: none; border-radius: var(--card-radius); box-shadow: 0 2px 8px rgba(0,0,0,.06); }
.card-header { background: transparent; border-bottom: 1px solid #edf0f7; font-weight: 600; }

/* ── Stat cards ── */
.stat-card { padding: 20px; border-radius: var(--card-radius); }
.stat-icon { width: 48px; height: 48px; border-radius: 12px; display: grid; place-items: center; font-size: 1.4rem; }
.stat-value { font-size: 2rem; font-weight: 700; line-height: 1; }
.stat-label { font-size: .8rem; color: #7a8fa6; margin-top: 2px; }
.stat-change { font-size: .78rem; font-weight: 600; }

/* ── Tables ── */
.table-custom th { background: #f4f6fb; font-size: .78rem; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; color: #5a7a9a; border-bottom: 2px solid #e4e9f0 !important; }
.table-custom td { font-size: .875rem; vertical-align: middle; border-color: #f0f3f9; }
.table-custom tbody tr:hover { background: #fafcff; }

/* ── Badges ── */
.badge { font-size: .75rem; font-weight: 600; padding: 5px 10px; border-radius: 6px; }

/* ── Buttons ── */
.btn-primary   { background: var(--primary); border-color: var(--primary); }
.btn-primary:hover { background: #224e7a; border-color: #224e7a; }
.btn-accent    { background: var(--accent); border-color: var(--accent); color: #fff; }
.btn-accent:hover { background: #c44d12; border-color: #c44d12; color: #fff; }
.btn-sm        { font-size: .78rem; }

/* ── Forms ── */
.form-label    { font-size: .83rem; font-weight: 600; color: #3a5a7a; }
.form-control, .form-select { font-size: .875rem; border-radius: 8px; border: 1.5px solid #d8e0ec; }
.form-control:focus, .form-select:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(26,58,92,.1); }

/* ── Code ── */
code { font-family: var(--font-mono); font-size: .82rem; background: #edf2fa; padding: 2px 6px; border-radius: 4px; color: var(--primary); }

/* ── Movement status colors ── */
.bg-moving     { background: #d1f5e3; }
.bg-slow       { background: #fff3cd; }
.bg-nonmoving  { background: #fde8e8; }

/* ── Mobile ── */
@media (max-width: 991px) {
    .sidebar { transform: translateX(-100%); }
    .sidebar.open { transform: translateX(0); }
    .main-content { margin-left: 0; }
    .topbar { left: 0; }
}
</style>
</head>
<body>

<!-- Sidebar -->
<nav class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <div class="brand-icon">🔩</div>
        <div>
            <div class="brand-text">Punch Inventory</div>
            <div class="brand-sub">Management System</div>
        </div>
    </div>

    <div class="sidebar-section">
        <div class="sidebar-section-label">Main</div>
        <a href="<?= getBaseUrl() ?>/pages/dashboard.php" class="nav-link-item <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>
    </div>

    <div class="sidebar-section">
        <div class="sidebar-section-label">Inventory</div>
        <a href="<?= getBaseUrl() ?>/pages/items.php" class="nav-link-item <?= $currentPage === 'items.php' ? 'active' : '' ?>">
            <i class="bi bi-box-seam"></i> All Items
        </a>
        <a href="<?= getBaseUrl() ?>/pages/movement.php?status=moving" class="nav-link-item <?= ($currentPage === 'movement.php' && ($_GET['status'] ?? '') === 'moving') ? 'active' : '' ?>">
            <i class="bi bi-arrow-up-circle"></i> Moving Items
        </a>
        <a href="<?= getBaseUrl() ?>/pages/movement.php?status=slow-moving" class="nav-link-item <?= ($currentPage === 'movement.php' && ($_GET['status'] ?? '') === 'slow-moving') ? 'active' : '' ?>">
            <i class="bi bi-dash-circle"></i> Slow Moving Items
        </a>
        <a href="<?= getBaseUrl() ?>/pages/movement.php?status=non-moving" class="nav-link-item <?= ($currentPage === 'movement.php' && ($_GET['status'] ?? '') === 'non-moving') ? 'active' : '' ?>">
            <i class="bi bi-x-circle"></i> Non-Moving Items
        </a>
    </div>

    <div class="sidebar-section">
        <div class="sidebar-section-label">Operations</div>
        <a href="<?= getBaseUrl() ?>/pages/transactions.php" class="nav-link-item <?= $currentPage === 'transactions.php' ? 'active' : '' ?>">
            <i class="bi bi-arrow-left-right"></i> Transactions
        </a>
        <a href="<?= getBaseUrl() ?>/pages/deliveries.php" class="nav-link-item <?= $currentPage === 'deliveries.php' ? 'active' : '' ?>">
            <i class="bi bi-truck"></i> Deliveries
        </a>
    </div>

    <div class="sidebar-section">
        <div class="sidebar-section-label">Reports</div>
        <a href="<?= getBaseUrl() ?>/pages/reports.php" class="nav-link-item <?= $currentPage === 'reports.php' ? 'active' : '' ?>">
            <i class="bi bi-bar-chart-line"></i> Reports
        </a>
    </div>

    <div class="sidebar-section">
        <div class="sidebar-section-label">Account</div>
        <a href="<?= getBaseUrl() ?>/pages/profile.php" class="nav-link-item <?= $currentPage === 'profile.php' ? 'active' : '' ?>">
            <i class="bi bi-person-circle"></i> My Profile
        </a>
        <?php if (isSuperAdmin()): ?>
        <a href="<?= getBaseUrl() ?>/pages/users.php" class="nav-link-item <?= $currentPage === 'users.php' ? 'active' : '' ?>">
            <i class="bi bi-people"></i> User Management
        </a>
        <?php endif; ?>
    </div>

    <div class="sidebar-footer">
        <div class="d-flex align-items-center gap-2 mb-2">
            <div style="width:34px;height:34px;background:var(--accent);border-radius:50%;display:grid;place-items:center;color:#fff;font-weight:700;font-size:.9rem;">
                <?= strtoupper(substr($admin['full_name'] ?? $admin['username'], 0, 1)) ?>
            </div>
            <div>
                <div style="color:#fff;font-size:.82rem;font-weight:600;"><?= sanitize($admin['full_name'] ?? '') ?></div>
                <div style="color:rgba(255,255,255,.4);font-size:.72rem;">Administrator</div>
            </div>
        </div>
        <a href="<?= getBaseUrl() ?>/logout.php" class="nav-link-item" style="color:rgba(255,100,100,.8);">
            <i class="bi bi-box-arrow-right"></i> Logout
        </a>
    </div>
</nav>

<!-- Topbar -->
<div class="topbar">
    <div class="d-flex align-items-center gap-3">
        <button class="btn btn-sm btn-outline-secondary d-lg-none border-0" onclick="document.getElementById('sidebar').classList.toggle('open')">
            <i class="bi bi-list fs-5"></i>
        </button>
        <div class="topbar-title">
            <?= sanitize(PAGE_TITLE) ?>
            <small><?= date('l, F j, Y') ?></small>
        </div>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="<?= getBaseUrl() ?>/pages/items.php?action=add" class="btn btn-sm btn-accent">
            <i class="bi bi-plus-lg me-1"></i>Add Item
        </a>
        <a href="<?= getBaseUrl() ?>/pages/transactions.php?action=add" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-arrow-left-right me-1"></i>New Transaction
        </a>
    </div>
</div>

<!-- Main content wrapper -->
<div class="main-content">
<?php
