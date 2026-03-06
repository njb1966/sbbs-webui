<?php
$pageTitle = 'Login - ' . SITE_NAME;
$error     = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();

    // Rate limit: 5 attempts per 15 minutes per IP
    if (checkRateLimit('login', 5, 900)) {
        $error = 'Too many login attempts. Please try again in 15 minutes.';
    } else {
        $handle   = trim($_POST['handle'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($handle === '' || $password === '') {
            $error = 'Handle and password are required.';
        } else {
            $result = $api->authenticate($handle, $password);

            if (!empty($result['success'])) {
                clearRateLimit('login');
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int)$result['user_id'];
                $_SESSION['handle']  = $result['handle'];
                $_SESSION['level']   = (int)($result['level'] ?? 0);

                // Validate return URL is a relative path
                $return = $_GET['return'] ?? '/';
                if (!is_string($return) || $return === '' || $return[0] !== '/' || str_contains($return, '//')) {
                    $return = '/';
                }
                header('Location: ' . $return);
                exit;
            } else {
                recordRateLimit('login');
                $error = $result['error'] ?? 'Authentication failed.';
            }
        }
    }
}

require __DIR__ . '/../templates/header.php';
?>

<h1>Login</h1>

<?php if ($error !== ''): ?>
    <p class="error-msg"><?= e($error) ?></p>
<?php endif; ?>

<form method="POST" action="/login<?= !empty($_GET['return']) ? '?return=' . urlencode($_GET['return']) : '' ?>" class="form-login">
    <?= csrfField() ?>

    <label for="handle">Handle</label>
    <input type="text" id="handle" name="handle" required autofocus
           maxlength="25" value="<?= e($_POST['handle'] ?? '') ?>">

    <label for="password">Password</label>
    <input type="password" id="password" name="password" required maxlength="64">

    <button type="submit" class="btn btn-primary">Log In</button>
</form>

<?php require __DIR__ . '/../templates/footer.php'; ?>
