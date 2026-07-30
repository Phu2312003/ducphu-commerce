<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Support\LastActiveAdminException;

final class UserRepository extends BaseRepository
{
    public function findByEmail(string $email): ?array
    {
        $row = $this->fetchOne(
            'SELECT u.*, r.slug AS role_slug, r.name AS role_name
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.email = :email
             LIMIT 1',
            [':email' => $email]
        );

        return $row ? $this->mapUser($row, true) : null;
    }

    public function findById(int $id): ?array
    {
        $row = $this->fetchOne(
            'SELECT u.*, r.slug AS role_slug, r.name AS role_name
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.id = :id
             LIMIT 1',
            [':id' => $id]
        );

        return $row ? $this->mapUser($row, true) : null;
    }

    public function create(array $payload): array
    {
        $roleId = $this->findRoleId($payload['role'] ?? 'user');

        $this->statement(
            'INSERT INTO users (role_id, email, password_hash, full_name, phone, is_active, created_at, updated_at)
             VALUES (:role_id, :email, :password_hash, :full_name, :phone, :is_active, :created_at, :updated_at)',
            [
                ':role_id' => $roleId,
                ':email' => strtolower((string) $payload['email']),
                ':password_hash' => $payload['password_hash'],
                ':full_name' => $payload['full_name'],
                ':phone' => $payload['phone'] ?? null,
                ':is_active' => isset($payload['is_active']) ? (int) ((bool) $payload['is_active']) : 1,
                ':created_at' => now(),
                ':updated_at' => now(),
            ]
        );

        return $this->findById($this->lastInsertId()) ?? [];
    }

    public function updateProfile(int $userId, array $payload): array
    {
        $this->statement(
            'UPDATE users
             SET full_name = :full_name,
                 phone = :phone,
                 updated_at = :updated_at
             WHERE id = :id',
            [
                ':id' => $userId,
                ':full_name' => $payload['full_name'],
                ':phone' => $payload['phone'] ?? null,
                ':updated_at' => now(),
            ]
        );

        return $this->findById($userId) ?? [];
    }

    public function updatePassword(int $userId, string $hash): void
    {
        $this->statement(
            'UPDATE users SET password_hash = :password_hash, updated_at = :updated_at WHERE id = :id',
            [
                ':id' => $userId,
                ':password_hash' => $hash,
                ':updated_at' => now(),
            ]
        );
    }

    public function updateLastLogin(int $userId): void
    {
        $this->statement(
            'UPDATE users SET last_login_at = :last_login_at, updated_at = :updated_at WHERE id = :id',
            [
                ':id' => $userId,
                ':last_login_at' => now(),
                ':updated_at' => now(),
            ]
        );
    }

    public function savePasswordReset(int $userId, string $tokenHash, string $expiresAt): void
    {
        $this->statement(
            'INSERT INTO password_resets (user_id, token, expires_at, created_at)
             VALUES (:user_id, :token, :expires_at, :created_at)',
            [
                ':user_id' => $userId,
                ':token' => $tokenHash,
                ':expires_at' => $expiresAt,
                ':created_at' => now(),
            ]
        );
    }

    public function findPasswordReset(string $tokenHash): ?array
    {
        return $this->fetchOne(
            'SELECT pr.*, u.email, u.full_name
             FROM password_resets pr
             INNER JOIN users u ON u.id = pr.user_id
             WHERE pr.token = :token
             LIMIT 1',
            [':token' => $tokenHash]
        );
    }

    public function markPasswordResetUsed(int $id): void
    {
        $this->statement(
            'UPDATE password_resets SET used_at = :used_at WHERE id = :id',
            [':id' => $id, ':used_at' => now()]
        );
    }

    public function consumePasswordReset(string $tokenHash, string $passwordHash): bool
    {
        $ownsTransaction = !$this->db->inTransaction();

        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }

        try {
            $lockClause = $this->db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
                ? ' FOR UPDATE'
                : '';
            $reset = $this->fetchOne(
                'SELECT id, user_id, expires_at, used_at
                 FROM password_resets
                 WHERE token = :token
                 LIMIT 1' . $lockClause,
                [':token' => $tokenHash]
            );
            $expiresAt = $reset
                ? strtotime((string) $reset['expires_at'] . ' UTC')
                : false;

            if (!$reset || !empty($reset['used_at']) || $expiresAt === false || $expiresAt < time()) {
                if ($ownsTransaction && $this->db->inTransaction()) {
                    $this->db->rollBack();
                }

                return false;
            }

            $this->updatePassword((int) $reset['user_id'], $passwordHash);
            $consumed = $this->statement(
                'UPDATE password_resets
                 SET used_at = :used_at
                 WHERE id = :id AND used_at IS NULL',
                [
                    ':id' => (int) $reset['id'],
                    ':used_at' => now(),
                ]
            );

            if ($consumed->rowCount() !== 1) {
                throw new \RuntimeException('Password reset token was already consumed.');
            }

            if ($ownsTransaction) {
                $this->db->commit();
            }

            return true;
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    public function list(array $filters = []): array
    {
        $conditions = [];
        $bindings = [];

        if (!empty($filters['search'])) {
            $searchTerm = '%' . $filters['search'] . '%';
            $conditions[] = '(u.full_name LIKE :search_name OR u.email LIKE :search_email OR u.phone LIKE :search_phone)';
            $bindings[':search_name'] = $searchTerm;
            $bindings[':search_email'] = $searchTerm;
            $bindings[':search_phone'] = $searchTerm;
        }

        if (!empty($filters['role'])) {
            $conditions[] = 'r.slug = :role';
            $bindings[':role'] = $filters['role'];
        }

        $sql = 'SELECT u.*, r.slug AS role_slug, r.name AS role_name
                FROM users u
                INNER JOIN roles r ON r.id = u.role_id';

        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }

        $sql .= ' ORDER BY u.created_at DESC';

        return array_map(fn (array $row) => $this->mapUser($row, false), $this->fetchAll($sql, $bindings));
    }

