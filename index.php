<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth.php';
if (isLoggedIn()) {
    redirect(getBaseUrl() . '/pages/dashboard.php');
} else {
    redirect(getBaseUrl() . '/login.php');
}
