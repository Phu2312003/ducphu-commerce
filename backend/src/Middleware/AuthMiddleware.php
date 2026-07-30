<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Repositories\UserRepository;
use App\Support\Jwt;
use RuntimeException;

final class AuthMiddleware
{
    public function handle(Request $request, callable $next): mixed
    {
        $token = $request->bearerToken();

        if (!$token) {
            Response::error('Vui lòng đăng nhập để tiếp tục.', 401);
        }

        try {
            $payload = Jwt::decode((string) $token, (string) config('app.jwt_secret'));
        } catch (RuntimeException $exception) {
            Response::error($exception->getMessage(), 401);
        }

        $user = (new UserRepository())->findById((int) ($payload['sub'] ?? 0));

        if (!$user || !$user['is_active']) {
            Response::error('Tài khoản không tồn tại hoặc đã bị khóa.', 401);
        }

        $request->setAttribute('auth_user', $user);
        $request->setAttribute('auth_token_payload', $payload);

        return $next($request);
    }
}
