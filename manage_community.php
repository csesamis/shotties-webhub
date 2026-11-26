<?php
require_once 'admin_common.php';
require_once 'activities_data.php';

$pdo = db();
handle_status_post('community_table', 'contribution');

/** Validate the add/edit form text fields. Returns a list of error messages (empty = valid). */
function validate_contribution(array $in): array
{
    $errors = [];
    $limits = ['first_name' => ['First name', 50], 'last_name' => ['Last name', 50], 'title' => ['Title', 100], 'related_activity' => ['Related activity', 50]];
    foreach ($limits as $field => [$label, $max]) {
        if ($in[$field] === '') {
            $errors[] = "$label is required.";
        } elseif (mb_strlen($in[$field]) > $max) {
            $errors[] = "$label must be $max characters or fewer.";
        }
    }
    foreach (['first_name' => 'First name', 'last_name' => 'Last name'] as $field => $label) {
        if ($in[$field] !== '' && !is_valid_name($in[$field])) {
            $errors[] = "$label can only contain letters and spaces (up to 50 characters).";
        }
    }
    if (mb_strlen($in['description']) > 2000) {
        $errors[] = 'Description must be 2000 characters or fewer.';
    }
    return $errors;
}

function find_contribution(PDO $pdo, $id): ?array
{
    $id = filter_var($id, FILTER_VALIDATE_INT);
    if ($id === false) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM community_table WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

$blank = ['first_name' => '', 'last_name' => '', 'title' => '', 'description' => '', 'related_activity' => ''];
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
        $target = find_contribution($pdo, $_POST['id'] ?? null);
        if ($target === null) {
            flash_set('That contribution no longer exists.', 'error');
        } else {
            $pdo->prepare('DELETE FROM community_table WHERE id = ?')->execute([$target['id']]);
            delete_upload($target['contribution_image']);
            flash_set('Deleted "' . $target['title'] . '".');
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
        $original = $isNew ? null : find_contribution($pdo, $_POST['id'] ?? null);
        $editingId = $original['id'] ?? null;

        $errors = validate_contribution($form);
        if (!$isNew && $original === null) {
            $errors[] = 'That contribution no longer exists.';
        }
        if ($isNew && empty($_FILES['contribution_image']['name'])) {
            $errors[] = 'Please choose an image.';
        }

        $image = ['path' => null, 'error' => null];
        if (!$errors) {
            $image = handle_upload('contribution_image', 'community_images', UPLOAD_IMAGE);
            if ($image['error'] !== null) {
                $errors[] = $image['error'];
            }
        }

        if (!$errors) {
            try {
                if ($isNew) {
                    // A new entry waits for review, like one a member would send.
                    $pdo->prepare("INSERT INTO community_table (first_name, last_name, title, description, contribution_image, related_activity, status) VALUES (?,?,?,?,?,?,'pending')")
                        ->execute([$form['first_name'], $form['last_name'], $form['title'], $form['description'], $image['path'], $form['related_activity']]);
                } else {
                    $pdo->prepare('UPDATE community_table SET first_name = ?, last_name = ?, title = ?, description = ?, contribution_image = ?, related_activity = ? WHERE id = ?')
                        ->execute([$form['first_name'], $form['last_name'], $form['title'], $form['description'], $image['path'] ?? $original['contribution_image'], $form['related_activity'], $original['id']]);
                    if ($image['path'] !== null) {
                        delete_upload($original['contribution_image']);
                    }
                }
                flash_set($isNew ? 'Added "' . $form['title'] . '" (pending review).' : 'Saved changes to "' . $form['title'] . '".');
                redirect_here();
            } catch (PDOException $e) {
                delete_upload($image['path']);
                error_log('Community save failed: ' . $e->getMessage());
                $errors[] = 'Sorry, the contribution could not be saved. Please try again.';
            }
        } else {
            delete_upload($image['path']);
        }
    }
} elseif (isset($_GET['add'])) {
    $form = $blank;
} elseif (isset($_GET['edit'])) {
    $found = find_contribution($pdo, $_GET['edit']);
    if ($found === null) {
        flash_set('That contribution no longer exists.', 'error');
        redirect_here();
    }
    $editingId = $found['id'];
    $form = array_merge($blank, array_intersect_key($found, $blank), ['description' => $found['description'] ?? '']);
}

