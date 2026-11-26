<?php
require_once 'auth.php';
require_once 'db.php';
require_once 'functions.php';
require_login('user');

// Only contributions an admin has approved are shown to members.
$contributions = db()->query("SELECT id, first_name, last_name, title, contribution_image, related_activity FROM community_table WHERE status = 'approved' ORDER BY id DESC")->fetchAll();

$pageTitle = 'Community';
require 'header.php';
?>
<section class="page-intro">
    <h1>Community</h1>
    <p>See what other Shotties are collecting, making and sharing. Select a card to see the full post.</p>
</section>

<?php if (!$contributions): ?>
    <p class="empty-state">No contributions yet. Check back soon.</p>
<?php else: ?>
<section class="community-grid" aria-label="Community contributions">
    <?php foreach ($contributions as $c): ?>
        <a class="community-card" href="community_detail.php?id=<?= (int) $c['id'] ?>">
            <?php render_media($c['contribution_image'] ?? '', $c['title'], 'community-media'); ?>
            <div class="community-body">
                <h2><?= htmlspecialchars($c['title']) ?></h2>
                <p>by <?= htmlspecialchars($c['first_name'] . ' ' . $c['last_name']) ?></p>
                <span class="tag"><?= htmlspecialchars($c['related_activity']) ?></span>
            </div>
        </a>
    <?php endforeach; ?>
</section>
<?php endif; ?>
<?php require 'footer.php'; ?>
