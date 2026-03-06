<?php
$query      = trim($_GET['q'] ?? '');
$searchType = ($_GET['type'] ?? 'subject') === 'all' ? 'all' : 'subject';
$results    = null;
$error      = '';

if ($query !== '') {
    if (mb_strlen($query) < 2) {
        $error = 'Search query must be at least 2 characters.';
    } else {
        $results = $api->search($query, $searchType);
        if (empty($results['success'])) {
            $error = $results['error'] ?? 'Search failed.';
            $results = null;
        }
    }
}

$pageTitle = 'Search - ' . SITE_NAME;
require __DIR__ . '/../templates/header.php';
?>

<h1>Search Messages</h1>

<form method="GET" action="/search" class="form-search">
    <div class="search-row">
        <input type="text" name="q" value="<?= e($query) ?>" placeholder="Search messages..." required minlength="2" class="search-input">
        <button type="submit" class="btn btn-primary">Search</button>
    </div>
    <div class="search-options">
        <label class="radio-label">
            <input type="radio" name="type" value="subject" <?= $searchType === 'subject' ? 'checked' : '' ?>>
            Subject only
        </label>
        <label class="radio-label">
            <input type="radio" name="type" value="all" <?= $searchType === 'all' ? 'checked' : '' ?>>
            Subject + Body
        </label>
    </div>
</form>

<?php if ($error !== ''): ?>
    <p class="error-msg"><?= e($error) ?></p>
<?php elseif ($results !== null): ?>
    <?php if (empty($results['results'])): ?>
        <p class="search-empty">No messages found matching "<?= e($query) ?>".</p>
    <?php else: ?>
        <p class="search-count"><?= (int)$results['total'] ?> result<?= $results['total'] !== 1 ? 's' : '' ?> found.</p>
        <table class="thread-table">
            <thead>
                <tr>
                    <th>Sub-Board</th>
                    <th>Subject</th>
                    <th>Author</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($results['results'] as $r): ?>
                    <tr>
                        <td><a href="/area/<?= e($r['sub']) ?>"><?= e($r['sub_name'] ?? $r['sub']) ?></a></td>
                        <td class="thread-subject"><a href="/thread/<?= e($r['sub']) ?>/<?= (int)$r['thread_id'] ?>"><?= e($r['subject']) ?></a></td>
                        <td><?= e($r['from']) ?></td>
                        <td><?= formatDate($r['date'] ?? 0) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/../templates/footer.php'; ?>
