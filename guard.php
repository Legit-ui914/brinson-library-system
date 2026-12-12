<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

const SESSION_IDLE_TIMEOUT = 600; // 10 minutes for shared self-service kiosk

function requireLogin(?string $requiredRole = null): void
{
    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        header('Location: index.php');
        exit;
    }

    if (isset($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > SESSION_IDLE_TIMEOUT) {
        $_SESSION = [];
        session_destroy();
        header('Location: index.php?mode=student');
        exit;
    }

    $_SESSION['last_activity'] = time();

    if ($requiredRole !== null && $_SESSION['role'] !== $requiredRole) {
        header('Location: dashboard.php');
        exit;
    }
}