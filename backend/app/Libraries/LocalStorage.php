<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;

/** LocalStorage cho ảnh plan: jpg/png/webp, tối đa 5MB, đổi tên ngẫu nhiên. */
class LocalStorage implements StorageInterface
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    private const ALLOWED = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
    ];

    private string $directory;
    private string $webPrefix;

    public function __construct(string $directory = 'public/uploads/plans', string $webPrefix = '/uploads/plans')
    {
        $this->directory = $directory;
        $this->webPrefix = $webPrefix;
    }

    public function save(UploadedFile $file): string
    {
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('File upload bị lỗi', 422);
        }
        if ($file->getSize() > self::MAX_BYTES) {
            throw new \RuntimeException('Ảnh tối đa 5MB', 422);
        }

        $ext = strtolower($file->getClientExtension());
        if (! isset(self::ALLOWED[$ext])) {
            throw new \RuntimeException('Chỉ nhận ảnh jpg, png hoặc webp', 422);
        }
        if ($file->getMimeType() !== self::ALLOWED[$ext]) {
            throw new \RuntimeException('Định dạng ảnh không khớp nội dung tệp', 422);
        }

        $absoluteDir = dirname(APPPATH) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $this->directory);
        if (! is_dir($absoluteDir) && ! @mkdir($absoluteDir, 0775, true)) {
            throw new \RuntimeException('Không thể tạo thư mục lưu ảnh', 500);
        }

        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        if (! $file->move($absoluteDir, $name)) {
            throw new \RuntimeException('Không thể lưu ảnh', 500);
        }

        return $this->webPrefix . '/' . $name;
    }

    public function delete(string $path): void
    {
        $prefix = $this->webPrefix . '/';
        if (! str_starts_with($path, $prefix)) {
            throw new \RuntimeException('Đường dẫn ảnh không hợp lệ', 422);
        }

        $name = substr($path, strlen($prefix));
        if ($name === '' || basename($name) !== $name) {
            throw new \RuntimeException('Đường dẫn ảnh không hợp lệ', 422);
        }

        $absoluteDir = dirname(APPPATH) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $this->directory);
        $absolutePath = $absoluteDir . DIRECTORY_SEPARATOR . $name;
        if (is_file($absolutePath) && ! @unlink($absolutePath)) {
            throw new \RuntimeException('Không thể xóa ảnh cũ', 500);
        }
    }
}
