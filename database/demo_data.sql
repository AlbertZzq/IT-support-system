-- Select the intended database explicitly before running this file.

INSERT INTO users (full_name, email, password, role_id)
SELECT 'Jordan Lee', 'jordan@example.com', '!unprovisioned', role_id FROM roles WHERE role_name = 'Requester'
ON DUPLICATE KEY UPDATE full_name = VALUES(full_name);

INSERT INTO users (full_name, email, password, role_id)
SELECT 'Morgan Chen', 'morgan@example.com', '!unprovisioned', role_id FROM roles WHERE role_name = 'Requester'
ON DUPLICATE KEY UPDATE full_name = VALUES(full_name);

INSERT INTO users (full_name, email, password, role_id)
SELECT 'Sam Technician', 'sam.tech@example.com', '!unprovisioned', role_id FROM roles WHERE role_name = 'Technician'
ON DUPLICATE KEY UPDATE full_name = VALUES(full_name);

INSERT INTO users (full_name, email, password, role_id)
SELECT 'Casey Technician', 'casey.tech@example.com', '!unprovisioned', role_id FROM roles WHERE role_name = 'Technician'
ON DUPLICATE KEY UPDATE full_name = VALUES(full_name);

INSERT INTO assets (asset_tag, asset_name, asset_type, asset_status, location, assigned_user_id, purchase_date, warranty_expiration)
SELECT 'DT-1102', 'Reception Desktop', 'Desktop', 'Active', 'Reception Desk', user_id, '2023-09-10', '2026-09-10'
FROM users WHERE email = 'jordan@example.com'
ON DUPLICATE KEY UPDATE asset_name = VALUES(asset_name), asset_status = VALUES(asset_status), assigned_user_id = VALUES(assigned_user_id);

INSERT INTO assets (asset_tag, asset_name, asset_type, asset_status, location, assigned_user_id, purchase_date, warranty_expiration)
SELECT 'LT-1044', 'Nursing Station Laptop', 'Laptop', 'Under Repair', 'Nursing Station', user_id, '2022-02-21', '2025-02-21'
FROM users WHERE email = 'morgan@example.com'
ON DUPLICATE KEY UPDATE asset_name = VALUES(asset_name), asset_status = VALUES(asset_status), assigned_user_id = VALUES(assigned_user_id);

INSERT INTO assets (asset_tag, asset_name, asset_type, asset_status, location, assigned_user_id, purchase_date, warranty_expiration)
SELECT 'SRV-5001', 'File Share Server', 'Server', 'Active', 'Server Room', NULL, '2021-04-12', '2026-04-12'
WHERE NOT EXISTS (SELECT 1 FROM assets WHERE asset_tag = 'SRV-5001');

INSERT INTO assets (asset_tag, asset_name, asset_type, asset_status, location, assigned_user_id, purchase_date, warranty_expiration)
SELECT 'PR-2205', 'HR Office Printer', 'Printer', 'Active', 'HR Office', NULL, '2024-01-15', '2027-01-15'
WHERE NOT EXISTS (SELECT 1 FROM assets WHERE asset_tag = 'PR-2205');

INSERT INTO assets (asset_tag, asset_name, asset_type, asset_status, location, assigned_user_id, purchase_date, warranty_expiration)
SELECT 'SW-4200', 'Email Security License', 'Software License', 'Active', 'Cloud Subscription', NULL, '2025-06-01', '2028-06-01'
WHERE NOT EXISTS (SELECT 1 FROM assets WHERE asset_tag = 'SW-4200');

INSERT INTO tickets (title, description, category_id, priority_id, impact, urgency, asset_id, status, requester_id, assigned_to, due_date, escalated, escalation_reason, reopened_count, resolved_at)
SELECT 'Shared drive access denied', 'The front office team cannot open the shared policy folder after the latest permission update.',
       (SELECT category_id FROM categories WHERE category_name = 'Account Issue'),
       (SELECT priority_id FROM priorities WHERE priority_name = 'High'),
       'High', 'Medium',
       (SELECT asset_id FROM assets WHERE asset_tag = 'SRV-5001'),
       'Assigned',
       (SELECT user_id FROM users WHERE email = 'jordan@example.com'),
       (SELECT user_id FROM users WHERE email = 'sam.tech@example.com'),
       DATE_ADD(CURDATE(), INTERVAL 2 DAY), 0, NULL, 0, NULL
