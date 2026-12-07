<?php
declare(strict_types=1);

session_start();

if (empty($_SESSION['user_id']) || strtolower(trim((string)($_SESSION['role'] ?? ''))) !== 'admin') {
    header('Location: login.php', true, 302);
    exit;
}


header('Location: admin_dashboard.php?tab=review-applications', true, 303);
exit;
