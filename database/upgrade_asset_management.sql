-- Select the intended database explicitly before running this file.

CREATE TABLE IF NOT EXISTS assets (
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

ALTER TABLE tickets
    ADD COLUMN IF NOT EXISTS asset_id INT NULL AFTER urgency,
    ADD INDEX IF NOT EXISTS idx_tickets_asset_id (asset_id);

INSERT INTO assets (asset_tag, asset_name, asset_type, asset_status, location, assigned_user_id, purchase_date, warranty_expiration)
SELECT 'LT-1001', 'Front Office Laptop', 'Laptop', 'Active', 'Front Office', 3, '2024-08-15', '2027-08-15'
WHERE NOT EXISTS (SELECT 1 FROM assets WHERE asset_tag = 'LT-1001');

INSERT INTO assets (asset_tag, asset_name, asset_type, asset_status, location, assigned_user_id, purchase_date, warranty_expiration)
SELECT 'PR-2001', 'Accounting Printer', 'Printer', 'Active', 'Accounting Office', NULL, '2023-05-10', '2026-05-10'
WHERE NOT EXISTS (SELECT 1 FROM assets WHERE asset_tag = 'PR-2001');

INSERT INTO assets (asset_tag, asset_name, asset_type, asset_status, location, assigned_user_id, purchase_date, warranty_expiration)
SELECT 'NW-3001', 'Front Office Wi-Fi Router', 'Router', 'Under Repair', 'Network Closet', NULL, '2022-11-03', '2025-11-03'
WHERE NOT EXISTS (SELECT 1 FROM assets WHERE asset_tag = 'NW-3001');

INSERT INTO assets (asset_tag, asset_name, asset_type, asset_status, location, assigned_user_id, purchase_date, warranty_expiration)
SELECT 'SW-4001', 'Scheduling Software License', 'Software License', 'Active', 'Cloud Subscription', NULL, '2025-01-01', '2027-01-01'
WHERE NOT EXISTS (SELECT 1 FROM assets WHERE asset_tag = 'SW-4001');

UPDATE tickets SET asset_id = (SELECT asset_id FROM assets WHERE asset_tag = 'NW-3001') WHERE ticket_id = 1 AND asset_id IS NULL;
UPDATE tickets SET asset_id = (SELECT asset_id FROM assets WHERE asset_tag = 'PR-2001') WHERE ticket_id = 2 AND asset_id IS NULL;
UPDATE tickets SET asset_id = (SELECT asset_id FROM assets WHERE asset_tag = 'SW-4001') WHERE ticket_id = 3 AND asset_id IS NULL;
UPDATE tickets SET asset_id = (SELECT asset_id FROM assets WHERE asset_tag = 'LT-1001') WHERE ticket_id = 4 AND asset_id IS NULL;

INSERT INTO ticket_history (ticket_id, changed_by, action_type, old_value, new_value)
SELECT t.ticket_id, 1, 'Asset Linked', 'No asset', CONCAT(a.asset_tag, ' - ', a.asset_name)
FROM tickets t
JOIN assets a ON a.asset_id = t.asset_id
WHERE NOT EXISTS (
    SELECT 1 FROM ticket_history h
    WHERE h.ticket_id = t.ticket_id AND h.action_type = 'Asset Linked'
);
