<?php
require_once 'admin_common.php';

$pdo = db();
const ACCOUNT_TYPES = ['user' => 'User', 'admin' => 'Admin'];

/** Validate the add/edit form. Returns a list of error messages (empty = valid). */
function validate_account(array $in, bool $isNew): array
{
    $errors = [];
    foreach (['first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email', 'hometown' => 'Hometown'] as $field => $label) {
        if ($in[$field] === '') {
            $errors[] = "$label is required.";
        }
    }
    foreach (['first_name' => 'First name', 'last_name' => 'Last name'] as $field => $label) {
        if ($in[$field] !== '' && !is_valid_name($in[$field])) {
            $errors[] = "$label can only contain letters and spaces (up to 50 characters).";
        }
    }
    if ($in['email'] !== '' && ($message = email_error($in['email']))) {
        $errors[] = $message;
    }
    if ($in['dob'] !== '' && ($message = dob_error($in['dob']))) {
        $errors[] = $message;
    }
    if (!in_array($in['gender'], ['Male', 'Female'], true)) {
        $errors[] = 'Please choose Male or Female.';
    }
    if (mb_strlen($in['hometown']) > 50) {
        $errors[] = 'Hometown must be 50 characters or fewer.';
    }
    if (!isset(ACCOUNT_TYPES[$in['type']])) {
        $errors[] = 'Please choose an account type.';
    }
    if ($isNew || $in['password'] !== '') {
        if ($in['password'] === '') {
            $errors[] = 'Password is required.';
        } elseif ($message = password_error($in['password'])) {
            $errors[] = $message;
        }
    }
    return $errors;
}

/** Fetch one account (user details plus login type) by email, or null. */
function find_account(PDO $pdo, string $email): ?array
{
    $stmt = $pdo->prepare('SELECT u.*, a.type FROM user_table u JOIN account_table a ON a.email = u.email WHERE u.email = ?');
    $stmt->execute([$email]);
    return $stmt->fetch() ?: null;
}

