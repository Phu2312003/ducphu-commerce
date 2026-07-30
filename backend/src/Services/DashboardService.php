<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\OrderRepository;
use App\Repositories\ProductRepository;
use App\Repositories\UserRepository;

final class DashboardService
{
    public function overview(): array
    {
        $orders = new OrderRepository();
        $products = new ProductRepository();
        $users = new UserRepository();

        return [
            'total_revenue' => $orders->sumRevenue(),
            'total_orders' => $orders->countOrders(),
            'total_products' => $products->countPublished(),
            'low_stock_count' => $products->countLowStock(),
            'total_users' => $users->countUsers(),
            'recent_orders' => array_slice($orders->list(), 0, 5),
            'low_stock_products' => array_slice($products->lowStockList(), 0, 5),
        ];
    }
}
