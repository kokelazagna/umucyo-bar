-- ============================================================================
-- 20261115_002_multitenancy_aggregates.sql
--
-- Phase 2 multi-tenant foundation.  Extends migration 001 (which added
-- organization_id to the base aggregates and seeded organizations/locations).
--
-- This migration:
--   1. Adds organization_id to the remaining application aggregates that have
--      no organization ownership yet (orders, order_items, customer_debts,
--      debt_payments, sync_log, table_sessions).
--   2. Backfills existing data into the default organization (id = 1).
--   3. Adds the tenant foreign keys and indexed columns that the models/
--      services/controllers rely on to enforce cross-tenant isolation.
--   4. Adds organization-scoped uniqueness constraints so two tenants can
--      never collide on business keys (supplier code, customer code, table
--      code, expense category name, product code, sale invoice number).
--
-- IMPORTANT: run this migration with scripts/migrate.php.  Never edit a
-- migration that has already been applied; create a new one instead.
-- ============================================================================

SET NAMES utf8mb4;
SET autocommit = 0;

-- ---------------------------------------------------------------------------
-- 1. Add organization_id to the remaining top-level aggregates
-- ---------------------------------------------------------------------------
ALTER TABLE orders
  ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;

ALTER TABLE order_items
  ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;

ALTER TABLE customer_debts
  ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;

ALTER TABLE debt_payments
  ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;

ALTER TABLE sync_log
  ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;

ALTER TABLE table_sessions
  ADD COLUMN organization_id INT UNSIGNED NULL AFTER id;

-- ---------------------------------------------------------------------------
-- 2. Backfill: every existing row belongs to the default organization (id 1)
-- ---------------------------------------------------------------------------
UPDATE orders SET organization_id = 1 WHERE organization_id IS NULL;
UPDATE order_items SET organization_id = 1 WHERE organization_id IS NULL;
UPDATE customer_debts SET organization_id = 1 WHERE organization_id IS NULL;
UPDATE debt_payments SET organization_id = 1 WHERE organization_id IS NULL;
UPDATE sync_log SET organization_id = 1 WHERE organization_id IS NULL;
UPDATE table_sessions SET organization_id = 1 WHERE organization_id IS NULL;

-- ---------------------------------------------------------------------------
-- 3. Make organization_id NOT NULL for every new row (records can never be
--    tenant-less once written), add indexes and the tenant FKs
-- ---------------------------------------------------------------------------
ALTER TABLE orders MODIFY organization_id INT UNSIGNED NOT NULL;
ALTER TABLE order_items MODIFY organization_id INT UNSIGNED NOT NULL;
ALTER TABLE customer_debts MODIFY organization_id INT UNSIGNED NOT NULL;
ALTER TABLE debt_payments MODIFY organization_id INT UNSIGNED NOT NULL;
ALTER TABLE sync_log MODIFY organization_id INT UNSIGNED NOT NULL;
ALTER TABLE table_sessions MODIFY organization_id INT UNSIGNED NOT NULL;

ALTER TABLE orders ADD INDEX idx_orders_organization (organization_id);
ALTER TABLE order_items ADD INDEX idx_order_items_organization (organization_id);
ALTER TABLE customer_debts ADD INDEX idx_customer_debts_organization (organization_id);
ALTER TABLE debt_payments ADD INDEX idx_debt_payments_organization (organization_id);
ALTER TABLE sync_log ADD INDEX idx_sync_log_organization (organization_id);
ALTER TABLE table_sessions ADD INDEX idx_table_sessions_organization (organization_id);

ALTER TABLE orders
  ADD CONSTRAINT fk_orders_organization
  FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;

ALTER TABLE order_items
  ADD CONSTRAINT fk_order_items_organization
  FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;

ALTER TABLE customer_debts
  ADD CONSTRAINT fk_customer_debts_organization
  FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;

ALTER TABLE debt_payments
  ADD CONSTRAINT fk_debt_payments_organization
  FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;

ALTER TABLE sync_log
  ADD CONSTRAINT fk_sync_log_organization
  FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;

ALTER TABLE table_sessions
  ADD CONSTRAINT fk_table_sessions_organization
  FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE RESTRICT;

-- ---------------------------------------------------------------------------
-- 4. Organization-scoped uniqueness constraints
--    (each tenant owns its business keys; no two tenants may collide)
-- ---------------------------------------------------------------------------

-- Existing composite unique keys on shared lookup tables that the legacy
-- schema already declared globally.  They now inherit organization ownership.
ALTER TABLE bar_tables
  ADD UNIQUE KEY uq_table_code_area (code, area_id);

-- Expense category name is unique per organization.
ALTER TABLE expense_categories
  ADD UNIQUE KEY uq_expense_category_name (organization_id, name);

-- Supplier code is unique per organization.  The legacy table is also
-- UNIQUE globally (`uq_supplier_code`), so the per-organization index is
-- the tenant-scoped form we keep for isolation.
ALTER TABLE suppliers ADD UNIQUE KEY uq_supplier_code_org (organization_id, code);

-- Customer code is unique per organization (the original table is also
-- globally unique; our constraint is the organization-scoped form).
ALTER TABLE customers ADD UNIQUE KEY uq_customer_code_org (organization_id, customer_code);

-- Product code is unique per organization.
ALTER TABLE products
  ADD UNIQUE KEY uq_product_code_org (organization_id, product_code);

-- Sale receipt number is unique per organization (the original is also
-- globally unique; our constraint is the organization-scoped form).
ALTER TABLE sales
  ADD UNIQUE KEY uq_sale_receipt_org (organization_id, receipt_no);

COMMIT;
