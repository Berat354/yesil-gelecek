USE yesil_gelecek;

SET @message_user_id_exists = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'messages'
    AND COLUMN_NAME = 'user_id'
);
SET @message_ownership_sql = IF(
  @message_user_id_exists = 0,
  'ALTER TABLE messages ADD COLUMN user_id INT UNSIGNED DEFAULT NULL AFTER replied_by',
  'SELECT 1'
);
PREPARE message_ownership_statement FROM @message_ownership_sql;
EXECUTE message_ownership_statement;
DEALLOCATE PREPARE message_ownership_statement;

SET @message_reply_read_at_exists = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'messages'
    AND COLUMN_NAME = 'reply_read_at'
);
SET @message_ownership_sql = IF(
  @message_reply_read_at_exists = 0,
  'ALTER TABLE messages ADD COLUMN reply_read_at TIMESTAMP NULL DEFAULT NULL AFTER replied_at',
  'SELECT 1'
);
PREPARE message_ownership_statement FROM @message_ownership_sql;
EXECUTE message_ownership_statement;
DEALLOCATE PREPARE message_ownership_statement;

SET @message_user_index_exists = (
  SELECT COUNT(*)
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'messages'
    AND INDEX_NAME = 'idx_messages_user_created_at'
);
SET @message_ownership_sql = IF(
  @message_user_index_exists = 0,
  'ALTER TABLE messages ADD INDEX idx_messages_user_created_at (user_id, created_at)',
  'SELECT 1'
);
PREPARE message_ownership_statement FROM @message_ownership_sql;
EXECUTE message_ownership_statement;
DEALLOCATE PREPARE message_ownership_statement;

SET @message_user_constraint_exists = (
  SELECT COUNT(*)
  FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'messages'
    AND CONSTRAINT_NAME = 'fk_messages_user'
    AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @message_ownership_sql = IF(
  @message_user_constraint_exists = 0,
  'ALTER TABLE messages ADD CONSTRAINT fk_messages_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL',
  'SELECT 1'
);
PREPARE message_ownership_statement FROM @message_ownership_sql;
EXECUTE message_ownership_statement;
DEALLOCATE PREPARE message_ownership_statement;

SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'messages'
  AND COLUMN_NAME IN ('user_id', 'reply_read_at')
ORDER BY FIELD(COLUMN_NAME, 'user_id', 'reply_read_at');
