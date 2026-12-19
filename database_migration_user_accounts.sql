USE yesil_gelecek;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(254) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @user_id_column_exists = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'user_plants'
    AND COLUMN_NAME = 'user_id'
);
SET @user_accounts_sql = IF(
  @user_id_column_exists = 0,
  'ALTER TABLE user_plants ADD COLUMN user_id INT UNSIGNED NULL AFTER owner_token',
  'SELECT 1'
);
PREPARE user_accounts_statement FROM @user_accounts_sql;
EXECUTE user_accounts_statement;
DEALLOCATE PREPARE user_accounts_statement;

ALTER TABLE user_plants
  MODIFY owner_token CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL;

SET @user_id_index_exists = (
  SELECT COUNT(*)
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'user_plants'
    AND INDEX_NAME = 'idx_user_plants_user_next'
);
SET @user_accounts_sql = IF(
  @user_id_index_exists = 0,
  'ALTER TABLE user_plants ADD INDEX idx_user_plants_user_next (user_id, next_watering_at)',
  'SELECT 1'
);
PREPARE user_accounts_statement FROM @user_accounts_sql;
EXECUTE user_accounts_statement;
DEALLOCATE PREPARE user_accounts_statement;

SET @user_id_constraint_exists = (
  SELECT COUNT(*)
  FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'user_plants'
    AND CONSTRAINT_NAME = 'fk_user_plants_user'
    AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @user_accounts_sql = IF(
  @user_id_constraint_exists = 0,
  'ALTER TABLE user_plants ADD CONSTRAINT fk_user_plants_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE',
  'SELECT 1'
);
PREPARE user_accounts_statement FROM @user_accounts_sql;
EXECUTE user_accounts_statement;
DEALLOCATE PREPARE user_accounts_statement;
