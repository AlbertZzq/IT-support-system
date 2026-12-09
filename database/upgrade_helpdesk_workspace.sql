-- Select the intended database explicitly before running this file.

-- Additive and safe to rerun; existing ticket/comment/history data is retained.
SET @column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'comments' AND COLUMN_NAME = 'attachment_path');
SET @ddl = IF(@column_exists = 0,
    'ALTER TABLE comments ADD COLUMN attachment_path VARCHAR(255) NULL', 'SELECT 1');
PREPARE migration FROM @ddl;
EXECUTE migration;
DEALLOCATE PREPARE migration;

CREATE TABLE IF NOT EXISTS notification_reads (
    user_id INT NOT NULL,
    event_key VARCHAR(100) NOT NULL,
    read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, event_key),
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

INSERT INTO knowledge_base (category_id, title, solution_text)
SELECT category_id, 'VPN connection checklist',
    'Check your internet connection, open the approved VPN client, and confirm the server address. Sign in with your organization account and complete MFA. Do not disable security software. If the problem persists, submit the exact error message to IT.'
FROM categories WHERE category_name = 'Network Issue'
AND NOT EXISTS (SELECT 1 FROM knowledge_base WHERE title = 'VPN connection checklist');
