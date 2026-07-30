<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Support\ImageReference;

final class ContentRepository extends BaseRepository
{
    public function getSettings(): array
    {
        $settings = $this->fetchAll('SELECT setting_key, setting_value FROM settings ORDER BY setting_group, id');
        $mapped = [];

        foreach ($settings as $setting) {
            $mapped[$setting['setting_key']] = $setting['setting_value'];
        }

        return $mapped;
    }

    public function saveSettings(array $settings): array
    {
        if (array_key_exists('site_logo', $settings)) {
            $settings['site_logo'] = ImageReference::normalizeNullable($settings['site_logo']) ?? '';
        }

        foreach ($settings as $key => $value) {
            $exists = $this->fetchOne('SELECT id FROM settings WHERE setting_key = :setting_key LIMIT 1', [':setting_key' => $key]);

            if ($exists) {
                $this->statement(
                    'UPDATE settings SET setting_value = :setting_value, updated_at = :updated_at WHERE id = :id',
                    [
                        ':id' => $exists['id'],
                        ':setting_value' => (string) $value,
                        ':updated_at' => now(),
                    ]
                );
            } else {
                $this->statement(
                    'INSERT INTO settings (setting_key, setting_value, setting_group, input_type, label, updated_at)
                     VALUES (:setting_key, :setting_value, :setting_group, :input_type, :label, :updated_at)',
                    [
                        ':setting_key' => (string) $key,
                        ':setting_value' => (string) $value,
                        ':setting_group' => 'general',
                        ':input_type' => 'text',
                        ':label' => ucwords(str_replace('_', ' ', (string) $key)),
                        ':updated_at' => now(),
                    ]
                );
            }
        }

        return $this->getSettings();
    }

    public function getBanners(bool $publicOnly = true): array
    {
        $sql = 'SELECT * FROM banners';

        if ($publicOnly) {
            $sql .= ' WHERE is_active = 1';
        }

        $sql .= ' ORDER BY position ASC, display_order ASC, id DESC';

        return array_map(fn (array $row) => $this->mapBanner($row), $this->fetchAll($sql));
    }

    public function saveBanner(array $payload, ?int $id = null): array
    {
        $data = [
            ':title' => $payload['title'] ?? null,
            ':subtitle' => $payload['subtitle'] ?? null,
            ':image_url' => ImageReference::normalizeRequired($payload['image_url'] ?? null),
            ':link_url' => $payload['link_url'] ?? null,
            ':position' => $payload['position'] ?? 'home_hero',
            ':is_active' => (int) ((bool) ($payload['is_active'] ?? true)),
            ':display_order' => (int) ($payload['display_order'] ?? 0),
            ':updated_at' => now(),
        ];

        if ($id) {
            $data[':id'] = $id;
            $this->statement(
                'UPDATE banners
                 SET title = :title,
                     subtitle = :subtitle,
                     image_url = :image_url,
                     link_url = :link_url,
                     position = :position,
                     is_active = :is_active,
                     display_order = :display_order,
                     updated_at = :updated_at
                 WHERE id = :id',
                $data
            );
        } else {
            $data[':created_at'] = now();
            $this->statement(
                'INSERT INTO banners (title, subtitle, image_url, link_url, position, is_active, display_order, created_at, updated_at)
                 VALUES (:title, :subtitle, :image_url, :link_url, :position, :is_active, :display_order, :created_at, :updated_at)',
                $data
            );
            $id = $this->lastInsertId();
        }

        $row = $this->fetchOne('SELECT * FROM banners WHERE id = :id LIMIT 1', [':id' => $id]);
        return $row ? $this->mapBanner($row) : [];
    }

    public function deleteBanner(int $id): void
    {
        $this->statement('DELETE FROM banners WHERE id = :id', [':id' => $id]);
    }

    public function getNews(bool $publicOnly = true): array
    {
        $sql = 'SELECT n.*, u.full_name AS author_name
                FROM news n
                LEFT JOIN users u ON u.id = n.author_id';

        if ($publicOnly) {
            $sql .= " WHERE n.status = 'published'";
        }

        $sql .= ' ORDER BY COALESCE(n.published_at, n.created_at) DESC';

        return array_map(fn (array $row) => $this->mapNews($row), $this->fetchAll($sql));
    }

    public function getNewsBySlug(string $slug, bool $publicOnly = true): ?array
    {
        $sql = 'SELECT n.*, u.full_name AS author_name
                FROM news n
                LEFT JOIN users u ON u.id = n.author_id
                WHERE n.slug = :slug';

        if ($publicOnly) {
            $sql .= " AND n.status = 'published'";
        }

        $sql .= ' LIMIT 1';

        $row = $this->fetchOne($sql, [':slug' => $slug]);
        return $row ? $this->mapNews($row) : null;
    }