$blank = ['email' => '', 'first_name' => '', 'last_name' => '', 'dob' => '', 'gender' => 'Female', 'hometown' => '', 'type' => 'user', 'password' => ''];
$errors = [];
$form = null;      // null = show the list; otherwise the values for the add/edit form
$editing = null;   // email of the account being edited

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!csrf_valid()) {
        flash_set('Your session expired. Please try again.', 'error');
        redirect_here();
    }

    // ---- Delete: remove the login and the profile together ----
    if ($action === 'delete') {
        $email = input_string($_POST, 'email');
        $target = find_account($pdo, $email);
        if ($email === $adminAccount['email']) {
            flash_set('You cannot delete the account you are logged in with.', 'error');
        } elseif ($target === null) {
            flash_set('That account no longer exists.', 'error');
        } else {
            $pdo->beginTransaction();
            // account_table would also be cleared by the foreign key cascade; deleting it first makes that explicit.
            $pdo->prepare('DELETE FROM account_table WHERE email = ?')->execute([$email]);
            $pdo->prepare('DELETE FROM user_table WHERE email = ?')->execute([$email]);
            $pdo->commit();
            delete_upload($target['profile_image']);
            delete_upload($target['resume_file']);
            flash_set("Deleted the account for $email.");
        }
        redirect_here();
    }

    // ---- Add or update ----
    if ($action === 'create' || $action === 'update') {
        $isNew = $action === 'create';
        $form = $blank;
        foreach ($blank as $field => $_) {
            $posted = $_POST[$field] ?? '';
            $form[$field] = is_string($posted) ? ($field === 'password' ? $posted : trim($posted)) : '';
        }
        $form['email'] = strtolower($form['email']);
        $editing = $isNew ? null : (input_string($_POST, 'original_email'));
        $original = $isNew ? null : find_account($pdo, $editing);
        $isSelf = !$isNew && $editing === $adminAccount['email'];
        if ($isSelf) {
            $form['type'] = 'admin'; // an admin cannot demote themselves
        }

        $errors = validate_account($form, $isNew);
        if (!$isNew && $original === null) {
            $errors[] = 'That account no longer exists.';
        }
        if (!$errors && ($isNew || $form['email'] !== $editing)) {
            $taken = $pdo->prepare('SELECT COUNT(*) FROM user_table WHERE email = ?');
            $taken->execute([$form['email']]);
            if ((int) $taken->fetchColumn() > 0) {
                $errors[] = 'An account with that email already exists.';
            }
        }

        if (!$errors) {
            $dob = $form['dob'] === '' ? null : $form['dob'];
            try {
                $pdo->beginTransaction();
                if ($isNew) {
                    $pdo->prepare('INSERT INTO user_table (email, first_name, last_name, dob, gender, hometown) VALUES (?,?,?,?,?,?)')
                        ->execute([$form['email'], $form['first_name'], $form['last_name'], $dob, $form['gender'], $form['hometown']]);
                    $pdo->prepare('INSERT INTO account_table (email, password, type) VALUES (?,?,?)')
                        ->execute([$form['email'], password_hash($form['password'], PASSWORD_DEFAULT), $form['type']]);
                } else {
                    // ON UPDATE CASCADE carries an email change into account_table.
                    $pdo->prepare('UPDATE user_table SET email = ?, first_name = ?, last_name = ?, dob = ?, gender = ?, hometown = ? WHERE email = ?')
                        ->execute([$form['email'], $form['first_name'], $form['last_name'], $dob, $form['gender'], $form['hometown'], $editing]);
                    $pdo->prepare('UPDATE account_table SET type = ? WHERE email = ?')->execute([$form['type'], $form['email']]);
                    if ($form['password'] !== '') {
                        $pdo->prepare('UPDATE account_table SET password = ? WHERE email = ?')
                            ->execute([password_hash($form['password'], PASSWORD_DEFAULT), $form['email']]);
                    }
                    if ($form['email'] !== $editing) {
                        $pdo->prepare('UPDATE activity_table SET email = ? WHERE email = ?')->execute([$form['email'], $editing]);
                        if ($isSelf) {
                            $_SESSION['email'] = $form['email'];
                        }
                    }
                }
                $pdo->commit();
                flash_set($isNew ? "Added the account for {$form['email']}." : "Saved changes to {$form['email']}.");
                redirect_here();
            } catch (PDOException $e) {
                $pdo->rollBack();
                error_log('Account save failed: ' . $e->getMessage());
                $errors[] = 'Sorry, the account could not be saved. Please try again.';
            }
        }
    }
} elseif (isset($_GET['add'])) {
    $form = $blank;
} elseif (isset($_GET['edit']) && is_string($_GET['edit'])) {
    $found = find_account($pdo, $_GET['edit']);
    if ($found === null) {
        flash_set('That account no longer exists.', 'error');
        redirect_here();
    }
    $editing = $found['email'];
    $form = array_merge($blank, $found, ['dob' => $found['dob'] ?? '', 'password' => '']);
}

