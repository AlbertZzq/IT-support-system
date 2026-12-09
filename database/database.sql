CREATE DATABASE IF NOT EXISTS it_support_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE it_support_system;


CREATE TABLE roles (
    role_id INT AUTO_INCREMENT PRIMARY KEY,
    role_name VARCHAR(50) NOT NULL UNIQUE
);

CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (role_id) REFERENCES roles(role_id)
);

CREATE TABLE categories (
    category_id INT AUTO_INCREMENT PRIMARY KEY,
    category_name VARCHAR(100) NOT NULL UNIQUE
);

CREATE TABLE priorities (
    priority_id INT AUTO_INCREMENT PRIMARY KEY,
    priority_name VARCHAR(50) NOT NULL UNIQUE
);

CREATE TABLE assets (
    asset_id INT AUTO_INCREMENT PRIMARY KEY,
    asset_tag VARCHAR(50) NOT NULL UNIQUE,
    asset_name VARCHAR(150) NOT NULL,
    asset_type ENUM('Laptop', 'Desktop', 'Printer', 'Router', 'Server', 'Software License', 'Other') NOT NULL,
    asset_status ENUM('Active', 'Under Repair', 'Retired') NOT NULL DEFAULT 'Active',
    location VARCHAR(120) NOT NULL,
    assigned_user_id INT NULL,
    purchase_date DATE NULL,
    warranty_expiration DATE NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (assigned_user_id) REFERENCES users(user_id)
);

CREATE TABLE tickets (
    ticket_id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    description TEXT NOT NULL,
    category_id INT NOT NULL,
    priority_id INT NOT NULL,
    impact ENUM('Low', 'Medium', 'High') NOT NULL DEFAULT 'Medium',
    urgency ENUM('Low', 'Medium', 'High') NOT NULL DEFAULT 'Medium',
    asset_id INT NULL,
    status ENUM('Submitted', 'Assigned', 'In Progress', 'Resolved', 'Closed') NOT NULL DEFAULT 'Submitted',
    requester_id INT NOT NULL,
    assigned_to INT NULL,
    due_date DATE NOT NULL,
    attachment_path VARCHAR(255) NULL,
    escalated TINYINT(1) NOT NULL DEFAULT 0,
    escalation_reason VARCHAR(255) NULL,
    reopened_count INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    FOREIGN KEY (category_id) REFERENCES categories(category_id),
    FOREIGN KEY (priority_id) REFERENCES priorities(priority_id),
    FOREIGN KEY (asset_id) REFERENCES assets(asset_id),
    FOREIGN KEY (requester_id) REFERENCES users(user_id),
    FOREIGN KEY (assigned_to) REFERENCES users(user_id)
);

CREATE TABLE comments (
    comment_id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT NOT NULL,
    user_id INT NOT NULL,
    comment_text TEXT NOT NULL,
    attachment_path VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id) REFERENCES tickets(ticket_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id)
);

CREATE TABLE internal_notes (
    note_id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT NOT NULL,
    user_id INT NOT NULL,
    note_text TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id) REFERENCES tickets(ticket_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id)
);

CREATE TABLE ticket_history (
    history_id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT NOT NULL,
    changed_by INT NOT NULL,
    action_type VARCHAR(100) NOT NULL,
    old_value VARCHAR(255) NULL,
    new_value VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id) REFERENCES tickets(ticket_id) ON DELETE CASCADE,
    FOREIGN KEY (changed_by) REFERENCES users(user_id)
);

CREATE TABLE knowledge_base (
    kb_id INT AUTO_INCREMENT PRIMARY KEY,
    category_id INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    solution_text TEXT NOT NULL,
    FOREIGN KEY (category_id) REFERENCES categories(category_id)
);

CREATE TABLE notification_reads (
    user_id INT NOT NULL,
    event_key VARCHAR(100) NOT NULL,
    read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, event_key),
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

