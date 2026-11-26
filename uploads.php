<?php
// Server-side file upload handling, shared by every page that accepts files.

/** Upload rules for each kind of file: allowed extensions with their MIME types, and the size limit. */
const UPLOAD_IMAGE = ['label' => 'photo', 'max' => 5 * 1024 * 1024, 'types' => [
    'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
]];
const UPLOAD_PDF = ['label' => 'PDF', 'max' => 7 * 1024 * 1024, 'types' => [
    'pdf' => ['application/pdf'],
]];

/**
 * Validate and store one uploaded file.
 *
 * Checks the PHP upload status, the size, the extension, the real content type (not the type the
 * browser claims) and the file signature, then saves it under a random name so uploads can never
 * overwrite each other or be run as code.
 *
 * @param array  $rule  UPLOAD_IMAGE or UPLOAD_PDF
 * @param string $dir   folder inside the project, e.g. "profile_images"
 * @return array{path: ?string, error: ?string} path is relative to the project root; null means no new file
 */
function handle_upload(string $field, string $dir, array $rule): array
{
    $file = $_FILES[$field] ?? null;
    if ($file === null || is_array($file["error"]) || $file["error"] === UPLOAD_ERR_NO_FILE) {
        return ['path' => null, 'error' => null];
    }

    $label = $rule['label'];
    $limit = $rule['max'] / 1024 / 1024;
    $niceTypes = strtoupper(implode('/', array_keys($rule['types'])));

    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        return ['path' => null, 'error' => "The $label is too large. The limit is {$limit} MB."];
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return ['path' => null, 'error' => "The $label could not be uploaded. Please try again."];
    }
    if ($file['size'] > $rule['max']) {
        return ['path' => null, 'error' => "The $label is too large. The limit is {$limit} MB."];
    }

    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!isset($rule['types'][$extension])) {
        return ['path' => null, 'error' => "The $label must be a $niceTypes file."];
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!in_array($mime, $rule['types'][$extension], true)) {
        return ['path' => null, 'error' => "That file is not a real $niceTypes file."];
    }
    if ($extension === 'pdf') {
        $head = file_get_contents($file['tmp_name'], false, null, 0, 5);
        if ($head !== '%PDF-') {
            return ['path' => null, 'error' => 'That file is not a real PDF file.'];
        }
    } elseif (getimagesize($file['tmp_name']) === false) {
        return ['path' => null, 'error' => 'That file is not a valid image.'];
    }

    $folder = __DIR__ . '/' . $dir;
    if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) {
        return ['path' => null, 'error' => "The $label could not be saved. Please try again later."];
    }
    $name = bin2hex(random_bytes(8)) . '.' . $extension;
    if (!move_uploaded_file($file['tmp_name'], "$folder/$name")) {
        return ['path' => null, 'error' => "The $label could not be saved. Please try again later."];
    }
    return ['path' => "$dir/$name", 'error' => null];
}

/** Delete an uploaded file, but only if it really lives in one of the upload folders. */
function delete_upload(?string $path): void
{
    if ($path === null || !preg_match('~^(profile_images|resume|smart_feature_description|smart_feature_images|community_images)/[A-Za-z0-9._-]+$~', $path)) {
        return;
    }
    $full = __DIR__ . '/' . $path;
    if (is_file($full)) {
        unlink($full);
    }
}
