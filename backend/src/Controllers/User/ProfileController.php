<?php

declare(strict_types=1);

namespace App\Controllers\User;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\UserRepository;

final class ProfileController extends Controller
{
    public function show(Request $request, array $params): never
    {
        $user = $this->authUser($request);
        unset($user['password_hash']);
        Response::success(['user' => $user]);
    }

    public function update(Request $request, array $params): never
    {
        $user = $this->authUser($request);
        $data = $this->validate($request, [
            'full_name' => ['required', 'min:2', 'max:190'],
            'phone' => ['nullable', 'min:8', 'max:20'],
        ]);

        $updated = (new UserRepository())->updateProfile((int) $user['id'], $data);
        unset($updated['password_hash']);

        Response::success(['user' => $updated], 'Cập nhật hồ sơ thành công.');
    }
}