WHERE NOT EXISTS (SELECT 1 FROM tickets WHERE title = 'Shared drive access denied');

INSERT INTO tickets (title, description, category_id, priority_id, impact, urgency, asset_id, status, requester_id, assigned_to, due_date, escalated, escalation_reason, reopened_count, resolved_at)
SELECT 'Email quarantine blocking vendor messages', 'Important vendor messages are being caught by the email security filter.',
       (SELECT category_id FROM categories WHERE category_name = 'Software Issue'),
       (SELECT priority_id FROM priorities WHERE priority_name = 'Critical'),
       'High', 'High',
       (SELECT asset_id FROM assets WHERE asset_tag = 'SW-4200'),
       'In Progress',
       (SELECT user_id FROM users WHERE email = 'morgan@example.com'),
       (SELECT user_id FROM users WHERE email = 'casey.tech@example.com'),
       DATE_ADD(CURDATE(), INTERVAL 1 DAY), 1, 'Critical communication issue affects purchasing workflow', 0, NULL
WHERE NOT EXISTS (SELECT 1 FROM tickets WHERE title = 'Email quarantine blocking vendor messages');

INSERT INTO tickets (title, description, category_id, priority_id, impact, urgency, asset_id, status, requester_id, assigned_to, due_date, escalated, escalation_reason, reopened_count, resolved_at)
SELECT 'Reception desktop running very slowly', 'The desktop freezes when opening browser tabs and the scheduling system.',
       (SELECT category_id FROM categories WHERE category_name = 'Hardware Issue'),
       (SELECT priority_id FROM priorities WHERE priority_name = 'Medium'),
       'Medium', 'Medium',
       (SELECT asset_id FROM assets WHERE asset_tag = 'DT-1102'),
       'Submitted',
       (SELECT user_id FROM users WHERE email = 'jordan@example.com'),
       NULL,
       DATE_ADD(CURDATE(), INTERVAL 4 DAY), 0, NULL, 0, NULL
WHERE NOT EXISTS (SELECT 1 FROM tickets WHERE title = 'Reception desktop running very slowly');

INSERT INTO tickets (title, description, category_id, priority_id, impact, urgency, asset_id, status, requester_id, assigned_to, due_date, escalated, escalation_reason, reopened_count, resolved_at)
SELECT 'HR printer jams repeatedly', 'The HR printer jams every few pages and delays onboarding forms.',
       (SELECT category_id FROM categories WHERE category_name = 'Printer Issue'),
       (SELECT priority_id FROM priorities WHERE priority_name = 'Medium'),
       'Medium', 'Medium',
       (SELECT asset_id FROM assets WHERE asset_tag = 'PR-2205'),
       'Assigned',
       (SELECT user_id FROM users WHERE email = 'morgan@example.com'),
       (SELECT user_id FROM users WHERE email = 'sam.tech@example.com'),
       DATE_ADD(CURDATE(), INTERVAL 3 DAY), 0, NULL, 0, NULL
WHERE NOT EXISTS (SELECT 1 FROM tickets WHERE title = 'HR printer jams repeatedly');

INSERT INTO tickets (title, description, category_id, priority_id, impact, urgency, asset_id, status, requester_id, assigned_to, due_date, escalated, escalation_reason, reopened_count, resolved_at)
SELECT 'Nursing station laptop will not charge', 'Laptop only works when plugged in and shuts down during patient rounds.',
       (SELECT category_id FROM categories WHERE category_name = 'Hardware Issue'),
       (SELECT priority_id FROM priorities WHERE priority_name = 'High'),
       'High', 'Medium',
       (SELECT asset_id FROM assets WHERE asset_tag = 'LT-1044'),
       'In Progress',
       (SELECT user_id FROM users WHERE email = 'morgan@example.com'),
       (SELECT user_id FROM users WHERE email = 'technician@example.com'),
       DATE_SUB(CURDATE(), INTERVAL 2 DAY), 1, 'Overdue hardware issue affects clinical workflow', 1, NULL
