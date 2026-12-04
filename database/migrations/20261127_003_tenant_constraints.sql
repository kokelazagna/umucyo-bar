-- ============================================================================
-- 20261127_003_tenant_constraints.sql            STATUS: DRAFT – NOT APPROVED
--
-- Kept in database/migrations_pending/ on purpose: scripts/migrate.php applies
-- every file in database/migrations/, so this draft cannot be applied by
-- accident. Move it to database/migrations/ only after owner approval (D-021).
--
-- Purpose (stage S2): make the database itself enforce organization ownership.
--   1. Backfill audit_logs.organization_id for rows whose user is known.
--   2. organization_id NOT NULL + index + FK on the 13 business tables.
--   3. audit_logs: index + FK, but stays NULLABLE (platform-level events such
--      as a failed login for an unknown username belong to no organization).
--   4. Organization-scoped unique keys next to the existing global ones.
--      (Dropping the global unique keys is a later migration, 004.)
--
-- Pre-conditions (run database/migrations_pending/003_precheck.sql first; every
-- result must be 0): no NULL organization_id in the 13 tables, no orphan
-- organization ids, no duplicate (organization_id, key) pairs.
--
-- RECOVERY NOTE: MariaDB DDL commits implicitly, so this file is NOT atomic.
-- If it stops part-way: run 003_precheck.sql, compare with
-- information_schema (indexes/constraints named *_organization / uq_*_org),
-- then either re-run the remaining statements or run
-- 20261127_003_tenant_constraints.rollback.sql (structural rollback). The
-- verified pre-migration dump is the last resort.
-- ============================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- 1. Backfill: audit rows of known users get their user's organization.
--    (Rows without a user – e.g. login_failed for an unknown name – stay NULL.)
-- ---------------------------------------------------------------------------
UPDATE audit_logs a
  JOIN users u ON u.id = a.user_id
   SET a.organization_id = u.organization_id
 WHERE a.organization_id IS NULL;

-- ---------------------------------------------------------------------------
-- 2. NOT NULL + index + FK on the 13 business tables
-- ---------------------------------------------------------------------------
ALTER TABLE categories         MODIFY organization_id INT UNSIGNED NOT NULL, ADD INDEX idx_categories_organization (organization_id);
ALTER TABLE products           MODIFY organization_id INT UNSIGNED NOT NULL, ADD INDEX idx_products_organization (organization_id);
ALTER TABLE suppliers          MODIFY organization_id INT UNSIGNED NOT NULL, ADD INDEX idx_suppliers_organization (organization_id);
ALTER TABLE purchases          MODIFY organization_id INT UNSIGNED NOT NULL, ADD INDEX idx_purchases_organization (organization_id);
ALTER TABLE customers          MODIFY organization_id INT UNSIGNED NOT NULL, ADD INDEX idx_customers_organization (organization_id);
ALTER TABLE cash_sessions      MODIFY organization_id INT UNSIGNED NOT NULL, ADD INDEX idx_cash_sessions_organization (organization_id);
ALTER TABLE cash_transactions  MODIFY organization_id INT UNSIGNED NOT NULL, ADD INDEX idx_cash_transactions_organization (organization_id);
ALTER TABLE sales              MODIFY organization_id INT UNSIGNED NOT NULL, ADD INDEX idx_sales_organization (organization_id);
ALTER TABLE bar_areas          MODIFY organization_id INT UNSIGNED NOT NULL, ADD INDEX idx_bar_areas_organization (organization_id);
ALTER TABLE expense_categories MODIFY organization_id INT UNSIGNED NOT NULL, ADD INDEX idx_expense_categories_organization (organization_id);
ALTER TABLE expenses           MODIFY organization_id INT UNSIGNED NOT NULL, ADD INDEX idx_expenses_organization (organization_id);
ALTER TABLE stock_adjustments  MODIFY organization_id INT UNSIGNED NOT NULL, ADD INDEX idx_stock_adjustments_organization (organization_id);
ALTER TABLE stock_movements    MODIFY organization_id INT UNSIGNED NOT NULL, ADD INDEX idx_stock_movements_organization (organization_id);

ALTER TABLE categories         ADD CONSTRAINT fk_categories_organization         FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;
ALTER TABLE products           ADD CONSTRAINT fk_products_organization           FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;
ALTER TABLE suppliers          ADD CONSTRAINT fk_suppliers_organization          FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;
ALTER TABLE purchases          ADD CONSTRAINT fk_purchases_organization          FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;
ALTER TABLE customers          ADD CONSTRAINT fk_customers_organization          FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;
ALTER TABLE cash_sessions      ADD CONSTRAINT fk_cash_sessions_organization      FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;
ALTER TABLE cash_transactions  ADD CONSTRAINT fk_cash_transactions_organization  FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;
ALTER TABLE sales              ADD CONSTRAINT fk_sales_organization              FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;
ALTER TABLE bar_areas          ADD CONSTRAINT fk_bar_areas_organization          FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;
ALTER TABLE expense_categories ADD CONSTRAINT fk_expense_categories_organization FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;
ALTER TABLE expenses           ADD CONSTRAINT fk_expenses_organization           FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;
ALTER TABLE stock_adjustments  ADD CONSTRAINT fk_stock_adjustments_organization  FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;
ALTER TABLE stock_movements    ADD CONSTRAINT fk_stock_movements_organization    FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;

-- ---------------------------------------------------------------------------
-- 3. audit_logs: index + FK, stays nullable (platform events have no org)
-- ---------------------------------------------------------------------------
ALTER TABLE audit_logs ADD INDEX idx_audit_logs_organization (organization_id);
ALTER TABLE audit_logs ADD CONSTRAINT fk_audit_logs_organization FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;

-- ---------------------------------------------------------------------------
-- 4. Organization-scoped unique keys (the global ones stay until migration 004)
-- ---------------------------------------------------------------------------
ALTER TABLE categories         ADD UNIQUE KEY uq_categories_name_org          (organization_id, name);
ALTER TABLE products           ADD UNIQUE KEY uq_products_code_org            (organization_id, product_code);
ALTER TABLE products           ADD UNIQUE KEY uq_products_barcode_org         (organization_id, barcode);
ALTER TABLE suppliers          ADD UNIQUE KEY uq_suppliers_code_org           (organization_id, supplier_code);
ALTER TABLE customers          ADD UNIQUE KEY uq_customers_code_org           (organization_id, customer_code);
ALTER TABLE sales              ADD UNIQUE KEY uq_sales_receipt_org            (organization_id, receipt_no);
ALTER TABLE purchases          ADD UNIQUE KEY uq_purchases_reference_org      (organization_id, reference_no);
ALTER TABLE expenses           ADD UNIQUE KEY uq_expenses_code_org            (organization_id, expense_code);
ALTER TABLE expense_categories ADD UNIQUE KEY uq_expense_categories_name_org  (organization_id, name);
ALTER TABLE bar_areas          ADD UNIQUE KEY uq_bar_areas_name_org           (organization_id, name);
ALTER TABLE bar_tables         ADD UNIQUE KEY uq_bar_tables_area_code         (area_id, code);
