<?php
declare(strict_types=1);

namespace GouveaTech\Media\Tests;

use GouveaTech\Media\ImageTransform;
use GouveaTech\Media\MediaLimits;
use GouveaTech\Media\MediaUploadService;
use GouveaTech\Storage\Exception\InvalidPathException;
use GouveaTech\Storage\Exception\UploadRejectedException;
use GouveaTech\Storage\Local\LocalStorage;
use GouveaTech\Storage\NamespacedStorage;
use GouveaTech\Storage\Upload\UploadPolicy;
use Nyholm\Psr7\UploadedFile;
use PHPUnit\Framework\TestCase;

final class MediaUploadServiceTest extends TestCase
{
    private string $root;
    private LocalStorage $storage;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-media-test-' . bin2hex(random_bytes(8));
        $this->storage = new LocalStorage($this->root, createRoot: true);
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->root)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $entry) {
            if (!$entry instanceof \SplFileInfo) {
                continue;
            }
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($this->root);
    }

    public function testStoresOnlyReencodedImageBytes(): void
    {
        $service = new MediaUploadService();
        $result = $service->storeImage(self::upload(self::png(12, 8), 'portrait.png'), $this->storage, 'tenant-42', new ImageTransform(8, 8));
        $saved = $this->storage->read($result->path, 20_971_520);

        self::assertStringStartsWith('tenant-42/', $result->path->value());
        self::assertSame('image/png', $result->mimeType);
        self::assertSame([8, 5], [$result->width, $result->height]);
        self::assertSame(hash('sha256', $saved), $result->sha256);
        self::assertSame('image/png', (new \finfo(FILEINFO_MIME_TYPE))->buffer($saved));
        self::assertSame('portrait.png', $result->clientFilename);
    }

    public function testRejectsSpoofedImageExtensionBeforePersistentStorage(): void
    {
        try {
            (new MediaUploadService())->storeImage(self::upload('<svg onload="alert(1)">', 'fake.png'), $this->storage);
            self::fail('The upload with a false PNG extension should be rejected.');
        } catch (UploadRejectedException $failure) {
            self::assertSame('type_not_allowed', $failure->reason->value);
        }
        self::assertSame([], $this->storage->list()->files);
    }

    public function testEnforcesUploadByteLimit(): void
    {
        $service = new MediaUploadService(new MediaLimits(maxInputBytes: 100));

        try {
            $service->storeImage(self::upload(self::png(20, 20), 'large.png'), $this->storage);
            self::fail('The oversized upload should be rejected.');
        } catch (UploadRejectedException $failure) {
            self::assertSame('too_large', $failure->reason->value);
        }
    }

    public function testCountsStreamBytesWhenTheClientDeclaresASmallerSize(): void
    {
        $service = new MediaUploadService(new MediaLimits(maxInputBytes: 100));

        try {
            $service->storeImage(self::upload(self::png(20, 20), 'large.png', 1), $this->storage);
            self::fail('The stream larger than its declared size should be rejected.');
        } catch (UploadRejectedException $failure) {
            self::assertSame('too_large', $failure->reason->value);
        }
        self::assertSame([], $this->storage->list()->files);
    }

    public function testRejectsTraversalInCallerDirectory(): void
    {
        $this->expectException(InvalidPathException::class);
        (new MediaUploadService())->storeImage(self::upload(self::png(2, 2), 'image.png'), $this->storage, '../outside');
    }

    public function testGenericFileUploadsUseTheStorageAllowList(): void
    {
        $policy = new UploadPolicy(['txt' => ['text/plain']], maxBytes: 1024);
        $stored = (new MediaUploadService())->storeFile(self::upload('plain text', 'notes.txt'), $this->storage, $policy, 'docs');

        self::assertStringStartsWith('docs/', $stored->path->value());
        self::assertSame('text/plain', $stored->mimeType);
        self::assertSame('plain text', $this->storage->read($stored->path));
    }

    public function testTenantNamespacesKeepImageUploadsSeparate(): void
    {
        $service = new MediaUploadService();
        $tenantA = new NamespacedStorage($this->storage, 'tenants/a');
        $tenantB = new NamespacedStorage($this->storage, 'tenants/b');
        $stored = $service->storeImage(self::upload(self::png(3, 3), 'same.png'), $tenantA);

        self::assertTrue($tenantA->exists($stored->path));
        self::assertFalse($tenantB->exists($stored->path));
        self::assertTrue($this->storage->exists('tenants/a/' . $stored->path->value()));
    }

    private static function upload(string $contents, string $filename, ?int $declaredSize = null): UploadedFile
    {
        $stream = fopen('php://temp', 'w+b');
        self::assertIsResource($stream);
        self::assertSame(strlen($contents), fwrite($stream, $contents));
        rewind($stream);

        return new UploadedFile($stream, $declaredSize ?? strlen($contents), UPLOAD_ERR_OK, $filename, 'application/octet-stream');
    }

    private static function png(int $width, int $height): string
    {
        if ($width < 1 || $height < 1) {
            throw new \InvalidArgumentException('Test image dimensions must be positive.');
        }
        $image = imagecreatetruecolor($width, $height);
        self::assertNotFalse($image);
        $color = imagecolorallocate($image, 50, 100, 150);
        self::assertNotFalse($color);
        imagefill($image, 0, 0, $color);
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        self::assertIsString($bytes);

        return $bytes;
    }
}