WHERE NOT EXISTS (SELECT 1 FROM tickets WHERE title = 'Nursing station laptop will not charge');

INSERT INTO tickets (title, description, category_id, priority_id, impact, urgency, asset_id, status, requester_id, assigned_to, due_date, escalated, escalation_reason, reopened_count, resolved_at)
SELECT 'New employee account setup', 'New hire needs email, shared drive, and scheduling system access before orientation.',
       (SELECT category_id FROM categories WHERE category_name = 'Account Issue'),
       (SELECT priority_id FROM priorities WHERE priority_name = 'Medium'),
       'Medium', 'High',
       NULL,
       'Resolved',
       (SELECT user_id FROM users WHERE email = 'jordan@example.com'),
       (SELECT user_id FROM users WHERE email = 'casey.tech@example.com'),
       DATE_SUB(CURDATE(), INTERVAL 1 DAY), 0, NULL, 0, NOW()
WHERE NOT EXISTS (SELECT 1 FROM tickets WHERE title = 'New employee account setup');

INSERT INTO tickets (title, description, category_id, priority_id, impact, urgency, asset_id, status, requester_id, assigned_to, due_date, escalated, escalation_reason, reopened_count, resolved_at)
SELECT 'Guest Wi-Fi password request', 'Training visitors need temporary Wi-Fi access for the conference room.',
       (SELECT category_id FROM categories WHERE category_name = 'Network Issue'),
       (SELECT priority_id FROM priorities WHERE priority_name = 'Low'),
       'Low', 'Medium',
       (SELECT asset_id FROM assets WHERE asset_tag = 'NW-3001'),
       'Closed',
       (SELECT user_id FROM users WHERE email = 'requester@example.com'),
       (SELECT user_id FROM users WHERE email = 'sam.tech@example.com'),
       DATE_SUB(CURDATE(), INTERVAL 3 DAY), 0, NULL, 0, DATE_SUB(NOW(), INTERVAL 2 DAY)
WHERE NOT EXISTS (SELECT 1 FROM tickets WHERE title = 'Guest Wi-Fi password request');

INSERT INTO tickets (title, description, category_id, priority_id, impact, urgency, asset_id, status, requester_id, assigned_to, due_date, escalated, escalation_reason, reopened_count, resolved_at)
SELECT 'Scheduling software error after update', 'The scheduling screen shows an error after saving appointment changes.',
       (SELECT category_id FROM categories WHERE category_name = 'Software Issue'),
       (SELECT priority_id FROM priorities WHERE priority_name = 'High'),
       'High', 'Medium',
       (SELECT asset_id FROM assets WHERE asset_tag = 'SW-4001'),
       'In Progress',
       (SELECT user_id FROM users WHERE email = 'jordan@example.com'),
       (SELECT user_id FROM users WHERE email = 'casey.tech@example.com'),
       DATE_ADD(CURDATE(), INTERVAL 2 DAY), 0, NULL, 0, NULL
WHERE NOT EXISTS (SELECT 1 FROM tickets WHERE title = 'Scheduling software error after update');

INSERT INTO comments (ticket_id, user_id, comment_text)
SELECT t.ticket_id, u.user_id, 'This started after the shared folder permissions were changed yesterday.'
FROM tickets t JOIN users u ON u.email = 'jordan@example.com'
WHERE t.title = 'Shared drive access denied'
  AND NOT EXISTS (SELECT 1 FROM comments c WHERE c.ticket_id = t.ticket_id AND c.comment_text = 'This started after the shared folder permissions were changed yesterday.');

INSERT INTO comments (ticket_id, user_id, comment_text)
SELECT t.ticket_id, u.user_id, 'I am reviewing the file server group membership and folder permissions.'
FROM tickets t JOIN users u ON u.email = 'sam.tech@example.com'
WHERE t.title = 'Shared drive access denied'
  AND NOT EXISTS (SELECT 1 FROM comments c WHERE c.ticket_id = t.ticket_id AND c.comment_text = 'I am reviewing the file server group membership and folder permissions.');

