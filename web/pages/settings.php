<?php
requireLogin();

$pageTitle = 'Settings - ' . SITE_NAME;
$user      = currentUser();
$userId    = $user['user_id'];

$profileError   = '';
$profileSuccess = '';
$passwordError   = '';
$passwordSuccess = '';
$avatarError   = '';
$avatarSuccess = '';
$action        = '';

// Load current settings
$settings = $api->getSettings($userId);
$currentLocation = $settings['location'] ?? '';
$currentEmail    = $settings['email'] ?? '';
$currentAvatar   = $settings['avatar'] ?? null;

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $location = substr(trim($_POST['location'] ?? ''), 0, 30);
        $email    = trim($_POST['email'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $profileError = 'A valid email address is required.';
        } else {
            $result = $api->updateProfile($userId, $location, $email);

            if (!empty($result['success'])) {
                $currentLocation = $location;

                if (!empty($result['email_changed'])) {
                    $currentEmail = $email;
                    $_SESSION['level'] = $result['new_level'] ?? 50;

                    // Send verification email
                    require_once __DIR__ . '/../includes/Mailer.php';
                    $mailer = new Mailer(SENDGRID_API_KEY, MAIL_FROM, MAIL_FROM_NAME);
                    $verifyUrl = VERIFY_BASE_URL . '?token=' . $result['verify_token'];
                    $emailBody = "Hello " . $user['handle'] . ",\n\n"
                        . "You changed your email address on " . SITE_NAME . ".\n\n"
                        . "Click the link below to verify your new email:\n\n"
                        . $verifyUrl . "\n\n"
                        . "This link expires in 24 hours.\n\n"
                        . "If you did not make this change, please contact the sysop.\n";

                    $sent = $mailer->send($email, SITE_NAME . ' - Verify Your New Email', $emailBody);
                    if ($sent) {
                        $profileSuccess = 'Profile updated. A verification email has been sent to your new address. Your account is unverified until confirmed.';
                    } else {
                        $profileSuccess = 'Profile updated but verification email failed to send. Please contact the sysop.';
                    }
                } else {
                    $profileSuccess = 'Profile updated successfully.';
                }
            } else {
                $profileError = $result['error'] ?? 'Failed to update profile.';
            }
        }
    } elseif ($action === 'change_password') {
        $currentPw = $_POST['current_password'] ?? '';
        $newPw     = $_POST['new_password'] ?? '';
        $confirmPw = $_POST['confirm_password'] ?? '';

        if ($currentPw === '') {
            $passwordError = 'Current password is required.';
        } elseif (strlen($newPw) < 4 || strlen($newPw) > 32) {
            $passwordError = 'New password must be 4-32 characters.';
        } elseif ($newPw !== $confirmPw) {
            $passwordError = 'New passwords do not match.';
        } else {
            $result = $api->changePassword($userId, $currentPw, $newPw);
            if (!empty($result['success'])) {
                $passwordSuccess = 'Password changed successfully.';
            } else {
                $passwordError = $result['error'] ?? 'Failed to change password.';
            }
        }
    } elseif ($action === 'set_avatar') {
        $collection = $_POST['avatar_collection'] ?? '';
        $offset     = (int)($_POST['avatar_offset'] ?? -1);

        if ($collection === '' || !preg_match('/^[\w.-]+\.bin$/i', $collection)) {
            $avatarError = 'Invalid avatar selection.';
        } elseif ($offset < 0) {
            $avatarError = 'Invalid avatar selection.';
        } else {
            $result = $api->setAvatar($userId, $collection, $offset);
            if (!empty($result['success'])) {
                $avatarSuccess = 'Avatar updated successfully.';
                // Refresh avatar data
                $refreshed = $api->getSettings($userId);
                $currentAvatar = $refreshed['avatar'] ?? null;
            } else {
                $avatarError = $result['error'] ?? 'Failed to update avatar.';
            }
        }
    }
}

require __DIR__ . '/../templates/header.php';
?>

<h1>Account Settings</h1>

<!-- Profile Section -->
<h2>Profile</h2>

