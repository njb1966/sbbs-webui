<?php
requireValidated();

$user    = currentUser();
$userId  = $user['user_id'];
$view    = $segments[1] ?? '';
$error   = '';
$success = '';

// ── Compose / Reply ────────────────────────────────
if ($view === 'compose') {
    $pageTitle = 'Compose Mail - ' . SITE_NAME;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        validateCsrf();

        $to      = trim($_POST['to'] ?? '');
        $subject = trim($_POST['subject'] ?? '');
        $body    = trim($_POST['body'] ?? '');

        if ($to === '') {
            $error = 'Recipient is required.';
        } elseif (!preg_match('/^[a-zA-Z0-9_ -]+$/', $to)) {
            $error = 'Invalid recipient handle.';
        } elseif ($subject === '') {
            $error = 'Subject is required.';
        } elseif (mb_strlen($subject) > 140) {
            $error = 'Subject must be 140 characters or fewer.';
        } elseif ($body === '') {
            $error = 'Message body is required.';
        } elseif (mb_strlen($body) > 8000) {
            $error = 'Message body must be 8,000 characters or fewer.';
        } else {
            $result = $api->sendMail($userId, $to, $subject, $body);

            if (!empty($result['success'])) {
                header('Location: /mail?sent=1');
                exit;
            } else {
                $error = $result['error'] ?? 'Failed to send message.';
            }
        }
    }

    $prefillTo      = $_GET['to'] ?? $_POST['to'] ?? '';
    $prefillSubject = $_GET['subject'] ?? $_POST['subject'] ?? '';

    // If replying, prepend Re: if not already present
    if (isset($_GET['reply_to']) && $prefillSubject !== '' && stripos($prefillSubject, 'Re: ') !== 0) {
        $prefillSubject = 'Re: ' . $prefillSubject;
    }

    require __DIR__ . '/../templates/header.php';
?>

<h1>
    <a href="/mail" class="breadcrumb">Mail</a> &raquo; Compose
</h1>

<?php if ($error !== ''): ?>
    <p class="error-msg"><?= e($error) ?></p>
<?php endif; ?>

<form method="POST" action="/mail/compose" class="form-post">
    <?= csrfField() ?>

    <label for="to">To</label>
    <input type="text" id="to" name="to" required maxlength="50"
           value="<?= e($prefillTo) ?>" placeholder="Enter handle...">

    <label for="subject">Subject</label>
    <input type="text" id="subject" name="subject" required maxlength="140"
           value="<?= e($prefillSubject) ?>">

    <label for="body">Message</label>
    <textarea id="body" name="body" required rows="12" maxlength="8000"
              placeholder="Type your message..."><?= e($_POST['body'] ?? '') ?></textarea>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Send Message</button>
        <a href="/mail" class="btn">Cancel</a>
    </div>
</form>

<?php
    require __DIR__ . '/../templates/footer.php';
    return;
}

// ── Read Message ───────────────────────────────────
if ($view === 'read') {
    $msgNumber = isset($segments[2]) ? (int)$segments[2] : 0;

    if ($msgNumber <= 0) {
        $errorTitle   = 'Invalid Message';
        $errorMessage = 'A valid message number is required.';
        http_response_code(400);
        require __DIR__ . '/../templates/error.php';
        return;
    }

    // Handle delete POST
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
        validateCsrf();
        $delResult = $api->deleteMail($userId, $msgNumber);
        if (!empty($delResult['success'])) {
            header('Location: /mail?deleted=1');
            exit;
        }
        $error = $delResult['error'] ?? 'Failed to delete message.';
    }

    $result = $api->readMail($userId, $msgNumber);

    if (empty($result['success'])) {
        $errorTitle   = 'Message Not Found';
        $errorMessage = $result['error'] ?? 'Could not load this message.';
        http_response_code(404);
        require __DIR__ . '/../templates/error.php';
        return;
    }

    $msg       = $result['message'];
    $pageTitle = e($msg['subject']) . ' - Mail - ' . SITE_NAME;

    require __DIR__ . '/../templates/header.php';
?>

<h1>
    <a href="/mail" class="breadcrumb">Mail</a> &raquo; <?= e($msg['subject']) ?>
</h1>

<?php if ($error !== ''): ?>
    <p class="error-msg"><?= e($error) ?></p>
<?php endif; ?>

<div class="mail-message">
    <div class="message-card">
        <div class="message-header">
            <span class="msg-author"><?= e($msg['from']) ?></span>
            <span class="msg-date"><?= formatDate($msg['date']) ?></span>
            <span class="msg-number">#<?= (int)$msg['number'] ?></span>
        </div>
        <div class="message-content">
            <div class="message-body"><?php
                $mailBody = str_replace("\r\n", "\n", $msg['body'] ?? '');
                $mailBody = sanitizeMsgBody($mailBody);
                echo renderCtrlACodes(e($mailBody));
            ?></div>
        </div>
    </div>

    <div class="form-actions" style="margin-top: 1rem;">
        <a href="/mail/compose?to=<?= urlencode($msg['from']) ?>&subject=<?= urlencode($msg['subject']) ?>&reply_to=<?= (int)$msg['number'] ?>" class="btn btn-primary">Reply</a>
        <form method="POST" action="/mail/read/<?= (int)$msg['number'] ?>" style="display:inline;" onsubmit="return confirm('Delete this message?');">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="delete">
            <button type="submit" class="btn btn-danger">Delete</button>
        </form>
        <a href="/mail" class="btn">Back to Inbox</a>
    </div>
</div>

<?php
    require __DIR__ . '/../templates/footer.php';
    return;
}

// ── Inbox (default) ────────────────────────────────
$pageTitle = 'Mail - ' . SITE_NAME;

if (isset($_GET['sent'])) {
    $success = 'Message sent successfully.';
} elseif (isset($_GET['deleted'])) {
    $success = 'Message deleted.';
}

$inbox = $api->getInbox($userId);

require __DIR__ . '/../templates/header.php';
?>

<h1>Mail Inbox</h1>

<?php if ($success !== ''): ?>
    <p class="success-msg"><?= e($success) ?></p>
<?php endif; ?>

<div style="margin-bottom: 1rem;">
    <a href="/mail/compose" class="btn btn-primary">Compose</a>
</div>

<?php if (empty($inbox['success'])): ?>
    <p class="error-msg"><?= e($inbox['error'] ?? 'Failed to load inbox.') ?></p>
<?php elseif (empty($inbox['messages'])): ?>
    <p style="color: #888;">Your inbox is empty.</p>
<?php else: ?>
    <table class="thread-table mail-table">
        <thead>
            <tr>
                <th>From</th>
                <th>Subject</th>
                <th>Date</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($inbox['messages'] as $msg): ?>
                <tr class="<?= empty($msg['read']) ? 'mail-unread' : '' ?>">
                    <td class="mail-from"><?= e($msg['from']) ?></td>
                    <td class="thread-subject">
                        <a href="/mail/read/<?= (int)$msg['number'] ?>"><?= e($msg['subject']) ?></a>
                    </td>
                    <td class="msg-date"><?= formatDate($msg['date']) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php require __DIR__ . '/../templates/footer.php'; ?>
