<?php

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/ApiClient.php';

$api = new ApiClient();

// Parse route
$route    = trim($_GET['route'] ?? '', '/');
$segments = $route === '' ? [] : explode('/', $route);
$page     = $segments[0] ?? '';

switch ($page) {
    case '':
        require __DIR__ . '/pages/home.php';
        break;

    case 'area':
        $areaCode = $segments[1] ?? '';
        if ($areaCode === '' || !preg_match('/^[a-zA-Z0-9_&-]+$/', $areaCode)) {
            $errorTitle   = 'Invalid Area';
            $errorMessage = 'The requested message area is not valid.';
            http_response_code(400);
            require __DIR__ . '/templates/error.php';
            break;
        }
        require __DIR__ . '/pages/area.php';
        break;

    case 'thread':
        $areaCode = $segments[1] ?? '';
        $threadId = isset($segments[2]) ? (int)$segments[2] : 0;
        if ($areaCode === '' || !preg_match('/^[a-zA-Z0-9_&-]+$/', $areaCode) || $threadId <= 0) {
            $errorTitle   = 'Invalid Thread';
            $errorMessage = 'The requested thread is not valid.';
            http_response_code(400);
            require __DIR__ . '/templates/error.php';
            break;
        }
        require __DIR__ . '/pages/thread.php';
        break;

    case 'login':
        require __DIR__ . '/pages/login.php';
        break;

    case 'register':
        require __DIR__ . '/pages/register.php';
        break;

    case 'verify':
        require __DIR__ . '/pages/verify.php';
        break;

    case 'logout':
        require __DIR__ . '/pages/logout.php';
        break;

    case 'user':
        $handle = $segments[1] ?? '';
        if ($handle === '' || !preg_match('/^[a-zA-Z0-9_ -]+$/', $handle)) {
            $errorTitle   = 'Invalid User';
            $errorMessage = 'The requested user handle is not valid.';
            http_response_code(400);
            require __DIR__ . '/templates/error.php';
            break;
        }
        require __DIR__ . '/pages/profile.php';
        break;

    case 'settings':
        require __DIR__ . '/pages/settings.php';
        break;

    case 'mail':
        require __DIR__ . '/pages/mail.php';
        break;

    case 'api':
        $apiEndpoint = $segments[1] ?? '';
        if ($apiEndpoint === 'avatars') {
            require __DIR__ . '/pages/api_avatars.php';
        } elseif ($apiEndpoint === 'whoonline') {
            require __DIR__ . '/pages/api_whoonline.php';
        } else {
            $errorTitle   = 'Not Found';
            $errorMessage = 'Unknown API endpoint.';
            http_response_code(404);
            require __DIR__ . '/templates/error.php';
        }
        break;

    case 'search':
        require __DIR__ . '/pages/search.php';
        break;

    case 'post':
        $action = $segments[1] ?? '';
        if (!in_array($action, ['new', 'reply'], true)) {
            $errorTitle   = 'Invalid Action';
            $errorMessage = 'Unknown post action.';
            http_response_code(400);
            require __DIR__ . '/templates/error.php';
            break;
        }
        require __DIR__ . '/pages/post.php';
        break;

    default:
        $errorTitle   = 'Page Not Found';
        $errorMessage = 'The page you requested does not exist.';
        http_response_code(404);
        require __DIR__ . '/templates/error.php';
        break;
}
