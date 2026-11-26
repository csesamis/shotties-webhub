<?php
require_once 'auth.php';
require_once 'db.php';
require_once 'functions.php';
require_login('user');

const MAX_RESULTS = 6;

/**
 * Find approved entries for a search, best first. Names that contain the search (or share its
 * category) match directly. Only when none do, close spellings count too, so "ohuyl" still finds Ohyul.
 */
function find_matches(array $entries, string $query): array
{
    $needle = mb_strtolower($query);
    $direct = [];
    $fuzzy = [];

    foreach ($entries as $entry) {
        $name = mb_strtolower($entry['item_name']);
        $category = mb_strtolower($entry['item_category']);

        if ($name === $needle) {
            $direct[] = [0, $entry];
        } elseif (str_contains($name, $needle)) {
            $direct[] = [1, $entry];
        } elseif (str_contains($category, $needle)) {
            $direct[] = [2, $entry];
        } else {
            // Typo tolerance: compare the search with the whole name and with each word in it.
            $allowed = strlen($needle) < 5 ? 1 : 2;
            $best = levenshtein($needle, $name);
            foreach (preg_split('/\s+/', $name) as $word) {
                $best = min($best, levenshtein($needle, $word));
            }
            if ($best <= $allowed) {
                $fuzzy[] = [$best, $entry];
            }
        }
    }

    $scored = $direct ?: $fuzzy;
    usort($scored, fn($a, $b) => $a[0] <=> $b[0] ?: strcasecmp($a[1]['item_name'], $b[1]['item_name']));
    return array_slice(array_column($scored, 1), 0, MAX_RESULTS);
}

// Only approved entries can ever appear as a result.
$entries = db()->query("SELECT item_name, item_category, item_image, description_file FROM smart_feature_table WHERE status = 'approved' ORDER BY item_name")->fetchAll();

$query = trim(input_string($_GET, 'q'));
$searched = $query !== '';
$matches = $searched ? find_matches($entries, mb_substr($query, 0, 50)) : [];

$pageTitle = 'Trade Checker';
require 'header.php';
?>
<section class="page-intro">
    <h1>Trade Checker</h1>
    <p>Look up a photocard or collectible to see what it is, what it looks like, and download its description before you agree to a trade.</p>
</section>

<form class="toolbar finder" action="trade_check.php" method="get" role="search">
    <label class="visually-hidden" for="q">Card name</label>
    <input type="search" id="q" name="q" value="<?= htmlspecialchars($query) ?>" maxlength="50" list="card-names" placeholder="Search a card, e.g. Ohyul photocard" autocomplete="off" autofocus>
    <datalist id="card-names">
        <?php foreach ($entries as $e): ?><option value="<?= htmlspecialchars($e['item_name']) ?>"><?php endforeach; ?>
    </datalist>
    <button class="btn" type="submit">Check</button>
</form>

<?php if (!$searched): ?>
    <p class="result-count"><?= count($entries) ?> approved card<?= count($entries) === 1 ? '' : 's' ?> to look up. Start typing to see suggestions.</p>
<?php elseif (!$matches): ?>
    <p class="empty-state" role="status">No matching data available for "<?= htmlspecialchars($query) ?>". Check the spelling, or <a href="smart_feature_add.php">contribute the card</a> so it can be added.</p>
<?php else: ?>
    <p class="result-count" role="status"><?= count($matches) ?> result<?= count($matches) === 1 ? '' : 's' ?> for "<?= htmlspecialchars($query) ?>"</p>
    <section class="result-grid" aria-label="Search results">
    <?php foreach ($matches as $i => $m): ?>
        <article class="result-card<?= $i === 0 ? ' best' : '' ?>">
            <?php if ($m['item_image']): ?>
                <img class="result-image" src="<?= htmlspecialchars($m['item_image']) ?>" alt="<?= htmlspecialchars($m['item_name']) ?>" loading="lazy">
            <?php endif; ?>
            <div class="result-body">
                <?php if ($i === 0): ?><span class="tag">Best match</span><?php endif; ?>
                <h2><?= htmlspecialchars($m['item_name']) ?></h2>
                <p class="item-note"><?= htmlspecialchars($m['item_category']) ?></p>
                <?php if ($m['description_file']): ?>
                    <a class="btn btn-small" href="<?= htmlspecialchars($m['description_file']) ?>" download>Download PDF description</a>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
    </section>
<?php endif; ?>

<p class="menu-extra" style="margin-top:2rem">Know a card that is missing? <a href="smart_feature_add.php">Contribute an entry</a>. <a href="mainmenu.php">Back to menu</a></p>
<?php require 'footer.php'; ?>
