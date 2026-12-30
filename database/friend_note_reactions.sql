USE musicSpot;

CREATE TABLE IF NOT EXISTS friend_note_likes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  note_id INT NOT NULL,
  user_id INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_friend_note_like (note_id, user_id),
  INDEX idx_fnl_note (note_id),
  CONSTRAINT fk_fnl_note
    FOREIGN KEY (note_id) REFERENCES friend_notes(id) ON DELETE CASCADE,
  CONSTRAINT fk_fnl_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Safely extend notifications.type ENUM to include note_like
-- (keeps friend_request, friend_accept, room_invite, and song_share for compatibility)
ALTER TABLE notifications
  MODIFY COLUMN type ENUM(
    'friend_request',
    'friend_accept',
    'room_invite',
    'song_share',
    'note_like'
  ) NOT NULL;

-- Safely add nullable note_id column to notifications if it does not exist yet
SET @has_note_id := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'notifications'
    AND COLUMN_NAME = 'note_id'
);
SET @sql_add_col := IF(
  @has_note_id = 0,
  'ALTER TABLE notifications ADD COLUMN note_id INT NULL DEFAULT NULL',
  'SELECT 1'
);
PREPARE stmt_col FROM @sql_add_col;
EXECUTE stmt_col;
DEALLOCATE PREPARE stmt_col;

-- Safely add index on notifications.note_id if it does not exist yet
SET @has_note_idx := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'notifications'
    AND INDEX_NAME = 'idx_notifications_note'
);
SET @sql_add_idx := IF(
  @has_note_idx = 0,
  'ALTER TABLE notifications ADD INDEX idx_notifications_note (note_id)',
  'SELECT 1'
);
PREPARE stmt_idx FROM @sql_add_idx;
EXECUTE stmt_idx;
DEALLOCATE PREPARE stmt_idx;
