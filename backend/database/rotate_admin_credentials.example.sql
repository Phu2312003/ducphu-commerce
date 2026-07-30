SET NAMES utf8mb4;

-- Copy file nay thanh create_admin.sql truoc khi dung.
-- Tao bcrypt hash:
-- php -r "echo password_hash('MAT_KHAU_MANH_CUA_BAN', PASSWORD_BCRYPT), PHP_EOL;"
-- Sau do thay NEW_ADMIN_EMAIL va NEW_BCRYPT_HASH. Khong commit file da dien.

START TRANSACTION;

INSERT INTO users
    (role_id, email, password_hash, full_name, phone, avatar_url, is_active, last_login_at, created_at, updated_at)
SELECT
    id,
    'NEW_ADMIN_EMAIL',
    'NEW_BCRYPT_HASH',
    'DucPhu Commerce Admin',
    NULL,
    NULL,
    1,
    NULL,
    NOW(),
    NOW()
FROM roles
WHERE slug = 'admin'
LIMIT 1
ON DUPLICATE KEY UPDATE
    role_id = VALUES(role_id),
    password_hash = VALUES(password_hash),
    full_name = VALUES(full_name),
    phone = NULL,
    is_active = 1,
    updated_at = NOW();

COMMIT;
