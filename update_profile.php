<?php
require_once 'auth.php';
require_once 'db.php';
require_once 'functions.php';
require_once 'uploads.php';
$account = require_login('user');

const DEFAULT_AVATARS = [
    'Female' => 'profile_images/default_female.svg',
    'Male'   => 'profile_images/default_male.svg',
];

$pdo = db();
$stmt = $pdo->prepare('SELECT * FROM user_table WHERE email = ?');
$stmt->execute([$account['email']]);
$stored = $stmt->fetch();
if (!$stored) {
    header('Location: logout.php');
    exit;
}

// The form starts from the stored record.
$values = [
    'first_name' => $stored['first_name'],
    'last_name'  => $stored['last_name'],
    'email'      => $stored['email'],
    'dob'        => $stored['dob'] ?? '',
    'gender'     => $stored['gender'],
    'hometown'   => $stored['hometown'],
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($values as $field => $_) {
        $posted = $_POST[$field] ?? '';
        $values[$field] = is_string($posted) ? trim($posted) : '';
    }
    $values['email'] = strtolower($values['email']);
    $password = input_string($_POST, 'password');
    $confirm  = input_string($_POST, 'confirm_password');

    if (!csrf_valid()) {
        $errors[] = 'Your session expired. Please try again.';
    }

    foreach (['first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email', 'dob' => 'Date of birth', 'hometown' => 'Hometown'] as $field => $label) {
        if ($values[$field] === '') {
            $errors[] = "$label is required.";
        }
    }
    foreach (['first_name' => 'First name', 'last_name' => 'Last name'] as $field => $label) {
        if ($values[$field] !== '' && !is_valid_name($values[$field])) {
            $errors[] = "$label can only contain letters and spaces (up to 50 characters).";
        }
    }
    if ($values['email'] !== '' && ($message = email_error($values['email']))) {
        $errors[] = $message;
    }
    if ($values['dob'] !== '' && ($message = dob_error($values['dob']))) {
        $errors[] = $message;
    }
    if (!isset(DEFAULT_AVATARS[$values['gender']])) {
        $errors[] = 'Please choose Male or Female.';
    }
    if (mb_strlen($values['hometown']) > 50) {
        $errors[] = 'Hometown must be 50 characters or fewer.';
    }

    // Changing the email must not collide with another account.
    $emailChanged = $values['email'] !== $stored['email'];
    if ($emailChanged && !$errors) {
        $taken = $pdo->prepare('SELECT COUNT(*) FROM user_table WHERE email = ?');
        $taken->execute([$values['email']]);
        if ((int) $taken->fetchColumn() > 0) {
            $errors[] = 'That email is already used by another account.';
        }
    }

    // The password is optional: leave it blank to keep the current one.
    $newHash = null;
    if ($password !== '' || $confirm !== '') {
        if ($message = password_error($password)) {
            $errors[] = $message;
        } elseif ($password !== $confirm) {
            $errors[] = 'Confirm password does not match the password.';
        } else {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
        }
    }

    // Files are checked on the server (type, real content and size), whatever the browser allowed.
    $photo  = ['path' => null, 'error' => null];
    $resume = ['path' => null, 'error' => null];
    if (!$errors) {
        $photo  = handle_upload('profile_image', 'profile_images', UPLOAD_IMAGE);
        $resume = handle_upload('resume', 'resume', UPLOAD_PDF);
        foreach ([$photo['error'], $resume['error']] as $uploadError) {
            if ($uploadError !== null) {
                $errors[] = $uploadError;
            }
        }
        if ($errors) {
            delete_upload($photo['path']);
            delete_upload($resume['path']);
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            // ON UPDATE CASCADE carries an email change into account_table automatically.
            $pdo->prepare('UPDATE user_table SET email = ?, first_name = ?, last_name = ?, dob = ?, gender = ?, hometown = ?, profile_image = ?, resume_file = ? WHERE email = ?')
                ->execute([
                    $values['email'], $values['first_name'], $values['last_name'], $values['dob'], $values['gender'], $values['hometown'],
                    $photo['path'] ?? $stored['profile_image'], $resume['path'] ?? $stored['resume_file'], $stored['email'],
                ]);
            if ($newHash !== null) {
                $pdo->prepare('UPDATE account_table SET password = ? WHERE email = ?')->execute([$newHash, $values['email']]);
            }
            if ($emailChanged) {
                // Bookings are stored by email, so they follow the member to the new address.
                $pdo->prepare('UPDATE activity_table SET email = ? WHERE email = ?')->execute([$values['email'], $stored['email']]);
            }
            $pdo->commit();

            // Remove the files that were replaced.
            if ($photo['path'] !== null) { delete_upload($stored['profile_image']); }
            if ($resume['path'] !== null) { delete_upload($stored['resume_file']); }

            $_SESSION['email'] = $values['email'];
            header('Location: update_profile.php?updated=1');
            exit;
        } catch (PDOException $e) {
            $pdo->rollBack();
            delete_upload($photo['path']);
            delete_upload($resume['path']);
            error_log('Profile update failed: ' . $e->getMessage());
            $errors[] = 'Sorry, we could not save your changes. Please try again later.';
        }
    }
}

