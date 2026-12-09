-- Run against the selected application database.
ALTER TABLE ticket_history ADD COLUMN IF NOT EXISTS automated BOOLEAN NOT NULL DEFAULT 0;
CREATE TABLE IF NOT EXISTS automation_rules (
 rule_key VARCHAR(24) PRIMARY KEY, enabled BOOLEAN NOT NULL
) ENGINE=InnoDB;
INSERT IGNORE INTO automation_rules VALUES ('auto_assign',0),('assignment',1),('status',1),('comment',1),('sla_warning',1),('sla_breach',1);
CREATE TABLE IF NOT EXISTS automation_jobs (
 job_id BIGINT PRIMARY KEY AUTO_INCREMENT, rule_key VARCHAR(24) NOT NULL,
 ticket_id INT NOT NULL, event_key VARCHAR(120) NOT NULL, history_id INT NULL,
 owner_id INT NULL, result ENUM('Pending','Success','Failed','Skipped') NOT NULL DEFAULT 'Pending',
 detail VARCHAR(255) NOT NULL DEFAULT '', attempts INT NOT NULL DEFAULT 0,
 next_try DATETIME NULL DEFAULT CURRENT_TIMESTAMP, executed_at DATETIME NULL,
 UNIQUE KEY once_per_rule(rule_key,event_key), KEY ready(next_try,job_id), KEY ticket_jobs(ticket_id,next_try),
 FOREIGN KEY(ticket_id) REFERENCES tickets(ticket_id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS notifications (
 notification_id BIGINT PRIMARY KEY AUTO_INCREMENT, user_id INT NOT NULL, ticket_id INT NOT NULL,
 event_key VARCHAR(145) NOT NULL, title VARCHAR(64) NOT NULL, message VARCHAR(255) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, is_read BOOLEAN NOT NULL DEFAULT 0,
 UNIQUE KEY once_per_user(user_id,event_key), KEY inbox(user_id,notification_id), KEY unread(user_id,is_read),
 FOREIGN KEY(user_id) REFERENCES users(user_id) ON DELETE CASCADE,
 FOREIGN KEY(ticket_id) REFERENCES tickets(ticket_id) ON DELETE CASCADE
) ENGINE=InnoDB;
