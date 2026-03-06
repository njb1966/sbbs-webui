<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? SITE_NAME) ?></title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <script src="/assets/js/whoonline.js" defer></script>
</head>
<body>
<div class="scanlines"></div>
<div class="container">
    <header class="site-header">
        <a href="/" class="site-logo"><?= e(SITE_NAME) ?></a>
        <nav class="site-nav">
            <a href="/">Message Areas</a>
            <a href="/search">Search</a>
            <?php if (isLoggedIn()): ?>
                <span class="nav-user">[ <a href="/user/<?= e(currentUser()['handle']) ?>"><?= e(currentUser()['handle']) ?></a><?php if (!isValidated()): ?> <span style="color:#ff6;">(Unverified)</span><?php endif; ?> ]</span>
                <?php if (isValidated()): ?>
                    <?php $unread = $api->getUnreadCount(currentUser()['user_id']); ?>
                    <a href="/mail">Mail<?php if (($unread['unread_count'] ?? 0) > 0): ?> <span class="mail-badge"><?= (int)$unread['unread_count'] ?></span><?php endif; ?></a>
                <?php endif; ?>
                <a href="/settings">Settings</a>
                <a href="/logout">Logout</a>
            <?php else: ?>
                <a href="/login">Login</a>
                <a href="/register">Register</a>
            <?php endif; ?>
        </nav>
    </header>
    <div class="site-layout">
        <?php require __DIR__ . '/sidebar.php'; ?>
        <main>
