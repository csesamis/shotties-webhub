<?php
require_once 'admin_common.php';

$pdo = db();
handle_status_post('smart_feature_table', 'entry');

function find_entry(PDO $pdo, $id): ?array
{
    $id = filter_var($id, FILTER_VALIDATE_INT);
    if ($id === false) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM smart_feature_table WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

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
        $target = find_entry($pdo, $_POST['id'] ?? null);
        if ($target === null) {
            flash_set('That entry no longer exists.', 'error');
        } else {
            $pdo->prepare('DELETE FROM smart_feature_table WHERE id = ?')->execute([$target['id']]);
            delete_upload($target['item_image']);
            delete_upload($target['description_file']);
            flash_set('Deleted "' . $target['item_name'] . '".');
        }
        redirect_here();
    }

    if ($action === 'update') {
        $original = find_entry($pdo, $_POST['id'] ?? null);
        $editingId = $original['id'] ?? null;
        $form = ['item_name' => trim(input_string($_POST, 'item_name')), 'item_category' => trim(input_string($_POST, 'item_category'))];

        if ($original === null) {
            $errors[] = 'That entry no longer exists.';
        }
        if ($form['item_name'] === '') {
            $errors[] = 'Item name is required.';
        } elseif (mb_strlen($form['item_name']) > 50) {
            $errors[] = 'Item name must be 50 characters or fewer.';
        }
        if (!in_array($form['item_category'], CARD_CATEGORIES, true)) {
            $errors[] = 'Please choose a category from the list.';
        }
        if (!$errors) {
            $dup = $pdo->prepare("SELECT COUNT(*) FROM smart_feature_table WHERE LOWER(item_name) = LOWER(?) AND status <> 'rejected' AND id <> ?");
            $dup->execute([$form['item_name'], $original['id']]);
            if ((int) $dup->fetchColumn() > 0) {
                $errors[] = 'Another entry already uses that name.';
            }
        }

        $image = $pdf = ['path' => null, 'error' => null];
        if (!$errors) {
            $image = handle_upload('item_image', 'smart_feature_images', UPLOAD_IMAGE);
            $pdf   = handle_upload('description', 'smart_feature_description', UPLOAD_PDF);
            foreach ([$image['error'], $pdf['error']] as $uploadError) {
                if ($uploadError !== null) {
                    $errors[] = $uploadError;
                }
            }
        }
        if (!$errors) {
            $pdo->prepare('UPDATE smart_feature_table SET item_name = ?, item_category = ?, item_image = ?, description_file = ? WHERE id = ?')
                ->execute([$form['item_name'], $form['item_category'], $image['path'] ?? $original['item_image'], $pdf['path'] ?? $original['description_file'], $original['id']]);
            if ($image['path'] !== null) { delete_upload($original['item_image']); }
            if ($pdf['path'] !== null) { delete_upload($original['description_file']); }
            flash_set('Saved changes to "' . $form['item_name'] . '".');
            redirect_here();
        }
        delete_upload($image['path']);
        delete_upload($pdf['path']);
    }
} elseif (isset($_GET['edit'])) {
    $found = find_entry($pdo, $_GET['edit']);
    if ($found === null) {
        flash_set('That entry no longer exists.', 'error');
        redirect_here();
    }
    $editingId = $found['id'];
    $form = ['item_name' => $found['item_name'], 'item_category' => $found['item_category']];
}

$rows = [];
[$q, $f] = list_filters(STATUS_FILTERS);
if ($form === null) {
    $sql = 'SELECT * FROM smart_feature_table WHERE 1=1';
    $params = [];
    if ($q !== '') {
        $sql .= ' AND (item_name LIKE ? OR item_category LIKE ? OR submitted_by LIKE ?)';
        $params = array_fill(0, 3, like_pattern($q));
    }
    if ($f !== '') {
        $sql .= ' AND status = ?';
        $params[] = $f;
    }
    $stmt = $pdo->prepare($sql . " ORDER BY FIELD(status, 'pending', 'approved', 'rejected'), id DESC");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
}

