<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\CategoryRepository;
use App\Services\AuditService;

final class CategoryController extends Controller
{
    public function index(Request $request, array $params): never
    {
        Response::success(['items' => (new CategoryRepository())->list(false)]);
    }

    public function store(Request $request, array $params): never
    {
        $data = $this->validate($request, [
            'name' => ['required', 'min:2', 'max:190'],
            'image_url' => ['nullable', 'image_reference'],
        ]);

        $category = (new CategoryRepository())->save(array_merge($request->body(), $data));
        (new AuditService())->record($request, 'create', 'category', $category['id'] ?? null, 'Admin tạo danh mục.');
        Response::success(['category' => $category], 'Tạo danh mục thành công.', 201);
    }

    public function update(Request $request, array $params): never
    {
        $data = $this->validate($request, [
            'name' => ['required', 'min:2', 'max:190'],
            'image_url' => ['nullable', 'image_reference'],
        ]);

        $category = (new CategoryRepository())->save(array_merge($request->body(), $data), (int) $params['id']);
        (new AuditService())->record($request, 'update', 'category', (string) $params['id'], 'Admin cập nhật danh mục.');
        Response::success(['category' => $category], 'Cập nhật danh mục thành công.');
    }

    public function destroy(Request $request, array $params): never
    {
        $repository = new CategoryRepository();
        $id = (int) $params['id'];

        if ($repository->hasChildren($id) || $repository->hasProducts($id)) {
            Response::error('Không thể xóa danh mục đang có danh mục con hoặc sản phẩm liên kết.', 422);
        }

        $repository->delete($id);
        (new AuditService())->record($request, 'delete', 'category', (string) $params['id'], 'Admin xóa danh mục.');
        Response::success([], 'Đã xóa danh mục.');
    }
}
