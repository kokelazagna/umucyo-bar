-- Structural rollback of 20261127_003_tenant_constraints.sql (DRAFT).
-- Removes ONLY what 003 added (constraints, indexes, NOT NULL). It never drops data.
-- The audit_logs backfill (organization set for rows of known users) is NOT undone:
-- it is a factual correction; if it must be reverted, restore the pre-migration dump.
-- After running, delete the row '20261127_003_tenant_constraints.sql' from schema_migrations.
SET NAMES utf8mb4;

ALTER TABLE categories         DROP INDEX uq_categories_name_org;
ALTER TABLE products           DROP INDEX uq_products_code_org, DROP INDEX uq_products_barcode_org;
ALTER TABLE suppliers          DROP INDEX uq_suppliers_code_org;
ALTER TABLE customers          DROP INDEX uq_customers_code_org;
ALTER TABLE sales              DROP INDEX uq_sales_receipt_org;
ALTER TABLE purchases          DROP INDEX uq_purchases_reference_org;
ALTER TABLE expenses           DROP INDEX uq_expenses_code_org;
ALTER TABLE expense_categories DROP INDEX uq_expense_categories_name_org;
ALTER TABLE bar_areas          DROP INDEX uq_bar_areas_name_org;
ALTER TABLE bar_tables         DROP INDEX uq_bar_tables_area_code;

ALTER TABLE audit_logs DROP FOREIGN KEY fk_audit_logs_organization, DROP INDEX idx_audit_logs_organization;

ALTER TABLE categories         DROP FOREIGN KEY fk_categories_organization;
ALTER TABLE products           DROP FOREIGN KEY fk_products_organization;
ALTER TABLE suppliers          DROP FOREIGN KEY fk_suppliers_organization;
ALTER TABLE purchases          DROP FOREIGN KEY fk_purchases_organization;
ALTER TABLE customers          DROP FOREIGN KEY fk_customers_organization;
ALTER TABLE cash_sessions      DROP FOREIGN KEY fk_cash_sessions_organization;
ALTER TABLE cash_transactions  DROP FOREIGN KEY fk_cash_transactions_organization;
ALTER TABLE sales              DROP FOREIGN KEY fk_sales_organization;
ALTER TABLE bar_areas          DROP FOREIGN KEY fk_bar_areas_organization;
ALTER TABLE expense_categories DROP FOREIGN KEY fk_expense_categories_organization;
ALTER TABLE expenses           DROP FOREIGN KEY fk_expenses_organization;
ALTER TABLE stock_adjustments  DROP FOREIGN KEY fk_stock_adjustments_organization;
ALTER TABLE stock_movements    DROP FOREIGN KEY fk_stock_movements_organization;

ALTER TABLE categories         DROP INDEX idx_categories_organization,         MODIFY organization_id INT UNSIGNED NULL;
ALTER TABLE products           DROP INDEX idx_products_organization,           MODIFY organization_id INT UNSIGNED NULL;
ALTER TABLE suppliers          DROP INDEX idx_suppliers_organization,          MODIFY organization_id INT UNSIGNED NULL;
ALTER TABLE purchases          DROP INDEX idx_purchases_organization,          MODIFY organization_id INT UNSIGNED NULL;
ALTER TABLE customers          DROP INDEX idx_customers_organization,          MODIFY organization_id INT UNSIGNED NULL;
ALTER TABLE cash_sessions      DROP INDEX idx_cash_sessions_organization,      MODIFY organization_id INT UNSIGNED NULL;
ALTER TABLE cash_transactions  DROP INDEX idx_cash_transactions_organization,  MODIFY organization_id INT UNSIGNED NULL;
ALTER TABLE sales              DROP INDEX idx_sales_organization,              MODIFY organization_id INT UNSIGNED NULL;
ALTER TABLE bar_areas          DROP INDEX idx_bar_areas_organization,          MODIFY organization_id INT UNSIGNED NULL;
ALTER TABLE expense_categories DROP INDEX idx_expense_categories_organization, MODIFY organization_id INT UNSIGNED NULL;
ALTER TABLE expenses           DROP INDEX idx_expenses_organization,           MODIFY organization_id INT UNSIGNED NULL;
ALTER TABLE stock_adjustments  DROP INDEX idx_stock_adjustments_organization,  MODIFY organization_id INT UNSIGNED NULL;
ALTER TABLE stock_movements    DROP INDEX idx_stock_movements_organization,    MODIFY organization_id INT UNSIGNED NULL;
