<?php

declare(strict_types=1);

namespace App\Repositories;

final class AuditRepository extends BaseRepository
{
    public function startAdminSession(int $userId, string $tokenHash, ?string $ipAddress, ?string $userAgent): array
    {
        $now = now();

        $this->statement(
            'INSERT INTO admin_sessions (user_id, token_hash, ip_address, user_agent, started_at, last_seen_at)
             VALUES (:user_id, :token_hash, :ip_address, :user_agent, :started_at, :last_seen_at)
             ON DUPLICATE KEY UPDATE
                user_id = VALUES(user_id),
                ip_address = VALUES(ip_address),
                user_agent = VALUES(user_agent),
                last_seen_at = VALUES(last_seen_at),
                ended_at = NULL',
            [
                ':user_id' => $userId,
                ':token_hash' => $tokenHash,
                ':ip_address' => $ipAddress,
                ':user_agent' => $userAgent,
                ':started_at' => $now,
                ':last_seen_at' => $now,
            ]
        );

        return $this->findSessionByTokenHash($tokenHash) ?? [];
    }

    public function touchAdminSession(string $tokenHash): void
    {
        $this->statement(
            'UPDATE admin_sessions SET last_seen_at = :last_seen_at WHERE token_hash = :token_hash AND ended_at IS NULL',
            [
                ':token_hash' => $tokenHash,
                ':last_seen_at' => now(),
            ]
        );
    }

    public function isActiveAdminSession(string $tokenHash): bool
    {
        $row = $this->fetchOne(
            'SELECT id FROM admin_sessions WHERE token_hash = :token_hash AND ended_at IS NULL LIMIT 1',
            [':token_hash' => $tokenHash]
        );

        return $row !== null;
    }

    public function endAdminSession(string $tokenHash): void
    {
        $this->statement(
            'UPDATE admin_sessions SET ended_at = :ended_at, last_seen_at = :last_seen_at WHERE token_hash = :token_hash AND ended_at IS NULL',
            [
                ':token_hash' => $tokenHash,
                ':ended_at' => now(),
                ':last_seen_at' => now(),
            ]
        );
    }

    public function createActivity(array $payload): array
    {
        $this->statement(
            'INSERT INTO admin_activity_logs (admin_user_id, action, entity_type, entity_id, summary, metadata, ip_address, user_agent, created_at)
             VALUES (:admin_user_id, :action, :entity_type, :entity_id, :summary, :metadata, :ip_address, :user_agent, :created_at)',
            [
                ':admin_user_id' => !empty($payload['admin_user_id']) ? (int) $payload['admin_user_id'] : null,
                ':action' => (string) $payload['action'],
                ':entity_type' => (string) $payload['entity_type'],
                ':entity_id' => isset($payload['entity_id']) ? (string) $payload['entity_id'] : null,
                ':summary' => (string) $payload['summary'],
                ':metadata' => isset($payload['metadata']) ? (string) $payload['metadata'] : null,
                ':ip_address' => $payload['ip_address'] ?? null,
                ':user_agent' => $payload['user_agent'] ?? null,
                ':created_at' => now(),
            ]
        );

        return $this->findActivityById($this->lastInsertId()) ?? [];
    }

    public function listActivities(int $limit = 80): array
    {
        $limit = max(1, min($limit, 200));

        $rows = $this->fetchAll(
            'SELECT l.*, u.full_name AS admin_name, u.email AS admin_email
             FROM admin_activity_logs l
             LEFT JOIN users u ON u.id = l.admin_user_id
             ORDER BY l.created_at DESC
             LIMIT ' . $limit
        );

        return array_map(fn (array $row) => $this->mapActivity($row), $rows);
    }

    public function listSessions(int $limit = 80): array
    {
        $limit = max(1, min($limit, 200));

        $rows = $this->fetchAll(
            'SELECT s.*, u.full_name AS admin_name, u.email AS admin_email
             FROM admin_sessions s
             INNER JOIN users u ON u.id = s.user_id
             ORDER BY s.started_at DESC
             LIMIT ' . $limit
        );

        return array_map(fn (array $row) => $this->mapSession($row), $rows);
    }

    private function findSessionByTokenHash(string $tokenHash): ?array
    {
        $row = $this->fetchOne(
            'SELECT s.*, u.full_name AS admin_name, u.email AS admin_email
             FROM admin_sessions s
             INNER JOIN users u ON u.id = s.user_id
             WHERE s.token_hash = :token_hash
             LIMIT 1',
            [':token_hash' => $tokenHash]
        );

        return $row ? $this->mapSession($row) : null;
    }

    private function findActivityById(int $id): ?array
    {
        $row = $this->fetchOne(
            'SELECT l.*, u.full_name AS admin_name, u.email AS admin_email
             FROM admin_activity_logs l
             LEFT JOIN users u ON u.id = l.admin_user_id
             WHERE l.id = :id
             LIMIT 1',
            [':id' => $id]
        );

        return $row ? $this->mapActivity($row) : null;
    }

    private function mapActivity(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'admin_user_id' => isset($row['admin_user_id']) && $row['admin_user_id'] !== null ? (string) $row['admin_user_id'] : null,
            'admin_name' => $row['admin_name'] ?? null,
            'admin_email' => $row['admin_email'] ?? null,
            'action' => $row['action'],
            'entity_type' => $row['entity_type'],
            'entity_id' => $row['entity_id'] ?? null,
            'summary' => $row['summary'],
            'metadata' => json_decode_array($row['metadata'] ?? null),
            'ip_address' => $row['ip_address'] ?? null,
            'user_agent' => $row['user_agent'] ?? null,
            'created_at' => $row['created_at'],
        ];
    }

    private function mapSession(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'user_id' => (string) $row['user_id'],
            'admin_name' => $row['admin_name'] ?? null,
            'admin_email' => $row['admin_email'] ?? null,
            'ip_address' => $row['ip_address'] ?? null,
            'user_agent' => $row['user_agent'] ?? null,
            'started_at' => $row['started_at'],
            'last_seen_at' => $row['last_seen_at'],
            'ended_at' => $row['ended_at'] ?? null,
            'is_active' => empty($row['ended_at']),
        ];
    }
}
