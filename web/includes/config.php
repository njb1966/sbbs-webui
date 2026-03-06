<?php

// Prevent direct access
if (basename($_SERVER['SCRIPT_FILENAME']) === basename(__FILE__)) {
    http_response_code(403);
    exit;
}

// Load .env file (simple parser, no Composer needed)
function loadEnv(string $path): void
{
    if (!is_readable($path)) {
        return;
    }
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if ($line[0] === '#') {
            continue;
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key   = trim(substr($line, 0, $pos));
        $value = trim(substr($line, $pos + 1));
        if (!array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $value;
        }
    }
}
loadEnv(__DIR__ . '/../.env');

// API configuration
define('API_BASE_URL', 'http://localhost:8080/api');
define('API_KEY',      $_ENV['API_KEY'] ?? 'MISSING_API_KEY');

define('API_AUTH',        API_BASE_URL . '/auth.ssjs');
define('API_AREAS',       API_BASE_URL . '/areas.ssjs');
define('API_THREADS',     API_BASE_URL . '/threads.ssjs');
define('API_THREAD_MSGS', API_BASE_URL . '/thread_msgs.ssjs');
define('API_POST',        API_BASE_URL . '/post.ssjs');
define('API_REGISTER',    API_BASE_URL . '/register.ssjs');
define('API_VERIFY',      API_BASE_URL . '/verify.ssjs');
define('API_PROFILE',     API_BASE_URL . '/profile.ssjs');
define('API_SETTINGS',    API_BASE_URL . '/settings.ssjs');
define('API_AVATARS',     API_BASE_URL . '/avatars.ssjs');
define('API_WHOONLINE',   API_BASE_URL . '/whoonline.ssjs');
define('API_MAIL',        API_BASE_URL . '/mail.ssjs');
define('API_QUOTE',       API_BASE_URL . '/quote.ssjs');
define('API_SEARCH',      API_BASE_URL . '/search.ssjs');

// Validation
define('VALIDATED_LEVEL', 60);

// Email (SendGrid API)
define('SENDGRID_API_KEY', $_ENV['SENDGRID_API_KEY'] ?? '');
define('MAIL_FROM',        $_ENV['MAIL_FROM']        ?? '');
define('MAIL_FROM_NAME',   $_ENV['MAIL_FROM_NAME']   ?? 'BBS');

// Verification
define('VERIFY_BASE_URL', $_ENV['VERIFY_BASE_URL'] ?? 'http://localhost/verify');

// Session
define('SESSION_NAME',     'bbs_session');
define('SESSION_LIFETIME', 7200); // 2 hours

// Timezone
date_default_timezone_set($_ENV['TIMEZONE'] ?? 'UTC');

// Display
define('THREADS_PER_PAGE', 25);
define('MSGS_PER_PAGE',    25);
define('SITE_NAME',        $_ENV['SITE_NAME'] ?? 'My BBS');
