CREATE DATABASE IF NOT EXISTS it_support_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE it_support_system;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS ticket_history;
DROP TABLE IF EXISTS comments;
DROP TABLE IF EXISTS knowledge_base;
DROP TABLE IF EXISTS tickets;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS priorities;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS roles;
SET FOREIGN_KEY_CHECKS = 1;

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

CREATE TABLE tickets (
    ticket_id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    description TEXT NOT NULL,
    category_id INT NOT NULL,
    priority_id INT NOT NULL,
    status ENUM('Submitted', 'Assigned', 'In Progress', 'Resolved', 'Closed') NOT NULL DEFAULT 'Submitted',
    requester_id INT NOT NULL,
    assigned_to INT NULL,
    due_date DATE NOT NULL,
    attachment_path VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    FOREIGN KEY (category_id) REFERENCES categories(category_id),
    FOREIGN KEY (priority_id) REFERENCES priorities(priority_id),
    FOREIGN KEY (requester_id) REFERENCES users(user_id),
    FOREIGN KEY (assigned_to) REFERENCES users(user_id)
);

CREATE TABLE comments (
    comment_id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT NOT NULL,
    user_id INT NOT NULL,
    comment_text TEXT NOT NULL,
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

INSERT INTO roles (role_name) VALUES ('Requester'), ('Technician'), ('Administrator');
INSERT INTO categories (category_name) VALUES ('Network Issue'), ('Printer Issue'), ('Account Issue'), ('Software Issue'), ('Hardware Issue');
INSERT INTO priorities (priority_name) VALUES ('Low'), ('Medium'), ('High'), ('Critical');

-- Initial SHA-256 demo passwords are upgraded to password_hash() values on first successful login.
INSERT INTO users (full_name, email, password, role_id) VALUES
('Alex Admin', 'admin@example.com', SHA2('admin123', 256), 3),
('Taylor Technician', 'technician@example.com', SHA2('tech123', 256), 2),
('Riley Requester', 'requester@example.com', SHA2('user123', 256), 1);

INSERT INTO tickets (title, description, category_id, priority_id, status, requester_id, assigned_to, due_date, resolved_at) VALUES
('Office Wi-Fi disconnects frequently', 'The Wi-Fi connection drops several times each morning in the front office.', 1, 3, 'In Progress', 3, 2, DATE_ADD(CURDATE(), INTERVAL 1 DAY), NULL),
('Unable to print monthly report', 'The accounting printer shows offline even after restarting it.', 2, 2, 'Submitted', 3, NULL, DATE_ADD(CURDATE(), INTERVAL 5 DAY), NULL),
('Password reset completed', 'Requester could not access the shared scheduling account.', 3, 2, 'Resolved', 3, 2, DATE_SUB(CURDATE(), INTERVAL 1 DAY), NOW()),
('Laptop battery drains quickly', 'Battery lasts less than one hour during meetings.', 5, 1, 'Assigned', 3, 2, DATE_SUB(CURDATE(), INTERVAL 1 DAY), NULL);

INSERT INTO comments (ticket_id, user_id, comment_text) VALUES
(1, 3, 'The issue is most noticeable between 9:00 and 10:00 AM.'),
(1, 2, 'I am checking the access point logs and will test the front office signal.'),
(3, 2, 'Password reset link was sent and access was confirmed.');

INSERT INTO ticket_history (ticket_id, changed_by, action_type, old_value, new_value) VALUES
(1, 3, 'Ticket Created', NULL, 'Submitted'),
(1, 1, 'Ticket Assigned', 'Unassigned', 'Taylor Technician'),
(1, 2, 'Status Changed', 'Assigned', 'In Progress'),
(2, 3, 'Ticket Created', NULL, 'Submitted'),
(3, 3, 'Ticket Created', NULL, 'Submitted'),
(3, 1, 'Ticket Assigned', 'Unassigned', 'Taylor Technician'),
(3, 2, 'Status Changed', 'In Progress', 'Resolved'),
(4, 3, 'Ticket Created', NULL, 'Submitted'),
(4, 1, 'Ticket Assigned', 'Unassigned', 'Taylor Technician');

INSERT INTO knowledge_base (category_id, title, solution_text) VALUES
(1, 'Basic network checks', 'Try reconnecting to Wi-Fi, restarting the router if permitted, and checking whether other devices have the same issue.'),
(2, 'Printer connection checklist', 'Check paper, ink or toner, the printer cable or Wi-Fi connection, and whether the printer is set as the default device.'),
(3, 'Account access checklist', 'Try resetting the password and check whether Caps Lock is enabled or the account may be locked.'),
(4, 'Software troubleshooting', 'Close and reopen the application, restart the computer, and note any error message.'),
(5, 'Hardware troubleshooting', 'Check power and cable connections, restart the device, and describe any unusual lights or sounds.');
