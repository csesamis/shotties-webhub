<?php
require_once 'auth.php';
require_once 'db.php';
require_once 'functions.php';
require_once 'uploads.php';

$account = current_account();
$allowed = $account !== null && $account['type'] === 'user';

$values = ['item_name' => '', 'item_category' => CARD_CATEGORIES[0]];
$errors = [];

if ($allowed && $_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($values as $field => $_) {
        $posted = $_POST[$field] ?? '';
        $values[$field] = is_string($posted) ? trim($posted) : '';
    }

    if (!csrf_valid()) {
        $errors[] = 'Your session expired. Please try again.';
    }
    if ($values['item_name'] === '') {
        $errors[] = 'Item name is required.';
    } elseif (mb_strlen($values['item_name']) > 50) {
        $errors[] = 'Item name must be 50 characters or fewer.';
    }
    if (!in_array($values['item_category'], CARD_CATEGORIES, true)) {
        $errors[] = 'Please choose a category from the list.';
    }
    // Both files are required so every entry can show an image and offer a PDF download.
    foreach (['item_image' => 'Please choose an image.', 'description' => 'Please choose a PDF description.'] as $field => $message) {
        if (empty($_FILES[$field]['name'])) {
            $errors[] = $message;
        }
    }

    $pdo = db();
    if (!$errors) {
        $dup = $pdo->prepare("SELECT COUNT(*) FROM smart_feature_table WHERE LOWER(item_name) = LOWER(?) AND status <> 'rejected'");
        $dup->execute([$values['item_name']]);
        if ((int) $dup->fetchColumn() > 0) {
            $errors[] = 'An entry with that name already exists or is waiting for review.';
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
        if ($errors) {
            delete_upload($image['path']);
            delete_upload($pdf['path']);
        }
    }

    if (!$errors) {
        try {
            $pdo->prepare("INSERT INTO smart_feature_table (item_name, item_category, item_image, description_file, status, submitted_by) VALUES (?,?,?,?,'pending',?)")
                ->execute([$values['item_name'], $values['item_category'], $image['path'], $pdf['path'], $account['email']]);
            $_SESSION['sf_done'] = $values['item_name'];
            header('Location: smart_feature_add.php?submitted=1');
            exit;
        } catch (PDOException $e) {
            delete_upload($image['path']);
            delete_upload($pdf['path']);
            error_log('Smart feature insert failed: ' . $e->getMessage());
            $errors[] = 'Sorry, we could not save your entry. Please try again later.';
        }
    }
}

$done = null;
if (isset($_GET['submitted']) && isset($_SESSION['sf_done'])) {
    $done = $_SESSION['sf_done'];
    unset($_SESSION['sf_done']);
}

$pageTitle = 'Contribute to Trade Checker';
require 'header.php';
?>
<?php if (!$allowed): ?>
<section class="page-intro">
    <h1>Log in to contribute</h1>
    <p>You need a member account to add an entry to the Trade Checker.</p>
    <p style="margin-top:1.5rem">
        <a class="btn" href="login.php">Log in</a>
        <a class="btn btn-outline" href="registration.php">Register</a>
    </p>
</section>
<?php elseif ($done): ?>
<section class="page-intro">
    <h1>Thank you, Shottie!</h1>
    <p><strong><?= htmlspecialchars($done) ?></strong> has been submitted and is waiting for an admin to review it. Once approved, it will appear in the Trade Checker.</p>
    <p style="margin-top:1.5rem">
        <a class="btn" href="smart_feature_add.php">Add another</a>
        <a class="btn btn-outline" href="trade_check.php">Go to Trade Checker</a>
    </p>
</section>
<?php else: ?>
<section class="page-intro">
    <h1>Contribute to Trade Checker</h1>
    <p>Know a card we're missing? Add it with a photo and a short PDF description. An admin reviews every entry before it appears.</p>
</section>

<form class="form-card" action="smart_feature_add.php" method="post" enctype="multipart/form-data" novalidate data-no-ajax>
    <?= csrf_field() ?>
    <?php if ($errors): ?>
        <div class="error-list" role="alert">
            <strong>Please fix the following:</strong>
            <ul><?php foreach ($errors as $error): ?><li><?= htmlspecialchars($error) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <div class="field">
        <label for="item_name">Item name</label>
        <input type="text" id="item_name" name="item_name" maxlength="50" value="<?= htmlspecialchars($values['item_name']) ?>" placeholder="e.g. Ohyul photocard">
    </div>
    <div class="field">
        <label for="item_category">Category</label>
        <select id="item_category" name="item_category">
            <?php foreach (CARD_CATEGORIES as $category): ?>
                <option <?= $values['item_category'] === $category ? 'selected' : '' ?>><?= htmlspecialchars($category) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="item_image">Image (JPG, JPEG or PNG, up to 5 MB)</label>
        <input type="file" id="item_image" name="item_image" accept=".jpg,.jpeg,.png,image/jpeg,image/png">
    </div>
    <div class="field">
        <label for="description">Description (PDF only, up to 7 MB)</label>
        <input type="file" id="description" name="description" accept=".pdf,application/pdf">
    </div>

    <div class="form-actions">
        <button class="btn" type="submit">Submit entry</button>
        <a class="btn btn-outline" href="trade_check.php">Cancel</a>
    </div>
</form>
<?php endif; ?>
<?php require 'footer.php'; ?>
