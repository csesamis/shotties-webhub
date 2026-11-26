<?php
require_once 'auth.php';
require_once 'db.php';
require_once 'functions.php';
require_once 'activities_data.php';
$account = require_login('user');

$pdo = db();
$activities = get_activities();
$titles = array_column($activities, 'title');

/** Validate the booking form. Returns a list of error messages (empty = valid). */
function validate_booking(array $in, array $titles): array
{
    $errors = [];
    $labels = [
        'first_name' => 'First name', 'last_name' => 'Last name', 'contact' => 'Contact number',
        'when' => 'Activity date and time', 'title' => 'Activity title',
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
    if ($in['contact'] !== '' && ($message = contact_error($in['contact']))) {
        $errors[] = $message;
    }
    if ($in['when'] !== '') {
        $when = DateTime::createFromFormat('!Y-m-d\TH:i', $in['when']);
        if (!$when || $when->format('Y-m-d\TH:i') !== $in['when']) {
            $errors[] = 'Activity date and time is not valid.';
        } elseif ($when <= new DateTime()) {
            $errors[] = 'Activity date and time must be in the future.';
        }
    }
    if ($in['title'] !== '' && !in_array(strtolower($in['title']), array_map('strtolower', $titles), true)) {
        $errors[] = 'Activity title must match one of the listed activities.';
    }
    return $errors;
}

// Start from the member's own details so they do not retype them.
$stmt = $pdo->prepare('SELECT first_name, last_name FROM user_table WHERE email = ?');
$stmt->execute([$account['email']]);
$user = $stmt->fetch() ?: ['first_name' => '', 'last_name' => ''];

$values = [
    'first_name' => $user['first_name'],
    'last_name'  => $user['last_name'],
    'contact'    => '',
    'when'       => '',
    'title'      => '',
];
$errors = [];

// Arriving from activities.php: pre-fill the chosen activity.
foreach ($activities as $a) {
    if (($_GET['activity'] ?? '') === $a['id']) {
        $values['title'] = $a['title'];
        $values['when']  = $a['when']->format('Y-m-d\TH:i');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($values as $field => $_) {
        $posted = $_POST[$field] ?? '';
        $values[$field] = is_string($posted) ? trim($posted) : '';
    }

    $errors = csrf_valid() ? validate_booking($values, $titles) : ['Your session expired. Please try again.'];

    if (!$errors) {
        // Use the official spelling of the title so duplicates are detected reliably.
        $values['title'] = $titles[array_search(strtolower($values['title']), array_map('strtolower', $titles), true)];
        $when = DateTime::createFromFormat('!Y-m-d\TH:i', $values['when']);

        // One registration per member per activity.
        $exists = $pdo->prepare('SELECT COUNT(*) FROM activity_table WHERE email = ? AND activity_title = ?');
        $exists->execute([$account['email'], $values['title']]);

        if ((int) $exists->fetchColumn() > 0) {
            $errors[] = 'You are already registered for ' . $values['title'] . '.';
        } else {
            $pdo->prepare('INSERT INTO activity_table (email, first_name, last_name, activity_title, date, time, contact_number, status) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([
                    $account['email'], $values['first_name'], $values['last_name'], $values['title'],
                    $when->format('Y-m-d'), $when->format('H:i:s'), $values['contact'], 'pending',
                ]);
            $_SESSION['booking_done'] = ['title' => $values['title'], 'when' => $when->format('D, j M Y, g:i A')];
            header('Location: activity_reg.php?registered=1');
            exit;
        }
    }
}

// Success screen after the redirect above.
$done = null;
if (isset($_GET['registered']) && isset($_SESSION['booking_done'])) {
    $done = $_SESSION['booking_done'];
    unset($_SESSION['booking_done']);
}

$pageTitle = 'Activity registration';
require 'header.php';
?>
<?php if ($done): ?>
<section class="page-intro">
    <h1>You're registered</h1>
    <p>Your spot is pending until an admin confirms it. See you there, Shottie.</p>
</section>
<div class="form-card">
    <dl class="activity-details">
        <div><dt>Activity</dt><dd><?= htmlspecialchars($done['title']) ?></dd></div>
        <div><dt>Date and time</dt><dd><?= htmlspecialchars($done['when']) ?></dd></div>
        <div><dt>Status</dt><dd><?= status_badge('pending') ?></dd></div>
    </dl>
    <div class="form-actions">
        <a class="btn" href="activities.php">Back to activities</a>
        <a class="btn btn-outline" href="mainmenu.php">Main menu</a>
    </div>
</div>
<?php else: ?>
<section class="page-intro">
    <h1>Register for an activity</h1>
    <p>We've filled in your details. Check them and confirm your spot.</p>
</section>

<form class="form-card" action="activity_reg.php" method="post" novalidate>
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

    <div class="field-row">
        <div class="field">
            <label for="contact">Contact number</label>
            <input type="text" id="contact" name="contact" inputmode="tel" autocomplete="tel" value="<?= htmlspecialchars($values['contact']) ?>" placeholder="012-345 6789">
        </div>
        <div class="field">
            <label for="email">Email (from your account)</label>
            <input type="text" id="email" value="<?= htmlspecialchars($account['email']) ?>" readonly>
        </div>
    </div>

    <div class="field">
        <label for="title">Activity title</label>
        <input type="text" id="title" name="title" list="activity-titles" value="<?= htmlspecialchars($values['title']) ?>" placeholder="Start typing or pick one">
        <datalist id="activity-titles">
            <?php foreach ($titles as $t): ?><option value="<?= htmlspecialchars($t) ?>"><?php endforeach; ?>
        </datalist>
    </div>

    <div class="field">
        <label for="when">Activity date and time</label>
        <input type="datetime-local" id="when" name="when" min="<?= date('Y-m-d\TH:i') ?>" value="<?= htmlspecialchars($values['when']) ?>">
    </div>

    <div class="form-actions">
        <button class="btn" type="submit">Confirm registration</button>
        <button class="btn btn-outline" type="reset">Reset</button>
        <a class="btn btn-outline" href="activities.php">Cancel</a>
    </div>
</form>
<?php endif; ?>
<?php require 'footer.php'; ?>
