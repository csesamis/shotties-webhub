<?php
// Creates the five tables (only if missing) and fills each with sample data (only if empty).
// Called automatically from db.php, so a fresh install works without any manual SQL.

function setup_database(PDO $pdo): void
{
    create_tables($pdo);
    seed_tables($pdo);
}

function create_tables(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS user_table (
        email         VARCHAR(50) NOT NULL PRIMARY KEY,
        first_name    VARCHAR(50) NOT NULL,
        last_name     VARCHAR(50) NOT NULL,
        dob           DATE NULL,
        gender        VARCHAR(6)  NOT NULL,
        hometown      VARCHAR(50) NOT NULL,
        profile_image VARCHAR(100) NULL,
        resume_file   VARCHAR(100) NULL
    ) ENGINE=InnoDB');

    $pdo->exec('CREATE TABLE IF NOT EXISTS account_table (
        email    VARCHAR(50)  NOT NULL PRIMARY KEY,
        password VARCHAR(255) NOT NULL,
        type     VARCHAR(5)   NOT NULL,
        FOREIGN KEY (email) REFERENCES user_table (email) ON UPDATE CASCADE ON DELETE CASCADE
    ) ENGINE=InnoDB');

    $pdo->exec('CREATE TABLE IF NOT EXISTS smart_feature_table (
        id               INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        item_name        VARCHAR(50) NOT NULL,
        item_category    VARCHAR(50) NOT NULL,
        item_image       VARCHAR(100) NULL,
        description_file VARCHAR(100) NULL,
        status           VARCHAR(10) NOT NULL,
        submitted_by     VARCHAR(50) NULL
    ) ENGINE=InnoDB');

    $pdo->exec('CREATE TABLE IF NOT EXISTS activity_table (
        id             INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        email          VARCHAR(50) NOT NULL,
        first_name     VARCHAR(50) NOT NULL,
        last_name      VARCHAR(50) NOT NULL,
        activity_title VARCHAR(50) NOT NULL,
        date           DATE NULL,
        time           TIME NULL,
        contact_number VARCHAR(15) NULL,
        status         VARCHAR(10) NOT NULL
    ) ENGINE=InnoDB');

    $pdo->exec('CREATE TABLE IF NOT EXISTS community_table (
        id                 INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        first_name         VARCHAR(50) NOT NULL,
        last_name          VARCHAR(50) NOT NULL,
        title              VARCHAR(100) NOT NULL,
        description        TEXT NULL,
        contribution_image VARCHAR(100) NULL,
        related_activity   VARCHAR(50) NOT NULL,
        status             VARCHAR(10) NOT NULL
    ) ENGINE=InnoDB');
}

