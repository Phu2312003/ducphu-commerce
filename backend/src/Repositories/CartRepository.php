<?php

declare(strict_types=1);

namespace App\Repositories;

final class CartRepository extends BaseRepository
{
    private ProductRepository $products;

    public function __construct()
    {
        parent::__construct();
        $this->products = new ProductRepository();
    }

    public function getCartByUser(int $userId): array
    {
        $cart = $this->fetchOne('SELECT * FROM carts WHERE user_id = :user_id LIMIT 1', [':user_id' => $userId]);

        if (!$cart) {
            return ['id' => null, 'items' => [], 'total' => 0, 'item_count' => 0];
        }

        $items = $this->fetchAll(
            'SELECT ci.*, p.name, p.slug, p.stock, p.price, p.sale_price,
                    (
                        SELECT pi.image_url
                        FROM product_images pi
                        WHERE pi.product_id = p.id
                        ORDER BY pi.is_primary DESC, pi.display_order ASC, pi.id ASC
                        LIMIT 1
                    ) AS primary_image
             FROM cart_items ci
             INNER JOIN products p ON p.id = ci.product_id
             WHERE ci.cart_id = :cart_id
             ORDER BY ci.created_at DESC',
            [':cart_id' => $cart['id']]
        );

        $mapped = array_map(fn (array $item) => $this->mapCartItem($item), $items);

        return [
            'id' => (string) $cart['id'],
            'items' => $mapped,
            'total' => array_sum(array_map(fn (array $item) => $item['subtotal'], $mapped)),
            'item_count' => array_sum(array_map(fn (array $item) => $item['quantity'], $mapped)),
        ];
    }

    public function addItem(int $userId, int $productId, int $quantity): array
    {
        $product = $this->products->findPurchasableRawById($productId);

        if (!$product || (int) $product['stock'] <= 0) {
            return $this->getCartByUser($userId);
        }

        $cartId = $this->getOrCreateCartId($userId);
        $existing = $this->fetchOne(
            'SELECT id, quantity FROM cart_items WHERE cart_id = :cart_id AND product_id = :product_id LIMIT 1',
            [':cart_id' => $cartId, ':product_id' => $productId]
        );

        $unitPrice = $this->purchasableUnitPrice($product);

        if ($unitPrice === null) {
            return $this->getCartByUser($userId);
        }

        if ($existing) {
            $newQuantity = min((int) $product['stock'], (int) $existing['quantity'] + $quantity);
            $this->statement(
                'UPDATE cart_items
                 SET quantity = :quantity, unit_price = :unit_price, updated_at = :updated_at
                 WHERE id = :id',
                [
                    ':id' => $existing['id'],
                    ':quantity' => $newQuantity,
                    ':unit_price' => $unitPrice,
                    ':updated_at' => now(),
                ]
            );
        } else {
            $this->statement(
                'INSERT INTO cart_items (cart_id, product_id, quantity, unit_price, created_at, updated_at)
                 VALUES (:cart_id, :product_id, :quantity, :unit_price, :created_at, :updated_at)',
                [
                    ':cart_id' => $cartId,
                    ':product_id' => $productId,
                    ':quantity' => min((int) $product['stock'], $quantity),
                    ':unit_price' => $unitPrice,
                    ':created_at' => now(),
                    ':updated_at' => now(),
                ]
            );
        }

        $this->touchCart($cartId);
        return $this->getCartByUser($userId);
    }

    public function updateItem(int $userId, int $productId, int $quantity): array
    {
        $cart = $this->fetchOne('SELECT id FROM carts WHERE user_id = :user_id LIMIT 1', [':user_id' => $userId]);

        if (!$cart) {
            return ['id' => null, 'items' => [], 'total' => 0, 'item_count' => 0];
        }

        if ($quantity <= 0) {
            return $this->removeItem($userId, $productId);
        }

        $product = $this->products->findPurchasableRawById($productId);

        if (!$product || (int) $product['stock'] <= 0) {
            return $this->removeItem($userId, $productId);
        }

        $unitPrice = $this->purchasableUnitPrice($product);

        if ($unitPrice === null) {
            return $this->removeItem($userId, $productId);
        }

        $quantity = min($quantity, (int) $product['stock']);

        $this->statement(
            'UPDATE cart_items
             SET quantity = :quantity, unit_price = :unit_price, updated_at = :updated_at
             WHERE cart_id = :cart_id AND product_id = :product_id',
            [
                ':cart_id' => $cart['id'],
                ':product_id' => $productId,
                ':quantity' => $quantity,
                ':unit_price' => $unitPrice,
                ':updated_at' => now(),
            ]
        );

        $this->touchCart((int) $cart['id']);
        return $this->getCartByUser($userId);
    }

    public function removeItem(int $userId, int $productId): array
    {
        $cart = $this->fetchOne('SELECT id FROM carts WHERE user_id = :user_id LIMIT 1', [':user_id' => $userId]);

        if ($cart) {
            $this->statement(
                'DELETE FROM cart_items WHERE cart_id = :cart_id AND product_id = :product_id',
                [':cart_id' => $cart['id'], ':product_id' => $productId]
            );
            $this->touchCart((int) $cart['id']);
        }

        return $this->getCartByUser($userId);
    }

    public function clear(int $userId): void
    {
        $cart = $this->fetchOne('SELECT id FROM carts WHERE user_id = :user_id LIMIT 1', [':user_id' => $userId]);

        if ($cart) {
            $this->statement('DELETE FROM cart_items WHERE cart_id = :cart_id', [':cart_id' => $cart['id']]);
            $this->touchCart((int) $cart['id']);
        }
    }

    public function getCartItemsForOrder(int $userId): array
    {
        $cart = $this->getCartByUser($userId);

        return array_map(static fn (array $item) => [
            'product_id' => (int) $item['product']['id'],
            'quantity' => (int) $item['quantity'],
        ], $cart['items']);
    }

    private function getOrCreateCartId(int $userId): int
    {
        $existing = $this->fetchOne('SELECT id FROM carts WHERE user_id = :user_id LIMIT 1', [':user_id' => $userId]);

        if ($existing) {
            return (int) $existing['id'];
        }

        $this->statement(
            'INSERT INTO carts (user_id, created_at, updated_at) VALUES (:user_id, :created_at, :updated_at)',
            [':user_id' => $userId, ':created_at' => now(), ':updated_at' => now()]
        );

        return $this->lastInsertId();
    }

    private function touchCart(int $cartId): void
    {
        $this->statement('UPDATE carts SET updated_at = :updated_at WHERE id = :id', [':id' => $cartId, ':updated_at' => now()]);
    }

    private function purchasableUnitPrice(array $product): ?int
    {
        $regularPrice = (int) ($product['price'] ?? 0);
        $salePrice = isset($product['sale_price']) && $product['sale_price'] !== null
            ? (int) $product['sale_price']
            : null;

        if ($regularPrice <= 0
            || ($salePrice !== null && ($salePrice <= 0 || $salePrice > $regularPrice))) {
            return null;
        }

        return $salePrice ?? $regularPrice;
    }

    private function mapCartItem(array $row): array
    {
        $subtotal = (int) $row['unit_price'] * (int) $row['quantity'];

        return [
            'product' => [
                'id' => (string) $row['product_id'],
                'name' => $row['name'],
                'slug' => $row['slug'],
                'price' => (int) $row['unit_price'],
                'stock' => (int) $row['stock'],
                'images' => !empty($row['primary_image']) ? [$row['primary_image']] : [],
            ],
            'quantity' => (int) $row['quantity'],
            'subtotal' => $subtotal,
        ];
    }
}
