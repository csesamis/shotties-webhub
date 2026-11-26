<?php
// Shared page header. Set $pageTitle before including this file.
require_once __DIR__ . '/auth.php';
$pageTitle = $pageTitle ?? 'ShottiesHub';
$showNav   = $showNav ?? true;
$account   = current_account();
$loggedIn  = $account !== null;
$isAdmin   = $loggedIn && $account['type'] === 'admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($pageTitle) ?> | ShottiesHub</title>
    <link rel="stylesheet" href="style/style.css">
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<header class="site-header<?= $isAdmin ? ' is-admin' : '' ?>">
    <a class="brand" href="index.php">ShottiesHub<?= $isAdmin ? ' <span class="admin-tag">Admin</span>' : '' ?></a>
<?php if ($showNav): ?>
    <nav class="site-nav" aria-label="Main navigation">
        <a href="index.php">Home</a>
<?php if ($isAdmin): ?>
        <a href="mainmenu_admin.php">Admin menu</a>
        <a class="btn btn-small" href="logout.php">Log out</a>
<?php elseif ($loggedIn): ?>
        <a href="mainmenu.php">Menu</a>
        <a href="update_profile.php">View profile</a>
        <a class="btn btn-small" href="logout.php">Log out</a>
<?php else: ?>
        <a href="mainmenu.php">Menu</a>
        <a href="login.php">Log in</a>
        <a class="btn btn-small" href="registration.php">Register</a>
<?php endif; ?>
    </nav>
<?php endif; ?>
</header>
<main id="main">