<?php
require_once 'auth.php';
require_once 'db.php';
require_once 'functions.php';

// Already logged in: go straight to the right menu.
if (is_logged_in()) {
    header('Location: ' . home_page_for($_SESSION['type']));
    exit;
}

// Never matches a real password; lets unknown emails take about as long as real ones to check.
const DUMMY_HASH = '$2y$10$abcdefghijklmnopqrstuuYhGJ0b7k3U9oNn7yq8kHq5sJ2dJrV7e';

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = strtolower(trim(input_string($_POST, 'email')));
    $password = input_string($_POST, 'password');

    $stmt = db()->prepare('SELECT email, password, type FROM account_table WHERE email = ?');
    $stmt->execute([$email]);
    $account = $stmt->fetch();

    // One generic message for every failure, so the page never reveals which emails are registered.
    $valid = password_verify($password, $account['password'] ?? DUMMY_HASH);
    if (csrf_valid() && $account && $valid) {
        log_in($account['email'], $account['type']);
        header('Location: ' . home_page_for($account['type']));
        exit;
    }
    $error = 'Email or password is incorrect.';
}

// One-time message from registration ("Account created...").
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

$pageTitle = 'Log in';
require 'header.php';
?>
<section class="page-intro">
    <h1>Log in</h1>
    <p>Welcome back, Shottie.</p>
</section>

<form class="form-card" action="login.php" method="post">
    <?= csrf_field() ?>
    <?php if ($flash): ?>
        <div class="notice" role="status"><?= htmlspecialchars($flash) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="error-list" role="alert"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="field">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?= htmlspecialchars($email) ?>" autocomplete="email" required autofocus>
    </div>
    <div class="field">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" autocomplete="current-password" required>
    </div>

    <div class="form-actions">
        <button class="btn" type="submit">Log in</button>
    </div>
    <p class="form-note">New here? <a href="registration.php">Register</a></p>
</form>
<?php require 'footer.php'; ?>
