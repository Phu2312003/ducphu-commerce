<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\CategoryRepository;
use App\Repositories\ContentRepository;
use App\Repositories\ProductRepository;
use App\Services\AuditService;
use App\Services\MailService;
use App\Support\RateLimiter;

final class StorefrontController extends Controller
{
    public function bootstrap(Request $request, array $params): never
    {
        $content = new ContentRepository();
        $products = new ProductRepository();
        $categories = new CategoryRepository();

        Response::success([
            'settings' => $content->getSettings(),
            'banners' => $content->getBanners(true),
            'categories' => $categories->list(true),
            'featured_products' => array_slice($products->list(['featured' => true]), 0, 8),
            'latest_news' => array_slice($content->getNews(true), 0, 3),
            'about_page' => $content->getPageBySlug('about'),
            'contact_page' => $content->getPageBySlug('contact'),
        ]);
    }

    public function categories(Request $request, array $params): never
    {
        Response::success(['items' => (new CategoryRepository())->list(true)]);
    }

    public function products(Request $request, array $params): never
    {
        $priceRange = $request->query('price_range');
        $filters = [
            'category_slug' => $request->query('category'),
            'search' => $request->query('search'),
            'sort' => match ($request->query('sort')) {
                'price-asc' => 'price_asc',
                'price-desc' => 'price_desc',
                default => 'latest',
            },
        ];

        if ($priceRange === 'under10') {
            $filters['max_price'] = 10000000;
        } elseif ($priceRange === '10to30') {
            $filters['min_price'] = 10000000;
            $filters['max_price'] = 30000000;
        } elseif ($priceRange === 'over30') {
            $filters['min_price'] = 30000000;
        }

        $items = (new ProductRepository())->list($filters, true);

        Response::success([
            'items' => $items,
            'meta' => ['total' => count($items)],
        ]);
    }

    public function productDetail(Request $request, array $params): never
    {
        $product = (new ProductRepository())->findBySlug((string) $params['slug'], true);

        if (!$product) {
            Response::error('Không tìm thấy sản phẩm.', 404);
        }

        $related = [];

        if (!empty($product['category']['slug'])) {
            $related = array_values(array_filter(
                (new ProductRepository())->list(['category_slug' => $product['category']['slug']], true),
                static fn (array $item): bool => $item['id'] !== $product['id']
            ));
        }

        Response::success([
            'product' => $product,
            'related_products' => array_slice($related, 0, 4),
        ]);
    }

    public function news(Request $request, array $params): never
    {
        Response::success(['items' => (new ContentRepository())->getNews(true)]);
    }

    public function newsDetail(Request $request, array $params): never
    {
        $article = (new ContentRepository())->getNewsBySlug((string) $params['slug'], true);

        if (!$article) {
            Response::error('Không tìm thấy bài viết.', 404);
        }

        Response::success(['article' => $article]);
    }

    public function page(Request $request, array $params): never
    {
        $page = (new ContentRepository())->getPageBySlug((string) $params['slug']);

        if (!$page || !$page['is_active']) {
            Response::error('Không tìm thấy trang nội dung.', 404);
        }

        Response::success(['page' => $page]);
    }

    public function contact(Request $request, array $params): never
    {
        if (!RateLimiter::attempt('contact-submit', 5, 300)) {
            Response::error('Bạn gửi liên hệ quá nhanh. Vui lòng thử lại sau ít phút.', 429);
        }

        $data = $this->validate($request, [
            'name' => ['required', 'min:2', 'max:190'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'min:8', 'max:20'],
            'message' => ['required', 'min:10', 'max:10000'],
        ]);

        $content = new ContentRepository();
        $contact = $content->createContact($data);
        $mailResult = (new MailService())->sendContactNotification($contact);
        $mailStatus = !empty($mailResult['sent']) ? 'sent' : (!empty($mailResult['skipped']) ? 'skipped' : 'failed');
        $content->updateContactMailStatus((int) $contact['id'], $mailStatus, $mailResult['error'] ?? null);
        $contact = $content->findContactById((int) $contact['id']) ?? $contact;
        (new AuditService())->recordSystem('contact_created', 'contact', (string) $contact['id'], 'Khách hàng gửi liên hệ mới.', [
            'mail_status' => $mailStatus,
            'mail_error' => $mailResult['error'] ?? null,
        ]);

        Response::success([
            'contact' => $contact,
        ], 'Cảm ơn bạn đã liên hệ. Chúng tôi sẽ phản hồi sớm nhất.');
    }
}
