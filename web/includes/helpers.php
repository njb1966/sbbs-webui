<?php

if (basename($_SERVER['SCRIPT_FILENAME']) === basename(__FILE__)) {
    http_response_code(403);
    exit;
}

/**
 * HTML-escape a string for safe output.
 */
function e(?string $str): string
{
    return htmlspecialchars($str ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Generate or retrieve the CSRF token for this session.
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Return a hidden input field with the CSRF token.
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

/**
 * Validate the submitted CSRF token. Halts with 403 on failure.
 */
function validateCsrf(): void
{
    $submitted = $_POST['csrf_token'] ?? '';
    if (!is_string($submitted) || $submitted === '' || !hash_equals(csrfToken(), $submitted)) {
        http_response_code(403);
        echo 'Invalid or missing CSRF token.';
        exit;
    }
}

/**
 * Convert Synchronet Ctrl-A attribute codes to HTML spans with color.
 *
 * Ctrl-A (0x01) followed by a code letter:
 *   Lowercase = normal color, Uppercase = high-intensity color
 *   k/K=black, r/R=red, g/G=green, y/Y=yellow, b/B=blue,
 *   m/M=magenta, c/C=cyan, w/W=white
 *   h=toggle high intensity, n/N=reset, 0-7=background color
 *
 * Input should already be HTML-escaped (Ctrl-A bytes are untouched by
 * htmlspecialchars). Returns HTML with <span> color wrappers.
 */
function renderCtrlACodes(string $escaped): string
{
    // Normal-intensity foreground colors (CGA palette)
    $normalFg = [
        'k' => '#000000', 'r' => '#aa0000', 'g' => '#00aa00', 'y' => '#aa5500',
        'b' => '#0000aa', 'm' => '#aa00aa', 'c' => '#00aaaa', 'w' => '#aaaaaa',
    ];
    // High-intensity foreground colors
    $highFg = [
        'k' => '#555555', 'r' => '#ff5555', 'g' => '#55ff55', 'y' => '#ffff55',
        'b' => '#5555ff', 'm' => '#ff55ff', 'c' => '#55ffff', 'w' => '#ffffff',
    ];
    // Background colors (codes 0-7)
    $bgColors = [
        '0' => '#000000', '1' => '#aa0000', '2' => '#00aa00', '3' => '#aa5500',
        '4' => '#0000aa', '5' => '#aa00aa', '6' => '#00aaaa', '7' => '#aaaaaa',
    ];

    $high    = false;
    $fg      = null;
    $bg      = null;
    $open    = false;
    $out     = '';
    $len     = strlen($escaped);
    $i       = 0;

    while ($i < $len) {
        $ch = $escaped[$i];

        if ($ch === "\x01" && $i + 1 < $len) {
            $code = $escaped[$i + 1];
            $i += 2;

            $lower = strtolower($code);

            if ($code === 'n' || $code === 'N') {
                // Reset
                if ($open) { $out .= '</span>'; $open = false; }
                $high = false;
                $fg   = null;
                $bg   = null;
            } elseif ($code === 'h') {
                // Toggle high intensity
                $high = true;
            } elseif ($code === 'i' || $code === 'I') {
                // Blink — skip (no visual equivalent)
            } elseif ($code === 'l' || $code === 'L' || $code === '-') {
                // Clear screen / pause — skip
            } elseif (isset($bgColors[$code])) {
                // Background color
                $bg = $bgColors[$code];
                if ($open) { $out .= '</span>'; }
                $style = $bg !== '#000000' ? "background-color:{$bg};" : '';
                if ($fg !== null) { $style .= "color:{$fg};"; }
                if ($style !== '') {
                    $out .= '<span style="' . $style . '">';
                    $open = true;
                } else {
                    $open = false;
                }
            } elseif (isset($normalFg[$lower])) {
                // Foreground color — uppercase = high, lowercase uses h flag
                if (ctype_upper($code)) {
                    $fg = $highFg[$lower];
                } else {
                    $fg = $high ? $highFg[$lower] : $normalFg[$lower];
                }
                if ($open) { $out .= '</span>'; }
                $style = "color:{$fg};";
                if ($bg !== null && $bg !== '#000000') { $style .= "background-color:{$bg};"; }
                $out .= '<span style="' . $style . '">';
                $open = true;
            }
            // else: unknown code, ignore
            continue;
        }

        $out .= $ch;
        $i++;
    }

    if ($open) {
        $out .= '</span>';
    }

    return $out;
}

/**
 * Clean up non-UTF-8 bytes left by Synchronet's message base.
 * Replaces mangled smart quotes, control characters, and other
 * non-ASCII artifacts with safe ASCII equivalents.
 */
function sanitizeMsgBody(string $str): string
{
    // Strip any bytes that aren't valid UTF-8 (replaces with empty string)
    $str = mb_convert_encoding($str, 'UTF-8', 'UTF-8');

    // Remove remaining C0 control characters (0x00-0x1F) except tab, newline, carriage return
    $str = preg_replace('/[\x00\x02-\x08\x0B\x0C\x0E-\x1F]/', '', $str);

    return $str;
}

/**
 * Strip Synchronet Ctrl-A codes from a string (for subjects, titles, etc.
 * where colored HTML is not appropriate).
 */
function stripCtrlACodes(string $str): string
{
    return preg_replace('/\x01./', '', $str);
}

/**
 * Format a Unix timestamp for display.
 */
function formatDate($timestamp): string
{
    if (!is_numeric($timestamp) || (int)$timestamp <= 0) {
        return 'Unknown';
    }
    return date('M j, Y g:i A', (int)$timestamp);
}

/**
 * Check if a rate limit has been exceeded.
 *
 * @param string $type        Category name (e.g. 'login', 'register') — used as subdirectory
 * @param int    $maxAttempts  Maximum attempts allowed in window
 * @param int    $windowSecs   Time window in seconds
 * @return bool  True if rate limit exceeded (caller should block)
 */
function checkRateLimit(string $type, int $maxAttempts, int $windowSecs): bool
{
    $file = _rateLimitFile($type);
    if (!file_exists($file)) {
        return false;
    }
    $data = json_decode(file_get_contents($file), true);
    if (!is_array($data) || empty($data['attempts'])) {
        return false;
    }
    $cutoff = time() - $windowSecs;
    $recent = array_filter($data['attempts'], fn(int $ts) => $ts >= $cutoff);
    return count($recent) >= $maxAttempts;
}

/**
 * Record a rate-limit attempt for the current IP.
 */
function recordRateLimit(string $type): void
{
    $file = _rateLimitFile($type);
    $dir  = dirname($file);
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    $data = ['attempts' => []];
    if (file_exists($file)) {
        $existing = json_decode(file_get_contents($file), true);
        if (is_array($existing) && !empty($existing['attempts'])) {
            $data['attempts'] = $existing['attempts'];
        }
    }
    $data['attempts'][] = time();
    // Prune entries older than 1 hour to prevent unbounded growth
    $cutoff = time() - 3600;
    $data['attempts'] = array_values(array_filter($data['attempts'], fn(int $ts) => $ts >= $cutoff));
    file_put_contents($file, json_encode($data), LOCK_EX);
}

/**
 * Clear rate-limit attempts for the current IP.
 */
function clearRateLimit(string $type): void
{
    $file = _rateLimitFile($type);
    if (file_exists($file)) {
        unlink($file);
    }
}

/**
 * Get the rate-limit tracking file path for the current IP.
 */
function _rateLimitFile(string $type): string
{
    $ip   = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $hash = hash('sha256', $ip);
    return __DIR__ . '/../data/' . $type . '_attempts/' . $hash . '.json';
}

/**
 * Generate a registration challenge question.
 * Stores the answer in the session and returns the question text.
 */
function generateChallenge(): string
{
    $challenges = [
        // Math
        ['q' => 'What is 3 + 8?', 'a' => '11'],
        ['q' => 'What is 12 - 5?', 'a' => '7'],
        ['q' => 'What is 6 x 3?', 'a' => '18'],
        ['q' => 'What is 20 / 4?', 'a' => '5'],
        ['q' => 'What is 9 + 7?', 'a' => '16'],
        ['q' => 'What is 15 - 9?', 'a' => '6'],
        ['q' => 'What is 4 x 7?', 'a' => '28'],
        ['q' => 'What is 24 / 6?', 'a' => '4'],
        // BBS trivia
        ['q' => 'What does BBS stand for?', 'a' => 'bulletin board system'],
        ['q' => 'Type the word "modem" backwards:', 'a' => 'medom'],
        ['q' => 'Type the word "telnet" backwards:', 'a' => 'tenlet'],
        ['q' => 'What color is a traditional terminal? (one word)', 'a' => 'green'],
        ['q' => 'ANSI art uses how many colors? (number)', 'a' => '16'],
        ['q' => 'What is 2400 / 300?', 'a' => '8'],
        ['q' => 'The @ sign is called "at". True or false?', 'a' => 'true'],
    ];

    $pick = $challenges[random_int(0, count($challenges) - 1)];
    $_SESSION['captcha_answer'] = strtolower(trim($pick['a']));
    return $pick['q'];
}

/**
 * Validate the user's challenge answer against the session.
 */
function validateChallenge(string $answer): bool
{
    $expected = $_SESSION['captcha_answer'] ?? null;
    if ($expected === null) {
        return false;
    }
    return strtolower(trim($answer)) === $expected;
}

/**
 * Generate pagination HTML.
 *
 * @param int    $currentPage  1-based current page number
 * @param int    $totalItems   Total number of items
 * @param int    $perPage      Items per page
 * @param string $baseUrl      URL prefix (page number appended as ?page=N)
 */
function paginationLinks(int $currentPage, int $totalItems, int $perPage, string $baseUrl): string
{
    $totalPages = max(1, (int)ceil($totalItems / $perPage));

    if ($totalPages <= 1) {
        return '';
    }

    $html = '<nav class="pagination">';

    if ($currentPage > 1) {
        $html .= '<a href="' . e($baseUrl) . '?page=' . ($currentPage - 1) . '" class="page-link">&laquo; Prev</a> ';
    }

    // Show a window of pages around current
    $start = max(1, $currentPage - 3);
    $end   = min($totalPages, $currentPage + 3);

    if ($start > 1) {
        $html .= '<a href="' . e($baseUrl) . '?page=1" class="page-link">1</a> ';
        if ($start > 2) {
            $html .= '<span class="page-ellipsis">&hellip;</span> ';
        }
    }

    for ($i = $start; $i <= $end; $i++) {
        if ($i === $currentPage) {
            $html .= '<span class="page-link current">' . $i . '</span> ';
        } else {
            $html .= '<a href="' . e($baseUrl) . '?page=' . $i . '" class="page-link">' . $i . '</a> ';
        }
    }

    if ($end < $totalPages) {
        if ($end < $totalPages - 1) {
            $html .= '<span class="page-ellipsis">&hellip;</span> ';
        }
        $html .= '<a href="' . e($baseUrl) . '?page=' . $totalPages . '" class="page-link">' . $totalPages . '</a> ';
    }

    if ($currentPage < $totalPages) {
        $html .= '<a href="' . e($baseUrl) . '?page=' . ($currentPage + 1) . '" class="page-link">Next &raquo;</a>';
    }

    $html .= '</nav>';
    return $html;
}
