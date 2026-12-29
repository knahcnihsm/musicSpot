USE musicSpot;

ALTER TABLE users
  ADD COLUMN avatar_path VARCHAR(255) NULL DEFAULT NULL AFTER password;
