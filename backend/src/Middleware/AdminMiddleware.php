<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Repositories\AuditRepository;
use App\Services\AuditService;

final class AdminMiddleware
{
    public function handle(Request $request, callable $next): mixed
    {
        $user = $request->attribute('auth_user');

        if (!is_array($user) || ($user['role'] ?? 'user') !== 'admin') {
            Response::error('Bạn không có quyền truy cập tài nguyên này.', 403);
        }

        $token = $request->bearerToken();
        $tokenHash = $token ? hash('sha256', $token) : '';

        if ($tokenHash === '' || !(new AuditRepository())->isActiveAdminSession($tokenHash)) {
            Response::error('Phiên quản trị đã hết hạn hoặc đã đăng xuất.', 401);
        }

        (new AuditService())->touchAdminSession($request);

        return $next($request);
    }
}