/** True if the table has no rows yet. */
function table_is_empty(PDO $pdo, string $table): bool
{
    // $table only ever comes from the fixed list below, never from user input.
    return (int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn() === 0;
}

function seed_tables(PDO $pdo): void
{
    // Users: one admin (admin@swin.edu.my / admin) and four members who share the password "Shottie1!".
    $admin = $pdo->prepare('SELECT COUNT(*) FROM user_table WHERE email = ?');
    $admin->execute(['admin@swin.edu.my']);
    if ((int) $admin->fetchColumn() === 0) {
        $insertUser = $pdo->prepare('INSERT INTO user_table (email, first_name, last_name, dob, gender, hometown, profile_image) VALUES (?,?,?,?,?,?,?)');
        $insertAccount = $pdo->prepare('INSERT INTO account_table (email, password, type) VALUES (?,?,?)');
        $users = [
            ['admin@swin.edu.my',  'Site',   'Admin',   '1990-01-01', 'Female', 'Kuching', 'admin',  'admin'],
            ['aisyah@example.com', 'Aisyah', 'Rahman',  '2002-03-14', 'Female', 'Kuching', 'user',   'Shottie1!'],
            ['junhao@example.com', 'Jun Hao', 'Lim',    '2001-07-22', 'Male',   'Miri',    'user',   'Shottie1!'],
            ['izzati@example.com', 'Nurul',  'Izzati',  '2003-11-05', 'Female', 'Sibu',    'user',   'Shottie1!'],
            ['daniel@example.com', 'Daniel', 'Wong',    '2000-01-30', 'Male',   'Kuching', 'user',   'Shottie1!'],
        ];
        foreach ($users as [$email, $first, $last, $dob, $gender, $town, $type, $password]) {
            $insertUser->execute([$email, $first, $last, $dob, $gender, $town, null]);
            $insertAccount->execute([$email, password_hash($password, PASSWORD_DEFAULT), $type]);
        }
    }

    if (table_is_empty($pdo, 'activity_table')) {
        $stmt = $pdo->prepare('INSERT INTO activity_table (email, first_name, last_name, activity_title, date, time, contact_number, status) VALUES (?,?,?,?,?,?,?,?)');
        $swap     = date('Y-m-d', strtotime('next saturday'));
        $listen   = date('Y-m-d', strtotime('next saturday +1 week'));
        $workshop = date('Y-m-d', strtotime('next sunday +1 week'));
        $rows = [
            ['aisyah@example.com', 'Aisyah',  'Rahman', 'Photocard Swap Day',        $swap,     '14:00:00', '0121234567', 'approved'],
            ['junhao@example.com', 'Jun Hao', 'Lim',    'Photocard Swap Day',        $swap,     '14:00:00', '0129876543', 'pending'],
            ['izzati@example.com', 'Nurul',   'Izzati', 'Album Listening Party',     $listen,   '19:30:00', '0135551234', 'approved'],
            ['daniel@example.com', 'Daniel',  'Wong',   'Photocard Binder Workshop', $workshop, '10:00:00', '0148887777', 'rejected'],
        ];
        foreach ($rows as $row) {
            $stmt->execute($row);
        }
    }

    if (table_is_empty($pdo, 'community_table')) {
        $stmt = $pdo->prepare('INSERT INTO community_table (first_name, last_name, title, description, contribution_image, related_activity, status) VALUES (?,?,?,?,?,?,?)');
        $rows = [
            ['Aisyah', 'Rahman', 'My Training Day binder spread', 'Finished my first A5 binder at the workshop. Every sleeve is themed by member.',        'img/community/community1.jpg', 'Photocard Binder Workshop', 'approved'],
            ['Jun Hao', 'Lim',   'Swap day haul',                 'Traded four duplicates and finally completed my Shot Callers set.',                 'img/community/community2.jpg', 'Photocard Swap Day',        'approved'],
            ['Nurul', 'Izzati',  'Listening party snacks table',  'We matched the snacks to each track on the EP. The vanilla cupcakes were a hit.',   'img/community/community3.jpg', 'Album Listening Party',     'approved'],
            ['Daniel', 'Wong',   'Full group set unboxing',       'Bought the full group set from the catalogue and it arrived in perfect condition.', 'img/community/community4.jpg', 'Photocard Swap Day',        'pending'],
            ['Aisyah', 'Rahman', 'Slogan banner for the next fan event', 'Hand-painted this banner for the next meetup.',                                  'img/community/community5.jpg', 'Photocard Swap Day',        'pending'],
            ['Jun Hao', 'Lim',   'Desk setup with my EP',         'My little corner of the room, with the sealed EP next to the lightstick shelf.',    'img/community/community6.jpg', 'Album Listening Party',     'rejected'],
        ];
        foreach ($rows as $row) {
            $stmt->execute($row);
        }
    }

    if (table_is_empty($pdo, 'smart_feature_table')) {
        $stmt = $pdo->prepare('INSERT INTO smart_feature_table (item_name, item_category, item_image, description_file, status, submitted_by) VALUES (?,?,?,?,?,?)');
        $rows = [
            ['Ohyul photocard',  'Member card',  'img/pic1.jpeg', 'smart_feature_description/ohyul-photocard.pdf',  'approved', 'aisyah@example.com'],
            ['Ryul photocard',   'Member card',  'img/pic2.jpeg', 'smart_feature_description/ryul-photocard.pdf',   'approved', 'junhao@example.com'],
            ['Woojin photocard', 'Member card',  'img/pic3.jpeg', 'smart_feature_description/woojin-photocard.pdf', 'approved', 'izzati@example.com'],
            ['Louis photocard',  'Member card',  'img/pic4.jpeg', 'smart_feature_description/louis-photocard.pdf',  'approved', 'daniel@example.com'],
            ['Shot Callers EP lucky draw card', 'Lucky draw', 'img/pic1.jpeg', 'smart_feature_description/lucky-draw-card.pdf', 'pending', 'aisyah@example.com'],
        ];
        foreach ($rows as $row) {
            $stmt->execute($row);
        }
    }
}
