<?php
// Validation and display helpers shared by several pages.

const MIN_AGE = 13;

/** Categories a Trade Checker entry can have. */
const CARD_CATEGORIES = ['Member card', 'Lucky draw', 'Album', 'Fan gear', 'Other'];

/** A request value as a plain string: '' when it is missing or not text (for example an array sent by mistake). */
function input_string(array $source, string $key): string
{
    $value = $source[$key] ?? '';
    return is_string($value) ? $value : '';
}

/** True if the text contains only letters and spaces (1 to 50 characters). */
function is_valid_name(string $name): bool
{
    return (bool) preg_match('/^[\p{L} ]{1,50}$/u', $name);
}

/** Return an error message if the password breaks the rules, otherwise null. */
function password_error(string $password): ?string
{
    if (strlen($password) < 8 || !preg_match('/\d/', $password) || !preg_match('/[^A-Za-z0-9\s]/', $password)) {
        return 'Password must be at least 8 characters and include 1 number and 1 symbol.';
    }
    return null;
}

/** Return an error message if a Y-m-d date of birth is invalid or too young, otherwise null. */
function dob_error(string $dob): ?string
{
    $date = DateTime::createFromFormat('!Y-m-d', $dob);
    if (!$date || $date->format('Y-m-d') !== $dob) {
        return 'Date of birth is not a valid date.';
    }
    if ($date > new DateTime('today')) {
        return 'Date of birth cannot be in the future.';
    }
    if ($date->diff(new DateTime('today'))->y < MIN_AGE) {
        return 'You must be at least ' . MIN_AGE . ' years old to register.';
    }
    return null;
}

/** Return an error message if an email address is not valid or too long for the database, otherwise null. */
function email_error(string $email): ?string
{
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 50) {
        return 'Email must be valid (for example name@example.com) and at most 50 characters.';
    }
    return null;
}

/** Return an error message if a phone number is not 9 to 15 characters of digits, +, spaces and hyphens, otherwise null. */
function contact_error(string $contact): ?string
{
    $digits = preg_replace('/\D/', '', $contact);
    if (strlen($contact) > 15 || !preg_match('/^\+?[0-9][0-9 \-]*$/', $contact) || strlen($digits) < 9) {
        return 'Contact number must be 9 to 15 characters, using digits, spaces or hyphens (for example 012-345 6789).';
    }
    return null;
}

/** Print an <img> or <video> for a media path, depending on its file extension. */
function render_media(string $path, string $alt, string $class = ''): void
{
    $class = htmlspecialchars($class);
    $src   = htmlspecialchars($path);
    if (preg_match('/\.(mp4|webm|ogg)$/i', $path)) {
        echo "<video class=\"$class\" src=\"$src\" controls preload=\"metadata\" aria-label=\"" . htmlspecialchars($alt) . "\"></video>";
    } else {
        echo "<img class=\"$class\" src=\"$src\" alt=\"" . htmlspecialchars($alt) . "\" loading=\"lazy\">";
    }
}

/** A coloured pill showing "pending", "approved" or "rejected". */
function status_badge(string $status): string
{
    $status = in_array($status, ['pending', 'approved', 'rejected'], true) ? $status : 'pending';
    return '<span class="status-badge status-' . $status . '">' . ucfirst($status) . '</span>';
}