INSERT INTO roles (role_name) VALUES ('Requester'), ('Technician'), ('Administrator');
INSERT INTO categories (category_name) VALUES ('Network Issue'), ('Printer Issue'), ('Account Issue'), ('Software Issue'), ('Hardware Issue');
INSERT INTO priorities (priority_name) VALUES ('Low'), ('Medium'), ('High'), ('Critical');

-- Fresh demo accounts cannot authenticate until provisioned by the classroom installer.
INSERT INTO users (full_name, email, password, role_id) VALUES
('Alex Admin', 'admin@example.com', '!unprovisioned', 3),
('Taylor Technician', 'technician@example.com', '!unprovisioned', 2),
('Riley Requester', 'requester@example.com', '!unprovisioned', 1),
('Jordan Lee', 'jordan@example.com', '!unprovisioned', 1),
('Morgan Chen', 'morgan@example.com', '!unprovisioned', 1),
('Sam Technician', 'sam.tech@example.com', '!unprovisioned', 2),
('Casey Technician', 'casey.tech@example.com', '!unprovisioned', 2);

INSERT INTO assets (asset_tag, asset_name, asset_type, asset_status, location, assigned_user_id, purchase_date, warranty_expiration) VALUES
('LT-1001', 'Front Office Laptop', 'Laptop', 'Active', 'Front Office', 3, '2024-08-15', '2027-08-15'),
('PR-2001', 'Accounting Printer', 'Printer', 'Active', 'Accounting Office', NULL, '2023-05-10', '2026-05-10'),
('NW-3001', 'Front Office Wi-Fi Router', 'Router', 'Under Repair', 'Network Closet', NULL, '2022-11-03', '2025-11-03'),
('SW-4001', 'Scheduling Software License', 'Software License', 'Active', 'Cloud Subscription', NULL, '2025-01-01', '2027-01-01'),
('DT-1102', 'Reception Desktop', 'Desktop', 'Active', 'Reception Desk', 4, '2023-09-10', '2026-09-10'),
('LT-1044', 'Nursing Station Laptop', 'Laptop', 'Under Repair', 'Nursing Station', 5, '2022-02-21', '2025-02-21'),
('SRV-5001', 'File Share Server', 'Server', 'Active', 'Server Room', NULL, '2021-04-12', '2026-04-12'),
('PR-2205', 'HR Office Printer', 'Printer', 'Active', 'HR Office', NULL, '2024-01-15', '2027-01-15'),
('SW-4200', 'Email Security License', 'Software License', 'Active', 'Cloud Subscription', NULL, '2025-06-01', '2028-06-01');

