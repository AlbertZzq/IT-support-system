-- Optional repair for older installations. Select the target schema first.
-- Run tools/check_integrity.php first. Do not discard historical tickets to force this to pass.
SET @has_asset_fk = (SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tickets' AND COLUMN_NAME='asset_id'
    AND REFERENCED_TABLE_NAME='assets' AND REFERENCED_COLUMN_NAME='asset_id');
SET @ddl = IF(@has_asset_fk=0,
    'ALTER TABLE tickets ADD CONSTRAINT fk_workflow_ticket_asset FOREIGN KEY(asset_id) REFERENCES assets(asset_id)',
    'SELECT 1');
PREPARE add_asset_fk FROM @ddl;
EXECUTE add_asset_fk;
DEALLOCATE PREPARE add_asset_fk;
-- Rollback only if this script added it: ALTER TABLE tickets DROP FOREIGN KEY fk_workflow_ticket_asset;