    public function saveNews(array $payload, ?int $id = null): array
    {
        $data = [
            ':author_id' => !empty($payload['author_id']) ? (int) $payload['author_id'] : null,
            ':title' => $payload['title'],
            ':slug' => $payload['slug'] ?? slugify((string) $payload['title']),
            ':excerpt' => $payload['excerpt'] ?? null,
            ':content' => $payload['content'] ?? null,
            ':thumbnail_url' => ImageReference::normalizeNullable($payload['thumbnail_url'] ?? null),
            ':status' => $payload['status'] ?? 'draft',
            ':published_at' => ($payload['status'] ?? 'draft') === 'published'
                ? ($payload['published_at'] ?? now())
                : ($payload['published_at'] ?? null),
            ':updated_at' => now(),
        ];

        if ($id) {
            $data[':id'] = $id;
            $this->statement(
                'UPDATE news
                 SET author_id = :author_id,
                     title = :title,
                     slug = :slug,
                     excerpt = :excerpt,
                     content = :content,
                     thumbnail_url = :thumbnail_url,
                     status = :status,
                     published_at = :published_at,
                     updated_at = :updated_at
                 WHERE id = :id',
                $data
            );
        } else {
            $data[':created_at'] = now();
            $this->statement(
                'INSERT INTO news (author_id, title, slug, excerpt, content, thumbnail_url, status, published_at, created_at, updated_at)
                 VALUES (:author_id, :title, :slug, :excerpt, :content, :thumbnail_url, :status, :published_at, :created_at, :updated_at)',
                $data
            );
            $id = $this->lastInsertId();
        }

        $row = $this->fetchOne(
            'SELECT n.*, u.full_name AS author_name FROM news n LEFT JOIN users u ON u.id = n.author_id WHERE n.id = :id LIMIT 1',
            [':id' => $id]
        );

        return $row ? $this->mapNews($row) : [];
    }

    public function deleteNews(int $id): void
    {
        $this->statement('DELETE FROM news WHERE id = :id', [':id' => $id]);
    }

    public function getPageBySlug(string $slug): ?array
    {
        $row = $this->fetchOne('SELECT * FROM pages WHERE slug = :slug LIMIT 1', [':slug' => $slug]);
        return $row ? $this->mapPage($row) : null;
    }

    public function savePage(string $slug, array $payload): array
    {
        $existing = $this->fetchOne('SELECT id FROM pages WHERE slug = :slug LIMIT 1', [':slug' => $slug]);

        $data = [
            ':slug' => $slug,
            ':title' => $payload['title'],
            ':summary' => $payload['summary'] ?? null,
            ':content' => $payload['content'] ?? null,
            ':banner_url' => ImageReference::normalizeNullable($payload['banner_url'] ?? null),
            ':is_active' => (int) ((bool) ($payload['is_active'] ?? true)),
            ':updated_at' => now(),
        ];

        if ($existing) {
            unset($data[':slug']);
            $data[':id'] = $existing['id'];
            $this->statement(
                'UPDATE pages
                 SET title = :title,
                     summary = :summary,
                     content = :content,
                     banner_url = :banner_url,
                     is_active = :is_active,
                     updated_at = :updated_at
                 WHERE id = :id',
                $data
            );
        } else {
            $data[':created_at'] = now();
            $this->statement(
                'INSERT INTO pages (slug, title, summary, content, banner_url, is_active, created_at, updated_at)
                 VALUES (:slug, :title, :summary, :content, :banner_url, :is_active, :created_at, :updated_at)',
                $data
            );
        }

        return $this->getPageBySlug($slug) ?? [];
    }

    public function createContact(array $payload): array
    {
        $this->statement(
            'INSERT INTO contacts (name, email, phone, subject, message, status, created_at, updated_at)
             VALUES (:name, :email, :phone, :subject, :message, :status, :created_at, :updated_at)',
            [
                ':name' => $payload['name'],
                ':email' => $payload['email'] ?? null,
                ':phone' => $payload['phone'] ?? null,
                ':subject' => $payload['subject'] ?? null,
                ':message' => $payload['message'],
                ':status' => 'new',
                ':created_at' => now(),
                ':updated_at' => now(),
            ]
        );

        $row = $this->fetchOne('SELECT * FROM contacts WHERE id = :id LIMIT 1', [':id' => $this->lastInsertId()]);
        return $row ? $this->mapContact($row) : [];
    }

    public function getContacts(?string $status = null): array
    {
        $sql = 'SELECT * FROM contacts';
        $bindings = [];

        if ($status) {
            $sql .= ' WHERE status = :status';
            $bindings[':status'] = $status;
        }

        $sql .= ' ORDER BY created_at DESC';

        return array_map(fn (array $row) => $this->mapContact($row, true), $this->fetchAll($sql, $bindings));
    }

    public function updateContactStatus(int $id, string $status): void
    {
        $this->statement(
            'UPDATE contacts SET status = :status, updated_at = :updated_at WHERE id = :id',
            [':id' => $id, ':status' => $status, ':updated_at' => now()]
        );
    }

    public function findContactById(int $id): ?array
    {
        $row = $this->fetchOne('SELECT * FROM contacts WHERE id = :id LIMIT 1', [':id' => $id]);
        return $row ? $this->mapContact($row, true) : null;
    }

