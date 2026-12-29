USE musicSpot;

CREATE TABLE IF NOT EXISTS song_moods (
  user_id INT NOT NULL,
  song_id INT NOT NULL,
  mood ENUM('Happy', 'Sad', 'Romantic', 'Energetic', 'Relaxed', 'Focus') NOT NULL,
  PRIMARY KEY (user_id, song_id, mood),
  INDEX idx_song_moods_user_mood (user_id, mood),
  CONSTRAINT fk_song_moods_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_song_moods_song
    FOREIGN KEY (song_id) REFERENCES songs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
