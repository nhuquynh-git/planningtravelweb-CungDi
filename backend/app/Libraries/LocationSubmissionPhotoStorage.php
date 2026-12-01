<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;

class LocationSubmissionPhotoStorage
{
    private const MIME_TYPES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    public function save(UploadedFile $file): string
    {
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('File upload bị lỗi', 422);
        }
        if ($file->getSize() > LocalStorage::MAX_BYTES) {
            throw new \RuntimeException('Ảnh tối đa 5MB', 422);
        }

        $extension = strtolower($file->getClientExtension());
        if (! isset(self::MIME_TYPES[$extension]) || $file->getMimeType() !== self::MIME_TYPES[$extension]) {
            throw new \RuntimeException('Chỉ nhận ảnh jpg, png hoặc webp đúng định dạng', 422);
        }

        $directory = $this->privateDirectory();
        if (! is_dir($directory) && ! @mkdir($directory, 0775, true)) {
            throw new \RuntimeException('Không thể tạo thư mục lưu ảnh đề xuất', 500);
        }

        $name = bin2hex(random_bytes(16)) . '.' . $extension;
        if (! $file->move($directory, $name)) {
            throw new \RuntimeException('Không thể lưu ảnh đề xuất', 500);
        }

        return $name;
    }

    /** @return array{path:string,mime:string} */
    public function file(string $name): array
    {
        $path = $this->privatePath($name);
        if (! is_file($path)) {
            throw new \RuntimeException('Không tìm thấy ảnh đề xuất', 404);
        }

        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return ['path' => $path, 'mime' => self::MIME_TYPES[$extension]];
    }

    public function publish(string $name): string
    {
        $source = $this->file($name)['path'];
        $directory = rtrim(FCPATH, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'location-submissions';
        if (! is_dir($directory) && ! @mkdir($directory, 0775, true)) {
            throw new \RuntimeException('Không thể tạo thư mục ảnh địa điểm', 500);
        }

        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $publishedName = bin2hex(random_bytes(16)) . '.' . $extension;
        if (! @copy($source, $directory . DIRECTORY_SEPARATOR . $publishedName)) {
            throw new \RuntimeException('Không thể công khai ảnh địa điểm', 500);
        }

        return '/uploads/location-submissions/' . $publishedName;
    }

    public function delete(string $name): void
    {
        $path = $this->privatePath($name);
        if (is_file($path) && ! @unlink($path)) {
            throw new \RuntimeException('Không thể xóa ảnh đề xuất cũ', 500);
        }
    }

    public function deletePublished(string $url): void
    {
        $prefix = '/uploads/location-submissions/';
        if (! str_starts_with($url, $prefix)) {
            throw new \RuntimeException('Đường dẫn ảnh công khai không hợp lệ', 422);
        }

        $name = substr($url, strlen($prefix));
        if (! preg_match('/^[a-f0-9]{32}\.(jpg|jpeg|png|webp)$/', $name)) {
            throw new \RuntimeException('Đường dẫn ảnh công khai không hợp lệ', 422);
        }

        $path = rtrim(FCPATH, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'uploads'
            . DIRECTORY_SEPARATOR . 'location-submissions' . DIRECTORY_SEPARATOR . $name;
        if (is_file($path) && ! @unlink($path)) {
            throw new \RuntimeException('Không thể xóa ảnh công khai bị lỗi', 500);
        }
    }

    private function privatePath(string $name): string
    {
        if (! preg_match('/^[a-f0-9]{32}\.(jpg|jpeg|png|webp)$/', $name)) {
            throw new \RuntimeException('Tên ảnh đề xuất không hợp lệ', 422);
        }

        return $this->privateDirectory() . DIRECTORY_SEPARATOR . $name;
    }

    private function privateDirectory(): string
    {
        return rtrim(WRITEPATH, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'uploads'
            . DIRECTORY_SEPARATOR . 'location-submissions';
    }
}
