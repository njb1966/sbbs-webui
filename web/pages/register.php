<?php
if (isLoggedIn()) {
    header('Location: /');
    exit;
}

$pageTitle = 'Register - ' . SITE_NAME;
$error   = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();

    $handle   = trim($_POST['handle'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm'] ?? '';
    $email    = trim($_POST['email'] ?? '');

    // Honeypot — bots fill this in, humans never see it
    if (!empty($_POST['website'])) {
        // Silently pretend success so bots don't retry
        $success = true;
    } elseif ($handle === '' || $password === '' || $email === '') {
        $error = 'All fields are required.';
    } elseif (strlen($handle) < 2 || strlen($handle) > 25) {
        $error = 'Handle must be 2-25 characters.';
    } elseif (!preg_match('/^[a-zA-Z0-9_ -]+$/', $handle)) {
        $error = 'Handle contains invalid characters.';
    } elseif (strlen($password) < 4 || strlen($password) > 32) {
        $error = 'Password must be 4-32 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'A valid email address is required.';
    } elseif (!validateChallenge($_POST['challenge'] ?? '')) {
        $error = 'Incorrect answer to the security question. Please try again.';
    } elseif (checkRateLimit('register', 3, 3600)) {
        $error = 'Too many registration attempts. Please try again later.';
    } else {
        $result = $api->register($handle, $password, $email);

        if (!empty($result['success']) && !empty($result['verify_token'])) {
            recordRateLimit('register');
            // Send verification email
            require_once __DIR__ . '/../includes/Mailer.php';
            $mailer = new Mailer(SENDGRID_API_KEY, MAIL_FROM, MAIL_FROM_NAME);

            $verifyUrl = VERIFY_BASE_URL . '?token=' . $result['verify_token'];
            $emailBody = "Welcome to " . SITE_NAME . ", " . $handle . "!\n\n"
                . "Click the link below to verify your email and activate your account:\n\n"
                . $verifyUrl . "\n\n"
                . "This link expires in 24 hours.\n\n"
                . "If you did not register for this account, you can ignore this email.\n";

            $sent = $mailer->send($email, SITE_NAME . ' - Verify Your Account', $emailBody);

            if ($sent) {
                $success = true;
            } else {
                $error = 'Account created but verification email failed to send. Please contact the sysop.';
            }
        } else {
            $error = $result['error'] ?? 'Registration failed.';
        }
    }
}

require __DIR__ . '/../templates/header.php';
?>

<?php if ($success): ?>
    <h1>Registration Successful</h1>
    <p>Your account has been created. Check your email for a verification link.</p>
    <p>You must verify your email before you can post messages.</p>
    <p><a href="/login" class="btn btn-primary">Go to Login</a></p>
<?php else: ?>
    <h1>Register</h1>

    <?php if ($error !== ''): ?>
        <p class="error-msg"><?= e($error) ?></p>
    <?php endif; ?>

    <form method="POST" action="/register" class="form-login">
        <?= csrfField() ?>

        <!-- Honeypot — hidden from humans via CSS -->
        <div style="position: absolute; left: -9999px;" aria-hidden="true">
            <label for="website">Website</label>
            <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
        </div>

        <label for="handle">Handle</label>
        <input type="text" id="handle" name="handle" required autofocus
               minlength="2" maxlength="25" pattern="[a-zA-Z0-9_ -]+"
               value="<?= e($_POST['handle'] ?? '') ?>">

        <label for="email">Email</label>
        <input type="email" id="email" name="email" required
               value="<?= e($_POST['email'] ?? '') ?>">

        <label for="password">Password</label>
        <input type="password" id="password" name="password" required
               minlength="4" maxlength="32">

        <label for="confirm">Confirm Password</label>
        <input type="password" id="confirm" name="confirm" required
               minlength="4" maxlength="32">

        <label for="challenge">Security Question: <?= e(generateChallenge()) ?></label>
        <input type="text" id="challenge" name="challenge" required
               maxlength="50" autocomplete="off">

        <button type="submit" class="btn btn-primary">Register</button>
    </form>

    <p>Already have an account? <a href="/login">Log in</a></p>
<?php endif; ?>

<?php require __DIR__ . '/../templates/footer.php'; ?>
