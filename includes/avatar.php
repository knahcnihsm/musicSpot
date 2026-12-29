<?php
// Shared PHP helpers for profile photos and initials avatars.

// Check once per request whether users.avatar_path exists in the database
function hasAvatarColumn(mysqli $conn): bool
{
    static $exists = null;
    if ($exists === null) {
        $res = $conn->query("SHOW COLUMNS FROM users LIKE 'avatar_path'");
        $exists = ($res && $res->num_rows > 0);
    }
    return $exists;
}

// Build up to 2 uppercase initials from full name or username
function getAvatarInitials(string $fullName, string $username): string
{
    $source = trim($fullName !== '' ? $fullName : $username);
    if ($source === '') {
        return '?';
    }
    $parts = preg_split('/\s+/', $source);
    if (is_array($parts) && count($parts) >= 2) {
        return mb_strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
    }
    return mb_strtoupper(mb_substr($source, 0, 2));
}

// Return a safe relative URL for a user avatar inside uploads/avatars/, or '' if invalid/missing
function getSafeAvatarUrl(?string $avatarPath): string
{
    if ($avatarPath === null) {
        return '';
    }
    $clean = ltrim(str_replace('\\', '/', trim($avatarPath)), '/');
    if ($clean === '' || strpos($clean, '..') !== false) {
        return '';
    }
    if (strpos($clean, 'uploads/avatars/') !== 0) {
        return '';
    }

    $fullPath = dirname(__DIR__) . '/' . $clean;
    if (!is_file($fullPath)) {
        return '';
    }

    $parts = explode('/', $clean);
    return implode('/', array_map('rawurlencode', $parts));
}

// Safely delete a previous avatar file inside uploads/avatars/
function deleteAvatarFile(?string $avatarPath): void
{
    if ($avatarPath === null) {
        return;
    }
    $clean = ltrim(str_replace('\\', '/', trim($avatarPath)), '/');
    if ($clean === '' || strpos($clean, '..') !== false) {
        return;
    }
    if (strpos($clean, 'uploads/avatars/') !== 0) {
        return;
    }

    $fullPath = dirname(__DIR__) . '/' . $clean;
    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

// Render a circular avatar <span> containing either the user's photo or their initials
function renderAvatar(
    ?string $avatarPath,
    string $fullName,
    string $username,
    string $classes = 'av',
    string $alt = '',
    string $extraStyle = ''
): string {
    $safeClasses = htmlspecialchars($classes, ENT_QUOTES, 'UTF-8');
    $styleAttr = $extraStyle !== '' ? ' style="' . htmlspecialchars($extraStyle, ENT_QUOTES, 'UTF-8') . '"' : '';
    $url = getSafeAvatarUrl($avatarPath);

    if ($url !== '') {
        $label = $alt !== '' ? $alt : ($fullName !== '' ? $fullName : $username);
        $safeAlt = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        return '<span class="' . $safeClasses . '"' . $styleAttr . '>'
            . '<img src="' . $safeUrl . '" alt="' . $safeAlt . '" class="av-img" />'
            . '</span>';
    }

    $initials = htmlspecialchars(getAvatarInitials($fullName, $username), ENT_QUOTES, 'UTF-8');
    return '<span class="' . $safeClasses . '"' . $styleAttr . '>' . $initials . '</span>';
}
