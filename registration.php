<?php
require_once 'auth.php';
require_once 'functions.php';
require_once 'db.php';

if (is_logged_in()) {
    header('Location: ' . home_page_for($_SESSION['type']));
    exit;
}

/** Validate the registration form. Returns a list of error messages (empty = valid). */
function validate_registration(array $in): array
{
    $errors = [];

    // Every field is mandatory.
    $labels = [
        'first_name' => 'First name', 'last_name' => 'Last name', 'dob' => 'Date of birth',
        'gender' => 'Gender', 'email' => 'Email', 'hometown' => 'Hometown',
        'password' => 'Password', 'confirm_password' => 'Confirm password',
    ];
    foreach ($labels as $field => $label) {
        if ($in[$field] === '') {
            $errors[] = "$label is required.";
        }
    }

    foreach (['first_name' => 'First name', 'last_name' => 'Last name'] as $field => $label) {
        if ($in[$field] !== '' && !is_valid_name($in[$field])) {
            $errors[] = "$label can only contain letters and spaces (up to 50 characters).";
        }
    }
    if ($in['dob'] !== '' && ($message = dob_error($in['dob']))) {
        $errors[] = $message;
    }
    if ($in['gender'] !== '' && !in_array($in['gender'], ['Male', 'Female'], true)) {
        $errors[] = 'Please choose Male or Female.';
    }
    if ($in['email'] !== '' && (!filter_var($in['email'], FILTER_VALIDATE_EMAIL) || strlen($in['email']) > 50)) {
        $errors[] = 'Email must be valid (for example name@example.com) and at most 50 characters.';
    }
    if ($in['hometown'] !== '' && mb_strlen($in['hometown']) > 50) {
        $errors[] = 'Hometown must be 50 characters or fewer.';
    }
    if ($in['password'] !== '' && ($message = password_error($in['password']))) {
        $errors[] = $message;
    }
    if ($in['password'] !== '' && $in['confirm_password'] !== '' && $in['password'] !== $in['confirm_password']) {
        $errors[] = 'Confirm password does not match the password.';
    }
    return $errors;
}

$fields = ['first_name', 'last_name', 'dob', 'gender', 'email', 'hometown', 'password', 'confirm_password'];
$values = array_fill_keys($fields, '');
$values['gender'] = 'Female';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($fields as $field) {
        $posted = $_POST[$field] ?? '';
        $values[$field] = is_string($posted) ? $posted : '';
    }
    // Trim everything except passwords, where spaces may be intentional.
    foreach (array_diff($fields, ['password', 'confirm_password']) as $field) {
        $values[$field] = trim($values[$field]);
    }
    $values['email'] = strtolower($values['email']);

    if (!csrf_valid()) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $errors = validate_registration($values);
    }

    if (!$errors) {
        $pdo = db();
        $exists = $pdo->prepare('SELECT COUNT(*) FROM user_table WHERE email = ?');
        $exists->execute([$values['email']]);

        if ((int) $exists->fetchColumn() > 0) {
            $errors[] = 'An account with this email already exists. Try logging in instead.';
        } else {
            try {
                // Both inserts succeed together or not at all.
                $pdo->beginTransaction();
                $pdo->prepare('INSERT INTO user_table (email, first_name, last_name, dob, gender, hometown) VALUES (?,?,?,?,?,?)')
                    ->execute([$values['email'], $values['first_name'], $values['last_name'], $values['dob'], $values['gender'], $values['hometown']]);
                $pdo->prepare('INSERT INTO account_table (email, password, type) VALUES (?,?,?)')
                    ->execute([$values['email'], password_hash($values['password'], PASSWORD_DEFAULT), 'user']);
                $pdo->commit();

                $_SESSION['flash'] = 'Account created. Log in to continue.';
                header('Location: login.php');
                exit;
            } catch (PDOException $e) {
                $pdo->rollBack();
                // 23000 = duplicate key: someone registered this email a moment ago.
                $errors[] = $e->getCode() === '23000'
                    ? 'An account with this email already exists. Try logging in instead.'
                    : 'Sorry, we could not create your account. Please try again later.';
            }
        }
    }
}

$pageTitle = 'Register';
$maxDob = date('Y-m-d', strtotime('-' . MIN_AGE . ' years'));
require 'header.php';
?>
<section class="page-intro">
    <h1>Create your account</h1>
    <p>Join ShottiesHub to book activities, trade and share your collection. You must be <?= MIN_AGE ?> or older.</p>
</section>

<form class="form-card" action="registration.php" method="post" novalidate>
    <?= csrf_field() ?>
    <?php if ($errors): ?>
        <div class="error-list" role="alert">
            <strong>Please fix the following:</strong>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="field-row">
        <div class="field">
            <label for="first_name">First name</label>
            <input type="text" id="first_name" name="first_name" value="<?= htmlspecialchars($values['first_name']) ?>" autocomplete="given-name">
        </div>
        <div class="field">
            <label for="last_name">Last name</label>
            <input type="text" id="last_name" name="last_name" value="<?= htmlspecialchars($values['last_name']) ?>" autocomplete="family-name">
        </div>
    </div>

    <div class="field">
        <label for="dob">Date of birth</label>
        <input type="date" id="dob" name="dob" min="1900-01-01" max="<?= $maxDob ?>" value="<?= htmlspecialchars($values['dob']) ?>">
    </div>

    <fieldset class="field">
        <legend>Gender</legend>
        <?php foreach (['Female', 'Male'] as $g): ?>
            <label class="choice"><input type="radio" name="gender" value="<?= $g ?>" <?= $values['gender'] === $g ? 'checked' : '' ?>> <?= $g ?></label>
        <?php endforeach; ?>
    </fieldset>

    <div class="field">
        <label for="email">Email</label>
        <input type="text" id="email" name="email" inputmode="email" autocomplete="email" value="<?= htmlspecialchars($values['email']) ?>" placeholder="you@example.com">
    </div>

    <div class="field">
        <label for="hometown">Hometown</label>
        <input type="text" id="hometown" name="hometown" value="<?= htmlspecialchars($values['hometown']) ?>" placeholder="e.g. Kuching, Sarawak">
    </div>

    <div class="field-row">
        <div class="field">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" autocomplete="new-password" aria-describedby="pw-hint">
            <small id="pw-hint">At least 8 characters, with 1 number and 1 symbol.</small>
        </div>
        <div class="field">
            <label for="confirm_password">Confirm password</label>
            <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password">
        </div>
    </div>

    <div class="form-actions">
        <button class="btn" type="submit">Create account</button>
        <button class="btn btn-outline" type="reset">Reset</button>
    </div>
    <p class="form-note">Already have an account? <a href="login.php">Log in</a></p>
</form>
<?php require 'footer.php'; ?>
