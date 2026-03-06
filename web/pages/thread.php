<?php
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$offset      = ($currentPage - 1) * MSGS_PER_PAGE;

$result = $api->getThreadMessages($areaCode, $threadId, $offset, MSGS_PER_PAGE);

$threadSubject = 'Thread #' . $threadId;
if (!empty($result['messages'][0]['subject'])) {
    $threadSubject = stripCtrlACodes($result['messages'][0]['subject']);
}

$pageTitle = e($threadSubject) . ' - ' . SITE_NAME;
require __DIR__ . '/../templates/header.php';
?>

<h1>
    <a href="/" class="breadcrumb">Areas</a> &raquo;
    <a href="/area/<?= e($areaCode) ?>" class="breadcrumb"><?= e($areaCode) ?></a> &raquo;
    <?= e($threadSubject) ?>
</h1>

<?php if (empty($result['success'])): ?>
    <p class="error-msg">Unable to load messages: <?= e($result['error'] ?? 'Unknown error') ?></p>
<?php elseif (empty($result['messages'])): ?>
    <p>No messages found in this thread.</p>
<?php else: ?>
    <div class="message-list">
        <?php foreach ($result['messages'] as $i => $msg): ?>
            <article class="message-card" id="msg-<?= (int)($msg['number'] ?? $i) ?>">
                <div class="message-header">
                    <span class="msg-author"><a href="/user/<?= e($msg['from'] ?? 'Unknown') ?>"><?= e($msg['from'] ?? 'Unknown') ?></a></span>
                    <span class="msg-date"><?= formatDate($msg['date'] ?? 0) ?></span>
                    <span class="msg-number">#<?= (int)($msg['number'] ?? $i + 1) ?></span>
                    <?php if (isValidated()): ?>
                        <a href="/post/reply?sub=<?= urlencode($areaCode) ?>&thread_id=<?= $threadId ?>&reply_to=<?= (int)($msg['number'] ?? 0) ?>&subject=<?= urlencode('Re: ' . preg_replace('/^(Re:\s*)+/i', '', $threadSubject)) ?>" class="msg-reply-link">Quote</a>
                    <?php endif; ?>
                </div>
                <div class="message-content">
                    <div class="msg-avatar" <?php if (!empty($msg['avatar'])): ?>data-avatar="<?= e($msg['avatar']) ?>"<?php endif; ?>></div>
                    <div class="message-body"><?php
                        $body = $msg['body'] ?? '';
                        $body = str_replace("\r\n", "\n", $body);
                        $body = sanitizeMsgBody($body);
                        echo renderCtrlACodes(e($body));
                    ?></div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>

    <?= paginationLinks($currentPage, (int)($result['total'] ?? 0), MSGS_PER_PAGE, '/thread/' . urlencode($areaCode) . '/' . $threadId) ?>

    <?php if (isValidated()): ?>
        <a href="/post/reply?sub=<?= urlencode($areaCode) ?>&thread_id=<?= $threadId ?>&subject=<?= urlencode('Re: ' . $threadSubject) ?>" class="btn btn-primary">Reply to Thread</a>
    <?php endif; ?>
<?php endif; ?>

<script src="/assets/js/avatar.js"></script>
<script>
    (function () {
        var avatars = document.querySelectorAll('.msg-avatar');
        for (var i = 0; i < avatars.length; i++) {
            var el = avatars[i];
            if (el.dataset.avatar) {
                AvatarRenderer.render(el.dataset.avatar, el);
            } else {
                el.classList.add('msg-avatar-blank');
            }
        }
    })();
</script>

<?php require __DIR__ . '/../templates/footer.php'; ?>
