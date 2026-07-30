<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Support\Validator;

abstract class Controller
{
    protected function validate(Request $request, array $rules): array
    {
        $errors = Validator::validate($request->body(), $rules);

        if ($errors !== []) {
            Response::error('Dữ liệu không hợp lệ.', 422, $errors);
        }

        return $request->body();
    }

    protected function authUser(Request $request): ?array
    {
        $user = $request->attribute('auth_user');
        return is_array($user) ? $user : null;
    }
}
