<?php
// Shared page header. Set $pageTitle before including this file.
require_once __DIR__ . '/auth.php';
$pageTitle = $pageTitle ?? 'ShottiesHub';
$showNav   = $showNav ?? true;
$account   = current_account();
$loggedIn  = $account !== null;
$isAdmin   = $loggedIn && $account['type'] === 'admin';
$current   = basename($_SERVER['SCRIPT_NAME'] ?? '');
/** aria-current marker for the nav link that matches the page being shown. */
$here = static fn(string ...$files): string => in_array($current, $files, true) ? ' aria-current="page"' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($pageTitle) ?> | ShottiesHub</title>
    <link rel="preload" href="fonts/jakarta.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="style/style.css">
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<header class="site-header<?= $isAdmin ? ' is-admin' : '' ?>">
    <a class="brand" href="index.php"><span class="brand-mark" aria-hidden="true">S</span>ShottiesHub<?= $isAdmin ? ' <span class="admin-tag">Admin</span>' : '' ?></a>
<?php if ($showNav): ?>
    <nav class="site-nav" aria-label="Main navigation">
        <a href="index.php"<?= $here('index.php') ?>>Home</a>
<?php if ($isAdmin): ?>
        <a href="mainmenu_admin.php"<?= $here('mainmenu_admin.php', 'manage_accounts.php', 'manage_community.php', 'manage_activities.php', 'manage_smart_feature.php') ?>>Admin menu</a>
        <a class="btn btn-small" href="logout.php">Log out</a>
<?php elseif ($loggedIn): ?>
        <a href="mainmenu.php"<?= $here('mainmenu.php', 'catalog.php', 'activities.php', 'activity_reg.php', 'community.php', 'community_detail.php', 'trade_check.php', 'smart_feature_add.php', 'order.php') ?>>Menu</a>
        <a href="update_profile.php"<?= $here('update_profile.php') ?>>View profile</a>
        <a class="btn btn-small" href="logout.php">Log out</a>
<?php else: ?>
        <a href="mainmenu.php"<?= $here('mainmenu.php', 'catalog.php', 'activities.php', 'activity_reg.php', 'community.php', 'community_detail.php', 'trade_check.php', 'smart_feature_add.php', 'order.php') ?>>Menu</a>
        <a href="login.php"<?= $here('login.php') ?>>Log in</a>
        <a class="btn btn-small" href="registration.php">Register</a>
<?php endif; ?>
    </nav>
<?php endif; ?>
</header>
<main id="main">