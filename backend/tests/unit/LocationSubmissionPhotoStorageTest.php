<?php

declare(strict_types=1);

use App\Libraries\LocationSubmissionPhotoStorage;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;

final class LocationSubmissionPhotoStorageTest extends CIUnitTestCase
{
    public function testProposalPhotoStaysPrivateUntilPublished(): void
    {
        $contents = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgYAAAAAMAASsJTYQAAAAASUVORK5CYII=');
        $tempPath = tempnam(sys_get_temp_dir(), 'location-photo-');
        file_put_contents($tempPath, $contents);

        $storage = new LocationSubmissionPhotoStorage();
        $key = null;
        $publishedUrl = null;

        try {
            $key = $storage->save($this->uploadedFile($tempPath, 'place.png', strlen($contents)));
            $privatePhoto = $storage->file($key);
            $this->assertStringContainsString('writable', $privatePhoto['path']);
            $this->assertSame('image/png', $privatePhoto['mime']);
            $this->assertFileDoesNotExist(rtrim(FCPATH, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'location-submissions' . DIRECTORY_SEPARATOR . $key);

            $publishedUrl = $storage->publish($key);
            $publishedPath = rtrim(FCPATH, DIRECTORY_SEPARATOR) . str_replace('/', DIRECTORY_SEPARATOR, $publishedUrl);
            $this->assertFileExists($publishedPath);
            $this->assertStringStartsWith('/uploads/location-submissions/', $publishedUrl);
        } finally {
            if ($key !== null) {
                $storage->delete($key);
            }
            if ($publishedUrl !== null) {
                $storage->deletePublished($publishedUrl);
            }
            if (is_file($tempPath)) {
                unlink($tempPath);
            }
        }
    }

    public function testProposalPhotoRejectsExtensionAndContentMismatch(): void
    {
        $contents = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgYAAAAAMAASsJTYQAAAAASUVORK5CYII=');
        $tempPath = tempnam(sys_get_temp_dir(), 'location-photo-');
        file_put_contents($tempPath, $contents);

        try {
            (new LocationSubmissionPhotoStorage())->save(
                $this->uploadedFile($tempPath, 'place.jpg', strlen($contents))
            );
            $this->fail('A mislabeled image should not be accepted');
        } catch (RuntimeException $exception) {
            $this->assertSame(422, $exception->getCode());
        } finally {
            if (is_file($tempPath)) {
                unlink($tempPath);
            }
        }
    }

    private function uploadedFile(string $path, string $name, int $size): UploadedFile
    {
        return new class($path, $name, null, $size, UPLOAD_ERR_OK) extends UploadedFile {
            public function isValid(): bool
            {
                return $this->getError() === UPLOAD_ERR_OK;
            }

            public function getMimeType(): string
            {
                return 'image/png';
            }

            public function move(string $targetPath, ?string $name = null, bool $overwrite = false): bool
            {
                $destination = rtrim($targetPath, '/\\') . DIRECTORY_SEPARATOR . ($name ?? basename($this->path));
                if (! @rename($this->path, $destination)) {
                    return false;
                }

                $this->path = $destination;
                $this->hasMoved = true;

                return true;
            }
        };
    }
}
