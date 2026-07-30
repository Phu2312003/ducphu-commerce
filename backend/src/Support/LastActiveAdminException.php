<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

final class LastActiveAdminException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Hệ thống phải luôn có ít nhất một tài khoản Admin đang hoạt động.');
    }
}
