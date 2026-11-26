<?php
require_once 'auth.php';
require_once 'db.php';
require_once 'functions.php';
require_once 'activities_data.php';
$account = require_login('user');

$pdo = db();

// How many people are confirmed for each activity.
$confirmed = $pdo->query("SELECT activity_title, COUNT(*) AS total FROM activity_table WHERE status = 'approved' GROUP BY activity_title")
    ->fetchAll(PDO::FETCH_KEY_PAIR);

// This member's own registrations, keyed by activity title.
$stmt = $pdo->prepare('SELECT activity_title, date, time, status FROM activity_table WHERE email = ? ORDER BY date, time');
$stmt->execute([$account['email']]);
$mine = $stmt->fetchAll();
$myStatus = array_column($mine, 'status', 'activity_title');

$activities = get_activities();
$pageTitle = 'Activities';
require 'header.php';
?>
<section class="page-intro">
    <h1>Activities</h1>
    <p>Meetups and workshops for Shotties in Kuching. Pick one and register.</p>
</section>

<section class="activity-list" aria-label="Upcoming activities">
<?php foreach ($activities as $a):
    $end = (clone $a['when'])->modify("+{$a['hours']} hours");
    $count = (int) ($confirmed[$a['title']] ?? 0);
?>
    <article class="activity-card">
        <div class="activity-head">
            <h2><?= htmlspecialchars($a['title']) ?></h2>
            <span class="tag"><?= htmlspecialchars($a['type']) ?></span>
        </div>
        <p><?= htmlspecialchars($a['about']) ?></p>
        <dl class="activity-details">
            <div><dt>Date</dt><dd><?= $a['when']->format('D, j M Y') ?></dd></div>
            <div><dt>Time</dt><dd><?= $a['when']->format('g:i A') ?> to <?= $end->format('g:i A') ?></dd></div>
            <div><dt>Price</dt><dd>RM <?= number_format($a['price'], 2) ?></dd></div>
            <div><dt>Confirmed</dt><dd><?= $count ?> <?= $count === 1 ? 'person' : 'people' ?></dd></div>
            <div><dt>Venue</dt><dd><?= htmlspecialchars($a['venue']) ?></dd></div>
        </dl>
        <?php if (isset($myStatus[$a['title']])): ?>
            <p class="my-status">Your registration: <?= status_badge($myStatus[$a['title']]) ?></p>
        <?php else: ?>
            <a class="btn" href="activity_reg.php?activity=<?= urlencode($a['id']) ?>">Register</a>
        <?php endif; ?>
    </article>
<?php endforeach; ?>
</section>

<section class="my-activity" aria-labelledby="my-activity-title">
    <h2 id="my-activity-title">My registrations</h2>
    <?php if (!$mine): ?>
        <p class="empty-state">You have not registered for anything yet. Pick an activity above to get started.</p>
    <?php else: ?>
        <ul class="booking-list">
            <?php foreach ($mine as $row): ?>
                <li>
                    <strong><?= htmlspecialchars($row['activity_title']) ?></strong>
                    <span><?= htmlspecialchars(date('D, j M Y', strtotime($row['date']))) ?>, <?= htmlspecialchars(date('g:i A', strtotime($row['time']))) ?></span>
                    <?= status_badge($row['status']) ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
<?php require 'footer.php'; ?>