$pageTitle = 'Manage Trade Checker';
require 'header.php';
?>
<?php if ($form !== null): ?>
<section class="page-intro">
    <h1>Edit entry</h1>
    <p>Change the details of this Trade Checker entry.</p>
</section>

<form class="form-card wide" method="post" action="manage_smart_feature.php" enctype="multipart/form-data" novalidate data-no-ajax>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="update">
    <input type="hidden" name="id" value="<?= (int) $editingId ?>">
    <?php if ($errors): ?>
        <div class="error-list" role="alert">
            <strong>Please fix the following:</strong>
            <ul><?php foreach ($errors as $error): ?><li><?= htmlspecialchars($error) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <div class="field"><label for="item_name">Item name</label>
        <input type="text" id="item_name" name="item_name" maxlength="50" value="<?= htmlspecialchars($form['item_name']) ?>"></div>
    <div class="field"><label for="item_category">Category</label>
        <select id="item_category" name="item_category">
            <?php foreach (CARD_CATEGORIES as $c): ?><option <?= $form['item_category'] === $c ? 'selected' : '' ?>><?= htmlspecialchars($c) ?></option><?php endforeach; ?>
        </select></div>
    <div class="field"><label for="item_image">Replace image (JPG, JPEG or PNG, up to 5 MB, optional)</label>
        <input type="file" id="item_image" name="item_image" accept=".jpg,.jpeg,.png,image/jpeg,image/png"></div>
    <div class="field"><label for="description">Replace PDF description (up to 7 MB, optional)</label>
        <input type="file" id="description" name="description" accept=".pdf,application/pdf"></div>

    <div class="form-actions">
        <button class="btn" type="submit">Save changes</button>
        <a class="btn btn-outline" href="manage_smart_feature.php">Cancel</a>
    </div>
</form>
<?php else: ?>
<section class="page-intro">
    <h1>Manage Trade Checker</h1>
    <p>Review cards contributed by members. Only approved entries appear in the Trade Checker.</p>
</section>

<?php flash_show(); ?>
<?= filter_form('Search name, category or contributor', STATUS_FILTERS, $q, $f) ?>
<p class="result-count"><?= count($rows) ?> entr<?= count($rows) === 1 ? 'y' : 'ies' ?></p>
<p id="admin-live" class="visually-hidden" aria-live="polite"></p>

<?php if (!$rows): ?>
    <p class="empty-state">No entries match.</p>
<?php else: ?>
<div class="table-wrap">
<table class="data-table">
    <thead><tr><th>Image</th><th>Name</th><th>Category</th><th>PDF</th><th>Contributor</th><th>Status</th><th>Review</th><th>Manage</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
        <tr>
            <td><?php if ($r['item_image']): ?><img class="thumb" src="<?= htmlspecialchars($r['item_image']) ?>" alt="" loading="lazy"><?php endif; ?></td>
            <td><?= htmlspecialchars($r['item_name']) ?></td>
            <td><?= htmlspecialchars($r['item_category']) ?></td>
            <td><?php if ($r['description_file']): ?><a href="<?= htmlspecialchars($r['description_file']) ?>" target="_blank" rel="noopener">Open</a><?php else: ?>-<?php endif; ?></td>
            <td><?= htmlspecialchars($r['submitted_by'] ?? '-') ?></td>
            <td class="status-cell"><?= status_badge($r['status']) ?></td>
            <td><?= status_actions((int) $r['id'], $r['status']) ?></td>
            <td><div class="cell-actions">
                <a class="btn btn-small btn-outline" href="manage_smart_feature.php?edit=<?= (int) $r['id'] ?>">Edit</a>
                <?= delete_form(['id' => $r['id']], 'Delete "' . $r['item_name'] . '"? This cannot be undone.') ?>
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
