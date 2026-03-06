<?php
requireValidated();

$sub       = $_GET['sub'] ?? $_POST['sub'] ?? '';
$threadId  = isset($_GET['thread_id']) ? (int)$_GET['thread_id'] : (isset($_POST['thread_id']) ? (int)$_POST['thread_id'] : 0);
$isReply   = ($action === 'reply');
$error     = '';

// Validate sub-board code
if ($sub === '' || !preg_match('/^[a-zA-Z0-9_&-]+$/', $sub)) {
    $errorTitle   = 'Invalid Sub-Board';
    $errorMessage = 'A valid sub-board code is required.';
    http_response_code(400);
    require __DIR__ . '/../templates/error.php';
    return;
}

if ($isReply && $threadId <= 0) {
    $errorTitle   = 'Invalid Thread';
    $errorMessage = 'A valid thread ID is required for replies.';
    http_response_code(400);
    require __DIR__ . '/../templates/error.php';
    return;
}

// Default subject for replies
$defaultSubject = $_GET['subject'] ?? '';
if ($isReply && $defaultSubject === '') {
    $defaultSubject = 'Re: ';
}

// Fetch quoted message if reply_to is specified
$defaultBody = '';
$replyTo = isset($_GET['reply_to']) ? (int)$_GET['reply_to'] : 0;
if ($isReply && $replyTo > 0 && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $quoteResult = $api->getMessageForQuote($sub, $replyTo);
    if (!empty($quoteResult['success'])) {
        $quoteBody = stripCtrlACodes($quoteResult['body'] ?? '');
        $quoteBody = str_replace("\r\n", "\n", $quoteBody);
        // Truncate to 2000 chars to leave room for reply
        if (mb_strlen($quoteBody) > 2000) {
            $quoteBody = mb_substr($quoteBody, 0, 2000) . "\n[...]";
        }
        $quotedLines = explode("\n", $quoteBody);
        $quotedText  = '';
        foreach ($quotedLines as $line) {
            $quotedText .= '> ' . $line . "\n";
        }
        $quoteDate   = date('M j, Y', $quoteResult['date'] ?? 0);
        $quoteAuthor = $quoteResult['from'] ?? 'Unknown';
        $defaultBody = "On {$quoteDate}, {$quoteAuthor} wrote:\n{$quotedText}\n";
    }
}

$pageTitle = ($isReply ? 'Reply' : 'New Thread') . ' - ' . SITE_NAME;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();

    $subject = trim($_POST['subject'] ?? '');
    $body    = trim($_POST['body'] ?? '');

    // Validation
    if ($subject === '') {
        $error = 'Subject is required.';
    } elseif (mb_strlen($subject) > 70) {
        $error = 'Subject must be 70 characters or fewer.';
    } elseif ($body === '') {
        $error = 'Message body is required.';
    } elseif (mb_strlen($body) > 8192) {
        $error = 'Message body must be 8,192 characters or fewer.';
    } else {
        $user   = currentUser();
        $result = $api->postMessage(
            $sub,
            $user['user_id'],
            $subject,
            $body,
            $isReply && $threadId > 0 ? $threadId : null
        );

        if (!empty($result['success'])) {
            if ($isReply) {
                header('Location: /thread/' . urlencode($sub) . '/' . $threadId);
            } else {
                header('Location: /area/' . urlencode($sub));
            }
            exit;
        } else {
            $error = $result['error'] ?? 'Failed to post message.';
        }
    }
}

require __DIR__ . '/../templates/header.php';
?>

<h1>
    <a href="/" class="breadcrumb">Areas</a> &raquo;
    <a href="/area/<?= e($sub) ?>" class="breadcrumb"><?= e($sub) ?></a> &raquo;
    <?= $isReply ? 'Reply' : 'New Thread' ?>
</h1>

<?php if ($error !== ''): ?>
    <p class="error-msg"><?= e($error) ?></p>
<?php endif; ?>

<form method="POST" action="/post/<?= $isReply ? 'reply' : 'new' ?>" class="form-post">
    <?= csrfField() ?>
    <input type="hidden" name="sub" value="<?= e($sub) ?>">
    <?php if ($isReply): ?>
        <input type="hidden" name="thread_id" value="<?= $threadId ?>">
    <?php endif; ?>

    <label for="subject">Subject</label>
    <input type="text" id="subject" name="subject" required maxlength="70"
           value="<?= e($_POST['subject'] ?? $defaultSubject) ?>">

    <label for="body">Message</label>
    <textarea id="body" name="body" required rows="12" maxlength="8192"
              placeholder="Type your message..."><?= e($_POST['body'] ?? $defaultBody) ?></textarea>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary"><?= $isReply ? 'Post Reply' : 'Create Thread' ?></button>
        <a href="/area/<?= e($sub) ?>" class="btn">Cancel</a>
    </div>
</form>

<?php require __DIR__ . '/../templates/footer.php'; ?>
