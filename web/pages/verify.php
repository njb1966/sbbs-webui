<?php
$pageTitle = 'Verify Account - ' . SITE_NAME;
$error   = '';
$success = false;

$token = $_GET['token'] ?? '';

if ($token === '' || !preg_match('/^[0-9a-f]{64}$/', $token)) {
    $error = 'Invalid verification token.';
} else {
    $result = $api->verifyToken($token);
    if (!empty($result['success'])) {
        $success = true;
    } else {
        $error = $result['error'] ?? 'Verification failed.';
    }
}

require __DIR__ . '/../templates/header.php';
?>

<?php if ($success): ?>
    <h1>Account Verified</h1>
    <p>Your email has been verified. You can now log in and post messages.</p>
    <p><a href="/login" class="btn btn-primary">Log In</a></p>
<?php else: ?>
    <h1>Verification Failed</h1>
    <p class="error-msg"><?= e($error) ?></p>
    <p><a href="/" class="btn">Return Home</a></p>
<?php endif; ?>

<?php require __DIR__ . '/../templates/footer.php'; ?>
