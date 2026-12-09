-- Select the intended database explicitly before running this file.

ALTER TABLE tickets
    ADD COLUMN IF NOT EXISTS impact ENUM('Low', 'Medium', 'High') NOT NULL DEFAULT 'Medium' AFTER priority_id,
    ADD COLUMN IF NOT EXISTS urgency ENUM('Low', 'Medium', 'High') NOT NULL DEFAULT 'Medium' AFTER impact,
    ADD COLUMN IF NOT EXISTS escalated TINYINT(1) NOT NULL DEFAULT 0 AFTER attachment_path,
    ADD COLUMN IF NOT EXISTS escalation_reason VARCHAR(255) NULL AFTER escalated,
    ADD COLUMN IF NOT EXISTS reopened_count INT NOT NULL DEFAULT 0 AFTER escalation_reason;

CREATE TABLE IF NOT EXISTS internal_notes (
    note_id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT NOT NULL,
    user_id INT NOT NULL,
    note_text TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id) REFERENCES tickets(ticket_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id)
);

UPDATE tickets t
JOIN priorities p ON p.priority_id = t.priority_id
SET
    t.impact = CASE
        WHEN p.priority_name IN ('Critical', 'High') THEN 'High'
        WHEN p.priority_name = 'Medium' THEN 'Medium'
        ELSE 'Low'
    END,
    t.urgency = CASE
        WHEN p.priority_name = 'Critical' THEN 'High'
        WHEN p.priority_name = 'High' THEN 'Medium'
        WHEN p.priority_name = 'Medium' THEN 'Medium'
        ELSE 'Low'
    END;

UPDATE tickets t
JOIN priorities p ON p.priority_id = t.priority_id
SET t.escalated = 1,
    t.escalation_reason = 'Initial seed: critical or overdue ticket requires management attention'
WHERE (p.priority_name = 'Critical' OR (t.status NOT IN ('Resolved', 'Closed') AND t.due_date < CURDATE()))
  AND t.escalated = 0;

INSERT INTO ticket_history (ticket_id, changed_by, action_type, old_value, new_value)
SELECT t.ticket_id, 1, 'Ticket Escalated', 'Normal', t.escalation_reason
FROM tickets t
WHERE t.escalated = 1
  AND NOT EXISTS (
      SELECT 1 FROM ticket_history h
      WHERE h.ticket_id = t.ticket_id AND h.action_type = 'Ticket Escalated'
  );

INSERT INTO internal_notes (ticket_id, user_id, note_text)
SELECT 1, 2, 'Internal note example: check access point health and document any recurring outage pattern.'
WHERE NOT EXISTS (SELECT 1 FROM internal_notes WHERE ticket_id = 1 AND user_id = 2);
