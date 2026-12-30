<?php
// Shared helper for canonical artist aliases and real artist photos from assets/artist_covers/
// Scans assets/artist_covers/ once per request and matches names ignoring case, spaces, dots, underscores, and hyphens.

if (!function_exists('normalizeArtistKey')) {
    function normalizeArtistKey(string $name): string
    {
        $lower = mb_strtolower(trim($name));
        return (string) preg_replace('/[\s._-]+/u', '', $lower);
    }
}

if (!function_exists('getArtistAliases')) {
    // Maps normalized alias spellings => single canonical display name
    function getArtistAliases(): array
    {
        return [
            'gvprakash'          => 'GV Prakash Kumar',
            'gvprakashkumar'     => 'GV Prakash Kumar',
            'madankarky'         => 'Madhan Karky',
            'madhankarky'        => 'Madhan Karky',
            'madhusree'          => 'Madhushree',
            'madhushree'         => 'Madhushree',
            'nikitagandhi'       => 'Nikhita Gandhi',
            'nikhitagandhi'      => 'Nikhita Gandhi',
            'saidhavi'           => 'Saindhavi',
            'saindhavi'          => 'Saindhavi',
            'spbalasubramaniam'  => 'S. P. Balasubrahmanyam',
            'spbalasubrahmanyam' => 'S. P. Balasubrahmanyam',
            'emceejezz'          => 'Emcee Jesz',
            'emceejesz'          => 'Emcee Jesz',
            'bombayjeyashree'    => 'Bombay Jayashri',
            'bombayjayashri'     => 'Bombay Jayashri',
            'sudharshanashok'    => 'Sudarshan Ashok',
            'sudarshanashok'     => 'Sudarshan Ashok',
            'sathyaprakashd'     => 'Sathyaprakash',
            'sathyaprakash'      => 'Sathyaprakash',
        ];
    }
}

if (!function_exists('getCanonicalArtistName')) {
    function getCanonicalArtistName(string $name): string
    {
        $trimmed = trim($name);
        if ($trimmed === '') {
            return '';
        }
        $aliases = getArtistAliases();
        $norm = normalizeArtistKey($trimmed);
        return $aliases[$norm] ?? $trimmed;
    }
}

if (!function_exists('getCanonicalArtistKey')) {
    function getCanonicalArtistKey(string $name): string
    {
        return normalizeArtistKey(getCanonicalArtistName($name));
    }
}

if (!function_exists('getArtistNameVariants')) {
    // Returns all normalized keys that map to the same canonical artist
    function getArtistNameVariants(string $name): array
    {
        $canonKey = getCanonicalArtistKey($name);
        if ($canonKey === '') {
            return [];
        }
        $variants = [$canonKey => true];
        foreach (getArtistAliases() as $aliasKey => $canonName) {
            if (normalizeArtistKey($canonName) === $canonKey) {
                $variants[$aliasKey] = true;
            }
        }
        return array_keys($variants);
    }
}

if (!function_exists('getArtistCoversMap')) {
    function getArtistCoversMap(): array
    {
        static $map = null;
        if ($map !== null) {
            return $map;
        }

        $map = [];
        $dir = __DIR__ . '/../assets/artist_covers';
        if (!is_dir($dir)) {
            return $map;
        }

        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        $files = @scandir($dir);
        if (!is_array($files)) {
            return $map;
        }

        sort($files, SORT_NATURAL | SORT_FLAG_CASE);
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            $full = $dir . '/' . $file;
            if (!is_file($full)) {
                continue;
            }
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowed, true)) {
                continue;
            }

            $baseName = pathinfo($file, PATHINFO_FILENAME);
            $key = normalizeArtistKey($baseName);
            if ($key === '') {
                continue;
            }
            // Keep first matching file deterministically (e.g. Sathya_Prakash.jpg before Sathya_Prakash_Alt.jpg)
            if (!isset($map[$key])) {
                $map[$key] = 'assets/artist_covers/' . rawurlencode($file);
            }
        }

        return $map;
    }
}

if (!function_exists('getArtistImage')) {
    /**
     * Resolve an artist's image URL:
     * 1. Matching photo in assets/artist_covers/ (checks canonical name & alias variants)
     * 2. Fallback song cover URL of that artist (if passed)
     * 3. Empty string (so caller displays initials)
     */
    function getArtistImage(string $artistName, string $fallbackCoverUrl = ''): string
    {
        $map = getArtistCoversMap();
        foreach (getArtistNameVariants($artistName) as $variantKey) {
            if (isset($map[$variantKey])) {
                return $map[$variantKey];
            }
        }
        return $fallbackCoverUrl;
    }
}

if (!function_exists('getArtistInitials')) {
    function getArtistInitials(string $artistName): string
    {
        $trimmed = trim(getCanonicalArtistName($artistName));
        if ($trimmed === '') {
            return '?';
        }
        return mb_strtoupper(mb_substr($trimmed, 0, 1));
    }
}