    public function updateAdminUser(int $userId, array $payload): array
    {
        $roleId = $this->findRoleId($payload['role'] ?? 'user');
        $nextRole = (string) ($payload['role'] ?? 'user');
        $nextIsActive = (bool) ($payload['is_active'] ?? true);
        $ownsTransaction = !$this->db->inTransaction();

        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }

        try {
            $activeAdminIds = $this->lockActiveAdminIds();
            $user = $this->findByIdForUpdate($userId);

            if (!$user) {
                throw new \RuntimeException('Không tìm thấy tài khoản.');
            }

            $removesActiveAdmin = in_array($userId, $activeAdminIds, true)
                && ($nextRole !== 'admin' || !$nextIsActive);

            if ($removesActiveAdmin && count($activeAdminIds) <= 1) {
                throw new LastActiveAdminException();
            }

            $this->statement(
                'UPDATE users
                 SET role_id = :role_id,
                     full_name = :full_name,
                     phone = :phone,
                     is_active = :is_active,
                     updated_at = :updated_at
                 WHERE id = :id',
                [
                    ':id' => $userId,
                    ':role_id' => $roleId,
                    ':full_name' => $payload['full_name'],
                    ':phone' => $payload['phone'] ?? null,
                    ':is_active' => (int) $nextIsActive,
                    ':updated_at' => now(),
                ]
            );

            if (!empty($payload['password'])) {
                $this->updatePassword($userId, password_hash((string) $payload['password'], PASSWORD_BCRYPT));
            }

            $updated = $this->findById($userId) ?? [];

            if ($ownsTransaction) {
                $this->db->commit();
            }

            return $updated;
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    public function countUsers(): int
    {
        $row = $this->fetchOne('SELECT COUNT(*) AS aggregate FROM users');
        return (int) ($row['aggregate'] ?? 0);
    }

    public function deleteIfAllowed(int $userId, int $currentAdminId): array
    {
        if ($userId === $currentAdminId) {
            throw new \RuntimeException('Không thể xóa chính tài khoản admin đang đăng nhập.');
        }

        $ownsTransaction = !$this->db->inTransaction();

        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }

        try {
            $activeAdminIds = $this->lockActiveAdminIds();
            $user = $this->findByIdForUpdate($userId);

            if (!$user) {
                throw new \RuntimeException('Không tìm thấy tài khoản.');
            }

            if (in_array($userId, $activeAdminIds, true) && count($activeAdminIds) <= 1) {
                throw new LastActiveAdminException();
            }

            if ($this->hasLinkedData($userId)) {
                throw new \RuntimeException('Tài khoản đã có dữ liệu liên quan nên không thể xóa thật. Hãy khóa tài khoản thay thế.');
            }

            $this->statement('DELETE FROM users WHERE id = :id', [':id' => $userId]);

            if ($ownsTransaction) {
                $this->db->commit();
            }

            return $user;
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    private function findRoleId(string $roleSlug): int
    {
        $row = $this->fetchOne('SELECT id FROM roles WHERE slug = :slug LIMIT 1', [':slug' => $roleSlug]);

        if (!$row) {
            throw new \RuntimeException('Vai trò tài khoản không hợp lệ.');
        }

        return (int) $row['id'];
    }

    private function mapUser(array $row, bool $includePassword = false): array
    {
        $mapped = [
            'id' => (string) $row['id'],
            'email' => $row['email'],
            'full_name' => $row['full_name'],
            'phone' => $row['phone'] ?? null,
            'role' => $row['role_slug'] ?? 'user',
            'role_label' => $row['role_name'] ?? ucfirst((string) ($row['role_slug'] ?? 'user')),
            'is_active' => (bool) $row['is_active'],
            'last_login_at' => $row['last_login_at'] ?? null,
            'created_at' => $row['created_at'] ?? null,
        ];

        if ($includePassword) {
            $mapped['password_hash'] = $row['password_hash'];
        }

        return $mapped;
    }

    private function lockActiveAdminIds(): array
    {
        $lockClause = $this->db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? ' FOR UPDATE'
            : '';
        $rows = $this->fetchAll(
            "SELECT u.id
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE r.slug = 'admin' AND u.is_active = 1
             ORDER BY u.id" . $lockClause
        );

        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    }

    private function findByIdForUpdate(int $userId): ?array
    {
        $lockClause = $this->db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? ' FOR UPDATE'
            : '';
        $row = $this->fetchOne(
            'SELECT u.*, r.slug AS role_slug, r.name AS role_name
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.id = :id
             LIMIT 1' . $lockClause,
            [':id' => $userId]
        );

        return $row ? $this->mapUser($row, false) : null;
    }

    private function hasLinkedData(int $userId): bool
    {
        $checks = [
            'SELECT COUNT(*) AS aggregate FROM orders WHERE user_id = :id',
            'SELECT COUNT(*) AS aggregate FROM news WHERE author_id = :id',
            'SELECT COUNT(*) AS aggregate FROM payments WHERE confirmed_by = :id',
            'SELECT COUNT(*) AS aggregate FROM contact_replies WHERE admin_user_id = :id',
            'SELECT COUNT(*) AS aggregate FROM admin_activity_logs WHERE admin_user_id = :id',
        ];

        foreach ($checks as $sql) {
            $row = $this->fetchOne($sql, [':id' => $userId]);

            if ((int) ($row['aggregate'] ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }
}
