<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\ContentRepository;
use App\Services\AuditService;
use App\Services\MailService;

final class ContentController extends Controller
{
    public function settings(Request $request, array $params): never
    {
        Response::success(['settings' => (new ContentRepository())->getSettings()]);
    }

    public function updateSettings(Request $request, array $params): never
    {
        $this->validate($request, [
            'site_logo' => ['nullable', 'image_reference'],
        ]);

        $settings = (new ContentRepository())->saveSettings($request->body());
        (new AuditService())->record($request, 'update', 'settings', null, 'Admin cập nhật cấu hình website.');
        Response::success(['settings' => $settings], 'Cập nhật cấu hình thành công.');
    }

    public function banners(Request $request, array $params): never
    {
        Response::success(['items' => (new ContentRepository())->getBanners(false)]);
    }

    public function saveBanner(Request $request, array $params): never
    {
        $data = $this->validate($request, [
            'image_url' => ['required', 'image_reference'],
        ]);

        $banner = (new ContentRepository())->saveBanner(array_merge($request->body(), $data), isset($params['id']) ? (int) $params['id'] : null);
        (new AuditService())->record($request, isset($params['id']) ? 'update' : 'create', 'banner', $banner['id'] ?? null, isset($params['id']) ? 'Admin cập nhật banner.' : 'Admin tạo banner.');
        Response::success(['banner' => $banner], isset($params['id']) ? 'Cập nhật banner thành công.' : 'Tạo banner thành công.', isset($params['id']) ? 200 : 201);
    }

    public function deleteBanner(Request $request, array $params): never
    {
        (new ContentRepository())->deleteBanner((int) $params['id']);
        (new AuditService())->record($request, 'delete', 'banner', (string) $params['id'], 'Admin xóa banner.');
        Response::success([], 'Đã xóa banner.');
    }

    public function news(Request $request, array $params): never
    {
        Response::success(['items' => (new ContentRepository())->getNews(false)]);
    }

    public function saveNews(Request $request, array $params): never
    {
        $data = $this->validate($request, [
            'title' => ['required', 'min:4', 'max:190'],
            'thumbnail_url' => ['nullable', 'image_reference'],
        ]);

        $payload = array_merge($request->body(), $data);
        $payload['author_id'] = $this->authUser($request)['id'] ?? null;

        $article = (new ContentRepository())->saveNews($payload, isset($params['id']) ? (int) $params['id'] : null);
        (new AuditService())->record($request, isset($params['id']) ? 'update' : 'create', 'news', $article['id'] ?? null, isset($params['id']) ? 'Admin cập nhật bài viết.' : 'Admin tạo bài viết.');
        Response::success(['article' => $article], isset($params['id']) ? 'Cập nhật bài viết thành công.' : 'Tạo bài viết thành công.', isset($params['id']) ? 200 : 201);
    }

    public function deleteNews(Request $request, array $params): never
    {
        (new ContentRepository())->deleteNews((int) $params['id']);
        (new AuditService())->record($request, 'delete', 'news', (string) $params['id'], 'Admin xóa bài viết.');
        Response::success([], 'Đã xóa bài viết.');
    }

    public function page(Request $request, array $params): never
    {
        Response::success(['page' => (new ContentRepository())->getPageBySlug((string) $params['slug'])]);
    }

    public function savePage(Request $request, array $params): never
    {
        $data = $this->validate($request, [
            'title' => ['required', 'min:2', 'max:190'],
            'banner_url' => ['nullable', 'image_reference'],
        ]);

        $page = (new ContentRepository())->savePage((string) $params['slug'], array_merge($request->body(), $data));
        (new AuditService())->record($request, 'update', 'page', (string) $params['slug'], 'Admin cập nhật nội dung trang.');
        Response::success(['page' => $page], 'Cập nhật nội dung trang thành công.');
    }

    public function contacts(Request $request, array $params): never
    {
        Response::success(['items' => (new ContentRepository())->getContacts($request->query('status'))]);
    }

    public function updateContact(Request $request, array $params): never
    {
        $data = $this->validate($request, [
            'status' => ['required', 'in:new,processing,resolved,closed'],
        ]);

        (new ContentRepository())->updateContactStatus((int) $params['id'], (string) $data['status']);
        (new AuditService())->record($request, 'update_status', 'contact', (string) $params['id'], 'Admin cập nhật trạng thái liên hệ.', [
            'status' => $data['status'],
        ]);
        Response::success([], 'Đã cập nhật trạng thái liên hệ.');
    }

    public function replyContact(Request $request, array $params): never
    {
        $data = $this->validate($request, [
            'subject' => ['required', 'min:2', 'max:190'],
            'message' => ['required', 'min:5', 'max:10000'],
        ]);

        $content = new ContentRepository();
        $contact = $content->findContactById((int) $params['id']);

        if (!$contact) {
            Response::error('Không tìm thấy liên hệ.', 404);
        }

        $mailResult = (new MailService())->sendContactReply($contact, (string) $data['subject'], (string) $data['message']);
        $mailStatus = !empty($mailResult['sent']) ? 'sent' : 'failed';
        $reply = $content->createContactReply(
            (int) $params['id'],
            (int) ($this->authUser($request)['id'] ?? 0),
            (string) $data['subject'],
            (string) $data['message'],
            $mailStatus,
            $mailResult['error'] ?? null
        );

        (new AuditService())->record($request, 'reply', 'contact', (string) $params['id'], 'Admin phản hồi liên hệ qua email.', [
            'mail_status' => $mailStatus,
            'mail_error' => $mailResult['error'] ?? null,
        ]);

        Response::success([
            'reply' => $reply,
            'contact' => $content->findContactById((int) $params['id']),
        ], $mailStatus === 'sent' ? 'Đã gửi phản hồi liên hệ.' : 'Đã lưu phản hồi nhưng gửi email thất bại.');
    }
}