INSERT INTO tickets (title, description, category_id, priority_id, impact, urgency, asset_id, status, requester_id, assigned_to, due_date, escalated, escalation_reason, reopened_count, resolved_at) VALUES
('Office Wi-Fi disconnects frequently', 'The Wi-Fi connection drops several times each morning in the front office.', 1, 3, 'High', 'Medium', 3, 'In Progress', 3, 2, DATE_ADD(CURDATE(), INTERVAL 1 DAY), 0, NULL, 0, NULL),
('Unable to print monthly report', 'The accounting printer shows offline even after restarting it.', 2, 2, 'Medium', 'Medium', 2, 'Submitted', 3, NULL, DATE_ADD(CURDATE(), INTERVAL 5 DAY), 0, NULL, 0, NULL),
('Password reset completed', 'Requester could not access the shared scheduling account.', 3, 2, 'Medium', 'Medium', 4, 'Resolved', 3, 2, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 0, NULL, 0, NOW()),
('Laptop battery drains quickly', 'Battery lasts less than one hour during meetings.', 5, 1, 'Low', 'Low', 1, 'Assigned', 3, 2, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 1, 'Overdue equipment issue needs management visibility', 0, NULL),
('Shared drive access denied', 'The front office team cannot open the shared policy folder after the latest permission update.', 3, 3, 'High', 'Medium', 7, 'Assigned', 4, 6, DATE_ADD(CURDATE(), INTERVAL 2 DAY), 0, NULL, 0, NULL),
('Email quarantine blocking vendor messages', 'Important vendor messages are being caught by the email security filter.', 4, 4, 'High', 'High', 9, 'In Progress', 5, 7, DATE_ADD(CURDATE(), INTERVAL 1 DAY), 1, 'Critical communication issue affects purchasing workflow', 0, NULL),
('Reception desktop running very slowly', 'The desktop freezes when opening browser tabs and the scheduling system.', 5, 2, 'Medium', 'Medium', 5, 'Submitted', 4, NULL, DATE_ADD(CURDATE(), INTERVAL 4 DAY), 0, NULL, 0, NULL),
('HR printer jams repeatedly', 'The HR printer jams every few pages and delays onboarding forms.', 2, 2, 'Medium', 'Medium', 8, 'Assigned', 5, 6, DATE_ADD(CURDATE(), INTERVAL 3 DAY), 0, NULL, 0, NULL),
('Nursing station laptop will not charge', 'Laptop only works when plugged in and shuts down during patient rounds.', 5, 3, 'High', 'Medium', 6, 'In Progress', 5, 2, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 1, 'Overdue hardware issue affects clinical workflow', 1, NULL),
('New employee account setup', 'New hire needs email, shared drive, and scheduling system access before orientation.', 3, 2, 'Medium', 'High', NULL, 'Resolved', 4, 7, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 0, NULL, 0, NOW()),
('Guest Wi-Fi password request', 'Training visitors need temporary Wi-Fi access for the conference room.', 1, 1, 'Low', 'Medium', 3, 'Closed', 3, 6, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 0, NULL, 0, DATE_SUB(NOW(), INTERVAL 2 DAY)),
('Scheduling software error after update', 'The scheduling screen shows an error after saving appointment changes.', 4, 3, 'High', 'Medium', 4, 'In Progress', 4, 7, DATE_ADD(CURDATE(), INTERVAL 2 DAY), 0, NULL, 0, NULL);

INSERT INTO comments (ticket_id, user_id, comment_text) VALUES
(1, 3, 'The issue is most noticeable between 9:00 and 10:00 AM.'),
(1, 2, 'I am checking the access point logs and will test the front office signal.'),
(3, 2, 'Password reset link was sent and access was confirmed.'),
(5, 4, 'This started after the shared folder permissions were changed yesterday.'),
(5, 6, 'I am reviewing the file server group membership and folder permissions.'),
(6, 5, 'Purchasing is waiting on two vendor emails today.'),
(6, 7, 'I adjusted the quarantine rule and am monitoring the next mail sync.'),
(9, 5, 'The laptop battery warning appears immediately after unplugging.'),
(9, 2, 'Battery health check failed. I am preparing a replacement device.'),
(12, 4, 'The error appears after clicking Save on an appointment record.');

INSERT INTO internal_notes (ticket_id, user_id, note_text) VALUES
(1, 2, 'Check access point health and document any recurring outage pattern.'),
(4, 1, 'Escalated because the due date has already passed.'),
(6, 7, 'Check whether the vendor domain should be placed on the allow list.'),
(9, 2, 'Recommend replacement battery or loaner laptop if procurement approval is delayed.'),
(12, 7, 'Potential regression after software update. Capture exact error and browser version.');