    public function updateContactMailStatus(int $id, string $status, ?string $error = null): void
    {
        $this->statement(
            'UPDATE contacts
             SET mail_status = :mail_status,
                 mail_error = :mail_error,
                 notified_at = :notified_at,
                 updated_at = :updated_at
             WHERE id = :id',
            [
                ':id' => $id,
                ':mail_status' => $status,
                ':mail_error' => $error,
                ':notified_at' => $status === 'sent' ? now() : null,
                ':updated_at' => now(),
            ]
        );
    }

    public function createContactReply(int $contactId, ?int $adminUserId, string $subject, string $message, string $mailStatus, ?string $mailError = null): array
    {
        $sentAt = $mailStatus === 'sent' ? now() : null;

        $this->statement(
            'INSERT INTO contact_replies (contact_id, admin_user_id, subject, message, mail_status, mail_error, sent_at, created_at)
             VALUES (:contact_id, :admin_user_id, :subject, :message, :mail_status, :mail_error, :sent_at, :created_at)',
            [
                ':contact_id' => $contactId,
                ':admin_user_id' => $adminUserId,
                ':subject' => $subject,
                ':message' => $message,
                ':mail_status' => $mailStatus,
                ':mail_error' => $mailError,
                ':sent_at' => $sentAt,
                ':created_at' => now(),
            ]
        );

        $this->statement(
            'UPDATE contacts SET status = :status, last_replied_at = :last_replied_at, updated_at = :updated_at WHERE id = :id',
            [
                ':id' => $contactId,
                ':status' => $mailStatus === 'sent' ? 'resolved' : 'processing',
                ':last_replied_at' => $sentAt,
                ':updated_at' => now(),
            ]
        );

        $row = $this->fetchOne(
            'SELECT r.*, u.full_name AS admin_name, u.email AS admin_email
             FROM contact_replies r
             LEFT JOIN users u ON u.id = r.admin_user_id
             WHERE r.id = :id
             LIMIT 1',
            [':id' => $this->lastInsertId()]
        );

        return $row ? $this->mapContactReply($row) : [];
    }

    public function getContactReplies(int $contactId): array
    {
        $rows = $this->fetchAll(
            'SELECT r.*, u.full_name AS admin_name, u.email AS admin_email
             FROM contact_replies r
             LEFT JOIN users u ON u.id = r.admin_user_id
             WHERE r.contact_id = :contact_id
             ORDER BY r.created_at DESC',
            [':contact_id' => $contactId]
        );

        return array_map(fn (array $row) => $this->mapContactReply($row), $rows);
    }

    private function mapBanner(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'title' => $row['title'] ?? null,
            'subtitle' => $row['subtitle'] ?? null,
            'image_url' => $row['image_url'],
            'link_url' => $row['link_url'] ?? null,
            'position' => $row['position'] ?? 'home_hero',
            'is_active' => (bool) ($row['is_active'] ?? true),
            'display_order' => (int) ($row['display_order'] ?? 0),
        ];
    }

    private function mapNews(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'title' => $row['title'],
            'slug' => $row['slug'],
            'excerpt' => $row['excerpt'] ?? null,
            'content' => $row['content'] ?? null,
            'thumbnail_url' => $row['thumbnail_url'] ?? null,
            'status' => $row['status'],
            'published_at' => $row['published_at'] ?? null,
            'created_at' => $row['created_at'] ?? null,
            'author_name' => $row['author_name'] ?? null,
        ];
    }

    private function mapPage(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'slug' => $row['slug'],
            'title' => $row['title'],
            'summary' => $row['summary'] ?? null,
            'content' => $row['content'] ?? null,
            'banner_url' => $row['banner_url'] ?? null,
            'is_active' => (bool) ($row['is_active'] ?? true),
            'updated_at' => $row['updated_at'] ?? null,
        ];
    }

    private function mapContact(array $row, bool $withReplies = false): array
    {
        $contact = [
            'id' => (string) $row['id'],
            'name' => $row['name'],
            'email' => $row['email'] ?? null,
            'phone' => $row['phone'] ?? null,
            'subject' => $row['subject'] ?? null,
            'message' => $row['message'],
            'status' => $row['status'],
            'mail_status' => $row['mail_status'] ?? 'pending',
            'mail_error' => $row['mail_error'] ?? null,
            'notified_at' => $row['notified_at'] ?? null,
            'last_replied_at' => $row['last_replied_at'] ?? null,
            'created_at' => $row['created_at'] ?? null,
        ];

        if ($withReplies) {
            $contact['replies'] = $this->getContactReplies((int) $row['id']);
        }

        return $contact;
    }

    private function mapContactReply(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'contact_id' => (string) $row['contact_id'],
            'admin_user_id' => isset($row['admin_user_id']) && $row['admin_user_id'] !== null ? (string) $row['admin_user_id'] : null,
            'admin_name' => $row['admin_name'] ?? null,
            'admin_email' => $row['admin_email'] ?? null,
            'subject' => $row['subject'],
            'message' => $row['message'],
            'mail_status' => $row['mail_status'],
            'mail_error' => $row['mail_error'] ?? null,
            'sent_at' => $row['sent_at'] ?? null,
            'created_at' => $row['created_at'],
        ];
    }
}
