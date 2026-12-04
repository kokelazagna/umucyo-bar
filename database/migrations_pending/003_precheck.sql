-- Pre-checks for 20261127_003_tenant_constraints.sql (read-only). Every value must be 0,
-- except audit_null_unknown_user (rows that legitimately stay NULL).
SELECT 'null_org_business_tables' AS check_name,
       (SELECT COUNT(*) FROM categories WHERE organization_id IS NULL)
     + (SELECT COUNT(*) FROM products WHERE organization_id IS NULL)
     + (SELECT COUNT(*) FROM suppliers WHERE organization_id IS NULL)
     + (SELECT COUNT(*) FROM purchases WHERE organization_id IS NULL)
     + (SELECT COUNT(*) FROM customers WHERE organization_id IS NULL)
     + (SELECT COUNT(*) FROM cash_sessions WHERE organization_id IS NULL)
     + (SELECT COUNT(*) FROM cash_transactions WHERE organization_id IS NULL)
     + (SELECT COUNT(*) FROM sales WHERE organization_id IS NULL)
     + (SELECT COUNT(*) FROM bar_areas WHERE organization_id IS NULL)
     + (SELECT COUNT(*) FROM expense_categories WHERE organization_id IS NULL)
     + (SELECT COUNT(*) FROM expenses WHERE organization_id IS NULL)
     + (SELECT COUNT(*) FROM stock_adjustments WHERE organization_id IS NULL)
     + (SELECT COUNT(*) FROM stock_movements WHERE organization_id IS NULL) AS value
UNION ALL SELECT 'orphan_org_ids',
       (SELECT COUNT(*) FROM categories x LEFT JOIN organizations o ON o.id = x.organization_id WHERE x.organization_id IS NOT NULL AND o.id IS NULL)
     + (SELECT COUNT(*) FROM products x LEFT JOIN organizations o ON o.id = x.organization_id WHERE x.organization_id IS NOT NULL AND o.id IS NULL)
     + (SELECT COUNT(*) FROM suppliers x LEFT JOIN organizations o ON o.id = x.organization_id WHERE x.organization_id IS NOT NULL AND o.id IS NULL)
     + (SELECT COUNT(*) FROM purchases x LEFT JOIN organizations o ON o.id = x.organization_id WHERE x.organization_id IS NOT NULL AND o.id IS NULL)
     + (SELECT COUNT(*) FROM customers x LEFT JOIN organizations o ON o.id = x.organization_id WHERE x.organization_id IS NOT NULL AND o.id IS NULL)
     + (SELECT COUNT(*) FROM cash_sessions x LEFT JOIN organizations o ON o.id = x.organization_id WHERE x.organization_id IS NOT NULL AND o.id IS NULL)
     + (SELECT COUNT(*) FROM cash_transactions x LEFT JOIN organizations o ON o.id = x.organization_id WHERE x.organization_id IS NOT NULL AND o.id IS NULL)
     + (SELECT COUNT(*) FROM sales x LEFT JOIN organizations o ON o.id = x.organization_id WHERE x.organization_id IS NOT NULL AND o.id IS NULL)
     + (SELECT COUNT(*) FROM bar_areas x LEFT JOIN organizations o ON o.id = x.organization_id WHERE x.organization_id IS NOT NULL AND o.id IS NULL)
     + (SELECT COUNT(*) FROM expense_categories x LEFT JOIN organizations o ON o.id = x.organization_id WHERE x.organization_id IS NOT NULL AND o.id IS NULL)
     + (SELECT COUNT(*) FROM expenses x LEFT JOIN organizations o ON o.id = x.organization_id WHERE x.organization_id IS NOT NULL AND o.id IS NULL)
     + (SELECT COUNT(*) FROM stock_adjustments x LEFT JOIN organizations o ON o.id = x.organization_id WHERE x.organization_id IS NOT NULL AND o.id IS NULL)
     + (SELECT COUNT(*) FROM stock_movements x LEFT JOIN organizations o ON o.id = x.organization_id WHERE x.organization_id IS NOT NULL AND o.id IS NULL)
     + (SELECT COUNT(*) FROM audit_logs x LEFT JOIN organizations o ON o.id = x.organization_id WHERE x.organization_id IS NOT NULL AND o.id IS NULL)
UNION ALL SELECT 'dup_scoped_keys',
       (SELECT COUNT(*) FROM (SELECT 1 FROM categories GROUP BY organization_id, name HAVING COUNT(*) > 1) d)
     + (SELECT COUNT(*) FROM (SELECT 1 FROM products GROUP BY organization_id, product_code HAVING COUNT(*) > 1) d)
     + (SELECT COUNT(*) FROM (SELECT 1 FROM products WHERE barcode IS NOT NULL GROUP BY organization_id, barcode HAVING COUNT(*) > 1) d)
     + (SELECT COUNT(*) FROM (SELECT 1 FROM suppliers GROUP BY organization_id, supplier_code HAVING COUNT(*) > 1) d)
     + (SELECT COUNT(*) FROM (SELECT 1 FROM customers GROUP BY organization_id, customer_code HAVING COUNT(*) > 1) d)
     + (SELECT COUNT(*) FROM (SELECT 1 FROM sales GROUP BY organization_id, receipt_no HAVING COUNT(*) > 1) d)
     + (SELECT COUNT(*) FROM (SELECT 1 FROM purchases GROUP BY organization_id, reference_no HAVING COUNT(*) > 1) d)
     + (SELECT COUNT(*) FROM (SELECT 1 FROM expenses GROUP BY organization_id, expense_code HAVING COUNT(*) > 1) d)
     + (SELECT COUNT(*) FROM (SELECT 1 FROM expense_categories GROUP BY organization_id, name HAVING COUNT(*) > 1) d)
     + (SELECT COUNT(*) FROM (SELECT 1 FROM bar_areas GROUP BY organization_id, name HAVING COUNT(*) > 1) d)
     + (SELECT COUNT(*) FROM (SELECT 1 FROM bar_tables GROUP BY area_id, code HAVING COUNT(*) > 1) d)
UNION ALL SELECT 'audit_null_known_user (will be backfilled)',
       (SELECT COUNT(*) FROM audit_logs a JOIN users u ON u.id = a.user_id WHERE a.organization_id IS NULL)
UNION ALL SELECT 'audit_null_unknown_user (stays NULL by design)',
       (SELECT COUNT(*) FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id WHERE a.organization_id IS NULL AND u.id IS NULL);
