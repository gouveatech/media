<?php
declare(strict_types=1);

namespace GouveaTech\Media\Internal;

use GouveaTech\Storage\Capabilities;
use GouveaTech\Storage\Exception\StorageException;
use GouveaTech\Storage\Exception\UnsupportedOperationException;
use GouveaTech\Storage\FileMetadata;
use GouveaTech\Storage\ListOptions;
use GouveaTech\Storage\ListPage;
use GouveaTech\Storage\StorageInterface;
use GouveaTech\Storage\StoragePath;
use GouveaTech\Storage\WriteOptions;

/** Captures Storage's already-validated upload stream in bounded memory; no unprocessed image reaches persistent storage. */
final class UploadCaptureStorage implements StorageInterface
{
    private ?string $contents = null;
    private ?StoragePath $path = null;

    public function writeStream(StoragePath|string $path, $stream, ?WriteOptions $options = null): void
    {
        if ($this->contents !== null || !is_resource($stream)) {
            throw new StorageException('The validated upload stream cannot be captured.');
        }
        $safePath = StoragePath::from($path);
        $limit = $options?->maxBytes;
        $contents = '';
        while (!feof($stream)) {
            $chunk = fread($stream, 65_536);
            if ($chunk === false || ($chunk === '' && !feof($stream))) {
                throw new StorageException('The validated upload stream could not be read completely.');
            }
            if ($chunk === '') {
                break;
            }
            if ($limit !== null && strlen($contents) > $limit - strlen($chunk)) {
                throw new StorageException('The validated upload exceeds its configured size limit.');
            }
            $contents .= $chunk;
        }
        $this->contents = $contents;
        $this->path = $safePath;
    }

    public function capturedContents(): string
    {
        return $this->contents ?? throw new StorageException('No validated upload was captured.');
    }

    public function capturedPath(): StoragePath
    {
        return $this->path ?? throw new StorageException('No validated upload was captured.');
    }

    public function capabilities(): Capabilities
    {
        throw new UnsupportedOperationException('The upload capture only accepts one write stream.');
    }

    public function write(StoragePath|string $path, string $contents, ?WriteOptions $options = null): void
    {
        throw new UnsupportedOperationException('The upload capture only accepts one write stream.');
    }

    public function read(StoragePath|string $path, ?int $maxBytes = null): string
    {
        throw new UnsupportedOperationException('The upload capture is write-only.');
    }

    public function readStream(StoragePath|string $path)
    {
        throw new UnsupportedOperationException('The upload capture is write-only.');
    }

    public function exists(StoragePath|string $path): bool
    {
        throw new UnsupportedOperationException('The upload capture is write-only.');
    }

    public function delete(StoragePath|string $path): void
    {
        throw new UnsupportedOperationException('The upload capture is write-only.');
    }

    public function copy(StoragePath|string $source, StoragePath|string $destination, ?WriteOptions $options = null): void
    {
        throw new UnsupportedOperationException('The upload capture is write-only.');
    }

    public function move(StoragePath|string $source, StoragePath|string $destination, ?WriteOptions $options = null): void
    {
        throw new UnsupportedOperationException('The upload capture is write-only.');
    }

    public function list(StoragePath|string|null $prefix = null, ?ListOptions $options = null): ListPage
    {
        throw new UnsupportedOperationException('The upload capture is write-only.');
    }

    public function metadata(StoragePath|string $path): FileMetadata
    {
        throw new UnsupportedOperationException('The upload capture is write-only.');
    }

    public function size(StoragePath|string $path): int
    {
        throw new UnsupportedOperationException('The upload capture is write-only.');
    }

    public function mimeType(StoragePath|string $path): string
    {
        throw new UnsupportedOperationException('The upload capture is write-only.');
    }
}
