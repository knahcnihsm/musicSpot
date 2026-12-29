<?php
// Shared helper for the fixed Mood & Emotion list in musicSpot.

function getAllowedMoods(): array
{
    return ['Happy', 'Sad', 'Romantic', 'Energetic', 'Relaxed', 'Focus'];
}

// Validate a mood string (case-insensitive) and return its exact canonical name, or null
function normalizeMood(string $mood): ?string
{
    $needle = strtolower(trim($mood));
    foreach (getAllowedMoods() as $allowed) {
        if (strtolower($allowed) === $needle) {
            return $allowed;
        }
    }
    return null;
}

// Check once per request whether the song_moods table exists
function hasMoodsTable(mysqli $conn): bool
{
    static $exists = null;
    if ($exists === null) {
        $res = $conn->query("SHOW TABLES LIKE 'song_moods'");
        $exists = ($res && $res->num_rows > 0);
    }
    return $exists;
}

// Return a Bootstrap Icon class for each mood
function getMoodIcon(string $mood): string
{
    $icons = [
        'Happy' => 'bi-emoji-smile',
        'Sad' => 'bi-cloud-rain',
        'Romantic' => 'bi-heart',
        'Energetic' => 'bi-lightning-charge',
        'Relaxed' => 'bi-cup-hot',
        'Focus' => 'bi-bullseye',
    ];
    return $icons[$mood] ?? 'bi-music-note';
}
