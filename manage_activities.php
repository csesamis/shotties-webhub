<?php
require_once 'admin_common.php';
require_once 'activities_data.php';

$pdo = db();
handle_status_post('activity_table', 'registration');

/** Validate the add/edit form. Returns a list of error messages (empty = valid). */
function validate_registration_row(PDO $pdo, array $in, array $titles): array
{
    $errors = [];
    foreach (['first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email', 'activity_title' => 'Activity', 'date' => 'Date', 'time' => 'Time'] as $field => $label) {
        if ($in[$field] === '') {
            $errors[] = "$label is required.";
        }
    }
    foreach (['first_name' => 'First name', 'last_name' => 'Last name'] as $field => $label) {
        if ($in[$field] !== '' && !is_valid_name($in[$field])) {
            $errors[] = "$label can only contain letters and spaces (up to 50 characters).";
        }
    }
    if ($in['email'] !== '') {
        if ($message = email_error($in['email'])) {
            $errors[] = $message;
        } else {
            $member = $pdo->prepare('SELECT COUNT(*) FROM user_table WHERE email = ?');
            $member->execute([$in['email']]);
            if ((int) $member->fetchColumn() === 0) {
                $errors[] = 'That email does not belong to a registered member.';
            }
        }
    }
    if ($in['activity_title'] !== '' && !in_array($in['activity_title'], $titles, true)) {
        $errors[] = 'Please choose one of the listed activities.';
    }
    if ($in['date'] !== '') {
        $d = DateTime::createFromFormat('!Y-m-d', $in['date']);
        if (!$d || $d->format('Y-m-d') !== $in['date']) {
            $errors[] = 'Date is not valid.';
        }
    }
    if ($in['time'] !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $in['time'])) {
        $errors[] = 'Time is not valid.';
    }
    if ($in['contact_number'] !== '' && ($message = contact_error($in['contact_number']))) {
        $errors[] = $message;
    }
    return $errors;
}

function find_registration(PDO $pdo, $id): ?array
{
    $id = filter_var($id, FILTER_VALIDATE_INT);
    if ($id === false) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM activity_table WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

$titles = array_column(get_activities(), 'title');
$blank = ['email' => '', 'first_name' => '', 'last_name' => '', 'activity_title' => $titles[0], 'date' => '', 'time' => '', 'contact_number' => ''];
$errors = [];
$form = null;
$editingId = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if (!csrf_valid()) {
        flash_set('Your session expired. Please try again.', 'error');
        redirect_here();
    }

    if ($action === 'delete') {
        $target = find_registration($pdo, $_POST['id'] ?? null);
        if ($target === null) {
            flash_set('That registration no longer exists.', 'error');
        } else {
            $pdo->prepare('DELETE FROM activity_table WHERE id = ?')->execute([$target['id']]);
            flash_set('Deleted the registration for ' . $target['email'] . '.');
        }
        redirect_here();
    }

    if ($action === 'create' || $action === 'update') {
        $isNew = $action === 'create';
        $form = $blank;
        foreach ($blank as $field => $_) {
            $posted = $_POST[$field] ?? '';
            $form[$field] = is_string($posted) ? trim($posted) : '';
        }
        $form['email'] = strtolower($form['email']);
        $original = $isNew ? null : find_registration($pdo, $_POST['id'] ?? null);
        $editingId = $original['id'] ?? null;

        $errors = validate_registration_row($pdo, $form, $titles);
        if (!$isNew && $original === null) {
            $errors[] = 'That registration no longer exists.';
        }
        if (!$errors) {
            // One registration per member per activity.
            $dup = $pdo->prepare('SELECT COUNT(*) FROM activity_table WHERE email = ? AND activity_title = ? AND id <> ?');
            $dup->execute([$form['email'], $form['activity_title'], $original['id'] ?? 0]);
            if ((int) $dup->fetchColumn() > 0) {
                $errors[] = 'That member is already registered for this activity.';
            }
        }

        if (!$errors) {
            $contact = $form['contact_number'] === '' ? null : $form['contact_number'];
            $time = $form['time'] . ':00';
            if ($isNew) {
                $pdo->prepare("INSERT INTO activity_table (email, first_name, last_name, activity_title, date, time, contact_number, status) VALUES (?,?,?,?,?,?,?,'pending')")
                    ->execute([$form['email'], $form['first_name'], $form['last_name'], $form['activity_title'], $form['date'], $time, $contact]);
            } else {
                $pdo->prepare('UPDATE activity_table SET email = ?, first_name = ?, last_name = ?, activity_title = ?, date = ?, time = ?, contact_number = ? WHERE id = ?')
                    ->execute([$form['email'], $form['first_name'], $form['last_name'], $form['activity_title'], $form['date'], $time, $contact, $original['id']]);
            }
            flash_set($isNew ? 'Added a registration for ' . $form['email'] . ' (pending).' : 'Saved changes to the registration for ' . $form['email'] . '.');
            redirect_here();
        }
    }
} elseif (isset($_GET['add'])) {
    $form = $blank;
} elseif (isset($_GET['edit'])) {
    $found = find_registration($pdo, $_GET['edit']);
    if ($found === null) {
        flash_set('That registration no longer exists.', 'error');
        redirect_here();
    }
    $editingId = $found['id'];
    $form = array_merge($blank, array_intersect_key($found, $blank), [
        'date' => $found['date'] ?? '',
        'time' => $found['time'] ? substr($found['time'], 0, 5) : '',
        'contact_number' => $found['contact_number'] ?? '',
    ]);
}

