<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Archive;

use Illuminate\Support\Facades\Storage;

final class FilesystemArchiveStorage implements ArchiveStorage
{
    /**
     * @param  array{
     *     disk?: string,
     *     prefix?: string,
     *     storage_class?: ?string
     * }  $config
     */
    public function __construct(
        private readonly array $config,
    ) {}

    public function writePartitionArchive(string $partitionKey, array $archive): string
    {
        $path = sprintf('%s/%s.json', $this->prefix(), str_replace('-', '/', $partitionKey));

        Storage::disk($this->disk())->put(
            $path,
            json_encode($archive, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            [
                'StorageClass' => $this->storageClass(),
            ],
        );

        return $path;
    }

    public function readPartitionArchive(string $path): array
    {
        $contents = Storage::disk($this->disk())->get($path);
        $decoded = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }

    public function readPartitionArchiveManifest(string $path): array
    {
        $stream = Storage::disk($this->disk())->readStream($path);

        if (! is_resource($stream)) {
            $archive = $this->readPartitionArchive($path);

            return is_array($archive['manifest'] ?? null) ? $archive['manifest'] : [];
        }

        try {
            return $this->decodeManifestFromStream($stream);
        } finally {
            fclose($stream);
        }
    }

    public function deletePartitionArchive(string $path): void
    {
        Storage::disk($this->disk())->delete($path);
    }

    public function exists(string $path): bool
    {
        return Storage::disk($this->disk())->exists($path);
    }

    private function disk(): string
    {
        return (string) ($this->config['disk'] ?? config('filesystems.default'));
    }

    private function prefix(): string
    {
        return trim((string) ($this->config['prefix'] ?? 'photon-events/monthly'), '/');
    }

    private function storageClass(): ?string
    {
        $value = trim((string) ($this->config['storage_class'] ?? ''));

        return $value === '' ? null : $value;
    }

    /**
     * @param  resource  $stream
     * @return array<string, mixed>
     */
    private function decodeManifestFromStream($stream): array
    {
        $recent = '';
        $lookingForManifestObject = false;
        $capturingManifest = false;
        $manifestJson = '';
        $braceDepth = 0;
        $insideString = false;
        $escaping = false;

        while (! feof($stream)) {
            $chunk = fread($stream, 8192);

            if (! is_string($chunk) || $chunk === '') {
                continue;
            }

            $length = strlen($chunk);

            for ($index = 0; $index < $length; $index++) {
                $char = $chunk[$index];

                if (! $capturingManifest) {
                    if (! $lookingForManifestObject) {
                        $recent .= $char;

                        if (strlen($recent) > 32) {
                            $recent = substr($recent, -32);
                        }

                        if (str_contains($recent, '"manifest"')) {
                            $lookingForManifestObject = true;
                            $recent = '';
                        }

                        continue;
                    }

                    if ($char !== '{') {
                        continue;
                    }

                    $capturingManifest = true;
                    $manifestJson = '{';
                    $braceDepth = 1;

                    continue;
                }

                $manifestJson .= $char;

                if ($insideString) {
                    if ($escaping) {
                        $escaping = false;

                        continue;
                    }

                    if ($char === '\\') {
                        $escaping = true;

                        continue;
                    }

                    if ($char === '"') {
                        $insideString = false;
                    }

                    continue;
                }

                if ($char === '"') {
                    $insideString = true;

                    continue;
                }

                if ($char === '{') {
                    $braceDepth++;

                    continue;
                }

                if ($char !== '}') {
                    continue;
                }

                $braceDepth--;

                if ($braceDepth !== 0) {
                    continue;
                }

                $decoded = json_decode($manifestJson, true, flags: JSON_THROW_ON_ERROR);

                return is_array($decoded) ? $decoded : [];
            }
        }

        return [];
    }
}
