<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use League\Flysystem\Config;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use League\Flysystem\UnableToSetVisibility;
use League\MimeTypeDetection\FinfoMimeTypeDetector;

/**
 * Keeps uploads in the stored_files table. Vercel throws away every file a request
 * writes, so there the database is the one place a photo survives.
 */
class DatabaseFiles implements FilesystemAdapter
{
    public function __construct(private ?string $connection = null) {}

    private function rows(): Builder
    {
        return DB::connection($this->connection)->table('stored_files');
    }

    private function row(string $path): Builder
    {
        return $this->rows()->where('path', $path);
    }

    /** Files inside a folder. The folder name is compared as text, so % and _ in it mean nothing special. */
    private function inside(string $folder): Builder
    {
        $folder = trim($folder, '/');

        return $folder === '' ? $this->rows()
            : $this->rows()->whereRaw('substr(path, 1, ?) = ?', [mb_strlen($folder) + 1, $folder.'/']);
    }

    public function fileExists(string $path): bool
    {
        return $this->row($path)->exists();
    }

    public function directoryExists(string $path): bool
    {
        return $this->inside($path)->exists();
    }

    public function write(string $path, string $contents, Config $config): void
    {
        $this->rows()->updateOrInsert(['path' => $path], [
            'mime' => (new FinfoMimeTypeDetector)->detectMimeType($path, $contents) ?? 'application/octet-stream',
            'size' => strlen($contents),
            'contents' => $contents,
            'created_at' => now(),
        ]);
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        $this->write($path, stream_get_contents($contents), $config);
    }

    public function read(string $path): string
    {
        return $this->row($path)->value('contents') ?? throw UnableToReadFile::fromLocation($path, 'no such file');
    }

    public function readStream(string $path)
    {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $this->read($path));
        rewind($stream);

        return $stream;
    }

    public function delete(string $path): void
    {
        $this->row($path)->delete();
    }

    public function deleteDirectory(string $path): void
    {
        $this->inside($path)->delete();
    }

    /** Folders exist only as part of a file's path. */
    public function createDirectory(string $path, Config $config): void {}

    public function setVisibility(string $path, string $visibility): void
    {
        throw UnableToSetVisibility::atLocation($path, 'the disk decides who may read its files');
    }

    public function visibility(string $path): FileAttributes
    {
        return $this->attributes($path);
    }

    public function mimeType(string $path): FileAttributes
    {
        return $this->attributes($path);
    }

    public function lastModified(string $path): FileAttributes
    {
        return $this->attributes($path);
    }

    public function fileSize(string $path): FileAttributes
    {
        return $this->attributes($path);
    }

    private function attributes(string $path): FileAttributes
    {
        $row = $this->row($path)->first(['path', 'mime', 'size', 'created_at'])
            ?? throw UnableToRetrieveMetadata::create($path, 'file', 'no such file');

        return $this->describe($row);
    }

    private function describe(object $row): FileAttributes
    {
        return new FileAttributes($row->path, (int) $row->size, 'public',
            Carbon::parse($row->created_at)->getTimestamp(), $row->mime);
    }

    public function listContents(string $path, bool $deep): iterable
    {
        $start = ($path = trim($path, '/')) === '' ? 0 : strlen($path) + 1;
        $folders = [];
        foreach ($this->inside($path)->orderBy('path')->get(['path', 'mime', 'size', 'created_at']) as $row) {
            $parts = explode('/', substr($row->path, $start));
            array_pop($parts);
            $folder = rtrim(substr($row->path, 0, $start), '/');
            foreach ($deep ? $parts : array_slice($parts, 0, 1) as $part) {
                $folder = ltrim("$folder/$part", '/');
                if (! isset($folders[$folder])) {
                    $folders[$folder] = true;
                    yield new DirectoryAttributes($folder);
                }
            }
            if ($deep || ! $parts) {
                yield $this->describe($row);
            }
        }
    }

    public function move(string $source, string $destination, Config $config): void
    {
        if ($source !== $destination) {
            $this->copy($source, $destination, $config);
            $this->delete($source);
        }
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        $this->write($destination, $this->read($source), $config);
    }
}
