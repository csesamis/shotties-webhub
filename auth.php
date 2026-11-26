<?php
// Session helpers shared by every page. Include this (or header.php, which includes it) before output.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/** The logged-in account as ['email' => ..., 'type' => 'user'|'admin'], or null when logged out. */
function current_account(): ?array
{
    if (!isset($_SESSION['email'], $_SESSION['type'])) {
        return null;
    }
    return ['email' => $_SESSION['email'], 'type' => $_SESSION['type']];
}

/** True when someone is logged in; pass 'user' or 'admin' to also check the account type. */
function is_logged_in(?string $type = null): bool
{
    $account = current_account();
    return $account !== null && ($type === null || $account['type'] === $type);
}

/**
 * Page guard: send visitors who are not logged in as $type to the login page.
 * An admin who opens a user page (or the reverse) is sent to their own menu instead.
 */
function require_login(string $type): array
{
    $account = current_account();
    if ($account === null) {
        header('Location: login.php');
        exit;
    }
    if ($account['type'] !== $type) {
        header('Location: ' . ($account['type'] === 'admin' ? 'mainmenu_admin.php' : 'mainmenu.php'));
        exit;
    }
    return $account;
}

/** Start a fresh logged-in session for an account (call after the password has been verified). */
function log_in(string $email, string $type): void
{
    session_regenerate_id(true);
    $_SESSION['email'] = $email;
    $_SESSION['type']  = $type;
}

/** Where an account lands after logging in. */
function home_page_for(string $type): string
{
    return $type === 'admin' ? 'mainmenu_admin.php' : 'mainmenu.php';
}

/** Hidden-field token that protects POST forms from cross-site request forgery. */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrf_token()) . '">';
}

/** True if the submitted CSRF token matches the one stored in the session. */
function csrf_valid(): bool
{
    return isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string) $_POST['csrf']);
}
