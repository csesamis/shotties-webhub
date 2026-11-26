<?php
require_once 'auth.php';
require_once 'db.php';
require_login('user');

$stmt = db()->prepare('SELECT first_name FROM user_table WHERE email = ?');
$stmt->execute([$_SESSION['email']]);
$name = $stmt->fetchColumn() ?: null;

$pageTitle = 'Main menu';
require 'header.php';

// Menu options: title, description, target page, optional tag, image
$options = [
    ['Catalogue',     'Browse albums, lightsticks, photocards and more, priced in RM.', 'catalog.php',       '',                         'img/pic1.jpeg'],
    ['Activities',    'Meetups and trading sessions. See dates, prices and venues.',   'activities.php',    '',                         'img/pic2.jpeg'],
    ['Community',     'See what other Shotties are collecting and sharing.',           'community.php',     '',                         'img/pic3.jpeg'],
    ['Trade Checker', 'Check whether a photocard trade is fair before you agree.',     'trade_check.php', '', 'img/pic4.jpeg'],
];
?>
<section class="page-intro">
    <h1><?= $name ? 'Welcome back, ' . htmlspecialchars($name) : 'Main menu' ?></h1>
    <p>Pick where you want to go.</p>
</section>

<section class="menu-grid" aria-label="Site sections">
<?php foreach ($options as [$title, $desc, $link, $tag, $image]): ?>
    <a class="menu-card" href="<?= $link ?>">
        <img class="menu-card-image" src="<?= htmlspecialchars($image) ?>" alt="">
        <h2><?= htmlspecialchars($title) ?></h2>
        <p><?= htmlspecialchars($desc) ?></p>
        <?php if ($tag): ?><span class="tag"><?= htmlspecialchars($tag) ?></span><?php endif; ?>
    </a>
<?php endforeach; ?>
</section>
<p class="menu-extra">Know a card the Trade Checker is missing? <a href="smart_feature_add.php">Contribute an entry</a>.</p>
<?php require 'footer.php'; ?>