// ---- List ----
$rows = [];
[$q, $f] = list_filters(ACCOUNT_TYPES);
if ($form === null) {
    $sql = 'SELECT u.email, u.first_name, u.last_name, u.dob, u.gender, u.hometown, a.type FROM user_table u JOIN account_table a ON a.email = u.email WHERE 1=1';
    $params = [];
    if ($q !== '') {
        $sql .= ' AND (u.email LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR u.hometown LIKE ?)';
        $params = array_fill(0, 4, like_pattern($q));
    }
    if ($f !== '') {
        $sql .= ' AND a.type = ?';
        $params[] = $f;
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY a.type, u.first_name, u.last_name');
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
}

$pageTitle = 'Manage accounts';
require 'header.php';
?>
<?php if ($form !== null): ?>
<section class="page-intro">
    <h1><?= $editing === null ? 'Add account' : 'Edit account' ?></h1>
    <p><?= $editing === null ? 'Create a new member or admin login.' : 'Change this account\'s details. Leave the password blank to keep it.' ?></p>
</section>

<form class="form-card wide" method="post" action="manage_accounts.php" novalidate data-no-ajax>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= $editing === null ? 'create' : 'update' ?>">
    <?php if ($editing !== null): ?><input type="hidden" name="original_email" value="<?= htmlspecialchars($editing) ?>"><?php endif; ?>
    <?php if ($errors): ?>
        <div class="error-list" role="alert">
            <strong>Please fix the following:</strong>
            <ul><?php foreach ($errors as $error): ?><li><?= htmlspecialchars($error) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <div class="field-row">
        <div class="field"><label for="first_name">First name</label>
            <input type="text" id="first_name" name="first_name" value="<?= htmlspecialchars($form['first_name']) ?>"></div>
        <div class="field"><label for="last_name">Last name</label>
            <input type="text" id="last_name" name="last_name" value="<?= htmlspecialchars($form['last_name']) ?>"></div>
    </div>
    <div class="field"><label for="email">Email</label>
        <input type="text" id="email" name="email" inputmode="email" value="<?= htmlspecialchars($form['email']) ?>"></div>
    <div class="field-row">
        <div class="field"><label for="dob">Date of birth (optional)</label>
            <input type="date" id="dob" name="dob" value="<?= htmlspecialchars($form['dob']) ?>"></div>
        <div class="field"><label for="hometown">Hometown</label>
            <input type="text" id="hometown" name="hometown" value="<?= htmlspecialchars($form['hometown']) ?>"></div>
    </div>
    <div class="field-row">
        <fieldset class="field"><legend>Gender</legend>
            <?php foreach (['Female', 'Male'] as $g): ?>
                <label class="choice"><input type="radio" name="gender" value="<?= $g ?>" <?= $form['gender'] === $g ? 'checked' : '' ?>> <?= $g ?></label>
            <?php endforeach; ?>
        </fieldset>
        <div class="field"><label for="type">Account type</label>
            <select id="type" name="type" <?= $editing !== null && $editing === $adminAccount['email'] ? 'disabled' : '' ?>>
                <?php foreach (ACCOUNT_TYPES as $value => $label): ?>
                    <option value="<?= $value ?>" <?= $form['type'] === $value ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($editing !== null && $editing === $adminAccount['email']): ?><small>You cannot change your own account type.</small><?php endif; ?>
        </div>
    </div>
    <div class="field"><label for="password"><?= $editing === null ? 'Password' : 'New password (optional)' ?></label>
        <input type="password" id="password" name="password" autocomplete="new-password">
        <small>At least 8 characters, with 1 number and 1 symbol.</small></div>

    <div class="form-actions">
        <button class="btn" type="submit"><?= $editing === null ? 'Add account' : 'Save changes' ?></button>
        <a class="btn btn-outline" href="manage_accounts.php">Cancel</a>
    </div>
</form>
<?php else: ?>
<section class="page-intro">
    <h1>Manage accounts</h1>
    <p>Add, edit and remove member accounts. Deleting an account removes it from both the profile and login tables.</p>
</section>

<?php flash_show(); ?>
<div class="toolbar">
    <a class="btn" href="manage_accounts.php?add=1">Add account</a>
    <span class="spacer"></span>
</div>
<?= filter_form('Search name, email or hometown', ACCOUNT_TYPES, $q, $f) ?>
<p class="result-count"><?= count($rows) ?> account<?= count($rows) === 1 ? '' : 's' ?></p>

<?php if (!$rows): ?>
    <p class="empty-state">No accounts match.</p>
<?php else: ?>
<div class="table-wrap">
<table class="data-table">
    <thead><tr><th>Name</th><th>Email</th><th>Type</th><th>Gender</th><th>Date of birth</th><th>Hometown</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
        <tr>
            <td><?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?></td>
            <td><?= htmlspecialchars($r['email']) ?></td>
            <td><?= htmlspecialchars(ACCOUNT_TYPES[$r['type']] ?? $r['type']) ?></td>
            <td><?= htmlspecialchars($r['gender']) ?></td>
            <td><?= $r['dob'] ? htmlspecialchars(date('j M Y', strtotime($r['dob']))) : '-' ?></td>
            <td><?= htmlspecialchars($r['hometown']) ?></td>
            <td><div class="cell-actions">
                <a class="btn btn-small btn-outline" href="manage_accounts.php?edit=<?= urlencode($r['email']) ?>">Edit</a>
                <?php if ($r['email'] !== $adminAccount['email']): ?>
                    <?= delete_form(['email' => $r['email']], 'Delete the account for ' . $r['email'] . '? This cannot be undone.') ?>
                <?php endif; ?>
            </div></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
<?php endif; ?>
<p style="margin-top:1.5rem"><a href="mainmenu_admin.php">Back to admin menu</a></p>
<?php require 'footer.php'; ?>
