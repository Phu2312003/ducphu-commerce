<?php

declare(strict_types=1);

namespace App\Controllers\User;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\CartRepository;

final class CartController extends Controller
{
    public function index(Request $request, array $params): never
    {
        $user = $this->authUser($request);
        Response::success(['cart' => (new CartRepository())->getCartByUser((int) $user['id'])]);
    }

    public function store(Request $request, array $params): never
    {
        $user = $this->authUser($request);
        $data = $this->validate($request, [
            'product_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer'],
        ]);

        $cart = (new CartRepository())->addItem((int) $user['id'], (int) $data['product_id'], max(1, (int) $data['quantity']));
        Response::success(['cart' => $cart], 'Đã cập nhật giỏ hàng.');
    }

    public function update(Request $request, array $params): never
    {
        $user = $this->authUser($request);
        $data = $this->validate($request, [
            'quantity' => ['required', 'integer'],
        ]);

        $cart = (new CartRepository())->updateItem((int) $user['id'], (int) $params['productId'], (int) $data['quantity']);
        Response::success(['cart' => $cart], 'Đã cập nhật số lượng sản phẩm.');
    }

    public function destroy(Request $request, array $params): never
    {
        $user = $this->authUser($request);
        $cart = (new CartRepository())->removeItem((int) $user['id'], (int) $params['productId']);
        Response::success(['cart' => $cart], 'Đã xóa sản phẩm khỏi giỏ hàng.');
    }

    public function clear(Request $request, array $params): never
    {
        $user = $this->authUser($request);
        (new CartRepository())->clear((int) $user['id']);
        Response::success(['cart' => ['items' => [], 'total' => 0, 'item_count' => 0]], 'Đã xóa toàn bộ giỏ hàng.');
    }
}
