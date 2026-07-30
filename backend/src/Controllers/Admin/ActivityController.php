<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuditService;

final class ActivityController extends Controller
{
    public function index(Request $request, array $params): never
    {
        $limit = (int) ($request->query('limit', 80) ?: 80);
        $audit = new AuditService();

        Response::success([
            'activities' => $audit->activities($limit),
            'sessions' => $audit->sessions($limit),
        ]);
    }

    public function logout(Request $request, array $params): never
    {
        (new AuditService())->recordAdminLogout($request);
        Response::success([], 'Đã ghi nhận phiên đăng xuất.');
    }
}
