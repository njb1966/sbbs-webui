<?php

if (basename($_SERVER['SCRIPT_FILENAME']) === basename(__FILE__)) {
    http_response_code(403);
    exit;
}

if (session_status() === PHP_SESSION_NONE) {
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']),
        'httponly'  => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

function isLoggedIn(): bool
{
    return !empty($_SESSION['user_id']) && !empty($_SESSION['handle']);
}

function currentUser(): ?array
{
    if (!isLoggedIn()) {
        return null;
    }
    return [
        'user_id' => $_SESSION['user_id'],
        'handle'  => $_SESSION['handle'],
        'level'   => $_SESSION['level'] ?? 0,
    ];
}

function isValidated(): bool
{
    return isLoggedIn() && ($_SESSION['level'] ?? 0) >= VALIDATED_LEVEL;
}

function requireLogin(): void
{
    if (!isLoggedIn()) {
        $return = $_SERVER['REQUEST_URI'] ?? '/';
        header('Location: /login?return=' . urlencode($return));
        exit;
    }
}

function requireValidated(): void
{
    requireLogin();
    if (!isValidated()) {
        http_response_code(403);
        $errorTitle   = 'Account Not Verified';
        $errorMessage = 'You must verify your email before you can post. Check your inbox for a verification link.';
        require __DIR__ . '/../templates/error.php';
        exit;
    }
}

// ── Web Session Tracking ──────────────────────────

define('WEB_SESSIONS_DIR', __DIR__ . '/../data/web_sessions');
define('WEB_SESSION_TTL', 300); // 5 minutes

/**
 * Write a session file for logged-in web users so they appear in Who's Online.
 * Called automatically on every page load.
 */
function trackWebSession(): void
{
    if (!isLoggedIn()) {
        removeWebSession();
        return;
    }

    if (!is_dir(WEB_SESSIONS_DIR)) {
        mkdir(WEB_SESSIONS_DIR, 0755, true);
    }

    $route = trim($_GET['route'] ?? '', '/');
    $action = 'Browsing';
    if ($route === '' || $route === false) {
        $action = 'Viewing areas';
    } elseif (str_starts_with($route, 'area/')) {
        $action = 'Viewing threads';
    } elseif (str_starts_with($route, 'thread/')) {
        $action = 'Reading messages';
    } elseif (str_starts_with($route, 'post/')) {
        $action = 'Posting';
    } elseif ($route === 'settings') {
        $action = 'Settings';
    } elseif (str_starts_with($route, 'user/')) {
        $action = 'Viewing profile';
    } elseif (str_starts_with($route, 'mail')) {
        $action = 'Reading mail';
    }

    $data = [
        'handle'    => $_SESSION['handle'],
        'user_id'   => $_SESSION['user_id'],
        'action'    => $action,
        'timestamp' => time(),
    ];

    $file = WEB_SESSIONS_DIR . '/' . session_id() . '.json';
    file_put_contents($file, json_encode($data), LOCK_EX);
}

/**
 * Remove web session file (on logout or if not logged in).
 */
function removeWebSession(): void
{
    $file = WEB_SESSIONS_DIR . '/' . session_id() . '.json';
    if (file_exists($file)) {
        unlink($file);
    }
}

/**
 * Read all active web sessions (within TTL).
 * Deduplicates by handle — keeps the most recent session per user.
 */
function getActiveWebSessions(): array
{
    if (!is_dir(WEB_SESSIONS_DIR)) {
        return [];
    }

    $cutoff  = time() - WEB_SESSION_TTL;
    $byUser  = [];
    $files   = glob(WEB_SESSIONS_DIR . '/*.json');

    if ($files === false) {
        return [];
    }

    foreach ($files as $file) {
        $raw = file_get_contents($file);
        if ($raw === false) {
            continue;
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['handle']) || empty($data['timestamp'])) {
            continue;
        }

        // Remove stale session files
        if ($data['timestamp'] < $cutoff) {
            unlink($file);
            continue;
        }

        $handle = $data['handle'];
        // Keep the most recent session per user
        if (!isset($byUser[$handle]) || $data['timestamp'] > $byUser[$handle]['timestamp']) {
            $byUser[$handle] = $data;
        }
    }

    $result = [];
    foreach ($byUser as $entry) {
        $result[] = [
            'user'   => $entry['handle'],
            'action' => $entry['action'],
        ];
    }

    return $result;
}

// Track on every page load (but not on API proxy calls)
if (php_sapi_name() !== 'cli') {
    $currentRoute = trim($_GET['route'] ?? '', '/');
    if (!str_starts_with($currentRoute, 'api/')) {
        trackWebSession();
    }
}
