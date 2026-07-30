<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\ProductRepository;
use App\Services\AuditService;
use App\Support\ImageReference;
use InvalidArgumentException;

final class ProductController extends Controller
{
    public function index(Request $request, array $params): never
    {
        Response::success([
            'items' => (new ProductRepository())->list([
                'search' => $request->query('search'),
                'category_slug' => $request->query('category'),
                'sort' => 'latest',
            ], false),
        ]);
    }

    public function show(Request $request, array $params): never
    {
        $product = (new ProductRepository())->findById((int) $params['id']);

        if (!$product) {
            Response::error('Không tìm thấy sản phẩm.', 404);
        }

        Response::success(['product' => $product]);
    }

    public function store(Request $request, array $params): never
    {
        $this->validate($request, [
            'name' => ['required', 'min:2', 'max:190'],
            'category_id' => ['required', 'integer', 'min_value:1'],
            'price' => ['required', 'integer', 'min_value:1'],
            'sale_price' => ['nullable', 'integer', 'min_value:1', 'lte_field:price'],
            'stock' => ['required', 'integer', 'min_value:0'],
            'status' => ['nullable', 'in:published,draft,archived'],
            'sku' => ['nullable', 'max:80'],
            'meta_title' => ['nullable', 'max:190'],
            'meta_description' => ['nullable', 'max:255'],
            'is_featured' => ['nullable', 'boolean'],
            'images' => ['nullable', 'array'],
        ]);

        $payload = $this->normalizeGallery($request->body());
        $product = (new ProductRepository())->save($payload);
        (new AuditService())->record($request, 'create', 'product', $product['id'] ?? null, 'Admin tạo sản phẩm.');
        Response::success(['product' => $product], 'Tạo sản phẩm thành công.', 201);
    }

    public function update(Request $request, array $params): never
    {
        $this->validate($request, [
            'name' => ['required', 'min:2', 'max:190'],
            'category_id' => ['required', 'integer', 'min_value:1'],
            'price' => ['required', 'integer', 'min_value:1'],
            'sale_price' => ['nullable', 'integer', 'min_value:1', 'lte_field:price'],
            'stock' => ['required', 'integer', 'min_value:0'],
            'status' => ['nullable', 'in:published,draft,archived'],
            'sku' => ['nullable', 'max:80'],
            'meta_title' => ['nullable', 'max:190'],
            'meta_description' => ['nullable', 'max:255'],
            'is_featured' => ['nullable', 'boolean'],
            'images' => ['nullable', 'array'],
        ]);

        $payload = $this->normalizeGallery($request->body());
        $product = (new ProductRepository())->save($payload, (int) $params['id']);
        (new AuditService())->record($request, 'update', 'product', (string) $params['id'], 'Admin cập nhật sản phẩm.');
        Response::success(['product' => $product], 'Cập nhật sản phẩm thành công.');
    }

    public function destroy(Request $request, array $params): never
    {
        $result = (new ProductRepository())->delete((int) $params['id']);

        if (!empty($result['not_found'])) {
            Response::error((string) $result['message'], 404);
        }

        (new AuditService())->record($request, !empty($result['archived']) ? 'archive' : 'delete', 'product', (string) $params['id'], (string) $result['message'], $result);
        Response::success($result, (string) $result['message']);
    }

    private function normalizeGallery(array $payload): array
    {
        if (!array_key_exists('images', $payload)) {
            return $payload;
        }

        try {
            $payload['images'] = ImageReference::normalizeGallery($payload['images']);
        } catch (InvalidArgumentException $exception) {
            Response::error('Dữ liệu ảnh không hợp lệ.', 422, [
                'images' => [$exception->getMessage()],
            ]);
        }

        return $payload;
    }
}
