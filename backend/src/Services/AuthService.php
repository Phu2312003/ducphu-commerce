<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\UserRepository;
use App\Support\Jwt;
use RuntimeException;

final class AuthService
{
    private UserRepository $users;

    public function __construct()
    {
        $this->users = new UserRepository();
    }

    public function register(array $payload): array
    {
        if ($this->users->findByEmail((string) $payload['email'])) {
            throw new RuntimeException('Email đã tồn tại trong hệ thống.');
        }

        $user = $this->users->create([
            'email' => $payload['email'],
            'full_name' => $payload['full_name'],
            'phone' => $payload['phone'] ?? null,
            'password_hash' => password_hash((string) $payload['password'], PASSWORD_BCRYPT),
            'role' => 'user',
        ]);

        $this->users->updateLastLogin((int) $user['id']);
        $user = $this->users->findById((int) $user['id']) ?? $user;

        return $this->issueAuthPayload($user);
    }

    public function login(string $email, string $password): array
    {
        $user = $this->users->findByEmail($email);

        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            throw new RuntimeException('Email hoặc mật khẩu không chính xác.');
        }

        if (!$user['is_active']) {
            throw new RuntimeException('Tài khoản đã bị khóa.');
        }

        $this->users->updateLastLogin((int) $user['id']);
        $user = $this->users->findById((int) $user['id']) ?? $user;

        return $this->issueAuthPayload($user);
    }

    public function changePassword(int $userId, string $currentPassword, string $newPassword): void
    {
        $user = $this->users->findById($userId);

        if (!$user || !password_verify($currentPassword, (string) $user['password_hash'])) {
            throw new RuntimeException('Mật khẩu hiện tại không đúng.');
        }

        $this->users->updatePassword($userId, password_hash($newPassword, PASSWORD_BCRYPT));
    }

    public function requestPasswordReset(string $email): array
    {
        $genericMessage = 'Nếu email tồn tại trong hệ thống, hướng dẫn đặt lại mật khẩu đã được gửi.';
        $user = $this->users->findByEmail($email);

        if (!$user) {
            return [
                'message' => $genericMessage,
            ];
        }

        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + 3600);
        $this->users->savePasswordReset((int) $user['id'], $tokenHash, $expiresAt);
        $mail = (new MailService())->sendPasswordReset($user, $token, $expiresAt);

        $response = [
            'message' => $genericMessage,
            'mail_status' => !empty($mail['sent']) ? 'sent' : (!empty($mail['skipped']) ? 'skipped' : 'failed'),
        ];

        if ((string) config('app.env', 'local') !== 'production') {
            $response['reset_token'] = $token;
            $response['expires_at'] = $expiresAt;
        }

        return $response;
    }

    public function resetPassword(string $token, string $password): void
    {
        $consumed = $this->users->consumePasswordReset(
            hash('sha256', $token),
            password_hash($password, PASSWORD_BCRYPT)
        );

        if (!$consumed) {
            throw new RuntimeException('Token đặt lại mật khẩu không hợp lệ hoặc đã hết hạn.');
        }
    }

    private function issueAuthPayload(array $user): array
    {
        $token = Jwt::encode(
            [
                'sub' => (int) $user['id'],
                'email' => $user['email'],
                'role' => $user['role'],
            ],
            (string) config('app.jwt_secret'),
            (int) config('app.jwt_ttl', 86400)
        );

        unset($user['password_hash']);

        return [
            'token' => $token,
            'user' => $user,
            'expires_in' => (int) config('app.jwt_ttl', 86400),
        ];
    }
}
