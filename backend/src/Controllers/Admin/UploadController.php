<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\MediaRepository;
use App\Services\AuditService;
use App\Services\ImageProcessor;
use App\Services\MediaLibraryService;
use App\Support\RateLimiter;
use FilesystemIterator;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final class UploadController extends Controller
{
    private const USAGES = ['general', 'product', 'category', 'banner', 'news', 'page', 'logo'];

    private const UPLOAD_PROTECTION = <<<'HTACCESS'
Options -Indexes

<FilesMatch "\.(?:php[0-9]?|phtml|phar|cgi|pl|py|sh)$">
  Require all denied
</FilesMatch>

<IfModule mod_mime.c>
  RemoveHandler .php .php3 .php4 .php5 .php7 .php8 .phtml .phar .cgi .pl .py .sh
  AddType image/jpeg .jpg .jpeg
  AddType image/png .png
  AddType image/webp .webp
  AddType image/gif .gif
</IfModule>
HTACCESS;

    public function media(Request $request, array $params): never
    {
        try {
            $result = (new MediaLibraryService())->paginate(
                (new MediaRepository())->imageReferences(),
                (int) $request->query('page', 1),
                (int) $request->query('per_page', 40),
                (string) $request->query('q', '')
            );

            Response::success($result);
        } catch (\Throwable $exception) {
            error_log('Admin media listing failed: ' . $exception::class . ': ' . $exception->getMessage());
            Response::error('Không thể tải thư viện ảnh lúc này.', 500);
        }
    }

    public function store(Request $request, array $params): never
    {
        $rateLimitMax = max(1, (int) env('UPLOAD_RATE_LIMIT_MAX', 30));
        $rateLimitWindow = max(1, (int) env('UPLOAD_RATE_LIMIT_WINDOW', 60));

        if (!RateLimiter::attempt('admin-image-upload', $rateLimitMax, $rateLimitWindow)) {
            Response::error('Bạn upload ảnh quá nhanh. Vui lòng chờ một phút rồi thử lại.', 429);
        }

        $file = $request->file('file');

        if (!$file || !is_array($file)) {
            $postLimit = $this->iniBytes((string) ini_get('post_max_size'));
            $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);

            if ($postLimit > 0 && $contentLength > $postLimit) {
                Response::error(sprintf(
                    'Dữ liệu tải lên vượt post_max_size của PHP (%s). Hãy tăng giới hạn này trong cPanel.',
                    (string) ini_get('post_max_size')
                ), 422);
            }

            Response::error('Chưa chọn ảnh để tải lên.', 422);
        }

        $uploadError = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($uploadError !== UPLOAD_ERR_OK) {
            [$message, $status] = $this->uploadError($uploadError);
            Response::error($message, $status);
        }

        $temporaryPath = (string) ($file['tmp_name'] ?? '');

        if ($temporaryPath === '' || !is_uploaded_file($temporaryPath)) {
            Response::error('Tệp không phải dữ liệu upload hợp lệ của PHP.', 422);
        }

        $usage = strtolower(trim((string) $request->body('usage', 'general')));

        if (!in_array($usage, self::USAGES, true)) {
            Response::error('Ngữ cảnh ảnh không hợp lệ.', 422, [
                'usage' => ['Chọn một trong: ' . implode(', ', self::USAGES) . '.'],
            ]);
        }

        $destination = null;

        try {
            $processor = new ImageProcessor();
            $source = $processor->inspectFile($temporaryPath);
            $uploadRoot = storage_upload_path();
            $this->ensureProtectedUploadRoot($uploadRoot);
            $quotaBytes = max(0, (int) env('UPLOAD_STORAGE_QUOTA_BYTES', 1024 * 1024 * 1024));
            $currentStorageBytes = $quotaBytes > 0 ? $this->uploadStorageBytes($uploadRoot) : 0;

            if ($quotaBytes > 0 && $currentStorageBytes >= $quotaBytes) {
                throw new InvalidArgumentException('Thư viện ảnh đã đạt giới hạn dung lượng. Hãy tăng quota hoặc dọn ảnh không còn dùng trong cPanel.');
            }

            $relativeDirectory = gmdate('Y/m');
            $destinationDirectory = $uploadRoot
                . DIRECTORY_SEPARATOR
                . str_replace('/', DIRECTORY_SEPARATOR, $relativeDirectory);

            if (!is_dir($destinationDirectory)
                && !mkdir($destinationDirectory, 0755, true)
                && !is_dir($destinationDirectory)) {
                throw new RuntimeException('Không thể tạo thư mục lưu ảnh theo ngày.');
            }

            $extension = $processor->outputExtension($source);
            $filename = $usage . '_' . bin2hex(random_bytes(16)) . '.' . $extension;
            $relativePath = $relativeDirectory . '/' . $filename;
            $destination = $destinationDirectory . DIRECTORY_SEPARATOR . $filename;

            if (is_file($destination)) {
                throw new RuntimeException('Không thể tạo tên ảnh duy nhất. Vui lòng thử lại.');
            }

            $output = $processor->process($temporaryPath, $destination, $source);

            if ($quotaBytes > 0 && ($currentStorageBytes + (int) $output['size']) > $quotaBytes) {
                throw new InvalidArgumentException(sprintf(
                    'Ảnh này làm thư viện vượt quota %s MB. Hãy chọn ảnh nhỏ hơn hoặc tăng UPLOAD_STORAGE_QUOTA_BYTES.',
                    $this->formatMegabytes($quotaBytes)
                ));
            }

            $url = asset_url('uploads/' . $relativePath);
            $response = [
                'url' => $url,
                'filename' => $filename,
                'path' => $relativePath,
                'usage' => $usage,
                'mime_type' => $output['mime_type'],
                'size' => $output['size'],
                'width' => $output['width'],
                'height' => $output['height'],
                'source_mime_type' => $source['mime_type'],
                'source_size' => $source['size'],
                'source_width' => $source['width'],
                'source_height' => $source['height'],
                'normalized' => $output['normalized'],
            ];

            (new AuditService())->record(
                $request,
                'upload',
                'media',
                $relativePath,
                'Admin tải ảnh lên thư viện.',
                [
                    'usage' => $usage,
                    'mime_type' => $output['mime_type'],
                    'size' => $output['size'],
                    'width' => $output['width'],
                    'height' => $output['height'],
                    'source_size' => $source['size'],
                    'source_width' => $source['width'],
                    'source_height' => $source['height'],
                    'normalized' => $output['normalized'],
                    'original_name' => $this->safeOriginalName((string) ($file['name'] ?? '')),
                ]
            );

            Response::success($response, 'Upload ảnh thành công.', 201);
        } catch (InvalidArgumentException $exception) {
            if (is_string($destination) && is_file($destination)) {
                @unlink($destination);
            }

            Response::error($exception->getMessage(), 422);
        } catch (RuntimeException $exception) {
            if (is_string($destination) && is_file($destination)) {
                @unlink($destination);
            }

            Response::error($exception->getMessage(), 500);
        } catch (\Throwable $exception) {
            if (is_string($destination) && is_file($destination)) {
                @unlink($destination);
            }

            error_log('Admin image upload failed: ' . $exception::class . ': ' . $exception->getMessage());
            Response::error('Không thể xử lý ảnh lúc này. Vui lòng thử lại.', 500);
        }
    }

    private function ensureProtectedUploadRoot(string $root): void
    {
        if (!is_dir($root) && !mkdir($root, 0755, true) && !is_dir($root)) {
            throw new RuntimeException('Không thể tạo thư mục uploads.');
        }

        if (!is_writable($root)) {
            throw new RuntimeException('Thư mục uploads chưa có quyền ghi. Hãy kiểm tra permission trong cPanel.');
        }

        $protectionPath = $root . DIRECTORY_SEPARATOR . '.htaccess';

        if (is_file($protectionPath)) {
            return;
        }

        $temporaryPath = $protectionPath . '.part-' . bin2hex(random_bytes(6));

        try {
            if (file_put_contents($temporaryPath, self::UPLOAD_PROTECTION . PHP_EOL, LOCK_EX) === false) {
                throw new RuntimeException('Không thể tạo tệp bảo vệ thư mục uploads.');
            }

            @chmod($temporaryPath, 0644);

            if (!rename($temporaryPath, $protectionPath)) {
                throw new RuntimeException('Không thể kích hoạt tệp bảo vệ thư mục uploads.');
            }
        } finally {
            if (is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }
        }
    }

    private function uploadError(int $error): array
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE => [
                sprintf(
                    'Ảnh vượt upload_max_filesize của PHP (%s). Hãy tăng giới hạn này trong cPanel.',
                    (string) ini_get('upload_max_filesize')
                ),
                422,
            ],
            UPLOAD_ERR_FORM_SIZE => ['Ảnh vượt giới hạn dung lượng của biểu mẫu.', 422],
            UPLOAD_ERR_PARTIAL => ['Ảnh chỉ được tải lên một phần. Vui lòng kiểm tra mạng và thử lại.', 422],
            UPLOAD_ERR_NO_FILE => ['Chưa chọn ảnh để tải lên.', 422],
            UPLOAD_ERR_NO_TMP_DIR => ['Máy chủ thiếu thư mục tạm để nhận ảnh. Hãy liên hệ hosting.', 500],
            UPLOAD_ERR_CANT_WRITE => ['Máy chủ không thể ghi ảnh vào ổ đĩa. Hãy kiểm tra dung lượng hosting.', 500],
            UPLOAD_ERR_EXTENSION => ['Một extension PHP đã chặn việc upload ảnh. Hãy kiểm tra cấu hình hosting.', 500],
            default => ['Upload ảnh thất bại với mã lỗi ' . $error . '.', 422],
        };
    }

    private function iniBytes(string $value): int
    {
        $value = trim($value);

        if ($value === '') {
            return 0;
        }

        $unit = strtolower(substr($value, -1));
        $number = (float) $value;

        return match ($unit) {
            'g' => (int) round($number * 1024 * 1024 * 1024),
            'm' => (int) round($number * 1024 * 1024),
            'k' => (int) round($number * 1024),
            default => (int) round($number),
        };
    }

    private function safeOriginalName(string $name): string
    {
        $basename = basename(str_replace('\\', '/', $name));
        $withoutControls = preg_replace('/[\x00-\x1F\x7F]/u', '', $basename) ?? '';
        return mb_substr($withoutControls, 0, 190, 'UTF-8');
    }

    private function uploadStorageBytes(string $root): int
    {
        $total = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && !$file->isLink()) {
                $total += max(0, (int) $file->getSize());
            }
        }

        return $total;
    }

    private function formatMegabytes(int $bytes): string
    {
        return rtrim(rtrim(number_format($bytes / 1024 / 1024, 2, '.', ''), '0'), '.');
    }
}