$rows = [];
[$q, $f] = list_filters(STATUS_FILTERS);
if ($form === null) {
    $sql = 'SELECT * FROM community_table WHERE 1=1';
    $params = [];
    if ($q !== '') {
        $sql .= ' AND (title LIKE ? OR first_name LIKE ? OR last_name LIKE ? OR related_activity LIKE ?)';
        $params = array_fill(0, 4, like_pattern($q));
    }
    if ($f !== '') {
        $sql .= ' AND status = ?';
        $params[] = $f;
    }
    $stmt = $pdo->prepare($sql . " ORDER BY FIELD(status, 'pending', 'approved', 'rejected'), id DESC");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
}

$pageTitle = 'Manage community';
require 'header.php';
?>
<?php if ($form !== null): ?>
<section class="page-intro">
    <h1><?= $editingId === null ? 'Add contribution' : 'Edit contribution' ?></h1>
    <p><?= $editingId === null ? 'New entries are pending until you approve them.' : 'Change the details of this contribution.' ?></p>
</section>

<form class="form-card wide" method="post" action="manage_community.php" enctype="multipart/form-data" novalidate data-no-ajax>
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
        <div class="field"><label for="first_name">Contributor first name</label>
            <input type="text" id="first_name" name="first_name" value="<?= htmlspecialchars($form['first_name']) ?>"></div>
        <div class="field"><label for="last_name">Contributor last name</label>
            <input type="text" id="last_name" name="last_name" value="<?= htmlspecialchars($form['last_name']) ?>"></div>
    </div>
    <div class="field"><label for="title">Title</label>
        <input type="text" id="title" name="title" maxlength="100" value="<?= htmlspecialchars($form['title']) ?>"></div>
    <div class="field"><label for="related_activity">Related activity or item</label>
        <input type="text" id="related_activity" name="related_activity" maxlength="50" list="related-options" value="<?= htmlspecialchars($form['related_activity']) ?>">
        <datalist id="related-options"><?php foreach (get_activities() as $a): ?><option value="<?= htmlspecialchars($a['title']) ?>"><?php endforeach; ?></datalist></div>
    <div class="field"><label for="description">Description</label>
        <textarea id="description" name="description" maxlength="2000"><?= htmlspecialchars($form['description']) ?></textarea></div>
    <div class="field"><label for="contribution_image">Image (JPG, JPEG or PNG, up to 5 MB)<?= $editingId !== null ? ' - choose a file only to replace the current one' : '' ?></label>
        <input type="file" id="contribution_image" name="contribution_image" accept=".jpg,.jpeg,.png,image/jpeg,image/png"></div>

    <div class="form-actions">
        <button class="btn" type="submit"><?= $editingId === null ? 'Add contribution' : 'Save changes' ?></button>
        <a class="btn btn-outline" href="manage_community.php">Cancel</a>
    </div>
</form>
<?php else: ?>
<section class="page-intro">
    <h1>Manage community</h1>
    <p>Approve or reject contributions. Only approved ones are shown to members.</p>
</section>

<?php flash_show(); ?>
<div class="toolbar"><a class="btn" href="manage_community.php?add=1">Add contribution</a></div>
<?= filter_form('Search title, contributor or activity', STATUS_FILTERS, $q, $f) ?>
<p class="result-count"><?= count($rows) ?> contribution<?= count($rows) === 1 ? '' : 's' ?></p>
<p id="admin-live" class="visually-hidden" aria-live="polite"></p>

<?php if (!$rows): ?>
    <p class="empty-state">No contributions match.</p>
<?php else: ?>
<div class="table-wrap">
<table class="data-table">
    <thead><tr><th>Image</th><th>Title</th><th>Contributor</th><th>Related to</th><th>Status</th><th>Review</th><th>Manage</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
        <tr>
            <td><?php if ($r['contribution_image']): ?><img class="thumb" src="<?= htmlspecialchars($r['contribution_image']) ?>" alt="" loading="lazy"><?php endif; ?></td>
            <td><?= htmlspecialchars($r['title']) ?></td>
            <td><?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?></td>
            <td><?= htmlspecialchars($r['related_activity']) ?></td>
            <td class="status-cell"><?= status_badge($r['status']) ?></td>
            <td><?= status_actions((int) $r['id'], $r['status']) ?></td>
            <td><div class="cell-actions">
                <a class="btn btn-small btn-outline" href="manage_community.php?edit=<?= (int) $r['id'] ?>">Edit</a>
                <?= delete_form(['id' => $r['id']], 'Delete "' . $r['title'] . '"? This cannot be undone.') ?>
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
