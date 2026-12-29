USE musicSpot;

ALTER TABLE friend_notes
  ADD COLUMN start_time INT UNSIGNED NOT NULL DEFAULT 0;
