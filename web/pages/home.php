<?php
$pageTitle = SITE_NAME . ' - Message Areas';
$currentUserId = isLoggedIn() ? (int)$_SESSION['user_id'] : null;
$result = $api->getAreas($currentUserId);

require __DIR__ . '/../templates/header.php';
?>

<h1>Message Areas</h1>

<?php if (empty($result['success'])): ?>
    <p class="error-msg">Unable to load message areas. The BBS may be offline.</p>
<?php elseif (empty($result['groups'])): ?>
    <p>No message areas configured.</p>
<?php else: ?>
    <?php foreach ($result['groups'] as $group): ?>
        <section class="msg-group">
            <?php
                $groupDisplay = $group['name'] ?? 'Unknown Group';
                if (!empty($group['description']) && strlen($group['description']) > strlen($groupDisplay)) {
                    $groupDisplay = $group['description'];
                }
            ?>
            <h2 class="group-name"><?= e($groupDisplay) ?></h2>

            <?php if (!empty($group['sub_boards'])): ?>
                <div class="sub-list">
                    <?php foreach ($group['sub_boards'] as $sub): ?>
                        <?php
                            $subDisplay = $sub['name'] ?? 'Unknown';
                            if (!empty($sub['description']) && strlen($sub['description']) > strlen($subDisplay)) {
                                $subDisplay = $sub['description'];
                            }
                        ?>
                        <a href="/area/<?= e($sub['code'] ?? '') ?>" class="sub-card">
                            <span class="sub-name"><?= e($subDisplay) ?></span>
                            <span class="sub-stats">
                                <span class="sub-post-count"><?= (int)($sub['total_msgs'] ?? 0) ?> posts</span>
                                <?php if (!empty($sub['last_post'])): ?>
                                    <span class="sub-last-post">Last: <?= e($sub['last_post']['from'] ?? '') ?> &mdash; <?= formatDate($sub['last_post']['date'] ?? 0) ?></span>
                                <?php else: ?>
                                    <span class="sub-last-post">No posts yet</span>
                                <?php endif; ?>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
<?php endif; ?>

<?php require __DIR__ . '/../templates/footer.php'; ?>
