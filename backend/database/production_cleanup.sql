SET NAMES utf8mb4;

START TRANSACTION;

DELETE p
FROM payments p
JOIN orders o ON o.id = p.order_id
WHERE o.customer_email = 'user@example.com'
   OR o.user_id IN (SELECT id FROM users WHERE email = 'user@example.com');

DELETE oi
FROM order_items oi
JOIN orders o ON o.id = oi.order_id
WHERE o.customer_email = 'user@example.com'
   OR o.user_id IN (SELECT id FROM users WHERE email = 'user@example.com');

DELETE ci
FROM cart_items ci
JOIN carts c ON c.id = ci.cart_id
JOIN users u ON u.id = c.user_id
WHERE u.email = 'user@example.com';

DELETE c
FROM carts c
JOIN users u ON u.id = c.user_id
WHERE u.email = 'user@example.com';

DELETE FROM orders
WHERE customer_email = 'user@example.com'
   OR user_id IN (SELECT id FROM users WHERE email = 'user@example.com');

DELETE FROM users
WHERE email = 'user@example.com';

-- Undo the known low-value payment fixtures if they were entered on the public demo.
UPDATE products
SET price = 32990000,
    sale_price = 28990000,
    updated_at = NOW()
WHERE sku = 'SS-S24U-512'
  AND (price IN (10000, 20000) OR sale_price IN (10000, 20000));

UPDATE products
SET price = 58990000,
    sale_price = 52990000,
    updated_at = NOW()
WHERE sku = 'MBP14-M3PRO'
  AND (price IN (10000, 20000) OR sale_price IN (10000, 20000));

-- Do not show obvious fake contact information on a recruiter-facing deployment.
-- Fill the real portfolio contact values in Admin immediately after this cleanup.
UPDATE settings
SET setting_value = '',
    updated_at = NOW()
WHERE (setting_key = 'contact_phone' AND setting_value = '0901234567')
   OR (setting_key = 'contact_email' AND setting_value = 'hello@shoppedducphu.com')
   OR (setting_key = 'contact_address' AND setting_value = '123 Nguyen Hue, Quan 1, TP. Ho Chi Minh');

UPDATE settings
SET setting_value = 'DucPhu Commerce',
    updated_at = NOW()
WHERE setting_key = 'site_name'
  AND setting_value = 'ShoppeDucPhu';

-- KHONG dat lai Admin ve mat khau demo trong production.
-- Dung rotate_admin_credentials.example.sql voi email va bcrypt hash rieng.

COMMIT;
