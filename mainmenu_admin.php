<?php
require_once 'auth.php';
require_once 'db.php';
$account = require_login('admin');

$pdo = db();
$users = (int) $pdo->query('SELECT COUNT(*) FROM user_table')->fetchColumn();
$pending = [];
foreach (['community_table', 'activity_table', 'smart_feature_table'] as $table) {
    $pending[$table] = (int) $pdo->query("SELECT COUNT(*) FROM `$table` WHERE status = 'pending'")->fetchColumn();
}

/** "3 pending" or "Nothing waiting". */
function waiting(int $n): string
{
    return $n === 0 ? 'Nothing waiting' : "$n pending";
}

$options = [
    ['Manage accounts',       'Add, edit and remove member accounts.',                            'manage_accounts.php',      "$users accounts"],
    ['Manage community',      'Review, approve, edit and remove community contributions.',        'manage_community.php',     waiting($pending['community_table'])],
    ['Manage activities',     'Review and manage activity registrations.',                        'manage_activities.php',    waiting($pending['activity_table'])],
    ['Manage Trade Checker',  'Review the cards members contributed to the Trade Checker.',       'manage_smart_feature.php', waiting($pending['smart_feature_table'])],
];

$pageTitle = 'Admin menu';
require 'header.php';
?>
<section class="page-intro">
    <h1>Admin menu</h1>
    <p>Signed in as <?= htmlspecialchars($account['email']) ?>. Pick an area to manage.</p>
</section>

<section class="menu-grid" aria-label="Admin sections">
<?php foreach ($options as [$title, $desc, $link, $tag]): ?>
    <a class="menu-card" href="<?= $link ?>">
        <h2><?= htmlspecialchars($title) ?></h2>
        <p><?= htmlspecialchars($desc) ?></p>
        <span class="tag"><?= htmlspecialchars($tag) ?></span>
    </a>
<?php endforeach; ?>
</section>
<?php require 'footer.php'; ?>
