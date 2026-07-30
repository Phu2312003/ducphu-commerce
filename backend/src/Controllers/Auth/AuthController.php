<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Support\RateLimiter;
use RuntimeException;

final class AuthController extends Controller
{
    private AuthService $auth;

    public function __construct()
    {
        $this->auth = new AuthService();
    }

    public function register(Request $request, array $params): never
    {
        $data = $this->validate($request, [
            'full_name' => ['required', 'min:2', 'max:190'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'min:8', 'max_bytes:72'],
            'phone' => ['nullable', 'min:8', 'max:20'],
        ]);

        try {
            $payload = $this->auth->register($data);
            Response::success($payload, 'Đăng ký tài khoản thành công.', 201);
        } catch (RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);
        }
    }

    public function login(Request $request, array $params): never
    {
        if (!RateLimiter::attempt('auth-login', 8, 60)) {
            Response::error('Bạn thao tác quá nhanh. Vui lòng thử lại sau ít phút.', 429);
        }

        $data = $this->validate($request, [
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'max_bytes:72'],
        ]);

        try {
            $payload = $this->auth->login((string) $data['email'], (string) $data['password']);
            (new AuditService())->recordAdminLogin($request, $payload['user'] ?? [], (string) ($payload['token'] ?? ''));
            Response::success($payload, 'Đăng nhập thành công.');
        } catch (RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);
        }
    }

    public function me(Request $request, array $params): never
    {
        $user = $this->authUser($request);

        if (!$user) {
            Response::error('Bạn chưa đăng nhập.', 401);
        }

        unset($user['password_hash']);
        Response::success(['user' => $user]);
    }

    public function forgotPassword(Request $request, array $params): never
    {
        $data = $this->validate($request, [
            'email' => ['required', 'email', 'max:190'],
        ]);

        if (!RateLimiter::attempt('auth-forgot-password:' . strtolower((string) $data['email']), 5, 3600)) {
            Response::error('Bạn thao tác quá nhanh. Vui lòng thử lại sau.', 429);
        }

        Response::success($this->auth->requestPasswordReset((string) $data['email']));
    }

    public function resetPassword(Request $request, array $params): never
    {
        $data = $this->validate($request, [
            'token' => ['required', 'min:10'],
            'password' => ['required', 'min:8', 'max_bytes:72'],
        ]);

        try {
            $this->auth->resetPassword((string) $data['token'], (string) $data['password']);
            Response::success([], 'Đặt lại mật khẩu thành công.');
        } catch (RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);
        }
    }

    public function changePassword(Request $request, array $params): never
    {
        $user = $this->authUser($request);

        if (!$user) {
            Response::error('Bạn chưa đăng nhập.', 401);
        }

        $data = $this->validate($request, [
            'current_password' => ['required', 'max_bytes:72'],
            'password' => ['required', 'min:8', 'max_bytes:72'],
        ]);

        try {
            $this->auth->changePassword((int) $user['id'], (string) $data['current_password'], (string) $data['password']);
            Response::success([], 'Đổi mật khẩu thành công.');
        } catch (RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);
        }
    }
}
