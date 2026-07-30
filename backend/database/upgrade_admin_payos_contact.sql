SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS admin_sessions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  started_at DATETIME NOT NULL,
  last_seen_at DATETIME NOT NULL,
  ended_at DATETIME NULL,
  UNIQUE KEY uk_admin_sessions_token_hash (token_hash),
  KEY idx_admin_sessions_user_started (user_id, started_at),
  CONSTRAINT fk_admin_sessions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_activity_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_user_id INT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  entity_type VARCHAR(80) NOT NULL,
  entity_id VARCHAR(80) NULL,
  summary VARCHAR(255) NOT NULL,
  metadata LONGTEXT NULL,
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  KEY idx_admin_activity_created (created_at),
  KEY idx_admin_activity_entity (entity_type, entity_id),
  CONSTRAINT fk_admin_activity_user FOREIGN KEY (admin_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE contacts
  ADD COLUMN IF NOT EXISTS mail_status ENUM('pending', 'sent', 'failed', 'skipped') NOT NULL DEFAULT 'pending' AFTER status,
  ADD COLUMN IF NOT EXISTS mail_error TEXT NULL AFTER mail_status,
  ADD COLUMN IF NOT EXISTS notified_at DATETIME NULL AFTER mail_error,
  ADD COLUMN IF NOT EXISTS last_replied_at DATETIME NULL AFTER notified_at;

CREATE TABLE IF NOT EXISTS contact_replies (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  contact_id INT UNSIGNED NOT NULL,
  admin_user_id INT UNSIGNED NULL,
  subject VARCHAR(190) NOT NULL,
  message LONGTEXT NOT NULL,
  mail_status ENUM('sent', 'failed') NOT NULL DEFAULT 'sent',
  mail_error TEXT NULL,
  sent_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  CONSTRAINT fk_contact_replies_contact FOREIGN KEY (contact_id) REFERENCES contacts(id) ON DELETE CASCADE,
  CONSTRAINT fk_contact_replies_admin FOREIGN KEY (admin_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS checkout_idempotency_hash CHAR(64) NULL AFTER order_number,
  ADD COLUMN IF NOT EXISTS checkout_request_hash CHAR(64) NULL AFTER checkout_idempotency_hash;

CREATE UNIQUE INDEX IF NOT EXISTS uk_orders_checkout_idempotency_hash
  ON orders (checkout_idempotency_hash);

ALTER TABLE payments
  ADD COLUMN IF NOT EXISTS provider_order_code VARCHAR(80) NULL AFTER provider_reference,
  ADD COLUMN IF NOT EXISTS public_token_hash CHAR(64) NULL AFTER provider_order_code,
  ADD COLUMN IF NOT EXISTS checkout_url TEXT NULL AFTER public_token_hash,
  ADD COLUMN IF NOT EXISTS provider_payload LONGTEXT NULL AFTER notes;

CREATE INDEX IF NOT EXISTS idx_payments_provider_order_code ON payments (provider_order_code);

-- PRECHECK: this query must return no rows before creating the unique provider key.
-- If rows are returned, stop here and reconcile the duplicated payment records first.
SELECT provider, provider_order_code, COUNT(*) AS duplicate_count
FROM payments
WHERE provider_order_code IS NOT NULL
GROUP BY provider, provider_order_code
HAVING COUNT(*) > 1;

CREATE UNIQUE INDEX IF NOT EXISTS uk_payments_provider_order_code
  ON payments (provider, provider_order_code);
CREATE UNIQUE INDEX IF NOT EXISTS uk_payments_public_token_hash
  ON payments (public_token_hash);