<?php if ($profileSuccess !== ''): ?>
    <p class="success-msg"><?= e($profileSuccess) ?></p>
<?php endif; ?>
<?php if ($profileError !== ''): ?>
    <p class="error-msg"><?= e($profileError) ?></p>
<?php endif; ?>

<form method="POST" action="/settings" class="form-login">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="update_profile">

    <label for="location">Location</label>
    <input type="text" id="location" name="location" maxlength="30"
           value="<?= e(($action ?? '') === 'update_profile' ? ($_POST['location'] ?? '') : $currentLocation) ?>">
    <p class="form-note">City, state, country — up to 30 characters</p>

    <label for="email">Email</label>
    <input type="email" id="email" name="email" required
           value="<?= e(($action ?? '') === 'update_profile' ? ($_POST['email'] ?? '') : $currentEmail) ?>">
    <p class="form-note">Changing your email will require re-verification</p>

    <button type="submit" class="btn btn-primary">Update Profile</button>
</form>

<!-- Password Section -->
<h2 style="margin-top: 2rem;">Change Password</h2>

<?php if ($passwordSuccess !== ''): ?>
    <p class="success-msg"><?= e($passwordSuccess) ?></p>
<?php endif; ?>
<?php if ($passwordError !== ''): ?>
    <p class="error-msg"><?= e($passwordError) ?></p>
<?php endif; ?>

<form method="POST" action="/settings" class="form-login">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="change_password">

    <label for="current_password">Current Password</label>
    <input type="password" id="current_password" name="current_password" required>

    <label for="new_password">New Password</label>
    <input type="password" id="new_password" name="new_password" required
           minlength="4" maxlength="32">

    <label for="confirm_password">Confirm New Password</label>
    <input type="password" id="confirm_password" name="confirm_password" required
           minlength="4" maxlength="32">

    <button type="submit" class="btn btn-primary">Change Password</button>
</form>

<!-- Avatar Section -->
<h2 style="margin-top: 2rem;">Avatar</h2>

<?php if ($avatarSuccess !== ''): ?>
    <p class="success-msg"><?= e($avatarSuccess) ?></p>
<?php endif; ?>
<?php if ($avatarError !== ''): ?>
    <p class="error-msg"><?= e($avatarError) ?></p>
<?php endif; ?>

<p class="form-note">Choose from the built-in avatar collections below. For a custom ANSI avatar, log into the BBS via telnet and use the avatar editor.</p>

<div class="settings-avatar-section">
    <div>
        <p class="form-note" style="margin-bottom: 0.5rem;">Current Avatar:</p>
        <?php if ($currentAvatar): ?>
            <div id="current-avatar" data-avatar="<?= e($currentAvatar) ?>"></div>
        <?php else: ?>
            <p class="form-note">No avatar set</p>
        <?php endif; ?>
    </div>
    <div>
        <button type="button" class="btn" id="toggle-picker">Choose Avatar</button>
    </div>
</div>

<div class="avatar-picker" id="avatar-picker" style="display: none;">
    <div id="avatar-collections">
        <p class="form-note">Loading collections...</p>
    </div>
</div>

<form method="POST" action="/settings" class="form-login" id="avatar-form" style="display: none;">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="set_avatar">
    <input type="hidden" name="avatar_collection" id="avatar_collection" value="">
    <input type="hidden" name="avatar_offset" id="avatar_offset" value="">
    <div class="settings-avatar-section">
        <div>
            <p class="form-note" style="margin-bottom: 0.5rem;">Selected Avatar:</p>
            <div id="selected-avatar-preview"></div>
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Save Avatar</button>
        </div>
    </div>
</form>

<script src="/assets/js/avatar.js"></script>
<script src="/assets/js/avatar-picker.js"></script>
<script>
    (function () {
        var el = document.getElementById('current-avatar');
        if (el && el.dataset.avatar) {
            AvatarRenderer.render(el.dataset.avatar, el);
        }
    })();
</script>

<?php require __DIR__ . '/../templates/footer.php'; ?>
