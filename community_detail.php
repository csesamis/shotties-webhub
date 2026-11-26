<?php
require_once 'auth.php';
require_once 'db.php';
require_once 'functions.php';
require_once 'activities_data.php';
require_once 'catalog_data.php';
require_login('user');

/**
 * Find the page a contribution's "related" label should link to:
 * an activity title -> activities.php, a catalogue item name -> its catalogue section.
 */
function find_related_link(string $related): ?string
{
    $wanted = strtolower($related);
    foreach (get_activities() as $activity) {
        if (strtolower($activity['title']) === $wanted) {
            return 'activities.php';
        }
    }
    foreach (get_catalog() as $category => $data) {
        foreach ($data['items'] as [$name]) {
            if (strtolower($name) === $wanted) {
                return 'catalog.php#' . slugify($category);
            }
        }
    }
    return null;
}

// Look up one approved contribution by its ID.
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$contribution = null;
if ($id !== false && $id !== null) {
    $stmt = db()->prepare("SELECT * FROM community_table WHERE id = ? AND status = 'approved'");
    $stmt->execute([$id]);
    $contribution = $stmt->fetch() ?: null;
}
if ($contribution === null) {
    http_response_code(404);
}

$pageTitle = $contribution['title'] ?? 'Contribution not found';
require 'header.php';
?>
<?php if ($contribution === null): ?>
<section class="page-intro">
    <h1>Contribution not found</h1>
    <p>That post doesn't exist or may have been removed.</p>
    <p style="margin-top:1.5rem"><a class="btn" href="community.php">Back to community</a></p>
</section>
<?php else:
    $related = $contribution['related_activity'];
    $link    = find_related_link($related);
?>
<article class="detail">
    <div class="detail-media">
        <?php render_media($contribution['contribution_image'] ?? '', $contribution['title'], 'detail-image'); ?>
    </div>
    <div class="detail-info">
        <h1><?= htmlspecialchars($contribution['title']) ?></h1>
        <dl class="activity-details">
            <div><dt>Contributor</dt><dd><?= htmlspecialchars($contribution['first_name'] . ' ' . $contribution['last_name']) ?></dd></div>
            <div>
                <dt>Related to</dt>
                <dd>
                    <?php if ($link): ?>
                        <a href="<?= htmlspecialchars($link) ?>"><?= htmlspecialchars($related) ?></a>
                    <?php else: ?>
                        <?= htmlspecialchars($related) ?>
                    <?php endif; ?>
                </dd>
            </div>
        </dl>
        <p><?= htmlspecialchars($contribution['description'] ?? '') ?></p>
        <a class="btn btn-outline" href="community.php">Back to community</a>
    </div>
</article>
<?php endif; ?>
<?php require 'footer.php'; ?>
