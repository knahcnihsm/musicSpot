USE musicSpot;

ALTER TABLE notifications
  MODIFY COLUMN type ENUM('friend_request', 'friend_accept', 'room_invite', 'song_share') NOT NULL,
  ADD COLUMN song_id INT NULL DEFAULT NULL AFTER room_id,
  ADD COLUMN message VARCHAR(100) NULL DEFAULT NULL AFTER song_id,
  ADD CONSTRAINT fk_notifications_song
    FOREIGN KEY (song_id) REFERENCES songs(id) ON DELETE CASCADE;
