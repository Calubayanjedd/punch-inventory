<?php
// ============================================
// includes/auth.php - Session & Auth Helpers
// ============================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function isLoggedIn() {
    return isset($_SESSION['admin_id']) && !empty($_SESSION['admin_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ' . getBaseUrl() . '/login.php');
        exit;
    }
}

function getCurrentAdmin() {
    if (!isLoggedIn()) return null;
    return [
        'id'        => $_SESSION['admin_id'],
        'username'  => $_SESSION['admin_username'],
        'full_name' => $_SESSION['admin_full_name'],
        'role'      => $_SESSION['admin_role'] ?? 'admin',
    ];
}

function isSuperAdmin() {
    return ($_SESSION['admin_role'] ?? '') === 'superadmin';
}

function isAdminOrAbove() {
    return in_array($_SESSION['admin_role'] ?? '', ['superadmin','admin']);
}

function requireSuperAdmin() {
    requireLogin();
    if (!isSuperAdmin()) {
        setFlash('danger', 'Access denied. Superadmin privileges required.');
        redirect(getBaseUrl() . '/pages/dashboard.php');
    }
}

function getBaseUrl() {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host     = $_SERVER['HTTP_HOST'];
    $script   = dirname($_SERVER['SCRIPT_NAME']);
    $base     = rtrim($script, '/');
    $base     = preg_replace('#/pages$#', '', $base);
    return $protocol . '://' . $host . $base;
}

function logout() {
    session_unset();
    session_destroy();
    header('Location: ' . getBaseUrl() . '/login.php');
    exit;
}

function getMovementStatus($lastTransactionDate) {
    if (!$lastTransactionDate) return 'non-moving';
    $days = (int) floor((time() - strtotime($lastTransactionDate)) / 86400);
    if ($days <= MOVING_DAYS)      return 'moving';
    if ($days <= SLOW_MOVING_DAYS) return 'slow-moving';
    return 'non-moving';
}

function getMovementBadge($status) {
    switch ($status) {
        case 'moving':      return '<span class="badge bg-success"><i class="bi bi-arrow-up-circle-fill me-1"></i>Moving</span>';
        case 'slow-moving': return '<span class="badge bg-warning text-dark"><i class="bi bi-dash-circle-fill me-1"></i>Slow Moving</span>';
        default:            return '<span class="badge bg-danger"><i class="bi bi-x-circle-fill me-1"></i>Non-Moving</span>';
    }
}

function getRoleBadge($role) {
    return match($role) {
        'superadmin' => '<span class="badge" style="background:#1a3a5c;"><i class="bi bi-shield-fill me-1"></i>Superadmin</span>',
        'admin'      => '<span class="badge bg-primary"><i class="bi bi-person-badge me-1"></i>Admin</span>',
        'staff'      => '<span class="badge bg-secondary"><i class="bi bi-person me-1"></i>Staff</span>',
        default      => '<span class="badge bg-light text-dark">' . htmlspecialchars($role) . '</span>',
    };
}

function formatNumber($n) {
    return number_format($n, 0);
}

function formatMoney($n) {
    return '₱' . number_format($n, 2);
}

function sanitize($v) {
    return htmlspecialchars(trim($v), ENT_QUOTES, 'UTF-8');
}

function redirect($url) {
    header('Location: ' . $url);
    exit;
}

function setFlash($type, $message) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function renderFlash() {
    $flash = getFlash();
    if (!$flash) return '';
    $icon = $flash['type'] === 'success' ? 'check-circle-fill' : 'exclamation-triangle-fill';
    return '<div class="alert alert-' . $flash['type'] . ' alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
        <i class="bi bi-' . $icon . '"></i>
        <span>' . sanitize($flash['message']) . '</span>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>';
}
