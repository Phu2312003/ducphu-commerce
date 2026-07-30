<?php

declare(strict_types=1);

use App\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Controllers\Admin\ContentController as AdminContentController;
use App\Controllers\Admin\ActivityController as AdminActivityController;
use App\Controllers\Admin\DashboardController;
use App\Controllers\Admin\OrderController as AdminOrderController;
use App\Controllers\Admin\ProductController as AdminProductController;
use App\Controllers\Admin\UploadController;
use App\Controllers\Admin\UserController as AdminUserController;
use App\Controllers\Auth\AuthController;
use App\Controllers\Public\PaymentWebhookController;
use App\Controllers\Public\StorefrontController;
use App\Controllers\User\CartController;
use App\Controllers\User\OrderController;
use App\Controllers\User\ProfileController;
use App\Middleware\AdminMiddleware;
use App\Middleware\AuthMiddleware;
use App\Core\Router;

return static function (Router $router): void {
    $router->get('/api/v1/bootstrap', [StorefrontController::class, 'bootstrap']);
    $router->get('/api/v1/categories', [StorefrontController::class, 'categories']);
    $router->get('/api/v1/products', [StorefrontController::class, 'products']);
    $router->get('/api/v1/products/{slug}', [StorefrontController::class, 'productDetail']);
    $router->get('/api/v1/news', [StorefrontController::class, 'news']);
    $router->get('/api/v1/news/{slug}', [StorefrontController::class, 'newsDetail']);
    $router->get('/api/v1/pages/{slug}', [StorefrontController::class, 'page']);
    $router->post('/api/v1/contact', [StorefrontController::class, 'contact']);
    $router->get('/api/v1/payments/payos/status', [PaymentWebhookController::class, 'status']);
    $router->post('/api/v1/payments/payos/webhook', [PaymentWebhookController::class, 'payos']);

    $router->post('/api/v1/auth/register', [AuthController::class, 'register']);
    $router->post('/api/v1/auth/login', [AuthController::class, 'login']);
    $router->post('/api/v1/auth/forgot-password', [AuthController::class, 'forgotPassword']);
    $router->post('/api/v1/auth/reset-password', [AuthController::class, 'resetPassword']);
    $router->get('/api/v1/auth/me', [AuthController::class, 'me'], [AuthMiddleware::class]);
    $router->post('/api/v1/auth/change-password', [AuthController::class, 'changePassword'], [AuthMiddleware::class]);

    $router->get('/api/v1/profile', [ProfileController::class, 'show'], [AuthMiddleware::class]);
    $router->put('/api/v1/profile', [ProfileController::class, 'update'], [AuthMiddleware::class]);

    $router->get('/api/v1/cart', [CartController::class, 'index'], [AuthMiddleware::class]);
    $router->post('/api/v1/cart/items', [CartController::class, 'store'], [AuthMiddleware::class]);
    $router->put('/api/v1/cart/items/{productId}', [CartController::class, 'update'], [AuthMiddleware::class]);
    $router->delete('/api/v1/cart/items/{productId}', [CartController::class, 'destroy'], [AuthMiddleware::class]);
    $router->delete('/api/v1/cart', [CartController::class, 'clear'], [AuthMiddleware::class]);

    $router->get('/api/v1/orders', [OrderController::class, 'index'], [AuthMiddleware::class]);
    $router->get('/api/v1/orders/{id}', [OrderController::class, 'show'], [AuthMiddleware::class]);
    $router->post('/api/v1/orders', [OrderController::class, 'store']);

    $adminMiddleware = [AuthMiddleware::class, AdminMiddleware::class];

    $router->get('/api/v1/admin/dashboard', [DashboardController::class, 'index'], $adminMiddleware);
    $router->get('/api/v1/admin/activity', [AdminActivityController::class, 'index'], $adminMiddleware);
    $router->post('/api/v1/admin/activity/logout', [AdminActivityController::class, 'logout'], $adminMiddleware);

    $router->get('/api/v1/admin/categories', [AdminCategoryController::class, 'index'], $adminMiddleware);
    $router->post('/api/v1/admin/categories', [AdminCategoryController::class, 'store'], $adminMiddleware);
    $router->put('/api/v1/admin/categories/{id}', [AdminCategoryController::class, 'update'], $adminMiddleware);
    $router->delete('/api/v1/admin/categories/{id}', [AdminCategoryController::class, 'destroy'], $adminMiddleware);

    $router->get('/api/v1/admin/products', [AdminProductController::class, 'index'], $adminMiddleware);
    $router->get('/api/v1/admin/products/{id}', [AdminProductController::class, 'show'], $adminMiddleware);
    $router->post('/api/v1/admin/products', [AdminProductController::class, 'store'], $adminMiddleware);
    $router->put('/api/v1/admin/products/{id}', [AdminProductController::class, 'update'], $adminMiddleware);
    $router->delete('/api/v1/admin/products/{id}', [AdminProductController::class, 'destroy'], $adminMiddleware);

    $router->get('/api/v1/admin/settings', [AdminContentController::class, 'settings'], $adminMiddleware);
    $router->put('/api/v1/admin/settings', [AdminContentController::class, 'updateSettings'], $adminMiddleware);

    $router->get('/api/v1/admin/banners', [AdminContentController::class, 'banners'], $adminMiddleware);
    $router->post('/api/v1/admin/banners', [AdminContentController::class, 'saveBanner'], $adminMiddleware);
    $router->put('/api/v1/admin/banners/{id}', [AdminContentController::class, 'saveBanner'], $adminMiddleware);
    $router->delete('/api/v1/admin/banners/{id}', [AdminContentController::class, 'deleteBanner'], $adminMiddleware);

    $router->get('/api/v1/admin/news', [AdminContentController::class, 'news'], $adminMiddleware);
    $router->post('/api/v1/admin/news', [AdminContentController::class, 'saveNews'], $adminMiddleware);
    $router->put('/api/v1/admin/news/{id}', [AdminContentController::class, 'saveNews'], $adminMiddleware);
    $router->delete('/api/v1/admin/news/{id}', [AdminContentController::class, 'deleteNews'], $adminMiddleware);

    $router->get('/api/v1/admin/pages/{slug}', [AdminContentController::class, 'page'], $adminMiddleware);
    $router->put('/api/v1/admin/pages/{slug}', [AdminContentController::class, 'savePage'], $adminMiddleware);

    $router->get('/api/v1/admin/contacts', [AdminContentController::class, 'contacts'], $adminMiddleware);
    $router->patch('/api/v1/admin/contacts/{id}', [AdminContentController::class, 'updateContact'], $adminMiddleware);
    $router->post('/api/v1/admin/contacts/{id}/reply', [AdminContentController::class, 'replyContact'], $adminMiddleware);

    $router->get('/api/v1/admin/users', [AdminUserController::class, 'index'], $adminMiddleware);
    $router->post('/api/v1/admin/users', [AdminUserController::class, 'store'], $adminMiddleware);
    $router->put('/api/v1/admin/users/{id}', [AdminUserController::class, 'update'], $adminMiddleware);
    $router->delete('/api/v1/admin/users/{id}', [AdminUserController::class, 'destroy'], $adminMiddleware);

    $router->get('/api/v1/admin/orders', [AdminOrderController::class, 'index'], $adminMiddleware);
    $router->get('/api/v1/admin/orders/{id}', [AdminOrderController::class, 'show'], $adminMiddleware);
    $router->post('/api/v1/admin/orders/{id}/payos-sync', [AdminOrderController::class, 'syncPayos'], $adminMiddleware);
    $router->post('/api/v1/admin/orders/{id}/payos-force-close', [AdminOrderController::class, 'forceClosePayos'], $adminMiddleware);
    $router->patch('/api/v1/admin/orders/{id}/status', [AdminOrderController::class, 'updateStatus'], $adminMiddleware);
    $router->patch('/api/v1/admin/orders/{id}/payment', [AdminOrderController::class, 'updatePayment'], $adminMiddleware);
    $router->delete('/api/v1/admin/orders/{id}', [AdminOrderController::class, 'destroy'], $adminMiddleware);

    $router->get('/api/v1/admin/media', [UploadController::class, 'media'], $adminMiddleware);
    $router->post('/api/v1/admin/uploads', [UploadController::class, 'store'], $adminMiddleware);
};
