USE yesil_gelecek;

SET @message_status_exists = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'messages'
    AND COLUMN_NAME = 'status'
);
SET @message_center_sql = IF(
  @message_status_exists = 0,
  'ALTER TABLE messages ADD COLUMN status VARCHAR(16) NOT NULL DEFAULT ''pending'' AFTER created_at',
  'SELECT 1'
);
PREPARE message_center_statement FROM @message_center_sql;
EXECUTE message_center_statement;
DEALLOCATE PREPARE message_center_statement;

SET @message_ai_draft_exists = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'messages'
    AND COLUMN_NAME = 'ai_draft'
);
SET @message_center_sql = IF(
  @message_ai_draft_exists = 0,
  'ALTER TABLE messages ADD COLUMN ai_draft TEXT DEFAULT NULL AFTER status',
  'SELECT 1'
);
PREPARE message_center_statement FROM @message_center_sql;
EXECUTE message_center_statement;
DEALLOCATE PREPARE message_center_statement;

SET @message_reply_exists = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'messages'
    AND COLUMN_NAME = 'reply'
);
SET @message_center_sql = IF(
  @message_reply_exists = 0,
  'ALTER TABLE messages ADD COLUMN reply TEXT DEFAULT NULL AFTER ai_draft',
  'SELECT 1'
);
PREPARE message_center_statement FROM @message_center_sql;
EXECUTE message_center_statement;
DEALLOCATE PREPARE message_center_statement;

SET @message_replied_at_exists = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'messages'
    AND COLUMN_NAME = 'replied_at'
);
SET @message_center_sql = IF(
  @message_replied_at_exists = 0,
  'ALTER TABLE messages ADD COLUMN replied_at TIMESTAMP NULL DEFAULT NULL AFTER reply',
  'SELECT 1'
);
PREPARE message_center_statement FROM @message_center_sql;
EXECUTE message_center_statement;
DEALLOCATE PREPARE message_center_statement;

SET @message_replied_by_exists = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'messages'
    AND COLUMN_NAME = 'replied_by'
);
SET @message_center_sql = IF(
  @message_replied_by_exists = 0,
  'ALTER TABLE messages ADD COLUMN replied_by INT UNSIGNED DEFAULT NULL AFTER replied_at',
  'SELECT 1'
);
PREPARE message_center_statement FROM @message_center_sql;
EXECUTE message_center_statement;
DEALLOCATE PREPARE message_center_statement;

SET @message_status_index_exists = (
  SELECT COUNT(*)
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'messages'
    AND INDEX_NAME = 'idx_messages_status_created_at'
);
SET @message_center_sql = IF(
  @message_status_index_exists = 0,
  'ALTER TABLE messages ADD INDEX idx_messages_status_created_at (status, created_at)',
  'SELECT 1'
);
PREPARE message_center_statement FROM @message_center_sql;
EXECUTE message_center_statement;
DEALLOCATE PREPARE message_center_statement;

SET @message_admin_constraint_exists = (
  SELECT COUNT(*)
  FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'messages'
    AND CONSTRAINT_NAME = 'fk_messages_replied_by_admin'
    AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @message_center_sql = IF(
  @message_admin_constraint_exists = 0,
  'ALTER TABLE messages ADD CONSTRAINT fk_messages_replied_by_admin FOREIGN KEY (replied_by) REFERENCES admins (id) ON DELETE SET NULL',
  'SELECT 1'
);
PREPARE message_center_statement FROM @message_center_sql;
EXECUTE message_center_statement;
DEALLOCATE PREPARE message_center_statement;

SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'messages'
  AND COLUMN_NAME IN ('status', 'ai_draft', 'reply', 'replied_at', 'replied_by')
ORDER BY FIELD(COLUMN_NAME, 'status', 'ai_draft', 'reply', 'replied_at', 'replied_by');
