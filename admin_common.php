<?php
// Shared setup and helpers for every admin page. Including this file locks the page to admins.

require_once 'auth.php';
require_once 'db.php';
require_once 'functions.php';
require_once 'uploads.php';

$adminAccount = require_login('admin');

const STATUS_FILTERS = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'];

/** Remember a message to show on the next admin page load. */
function flash_set(string $message, string $type = 'success'): void
{
    $_SESSION['admin_flash'] = ['message' => $message, 'type' => $type];
}

/** Print and clear the pending flash message, if any. */
function flash_show(): void
{
    if (empty($_SESSION['admin_flash'])) {
        return;
    }
    $flash = $_SESSION['admin_flash'];
    unset($_SESSION['admin_flash']);
    $class = $flash['type'] === 'error' ? 'error-list' : 'notice';
    echo '<div class="' . $class . '" role="' . ($flash['type'] === 'error' ? 'alert' : 'status') . '">' . htmlspecialchars($flash['message']) . '</div>';
}

/** Redirect back to this same admin page (keeping its search and filter) and stop. */
function redirect_here(string $query = ''): void
{
    header('Location: ' . basename($_SERVER['PHP_SELF']) . ($query !== '' ? '?' . $query : ''));
    exit;
}

/** Read the search text and optional filter from the URL; the filter must be one of $allowed's keys. */
function list_filters(array $allowed): array
{
    $q = trim(input_string($_GET, 'q'));
    $f = input_string($_GET, 'f');
    return [$q, isset($allowed[$f]) ? $f : ''];
}

/** SQL LIKE pattern that matches $q anywhere, with wildcard characters in $q treated literally. */
function like_pattern(string $q): string
{
    return '%' . addcslashes($q, '%_\\') . '%';
}

/** Search box and filter drop-down that reload the list through the URL. */
function filter_form(string $placeholder, array $options, string $q, string $f): string
{
    $html = '<form class="toolbar" method="get" role="search" data-no-ajax>'
        . '<label class="visually-hidden" for="q">Search</label>'
        . '<input type="search" id="q" name="q" value="' . htmlspecialchars($q) . '" placeholder="' . htmlspecialchars($placeholder) . '">'
        . '<label class="visually-hidden" for="f">Filter</label><select id="f" name="f"><option value="">All</option>';
    foreach ($options as $value => $label) {
        $html .= '<option value="' . htmlspecialchars($value) . '"' . ($f === $value ? ' selected' : '') . '>' . htmlspecialchars($label) . '</option>';
    }
    return $html . '</select><button class="btn btn-small" type="submit">Search</button>'
        . ($q !== '' || $f !== '' ? '<a class="btn btn-small btn-outline" href="' . htmlspecialchars(basename($_SERVER['PHP_SELF'])) . '">Clear</a>' : '')
        . '</form>';
}

/**
 * Approve and Reject buttons for one row. Pending shows both; approved disables Approve;
 * rejected disables Reject. admin.js updates them in place; without JavaScript they post normally.
 */
function status_actions(int $id, string $status): string
{
    $html = '<div class="row-actions">';
    foreach (['approve' => ['Approve', 'approved'], 'reject' => ['Reject', 'rejected']] as $action => [$label, $target]) {
        $html .= '<form method="post" class="js-status" data-no-ajax>' . csrf_field()
            . '<input type="hidden" name="action" value="' . $action . '">'
            . '<input type="hidden" name="id" value="' . $id . '">'
            . '<button class="btn btn-small' . ($action === 'reject' ? ' btn-outline' : '') . '" type="submit" data-action="' . $action . '"'
            . ($status === $target ? ' disabled' : '') . '>' . $label . '</button></form>';
    }
    return $html . '</div>';
}

/** Delete button with a confirmation prompt. $fields are the hidden name => value pairs the page needs. */
function delete_form(array $fields, string $confirm): string
{
    $html = '<form method="post" class="inline-form" onsubmit="return confirm(' . htmlspecialchars(json_encode($confirm), ENT_QUOTES) . ');" data-no-ajax>'
        . csrf_field() . '<input type="hidden" name="action" value="delete">';
    foreach ($fields as $name => $value) {
        $html .= '<input type="hidden" name="' . htmlspecialchars($name) . '" value="' . htmlspecialchars((string) $value) . '">';
    }
    return $html . '<button class="btn btn-small btn-danger" type="submit">Delete</button></form>';
}

/**
 * Handle an Approve or Reject click for rows of $table (one of the three tables with a status column).
 * Answers with JSON for admin.js, or sets a message and reloads the page when JavaScript is off.
 */
function handle_status_post(string $table, string $noun): void
{
    $action = $_POST['action'] ?? '';
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !in_array($action, ['approve', 'reject'], true)) {
        return;
    }
    $ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    $status = $action === 'approve' ? 'approved' : 'rejected';

    $ok = false;
    if (csrf_valid() && $id !== false && in_array($table, ['community_table', 'activity_table', 'smart_feature_table'], true)) {
        // $table is checked against a fixed list above, so it is safe to place in the query.
        $stmt = db()->prepare("UPDATE `$table` SET status = ? WHERE id = ?");
        $stmt->execute([$status, $id]);
        $ok = true;
    }

    if ($ajax) {
        header('Content-Type: application/json');
        http_response_code($ok ? 200 : 400);
        echo json_encode($ok
            ? ['ok' => true, 'status' => $status, 'badge' => status_badge($status), 'message' => ucfirst($noun) . " #$id $status."]
            : ['ok' => false, 'message' => 'That action could not be completed.']);
        exit;
    }
    flash_set($ok ? ucfirst($noun) . " #$id $status." : 'That action could not be completed.', $ok ? 'success' : 'error');
    redirect_here($_SERVER['QUERY_STRING'] ?? '');
}
