USE musicSpot;

CREATE TABLE IF NOT EXISTS followed_artists (
  user_id INT NOT NULL,
  artist_name VARCHAR(191) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, artist_name),
  CONSTRAINT fk_followed_artists_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
