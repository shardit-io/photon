<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Support;

final class DocumentBodyCodec
{
    /**
     * @param  array<int, array<string, mixed>>  $blocks
     */
    public function encodeBlocks(array $blocks): string
    {
        return json_encode(
            ['blocks' => array_values($blocks)],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function decodeBlocks(?string $yjsUpdateBlob): array
    {
        if (! is_string($yjsUpdateBlob) || trim($yjsUpdateBlob) === '') {
            return [];
        }

        $decoded = json_decode($yjsUpdateBlob, true);

        if (is_array($decoded) && is_array($decoded['blocks'] ?? null)) {
            return array_values(array_filter(
                $decoded['blocks'],
                static fn (mixed $block): bool => is_array($block),
            ));
        }

        if (is_array($decoded) && array_is_list($decoded)) {
            return array_values(array_filter(
                $decoded,
                static fn (mixed $block): bool => is_array($block),
            ));
        }

        return [];
    }

    public function supportsEncodedBlocks(string $yjsUpdateBlob): bool
    {
        if (trim($yjsUpdateBlob) === '') {
            return false;
        }

        $decoded = json_decode($yjsUpdateBlob, true);

        if (is_array($decoded) && is_array($decoded['blocks'] ?? null)) {
            return true;
        }

        return is_array($decoded) && array_is_list($decoded);
    }

    /**
     * @param  array<int, array<string, mixed>>  $left
     * @param  array<int, array<string, mixed>>  $right
     */
    public function blocksEqual(array $left, array $right): bool
    {
        return $this->encodeBlocks($left) === $this->encodeBlocks($right);
    }
}
