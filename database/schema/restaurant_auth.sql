-- Required after import: php scripts/migrate.php installs the guest schema. Safe to re-import: existing records are kept and missing seed records are added.
-- CREATE TABLE IF NOT EXISTS does not migrate an older, different table structure.
CREATE DATABASE IF NOT EXISTS restaurant_auth
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE restaurant_auth;

CREATE TABLE IF NOT EXISTS users (
  user_id INT AUTO_INCREMENT PRIMARY KEY,
  firstname VARCHAR(80) NOT NULL, lastname VARCHAR(80) NOT NULL,
  username VARCHAR(60) NOT NULL UNIQUE, email VARCHAR(120) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL, role ENUM('customer','admin') NOT NULL DEFAULT 'customer', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dining_tables (
  table_id INT AUTO_INCREMENT PRIMARY KEY,
  label VARCHAR(10) NOT NULL UNIQUE,
  area ENUM('Garden','Window','Main Hall','Private Room') NOT NULL,
  seats TINYINT NOT NULL, is_active TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS themes (
  theme_id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(60) NOT NULL, blurb VARCHAR(160) NOT NULL,
  setup VARCHAR(400) NOT NULL,          -- items separated by |
  accent CHAR(7) NOT NULL, is_active TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reservations (
  reservation_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL, table_id INT NOT NULL, theme_id INT NOT NULL,
  res_date DATE NOT NULL, res_time TIME NOT NULL, guests TINYINT NOT NULL,
  notes VARCHAR(300) NULL,
  status ENUM('confirmed','cancelled') NOT NULL DEFAULT 'confirmed',
  active TINYINT NULL DEFAULT 1,        -- 1 while booked, NULL when cancelled
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  -- The database itself refuses a double booking, even if two guests click at the same moment.
  UNIQUE KEY uq_table_slot (table_id, res_date, res_time, active),
  UNIQUE KEY uq_user_slot (user_id, res_date, res_time, active),
  KEY idx_user (user_id, res_date),
  FOREIGN KEY (user_id) REFERENCES users(user_id),
  FOREIGN KEY (table_id) REFERENCES dining_tables(table_id),
  FOREIGN KEY (theme_id) REFERENCES themes(theme_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO dining_tables (label, area, seats) VALUES
('G1','Garden',2),('G2','Garden',2),('G3','Garden',4),('G4','Garden',4),
('W1','Window',2),('W2','Window',2),('W3','Window',4),('W4','Window',4),
('M1','Main Hall',2),('M2','Main Hall',4),('M3','Main Hall',4),('M4','Main Hall',6),('M5','Main Hall',6),('M6','Main Hall',8),
('P1','Private Room',8),('P2','Private Room',10)
ON DUPLICATE KEY UPDATE label = dining_tables.label;

-- Match themes by name so re-importing does not add duplicate choices.
-- IDs are assigned normally, preserving references from existing reservations.
INSERT INTO themes (name, blurb, setup, accent)
SELECT seed.name, seed.blurb, seed.setup, seed.accent
FROM (
  SELECT 'Classic Evening' AS name,
         'Warm candlelight and our standard fine-dining setting.' AS blurb,
         'Candle votive|Linen napkins|Seasonal table greenery' AS setup,
         '#d5a05f' AS accent
  UNION ALL
  SELECT 'Valentine''s Romance','A candlelit table for two, set for the most romantic night of the year.','Red rose bouquet|Rose petals on the table|Dimmed lighting and tall candles|Soft acoustic playlist|Complimentary dessert plate','#e0607e'
  UNION ALL
  SELECT 'Graduation Celebration','A bright, proud table for the graduate and their family.','Congratulations banner|Graduate photo corner|Flowers in school colors|Reserved long-table seating','#6fa8dc'
  UNION ALL
  SELECT 'Birthday Celebration','A festive table with room to sing and cut the cake.','Balloons and table confetti|Cake display stand|Birthday card from the staff|Candle lighting on request','#f2b84b'
  UNION ALL
  SELECT 'Anniversary Dinner','An intimate setting to mark the years together.','Fresh flowers in a bud vase|Candlelit table|Framed anniversary note|Quiet corner placement','#c9a0dc'
  UNION ALL
  SELECT 'Business Dinner','A calm, well-spaced table for conversation.','Quiet seating away from the bar|Water and bread served on arrival|Printed menus with wine list|Single consolidated bill','#8fb8a8'
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM themes AS existing WHERE existing.name = seed.name);


-- After import run: php scripts/migrate.php (also installs status/active consistency triggers).

-- Admin account for dianamae562@gmail.com (username: admin).
-- Safe to re-import: creates the account if missing, otherwise resets it to an admin with this password hash.
-- status is not set here because it is added by php scripts/migrate.php and defaults to 'active'.
USE restaurant_auth;
INSERT INTO users (firstname, lastname, username, email, password, role)
VALUES ('Admin', 'Account', 'admin', 'dianamae562@gmail.com', '$2y$10$hxY8yJ59MwwdL5sGIznJuuOUQ7NezX/L5WeTnNdFmJdUbin1WBleK', 'admin')
ON DUPLICATE KEY UPDATE
  username = 'admin',
  role = 'admin',
  password = VALUES(password);