$hasPhoto  = $stored['profile_image'] && is_file($stored['profile_image']);
$avatarSrc = $hasPhoto ? $stored['profile_image'] : (DEFAULT_AVATARS[$values['gender']] ?? DEFAULT_AVATARS['Female']);

$pageTitle = 'Update profile';
require 'header.php';
?>
<section class="page-intro">
    <h1>Update profile</h1>
    <p>View and update the details we have stored for you.</p>
</section>

<?php if (isset($_GET['updated'])): ?>
    <div class="notice" role="status">Your profile has been updated.</div>
<?php endif; ?>

<form class="form-card" action="update_profile.php" method="post" enctype="multipart/form-data" novalidate data-no-ajax>
    <?= csrf_field() ?>
    <?php if ($errors): ?>
        <div class="error-list" role="alert">
            <strong>Please fix the following:</strong>
            <ul><?php foreach ($errors as $error): ?><li><?= htmlspecialchars($error) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <img id="avatar" class="profile-photo avatar" src="<?= htmlspecialchars($avatarSrc) ?>" alt="Your profile picture" data-custom="<?= $hasPhoto ? '1' : '0' ?>">

    <div class="field">
        <label for="profile_image">Profile photo (JPG, JPEG or PNG, up to 5 MB)</label>
        <input type="file" id="profile_image" name="profile_image" accept=".jpg,.jpeg,.png,image/jpeg,image/png">
    </div>

    <div class="field-row">
        <div class="field">
            <label for="first_name">First name</label>
            <input type="text" id="first_name" name="first_name" value="<?= htmlspecialchars($values['first_name']) ?>">
        </div>
        <div class="field">
            <label for="last_name">Last name</label>
            <input type="text" id="last_name" name="last_name" value="<?= htmlspecialchars($values['last_name']) ?>">
        </div>
    </div>

    <div class="field">
        <label for="email">Email</label>
        <input type="text" id="email" name="email" inputmode="email" value="<?= htmlspecialchars($values['email']) ?>">
    </div>

    <div class="field">
        <label for="dob">Date of birth</label>
        <input type="date" id="dob" name="dob" min="1900-01-01" max="<?= date('Y-m-d', strtotime('-' . MIN_AGE . ' years')) ?>" value="<?= htmlspecialchars($values['dob']) ?>">
    </div>

    <fieldset class="field">
        <legend>Gender</legend>
        <?php foreach (DEFAULT_AVATARS as $g => $avatarPath): ?>
            <label class="choice"><input type="radio" name="gender" value="<?= $g ?>" data-avatar="<?= $avatarPath ?>" <?= $values['gender'] === $g ? 'checked' : '' ?>> <?= $g ?></label>
        <?php endforeach; ?>
    </fieldset>

    <div class="field">
        <label for="hometown">Hometown</label>
        <input type="text" id="hometown" name="hometown" value="<?= htmlspecialchars($values['hometown']) ?>">
    </div>

    <div class="field">
        <label for="resume">Supporting document (PDF only, up to 7 MB)</label>
        <input type="file" id="resume" name="resume" accept=".pdf,application/pdf">
        <?php if ($stored['resume_file']): ?>
            <small>Current file: <a href="<?= htmlspecialchars($stored['resume_file']) ?>" target="_blank" rel="noopener">view uploaded PDF</a>. Choose a new file to replace it.</small>
        <?php endif; ?>
    </div>

    <div class="field-row">
        <div class="field">
            <label for="password">New password (optional)</label>
            <input type="password" id="password" name="password" autocomplete="new-password" aria-describedby="pw-hint">
            <small id="pw-hint">Leave blank to keep your current password.</small>
        </div>
        <div class="field">
            <label for="confirm_password">Confirm new password</label>
            <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password">
        </div>
    </div>

    <div class="form-actions">
        <button class="btn" type="submit">Update</button>
        <a class="btn btn-outline" href="mainmenu.php">Cancel</a>
    </div>
</form>

<script>
// Swap the default picture when the gender changes (only while no custom photo is set),
// and preview a chosen photo before it is uploaded.
(function () {
    var avatar = document.getElementById('avatar');
    document.querySelectorAll('input[name="gender"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            if (avatar.dataset.custom === '0') { avatar.src = radio.dataset.avatar; }
        });
    });
    document.getElementById('profile_image').addEventListener('change', function (event) {
        var file = event.target.files[0];
        if (file && file.type.indexOf('image/') === 0) {
            avatar.src = URL.createObjectURL(file);
            avatar.dataset.custom = '1';
        }
    });
})();
</script>
<?php require 'footer.php'; ?>