INSERT INTO ticket_history (ticket_id, changed_by, action_type, old_value, new_value) VALUES
(1, 3, 'Ticket Created', NULL, 'Submitted'),
(1, 1, 'Ticket Assigned', 'Unassigned', 'Taylor Technician'),
(1, 2, 'Status Changed', 'Assigned', 'In Progress'),
(2, 3, 'Ticket Created', NULL, 'Submitted'),
(3, 3, 'Ticket Created', NULL, 'Submitted'),
(3, 1, 'Ticket Assigned', 'Unassigned', 'Taylor Technician'),
(3, 2, 'Status Changed', 'In Progress', 'Resolved'),
(4, 3, 'Ticket Created', NULL, 'Submitted'),
(4, 1, 'Ticket Assigned', 'Unassigned', 'Taylor Technician'),
(4, 1, 'Ticket Escalated', 'Normal', 'Overdue equipment issue needs management visibility'),
(5, 4, 'Ticket Created', NULL, 'Submitted'),
(5, 1, 'Ticket Assigned', 'Unassigned', 'Sam Technician'),
(5, 6, 'Status Changed', 'Submitted', 'Assigned'),
(6, 5, 'Ticket Created', NULL, 'Submitted'),
(6, 1, 'Ticket Assigned', 'Unassigned', 'Casey Technician'),
(6, 7, 'Status Changed', 'Assigned', 'In Progress'),
(6, 1, 'Ticket Escalated', 'Normal', 'Critical communication issue affects purchasing workflow'),
(7, 4, 'Ticket Created', NULL, 'Submitted'),
(8, 5, 'Ticket Created', NULL, 'Submitted'),
(8, 1, 'Ticket Assigned', 'Unassigned', 'Sam Technician'),
(9, 5, 'Ticket Created', NULL, 'Submitted'),
(9, 1, 'Ticket Assigned', 'Unassigned', 'Taylor Technician'),
(9, 2, 'Status Changed', 'Assigned', 'In Progress'),
(9, 1, 'Ticket Escalated', 'Normal', 'Overdue hardware issue affects clinical workflow'),
(9, 5, 'Ticket Reopened', 'Resolved', 'In Progress'),
(10, 4, 'Ticket Created', NULL, 'Submitted'),
(10, 1, 'Ticket Assigned', 'Unassigned', 'Casey Technician'),
(10, 7, 'Status Changed', 'In Progress', 'Resolved'),
(11, 3, 'Ticket Created', NULL, 'Submitted'),
(11, 1, 'Ticket Assigned', 'Unassigned', 'Sam Technician'),
(11, 6, 'Status Changed', 'Resolved', 'Closed'),
(12, 4, 'Ticket Created', NULL, 'Submitted'),
(12, 1, 'Ticket Assigned', 'Unassigned', 'Casey Technician'),
(12, 7, 'Status Changed', 'Assigned', 'In Progress'),
(1, 2, 'Internal Note Added', NULL, 'Staff-only note recorded'),
(1, 1, 'Asset Linked', 'No asset', 'NW-3001 - Front Office Wi-Fi Router'),
(2, 1, 'Asset Linked', 'No asset', 'PR-2001 - Accounting Printer'),
(3, 1, 'Asset Linked', 'No asset', 'SW-4001 - Scheduling Software License'),
(4, 1, 'Asset Linked', 'No asset', 'LT-1001 - Front Office Laptop');

INSERT INTO knowledge_base (category_id, title, solution_text) VALUES
(1, 'Basic network checks', 'Try reconnecting to Wi-Fi, restarting the router if permitted, and checking whether other devices have the same issue.'),
(2, 'Printer connection checklist', 'Check paper, ink or toner, the printer cable or Wi-Fi connection, and whether the printer is set as the default device.'),
(3, 'Account access checklist', 'Try resetting the password and check whether Caps Lock is enabled or the account may be locked.'),
(4, 'Software troubleshooting', 'Close and reopen the application, restart the computer, and note any error message.'),
(5, 'Hardware troubleshooting', 'Check power and cable connections, restart the device, and describe any unusual lights or sounds.'),
(1, 'VPN connection checklist', 'Check your internet connection, open the approved VPN client, and confirm the server address. Sign in with your organization account and complete MFA. Do not disable security software. If the problem persists, submit the exact error message to IT.');
