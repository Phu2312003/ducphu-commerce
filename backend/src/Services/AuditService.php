<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Request;
use App\Repositories\AuditRepository;

final class AuditService
{
    private AuditRepository $audit;

    public function __construct()
    {
        $this->audit = new AuditRepository();
    }

    public function recordAdminLogin(Request $request, array $user, string $token): void
    {
        if (($user['role'] ?? 'user') !== 'admin') {
            return;
        }

        try {
            $this->audit->startAdminSession((int) $user['id'], $this->tokenHash($token), $this->ipAddress(), $this->userAgent($request));
            $this->record($request, 'login', 'admin_session', (string) $user['id'], 'Admin đăng nhập hệ thống.');
        } catch (\Throwable) {
            // Audit should never block login.
        }
    }

    public function recordAdminLogout(Request $request): void
    {
        try {
            $token = $request->bearerToken();

            if ($token) {
                $this->audit->endAdminSession($this->tokenHash($token));
            }

            $user = $request->attribute('auth_user');
            $this->record($request, 'logout', 'admin_session', is_array($user) ? (string) $user['id'] : null, 'Admin đăng xuất hệ thống.');
        } catch (\Throwable) {
            // Audit should never block logout.
        }
    }

    public function touchAdminSession(Request $request): void
    {
        $token = $request->bearerToken();

        if (!$token) {
            return;
        }

        try {
            $this->audit->touchAdminSession($this->tokenHash($token));
        } catch (\Throwable) {
            // Audit should never block an authenticated admin request.
        }
    }

    public function record(Request $request, string $action, string $entityType, ?string $entityId, string $summary, array $metadata = []): void
    {
        try {
            $user = $request->attribute('auth_user');

            $this->audit->createActivity([
                'admin_user_id' => is_array($user) ? ($user['id'] ?? null) : null,
                'action' => $action,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'summary' => $summary,
                'metadata' => $metadata !== []
                    ? (json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null)
                    : null,
                'ip_address' => $this->ipAddress(),
                'user_agent' => $this->userAgent($request),
            ]);
        } catch (\Throwable) {
            // Audit should be best effort.
        }
    }

    public function recordSystem(string $action, string $entityType, ?string $entityId, string $summary, array $metadata = []): void
    {
        try {
            $this->audit->createActivity([
                'admin_user_id' => null,
                'action' => $action,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'summary' => $summary,
                'metadata' => $metadata !== []
                    ? (json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null)
                    : null,
                'ip_address' => $this->ipAddress(),
                'user_agent' => null,
            ]);
        } catch (\Throwable) {
            // Audit should be best effort.
        }
    }

    public function activities(int $limit = 80): array
    {
        return $this->audit->listActivities($limit);
    }

    public function sessions(int $limit = 80): array
    {
        return $this->audit->listSessions($limit);
    }

    private function tokenHash(string $token): string
    {
        return hash('sha256', $token);
    }

    private function ipAddress(): ?string
    {
        $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';

        if (is_string($forwarded) && $forwarded !== '') {
            return trim(explode(',', $forwarded)[0]);
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        return is_string($ip) && $ip !== '' ? $ip : null;
    }

    private function userAgent(Request $request): ?string
    {
        $agent = $request->header('user-agent') ?? ($_SERVER['HTTP_USER_AGENT'] ?? null);

        if (!is_string($agent) || $agent === '') {
            return null;
        }

        return mb_substr($agent, 0, 255, 'UTF-8');
    }
}
