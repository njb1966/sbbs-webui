<?php
$result = $api->getProfile($handle);

$pageTitle = 'Profile: ' . e($handle) . ' - ' . SITE_NAME;
require __DIR__ . '/../templates/header.php';
?>

<h1>User Profile</h1>

<?php if (empty($result['success'])): ?>
    <p class="error-msg"><?= e($result['error'] ?? 'Unable to load profile.') ?></p>
<?php else:
    $p = $result['profile'];

    // Format total time online as days + hours
    $totalMinutes = (int)($p['total_timeon'] ?? 0);
    $days  = intdiv($totalMinutes, 1440);
    $hours = intdiv($totalMinutes % 1440, 60);
    if ($days > 0) {
        $timeOnline = $days . ' day' . ($days !== 1 ? 's' : '') . ', ' . $hours . ' hour' . ($hours !== 1 ? 's' : '');
    } elseif ($hours > 0) {
        $timeOnline = $hours . ' hour' . ($hours !== 1 ? 's' : '');
    } else {
        $timeOnline = $totalMinutes . ' minute' . ($totalMinutes !== 1 ? 's' : '');
    }
?>
    <article class="message-card profile-card">
        <div class="message-header">
            <span class="msg-author"><?= e($p['handle']) ?></span>
            <?php if (!empty($p['location'])): ?>
                <span class="msg-date"><?= e($p['location']) ?></span>
            <?php endif; ?>
        </div>
        <div class="message-body">
            <div class="profile-content">
                <?php if (!empty($p['avatar'])): ?>
                    <div class="avatar-container" id="avatar-target" data-avatar="<?= e($p['avatar']) ?>"></div>
                <?php endif; ?>
                <table class="profile-table">
                    <tr><th>Security Level</th><td><?= (int)$p['level'] ?></td></tr>
                    <tr><th>Member Since</th><td><?= formatDate($p['firston'] ?? 0) ?></td></tr>
                    <tr><th>Last Seen</th><td><?= formatDate($p['laston'] ?? 0) ?></td></tr>
                    <tr><th>Total Logons</th><td><?= number_format((int)($p['total_logons'] ?? 0)) ?></td></tr>
                    <tr><th>Total Posts</th><td><?= number_format((int)($p['total_posts'] ?? 0)) ?></td></tr>
                    <tr><th>Time Online</th><td><?= e($timeOnline) ?></td></tr>
                </table>
            </div>
        </div>
    </article>

    <?php if (!empty($p['avatar'])): ?>
        <script src="/assets/js/avatar.js"></script>
        <script>
            (function () {
                var el = document.getElementById('avatar-target');
                if (el && el.dataset.avatar) {
                    AvatarRenderer.render(el.dataset.avatar, el);
                }
            })();
        </script>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/../templates/footer.php'; ?>
