-- Select the intended database explicitly before running this file.
ALTER TABLE users
 ADD COLUMN IF NOT EXISTS active BOOLEAN NOT NULL DEFAULT 1,
 ADD COLUMN IF NOT EXISTS session_version INT UNSIGNED NOT NULL DEFAULT 1,
 ADD COLUMN IF NOT EXISTS last_login_at DATETIME NULL;
CREATE TABLE IF NOT EXISTS system_settings (
 id TINYINT PRIMARY KEY, display_name VARCHAR(64) NOT NULL, default_priority INT NOT NULL,
 default_category INT NULL, FOREIGN KEY(default_priority) REFERENCES priorities(priority_id),
 FOREIGN KEY(default_category) REFERENCES categories(category_id)
) ENGINE=InnoDB;
INSERT IGNORE INTO system_settings SELECT 1,'IT Support Workflow',priority_id,NULL FROM priorities WHERE priority_name='Medium';
CREATE TABLE IF NOT EXISTS audit_events (
 log_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 actor_id INT NULL, actor_name VARCHAR(100) NOT NULL, action VARCHAR(64) NOT NULL, entity VARCHAR(40) NOT NULL,
 target VARCHAR(100) NULL, result ENUM('Success','Failure') NOT NULL, summary VARCHAR(512) NOT NULL,
 request_ip VARCHAR(45) NULL, history_id INT UNIQUE,
 INDEX(occurred_at,log_id), INDEX(action,occurred_at), INDEX(actor_id,occurred_at)
) ENGINE=InnoDB;
CREATE TRIGGER IF NOT EXISTS audit_ticket_activity AFTER INSERT ON ticket_history FOR EACH ROW
 INSERT INTO audit_events(occurred_at,actor_id,actor_name,action,entity,target,result,summary,request_ip,history_id)
 SELECT NEW.created_at,IF(NEW.automated,NULL,NEW.changed_by),IF(NEW.automated,'Workflow automation',u.full_name),
 CASE WHEN NEW.action_type='Ticket Assigned' AND COALESCE(NEW.old_value,'Unassigned')<>'Unassigned' THEN 'Ticket Reassigned'
 WHEN NEW.action_type='Status Changed' AND NEW.new_value IN ('Resolved','Closed') THEN CONCAT('Ticket ',NEW.new_value)
 ELSE NEW.action_type END,'Ticket',NEW.ticket_id,'Success',
 CASE WHEN NEW.action_type IN ('Ticket Created','Ticket Assigned','Status Changed','Ticket Reopened','Priority Changed','Category Changed','Due Date Changed','Impact Changed','Urgency Changed','Asset Status Changed')
 THEN CONCAT(COALESCE(NEW.old_value,'None'),' -> ',COALESCE(NEW.new_value,'None'))
 ELSE 'Recorded in ticket history; content omitted.' END,
 IF(NEW.automated,NULL,@workflow_request_ip),NEW.history_id FROM users u WHERE u.user_id=NEW.changed_by;