$rows = [];
[$q, $f] = list_filters(STATUS_FILTERS);
if ($form === null) {
    $sql = 'SELECT * FROM activity_table WHERE 1=1';
    $params = [];
    if ($q !== '') {
        $sql .= ' AND (email LIKE ? OR first_name LIKE ? OR last_name LIKE ? OR activity_title LIKE ?)';
        $params = array_fill(0, 4, like_pattern($q));
    }
    if ($f !== '') {
        $sql .= ' AND status = ?';
        $params[] = $f;
    }
    $stmt = $pdo->prepare($sql . " ORDER BY FIELD(status, 'pending', 'approved', 'rejected'), date, time");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
}

$pageTitle = 'Manage activities';
require 'header.php';
?>
<?php if ($form !== null): ?>
<section class="page-intro">
    <h1><?= $editingId === null ? 'Add registration' : 'Edit registration' ?></h1>
    <p><?= $editingId === null ? 'New registrations are pending until you approve them.' : 'Change the details of this registration.' ?></p>
</section>

<form class="form-card wide" method="post" action="manage_activities.php" novalidate data-no-ajax>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= $editingId === null ? 'create' : 'update' ?>">
    <?php if ($editingId !== null): ?><input type="hidden" name="id" value="<?= (int) $editingId ?>"><?php endif; ?>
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
    <div class="field-row">
        <div class="field"><label for="email">Member email</label>
            <input type="text" id="email" name="email" inputmode="email" value="<?= htmlspecialchars($form['email']) ?>"></div>
        <div class="field"><label for="contact_number">Contact number</label>
            <input type="text" id="contact_number" name="contact_number" inputmode="tel" value="<?= htmlspecialchars($form['contact_number']) ?>"></div>
    </div>
    <div class="field"><label for="activity_title">Activity</label>
        <select id="activity_title" name="activity_title">
            <?php foreach ($titles as $t): ?><option <?= $form['activity_title'] === $t ? 'selected' : '' ?>><?= htmlspecialchars($t) ?></option><?php endforeach; ?>
        </select></div>
    <div class="field-row">
        <div class="field"><label for="date">Date</label>
            <input type="date" id="date" name="date" value="<?= htmlspecialchars($form['date']) ?>"></div>
        <div class="field"><label for="time">Time</label>
            <input type="time" id="time" name="time" value="<?= htmlspecialchars($form['time']) ?>"></div>
    </div>

    <div class="form-actions">
        <button class="btn" type="submit"><?= $editingId === null ? 'Add registration' : 'Save changes' ?></button>
        <a class="btn btn-outline" href="manage_activities.php">Cancel</a>
    </div>
</form>
<?php else: ?>
<section class="page-intro">
    <h1>Manage activities</h1>
    <p>Approve or reject registrations for meetups and workshops.</p>
</section>

<?php flash_show(); ?>
<div class="toolbar"><a class="btn" href="manage_activities.php?add=1">Add registration</a></div>
<?= filter_form('Search name, email or activity', STATUS_FILTERS, $q, $f) ?>
<p class="result-count"><?= count($rows) ?> registration<?= count($rows) === 1 ? '' : 's' ?></p>
<p id="admin-live" class="visually-hidden" aria-live="polite"></p>

<?php if (!$rows): ?>
    <p class="empty-state">No registrations match.</p>
<?php else: ?>
<div class="table-wrap">
<table class="data-table">
    <thead><tr><th>Member</th><th>Activity</th><th>Date</th><th>Time</th><th>Contact</th><th>Status</th><th>Review</th><th>Manage</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
        <tr>
            <td><?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?><br><small><?= htmlspecialchars($r['email']) ?></small></td>
            <td><?= htmlspecialchars($r['activity_title']) ?></td>
            <td><?= $r['date'] ? htmlspecialchars(date('j M Y', strtotime($r['date']))) : '-' ?></td>
            <td><?= $r['time'] ? htmlspecialchars(date('g:i A', strtotime($r['time']))) : '-' ?></td>
            <td><?= htmlspecialchars($r['contact_number'] ?? '-') ?></td>
            <td class="status-cell"><?= status_badge($r['status']) ?></td>
            <td><?= status_actions((int) $r['id'], $r['status']) ?></td>
            <td><div class="cell-actions">
                <a class="btn btn-small btn-outline" href="manage_activities.php?edit=<?= (int) $r['id'] ?>">Edit</a>
                <?= delete_form(['id' => $r['id']], 'Delete the registration for ' . $r['email'] . '? This cannot be undone.') ?>
            </div></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<script src="js/admin.js"></script>
<?php endif; ?>
<?php endif; ?>
<p style="margin-top:1.5rem"><a href="mainmenu_admin.php">Back to admin menu</a></p>
<?php require 'footer.php'; ?>
