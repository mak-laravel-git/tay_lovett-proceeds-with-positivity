<?php

namespace App\Services\Mail\Data;

use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * A file that travels with an email. Only the disk and path are queued, never the file bytes, so a large
 * attachment does not bloat the queue. The file is read again when the email is actually sent.
 */
final readonly class Attachment
{
    public function __construct(
        public string $disk,
        public string $path,
        public ?string $filename = null,
    ) {}

    public static function fromStorage(string $disk, string $path, ?string $filename = null): self
    {
        return new self($disk, $path, $filename);
    }

    public function name(): string
    {
        $name = $this->filename ?? basename($this->path);

        // The name ends up in a multipart header: no path parts and no line breaks.
        return preg_replace('/[\r\n"\\\\\/]+/', '_', $name) ?: 'attachment';
    }

    /**
     * Size in bytes. Throws when the file does not exist, so a bad attachment is rejected before anything is queued.
     */
    public function size(): int
    {
        $disk = Storage::disk($this->disk);

        if (! $disk->exists($this->path)) {
            throw new InvalidArgumentException("Attachment [{$this->path}] does not exist on disk [{$this->disk}].");
        }

        return (int) $disk->size($this->path);
    }

    /**
     * The shape the Mailgun SDK expects: a real path for the local disk, otherwise the content itself.
     *
     * @return array{filePath?: string, fileContent?: string, filename: string}
     */
    public function forMailgun(): array
    {
        $disk = Storage::disk($this->disk);

        // The file may have been removed while the email waited in the queue.
        if (! $disk->exists($this->path)) {
            throw new InvalidArgumentException("Attachment [{$this->path}] does not exist on disk [{$this->disk}].");
        }

        if (config("filesystems.disks.{$this->disk}.driver") === 'local') {
            return ['filePath' => $disk->path($this->path), 'filename' => $this->name()];
        }

        return ['fileContent' => (string) $disk->get($this->path), 'filename' => $this->name()];
    }
}
