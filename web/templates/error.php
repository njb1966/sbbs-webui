<?php $pageTitle = ($errorTitle ?? 'Error') . ' - ' . SITE_NAME; ?>
<?php require __DIR__ . '/header.php'; ?>

<div class="error-page">
    <h1><?= e($errorTitle ?? 'Error') ?></h1>
    <p><?= e($errorMessage ?? 'An unexpected error occurred.') ?></p>
    <a href="/" class="btn">&laquo; Back to Home</a>
</div>

<?php require __DIR__ . '/footer.php'; ?>
