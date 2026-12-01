<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;

/** Lớp lưu file theo SPEC §2.20: DB chỉ giữ URL/đường dẫn tương đối. */
interface StorageInterface
{
    /** @return string Đường dẫn tương đối để lưu vào DB, ví dụ /uploads/plans/xxx.webp */
    public function save(UploadedFile $file): string;
}
