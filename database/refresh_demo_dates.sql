-- Select the intended database explicitly before running this file.

-- Refresh only the original 12 seed tickets so the classroom demo stays current.
UPDATE tickets SET created_at = CURDATE(), due_date = DATE_ADD(CURDATE(), INTERVAL 1 DAY), resolved_at = NULL WHERE ticket_id = 1;
UPDATE tickets SET created_at = DATE_SUB(CURDATE(), INTERVAL 3 DAY), due_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY), resolved_at = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE ticket_id = 2;
UPDATE tickets SET created_at = DATE_SUB(CURDATE(), INTERVAL 3 DAY), due_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY), resolved_at = NOW() WHERE ticket_id = 3;
UPDATE tickets SET created_at = DATE_SUB(CURDATE(), INTERVAL 3 DAY), due_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY), resolved_at = NULL WHERE ticket_id = 4;
UPDATE tickets SET created_at = DATE_SUB(CURDATE(), INTERVAL 1 DAY), due_date = DATE_ADD(CURDATE(), INTERVAL 2 DAY), resolved_at = NULL WHERE ticket_id = 5;
UPDATE tickets SET created_at = DATE_SUB(CURDATE(), INTERVAL 1 DAY), due_date = DATE_ADD(CURDATE(), INTERVAL 1 DAY), resolved_at = NULL WHERE ticket_id = 6;
UPDATE tickets SET created_at = CURDATE(), due_date = DATE_ADD(CURDATE(), INTERVAL 4 DAY), resolved_at = NULL WHERE ticket_id = 7;
UPDATE tickets SET created_at = DATE_SUB(CURDATE(), INTERVAL 3 DAY), due_date = DATE_ADD(CURDATE(), INTERVAL 3 DAY), resolved_at = NULL WHERE ticket_id = 8;
UPDATE tickets SET created_at = DATE_SUB(CURDATE(), INTERVAL 3 DAY), due_date = DATE_SUB(CURDATE(), INTERVAL 2 DAY), resolved_at = NULL WHERE ticket_id = 9;
UPDATE tickets SET created_at = DATE_SUB(CURDATE(), INTERVAL 3 DAY), due_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY), resolved_at = NOW() WHERE ticket_id = 10;
UPDATE tickets SET created_at = DATE_SUB(CURDATE(), INTERVAL 3 DAY), due_date = DATE_SUB(CURDATE(), INTERVAL 3 DAY), resolved_at = DATE_SUB(NOW(), INTERVAL 2 DAY) WHERE ticket_id = 11;
UPDATE tickets SET created_at = CURDATE(), due_date = DATE_ADD(CURDATE(), INTERVAL 2 DAY), resolved_at = NULL WHERE ticket_id = 12;
