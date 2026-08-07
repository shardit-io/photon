<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Crdt;

final class YDocSnapshotter
{
    private const FORMAT = 'photon-yjs-snapshot';

    /**
     * @param  array<int, array<string, mixed>>  $blocks
     */
    public function encodeBlocks(array $blocks): string
    {
        $order = [];
        $encodedBlocks = [];

        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }

            $id = trim((string) ($block['id'] ?? ''));

            if ($id === '') {
                continue;
            }

            $normalized = $block;
            $normalized['id'] = $id;
            $order[] = $id;
            $encodedBlocks[$id] = $normalized;
        }

        return json_encode([
            'format' => self::FORMAT,
            'version' => 1,
            'root' => [
                'order' => array_values($order),
                'blocks' => (object) $encodedBlocks,
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function decodeBlocks(?string $snapshotContents): array
    {
        if (! is_string($snapshotContents) || trim($snapshotContents) === '') {
            return [];
        }

        $decoded = json_decode($snapshotContents, true, flags: JSON_THROW_ON_ERROR);

        if (! is_array($decoded)) {
            throw new \InvalidArgumentException('Document body snapshot must decode to an object.');
        }

        $root = is_array($decoded['root'] ?? null) ? $decoded['root'] : null;
        $blocks = is_array($root['blocks'] ?? null) ? $root['blocks'] : null;

        if ($root === null || $blocks === null) {
            throw new \InvalidArgumentException('Document body snapshot is missing the CRDT root blocks map.');
        }

        $order = is_array($root['order'] ?? null)
            ? array_values(array_filter(
                $root['order'],
                static fn (mixed $value): bool => is_string($value) && trim($value) !== '',
            ))
            : [];

        if ($order === []) {
            $order = array_values(array_filter(
                array_keys($blocks),
                static fn (mixed $value): bool => is_string($value) && trim($value) !== '',
            ));
        }

        $resolved = [];
        $seen = [];

        foreach ($order as $blockId) {
            $block = $blocks[$blockId] ?? null;

            if (! is_array($block)) {
                continue;
            }

            $block['id'] = (string) ($block['id'] ?? $blockId);
            $resolved[] = $block;
            $seen[$blockId] = true;
        }

        foreach ($blocks as $blockId => $block) {
            if (isset($seen[$blockId]) || ! is_array($block)) {
                continue;
            }

            $block['id'] = (string) ($block['id'] ?? $blockId);
            $resolved[] = $block;
        }

        return array_values($resolved);
    }
}
