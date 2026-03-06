<?php
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$offset      = ($currentPage - 1) * THREADS_PER_PAGE;

$result = $api->getThreads($areaCode, $offset, THREADS_PER_PAGE);

$pageTitle = e($areaCode) . ' - Threads - ' . SITE_NAME;
require __DIR__ . '/../templates/header.php';
?>

<h1>
    <a href="/" class="breadcrumb">Areas</a> &raquo;
    <?= e($areaCode) ?>
</h1>

<?php if (isValidated()): ?>
    <a href="/post/new?sub=<?= urlencode($areaCode) ?>" class="btn btn-primary">+ New Thread</a>
<?php endif; ?>

<?php if (empty($result['success'])): ?>
    <p class="error-msg">Unable to load threads: <?= e($result['error'] ?? 'Unknown error') ?></p>
<?php elseif (empty($result['threads'])): ?>
    <p>No threads in this area yet.</p>
<?php else: ?>
    <table class="thread-table">
        <thead>
            <tr>
                <th>Subject</th>
                <th>Author</th>
                <th class="num-col">Replies</th>
                <th>Last Activity</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($result['threads'] as $thread): ?>
                <tr>
                    <td class="thread-subject">
                        <a href="/thread/<?= e($areaCode) ?>/<?= (int)($thread['thread_id'] ?? 0) ?>">
                            <?= e($thread['subject'] ?? '(No Subject)') ?>
                        </a>
                    </td>
                    <td><?= e($thread['from'] ?? 'Unknown') ?></td>
                    <td class="num-col"><?= (int)($thread['reply_count'] ?? 0) ?></td>
                    <td><?= formatDate($thread['last_date'] ?? 0) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?= paginationLinks($currentPage, (int)($result['total'] ?? 0), THREADS_PER_PAGE, '/area/' . urlencode($areaCode)) ?>
<?php endif; ?>

<?php require __DIR__ . '/../templates/footer.php'; ?>
