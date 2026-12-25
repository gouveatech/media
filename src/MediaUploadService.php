<?php
declare(strict_types=1);

namespace GouveaTech\Media;

use GouveaTech\Media\Exception\MediaStorageException;
use GouveaTech\Media\Internal\UploadCaptureStorage;
use GouveaTech\Storage\StorageInterface;
use GouveaTech\Storage\StoragePath;
use GouveaTech\Storage\Upload\StoredUpload;
use GouveaTech\Storage\Upload\UploadHandler;
use GouveaTech\Storage\Upload\UploadPolicy;
use GouveaTech\Storage\Upload\UploadScannerInterface;
use GouveaTech\Storage\WriteOptions;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;

/** Uses Storage's byte-based upload validation and writes only re-encoded images to persistent storage. */
final class MediaUploadService
{
    private readonly MediaLimits $limits;
    private readonly ImageProcessor $images;

    public function __construct(?MediaLimits $limits = null, ?ImageProcessor $images = null)
    {
        $this->limits = $limits ?? new MediaLimits();
        $this->images = $images ?? new ImageProcessor($this->limits);
    }

    /** Store a non-image upload using the caller's explicit Storage allow-list. */
    public function storeFile(
        UploadedFileInterface $file,
        StorageInterface $storage,
        UploadPolicy $policy,
        StoragePath|string $directory = '',
    ): StoredUpload {
        return (new UploadHandler($policy))->handle($file, $storage, $directory);
    }

    /** Validate, decode, strip metadata, optionally transform, then store an image. */
    public function storeImage(
        UploadedFileInterface $file,
        StorageInterface $storage,
        StoragePath|string $directory = '',
        ?ImageTransform $transform = null,
        ?UploadScannerInterface $scanner = null,
    ): StoredMedia {
        $capture = new UploadCaptureStorage();
        $policy = new UploadPolicy(
            ['jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'], 'webp' => ['image/webp']],
            maxBytes: $this->limits->maxInputBytes,
            scanner: $scanner,
        );
        $upload = (new UploadHandler($policy))->handle($file, $capture, $directory);
        $processed = $this->images->process($capture->capturedContents(), $transform);
        $parent = StoragePath::prefix($directory instanceof StoragePath ? $directory->value() : $directory);
        $destination = $parent->join(StoragePath::of(bin2hex(random_bytes(16)) . '.' . $processed->extension));

        try {
            $storage->write(
                $destination,
                $processed->bytes,
                new WriteOptions(overwrite: false, mimeType: $processed->mimeType, maxBytes: $this->limits->maxOutputBytes),
            );
        } catch (Throwable $failure) {
            // A failed write attempt does not prove that this operation owns the object at the destination: it
            // may belong to a concurrent writer (FileAlreadyExistsException) or to nobody. It is never deleted.
            if (!self::failedWritesLeaveNoObject($storage)) {
                throw new MediaStorageException(
                    'Image storage failed on a storage without atomic writes; any partial object at '
                    . $destination->value() . ' was left in place because its ownership cannot be proven.',
                    0,
                    $failure,
                );
            }
            throw $failure;
        }

        return new StoredMedia(
            $destination,
            strlen($processed->bytes),
            $processed->mimeType,
            $processed->extension,
            $processed->width,
            $processed->height,
            $processed->sha256,
            $upload->clientFilename,
        );
    }

    private static function failedWritesLeaveNoObject(StorageInterface $storage): bool
    {
        try {
            return $storage->capabilities()->atomicWrites;
        } catch (Throwable) {
            return false;
        }
    }
}