INSERT INTO comments (ticket_id, user_id, comment_text)
SELECT t.ticket_id, u.user_id, 'Purchasing is waiting on two vendor emails today.'
FROM tickets t JOIN users u ON u.email = 'morgan@example.com'
WHERE t.title = 'Email quarantine blocking vendor messages'
  AND NOT EXISTS (SELECT 1 FROM comments c WHERE c.ticket_id = t.ticket_id AND c.comment_text = 'Purchasing is waiting on two vendor emails today.');

INSERT INTO comments (ticket_id, user_id, comment_text)
SELECT t.ticket_id, u.user_id, 'Battery health check failed. I am preparing a replacement device.'
FROM tickets t JOIN users u ON u.email = 'technician@example.com'
WHERE t.title = 'Nursing station laptop will not charge'
  AND NOT EXISTS (SELECT 1 FROM comments c WHERE c.ticket_id = t.ticket_id AND c.comment_text = 'Battery health check failed. I am preparing a replacement device.');

INSERT INTO internal_notes (ticket_id, user_id, note_text)
SELECT t.ticket_id, u.user_id, 'Check whether the vendor domain should be placed on the allow list.'
FROM tickets t JOIN users u ON u.email = 'casey.tech@example.com'
WHERE t.title = 'Email quarantine blocking vendor messages'
  AND NOT EXISTS (SELECT 1 FROM internal_notes n WHERE n.ticket_id = t.ticket_id AND n.note_text = 'Check whether the vendor domain should be placed on the allow list.');

INSERT INTO internal_notes (ticket_id, user_id, note_text)
SELECT t.ticket_id, u.user_id, 'Recommend replacement battery or loaner laptop if procurement approval is delayed.'
FROM tickets t JOIN users u ON u.email = 'technician@example.com'
WHERE t.title = 'Nursing station laptop will not charge'
  AND NOT EXISTS (SELECT 1 FROM internal_notes n WHERE n.ticket_id = t.ticket_id AND n.note_text = 'Recommend replacement battery or loaner laptop if procurement approval is delayed.');

INSERT INTO ticket_history (ticket_id, changed_by, action_type, old_value, new_value)
SELECT t.ticket_id, u.user_id, 'Ticket Created', NULL, 'Submitted'
FROM tickets t JOIN users u ON u.user_id = t.requester_id
WHERE t.title IN (
    'Shared drive access denied',
    'Email quarantine blocking vendor messages',
    'Reception desktop running very slowly',
    'HR printer jams repeatedly',
    'Nursing station laptop will not charge',
    'New employee account setup',
    'Guest Wi-Fi password request',
    'Scheduling software error after update'
)
AND NOT EXISTS (SELECT 1 FROM ticket_history h WHERE h.ticket_id = t.ticket_id AND h.action_type = 'Ticket Created');

INSERT INTO ticket_history (ticket_id, changed_by, action_type, old_value, new_value)
SELECT t.ticket_id, admin.user_id, 'Ticket Assigned', 'Unassigned', tech.full_name
FROM tickets t
JOIN users admin ON admin.email = 'admin@example.com'
JOIN users tech ON tech.user_id = t.assigned_to
WHERE t.assigned_to IS NOT NULL
  AND t.title IN (
    'Shared drive access denied',
    'Email quarantine blocking vendor messages',
    'HR printer jams repeatedly',
    'Nursing station laptop will not charge',
    'New employee account setup',
    'Guest Wi-Fi password request',
    'Scheduling software error after update'
  )
  AND NOT EXISTS (SELECT 1 FROM ticket_history h WHERE h.ticket_id = t.ticket_id AND h.action_type = 'Ticket Assigned');

INSERT INTO ticket_history (ticket_id, changed_by, action_type, old_value, new_value)
SELECT t.ticket_id, admin.user_id, 'Ticket Escalated', 'Normal', t.escalation_reason
FROM tickets t JOIN users admin ON admin.email = 'admin@example.com'
WHERE t.escalated = 1
  AND t.title IN ('Email quarantine blocking vendor messages', 'Nursing station laptop will not charge')
  AND NOT EXISTS (SELECT 1 FROM ticket_history h WHERE h.ticket_id = t.ticket_id AND h.action_type = 'Ticket Escalated');
