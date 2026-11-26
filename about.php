<?php
require_once 'auth.php';

$pageTitle = 'About';

// Paste the unlisted YouTube link here once the demo video is uploaded.
$videoUrl = '';

require 'header.php';
?>
<section class="page-intro">
    <h1>About ShottiesHub</h1>
    <p>A report on how Assignment 2 went.</p>
</section>

<div class="about">
    <section>
        <h2>What tasks have I not attempted or not completed?</h2>
        <ul>
            <li>Every task in the brief is attempted and working.</li>
            <li>The Trade Checker finds cards by name, category or a close spelling. It does not use image recognition or an outside service.</li>
            <li>The catalogue's Order buttons still lead to a placeholder page, because ordering is not part of this assignment.</li>
            <li>The admin tables show every row on one page, without pagination.</li>
            <li>The demo video has not been added yet. Its link will appear below.</li>
        </ul>
    </section>

    <section>
        <h2>Which parts did I have the most trouble with?</h2>
        <ul>
            <li>Moving from text files to a database. Every page that read the old session or data file had to change, and the session now stores only the email and account type.</li>
            <li>Making file uploads safe. Checking the file name is not enough, so each upload is checked for size, extension, real content type and file signature, then saved under a random name.</li>
            <li>Keeping the Spotify player playing between pages. Normal page loads restart it, so pages are loaded in the background and only the content is swapped.</li>
            <li>The Spotify embed on phones. Its play button does not always show or play there, so the player has an "Open in Spotify" button as a fallback.</li>
        </ul>
    </section>

    <section>
        <h2>What would I do better next time?</h2>
        <ul>
            <li>Plan the database and the session design first, before building pages on top of them.</li>
            <li>Write automated tests early, instead of checking each form by hand.</li>
            <li>Add pagination to the admin lists, and a way to approve several entries at once.</li>
            <li>Test on a real phone from the start, not at the end.</li>
        </ul>
    </section>

    <section>
        <h2>What extension features or extra challenges did I attempt?</h2>
        <ul>
            <li>Approve and Reject buttons that update the row in place with JavaScript, with a normal form as the fallback.</li>
            <li>Search and filters on every admin list.</li>
            <li>A Trade Checker with live name suggestions and a spelling-tolerant search.</li>
            <li>A floating Spotify player that keeps playing while visitors move between pages.</li>
            <li>Server-side upload checks (real content type and file signature), random file names, and upload folders that cannot run scripts.</li>
            <li>Security: hashed passwords, prepared statements for every query, a hidden token on every form to block forged requests, and a new session ID at login.</li>
            <li>A responsive layout, skip link, visible keyboard focus and labelled form fields.</li>
            <li>The database and all five tables are created and filled with sample data automatically on first visit.</li>
        </ul>
    </section>

    <section>
        <h2>Video presentation</h2>
        <ul>
            <li>
                <?php if ($videoUrl !== ''): ?>
                    <a href="<?= htmlspecialchars($videoUrl) ?>" target="_blank" rel="noopener">Watch the demo video on YouTube</a>
                <?php else: ?>
                    <em>Demo video link coming soon.</em>
                <?php endif; ?>
            </li>
        </ul>
    </section>

    <section>
        <h2>Notes for testing</h2>
        <ul>
            <li>Start Apache and MySQL in XAMPP, then open <code>COS30020/index.php</code>. The database <code>shotties_hub</code> and its tables are created on the first page load.</li>
            <li>Admin login: <code>admin@swin.edu.my</code> / <code>admin</code>.</li>
            <li>Sample member login: <code>aisyah@example.com</code> / <code>Shottie1!</code> (the other sample members use the same password).</li>
            <li>File names differ slightly from the brief: <code>mainmenu.php</code>, <code>mainmenu_admin.php</code> and <code>trade_check.php</code> (the smart feature page).</li>
            <li>Extra columns beyond the brief: <code>activity_title</code> in the activity table, <code>title</code> and <code>description</code> in the community table, <code>resume_file</code> in the user table and <code>submitted_by</code> in the smart feature table.</li>
        </ul>
    </section>

    <p class="about-links">
        <a class="btn" href="index.php">Back to home page</a>
        <?php if (is_logged_in('user')): ?><a class="btn btn-outline" href="profile.php">My profile</a><?php endif; ?>
    </p>
</div>
<?php require 'footer.php'; ?>
