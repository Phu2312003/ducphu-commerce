<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\UserRepository;
use App\Services\AuditService;
use App\Support\LastActiveAdminException;
use RuntimeException;

final class UserController extends Controller
{
    public function index(Request $request, array $params): never
    {
        $users = (new UserRepository())->list([
            'search' => $request->query('search'),
            'role' => $request->query('role'),
        ]);

        Response::success(['items' => $users]);
    }

    public function store(Request $request, array $params): never
    {
        $data = $this->validate($request, [
            'full_name' => ['required', 'min:2', 'max:190'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'min:8', 'max_bytes:72'],
            'phone' => ['nullable', 'min:8', 'max:20'],
            'role' => ['required', 'in:admin,user'],
            'is_active' => ['required', 'boolean'],
        ]);

        $user = (new UserRepository())->create([
            'full_name' => $data['full_name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'role' => $data['role'],
            'is_active' => $data['is_active'],
            'password_hash' => password_hash((string) $data['password'], PASSWORD_BCRYPT),
        ]);

        unset($user['password_hash']);
        (new AuditService())->record($request, 'create', 'user', $user['id'] ?? null, 'Admin tạo tài khoản.', [
            'role' => $user['role'] ?? null,
        ]);
        Response::success(['user' => $user], 'Tạo tài khoản thành công.', 201);
    }

    public function update(Request $request, array $params): never
    {
        $data = $this->validate($request, [
            'full_name' => ['required', 'min:2', 'max:190'],
            'phone' => ['nullable', 'min:8', 'max:20'],
            'role' => ['required', 'in:admin,user'],
            'is_active' => ['required', 'boolean'],
            'password' => ['nullable', 'min:8', 'max_bytes:72'],
        ]);

        try {
            $user = (new UserRepository())->updateAdminUser((int) $params['id'], array_merge($request->body(), $data));
            unset($user['password_hash']);
            (new AuditService())->record($request, 'update', 'user', (string) $params['id'], 'Admin cập nhật tài khoản.', [
                'role' => $user['role'] ?? null,
                'is_active' => $user['is_active'] ?? null,
            ]);

            Response::success(['user' => $user], 'Cập nhật tài khoản thành công.');
        } catch (LastActiveAdminException $exception) {
            Response::error($exception->getMessage(), 409);
        }
    }

    public function destroy(Request $request, array $params): never
    {
        try {
            $deleted = (new UserRepository())->deleteIfAllowed((int) $params['id'], (int) ($this->authUser($request)['id'] ?? 0));
            (new AuditService())->record($request, 'delete', 'user', (string) $params['id'], 'Admin xóa tài khoản.', [
                'email' => $deleted['email'] ?? null,
            ]);
            Response::success(['deleted' => true, 'user' => $deleted], 'Đã xóa tài khoản.');
        } catch (LastActiveAdminException $exception) {
            Response::error($exception->getMessage(), 409);
        } catch (RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);
        }
    }
}
