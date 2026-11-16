CREATE TABLE organizations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  slug VARCHAR(100) NOT NULL UNIQUE,
  status ENUM('active','suspended') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO organizations (id, name, slug) VALUES (1, 'Default Organization', 'default');

CREATE TABLE locations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  organization_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  code VARCHAR(30) NOT NULL,
  address VARCHAR(255) NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_location_code (organization_id, code),
  CONSTRAINT fk_locations_organization FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT INTO locations (organization_id, name, code) VALUES (1, 'Main location', 'MAIN');

ALTER TABLE users ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;
UPDATE users SET organization_id = 1 WHERE organization_id IS NULL;
ALTER TABLE users MODIFY organization_id INT UNSIGNED NOT NULL;
ALTER TABLE users ADD INDEX idx_users_organization (organization_id);
ALTER TABLE users ADD CONSTRAINT fk_users_organization FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;

-- Tenant ownership for every top-level business aggregate. Detail rows inherit
-- ownership through their parent aggregate and are always queried through it.
ALTER TABLE categories ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;
ALTER TABLE products ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;
ALTER TABLE suppliers ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;
ALTER TABLE purchases ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;
ALTER TABLE customers ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;
ALTER TABLE cash_sessions ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;
ALTER TABLE sales ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;
ALTER TABLE bar_areas ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;
ALTER TABLE expense_categories ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;
ALTER TABLE expenses ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;
ALTER TABLE stock_adjustments ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;
ALTER TABLE stock_movements ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;
ALTER TABLE cash_transactions ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;
ALTER TABLE audit_logs ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;

UPDATE categories SET organization_id = 1 WHERE organization_id IS NULL;
UPDATE products SET organization_id = 1 WHERE organization_id IS NULL;
UPDATE suppliers SET organization_id = 1 WHERE organization_id IS NULL;
UPDATE purchases SET organization_id = 1 WHERE organization_id IS NULL;
UPDATE customers SET organization_id = 1 WHERE organization_id IS NULL;
UPDATE cash_sessions SET organization_id = 1 WHERE organization_id IS NULL;
UPDATE sales SET organization_id = 1 WHERE organization_id IS NULL;
UPDATE bar_areas SET organization_id = 1 WHERE organization_id IS NULL;
UPDATE expense_categories SET organization_id = 1 WHERE organization_id IS NULL;
UPDATE expenses SET organization_id = 1 WHERE organization_id IS NULL;
UPDATE stock_adjustments SET organization_id = 1 WHERE organization_id IS NULL;
UPDATE stock_movements SET organization_id = 1 WHERE organization_id IS NULL;
UPDATE cash_transactions SET organization_id = 1 WHERE organization_id IS NULL;
UPDATE audit_logs SET organization_id = 1 WHERE organization_id IS NULL;
