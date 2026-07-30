SET NAMES utf8mb4;

-- Run this read-only audit first. It MUST return no rows.
-- When duplicates exist, stop the migration and reconcile them against PayOS before continuing.
SELECT provider, provider_order_code, COUNT(*) AS duplicate_count
FROM payments
WHERE provider_order_code IS NOT NULL
GROUP BY provider, provider_order_code
HAVING COUNT(*) > 1;

-- Optional detail query for reviewing every conflicting row before reconciliation.
SELECT p.*
FROM payments p
INNER JOIN (
  SELECT provider, provider_order_code
  FROM payments
  WHERE provider_order_code IS NOT NULL
  GROUP BY provider, provider_order_code
  HAVING COUNT(*) > 1
) duplicates
  ON duplicates.provider = p.provider
 AND duplicates.provider_order_code = p.provider_order_code
ORDER BY p.provider, p.provider_order_code, p.id;

-- Hard stop: a duplicate group makes the second INSERT violate the temporary primary key.
-- This prevents phpMyAdmin from silently applying the DDL before the conflict is reconciled.
DROP TEMPORARY TABLE IF EXISTS payos_migration_duplicate_guard;
CREATE TEMPORARY TABLE payos_migration_duplicate_guard (
  guard_id TINYINT NOT NULL PRIMARY KEY
) ENGINE=MEMORY;
INSERT INTO payos_migration_duplicate_guard (guard_id) VALUES (1);
INSERT INTO payos_migration_duplicate_guard (guard_id)
SELECT 1
FROM (
  SELECT provider, provider_order_code
  FROM payments
  WHERE provider_order_code IS NOT NULL
  GROUP BY provider, provider_order_code
  HAVING COUNT(*) > 1
) duplicate_groups
LIMIT 1;
DROP TEMPORARY TABLE payos_migration_duplicate_guard;

-- Apply only after the audit/guard above finds no duplicate groups.
ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS checkout_idempotency_hash CHAR(64) NULL AFTER order_number,
  ADD COLUMN IF NOT EXISTS checkout_request_hash CHAR(64) NULL AFTER checkout_idempotency_hash;

CREATE UNIQUE INDEX IF NOT EXISTS uk_orders_checkout_idempotency_hash
  ON orders (checkout_idempotency_hash);

ALTER TABLE payments
  ADD COLUMN IF NOT EXISTS public_token_hash CHAR(64) NULL AFTER provider_order_code;

CREATE UNIQUE INDEX IF NOT EXISTS uk_payments_provider_order_code
  ON payments (provider, provider_order_code);
CREATE UNIQUE INDEX IF NOT EXISTS uk_payments_public_token_hash
  ON payments (public_token_hash);
