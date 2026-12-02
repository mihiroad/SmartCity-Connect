<?php

require_once __DIR__ . '/../config/config.php';

// ========================================
// INVALIDATE SESSION
// ========================================

function invalidateSession()
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {

        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();

    header("Location: " . BASE_URL . "login.php");
    exit;
}


// ========================================
// REQUIRE LOGIN
// ========================================

function requireLogin()
{
    global $pdo;

    if (empty($_SESSION['user_id'])) {

        header("Location: " . BASE_URL . "login.php");
        exit;
    }

    try {

        $stmt = $pdo->prepare("
            SELECT
                user_id,
                name,
                email,
                role,
                status
            FROM users
            WHERE user_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            (int) $_SESSION['user_id']
        ]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // Check whether account exists
        if (!$user) {
            invalidateSession();
        }

        // Check blocked account
        if ($user['status'] !== 'active') {
            invalidateSession();
        }

        // Check valid role
        $allowedRoles = [
            'citizen',
            'officer',
            'admin'
        ];

        if (!in_array($user['role'], $allowedRoles, true)) {
            invalidateSession();
        }

        // Check whether account role has changed
        if (
            !isset($_SESSION['role']) ||
            $_SESSION['role'] !== $user['role']
        ) {
            invalidateSession();
        }

        // Refresh session information
        $_SESSION['user_id'] = (int) $user['user_id'];
        $_SESSION['name'] = $user['name'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['role'] = $user['role'];

    } catch (PDOException $e) {

        error_log(
            "Authentication Error: " . $e->getMessage()
        );

        http_response_code(503);

        exit("Unable to verify your account. Please try again later.");
    }
}


// ========================================
// REQUIRE ROLE
// ========================================

function requireRole($role)
{
    requireLogin();

    if ($_SESSION['role'] !== $role) {

        header(
            "Location: " . BASE_URL . "unauthorized.php"
        );

        exit;
    }
}


// ========================================
// REDIRECT BY ROLE
// ========================================

function redirectByRole($role)
{
    switch ($role) {

        case 'citizen':

            header(
                "Location: " . BASE_URL . "citizen/dashboard.php"
            );

            break;

        case 'officer':

            header(
                "Location: " . BASE_URL . "officer/dashboard.php"
            );

            break;

        case 'admin':

            header(
                "Location: " . BASE_URL . "admin/dashboard.php"
            );

            break;

        default:

            header(
                "Location: " . BASE_URL . "login.php"
            );

            break;
    }

    exit;
}