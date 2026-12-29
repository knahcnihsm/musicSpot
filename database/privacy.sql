USE musicSpot;

-- Global switch on users: 1 = show liked songs to friends, 0 = hide from all friends
ALTER TABLE users
  ADD COLUMN show_liked_songs TINYINT(1) NOT NULL DEFAULT 1;

-- Per-friend override: a row means user_id hides liked songs from friend_id
CREATE TABLE IF NOT EXISTS liked_hidden_friends (
  user_id INT NOT NULL,
  friend_id INT NOT NULL,
  PRIMARY KEY (user_id, friend_id),
  CONSTRAINT fk_lhf_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_lhf_friend
    FOREIGN KEY (friend_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Per-song hide: a row means user_id hides song_id from friends (liked, recently played, most repeated)
CREATE TABLE IF NOT EXISTS hidden_songs (
  user_id INT NOT NULL,
  song_id INT NOT NULL,
  PRIMARY KEY (user_id, song_id),
  CONSTRAINT fk_hs_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_hs_song
    FOREIGN KEY (song_id) REFERENCES songs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
