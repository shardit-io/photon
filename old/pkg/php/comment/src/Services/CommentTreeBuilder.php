<?php

namespace Init\Comment\Services;

use Illuminate\Support\Collection;
use Init\Comment\Models\Comment;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class CommentTreeBuilder
{
    private const ROOT_GROUP = '__root__';

    /**
     * @param  Collection<int, Comment>  $comments
     * @return array<int, array<string, mixed>>
     */
    public function build(Collection $comments): array
    {
        $grouped = $comments->groupBy(
            fn (Comment $comment): string => $comment->parent_id ?? self::ROOT_GROUP,
        );

        return $this->branch($grouped, self::ROOT_GROUP);
    }

    /**
     * @param  Collection<int|string, Collection<int, Comment>>  $grouped
     * @return array<int, array<string, mixed>>
     */
    private function branch(Collection $grouped, string $parentId): array
    {
        return $grouped->get($parentId, collect())
            ->sortBy('created_at')
            ->values()
            ->map(function (Comment $comment) use ($grouped): array {
                return [
                    'id' => (string) $comment->getKey(),
                    'parent_id' => $comment->parent_id,
                    'author_name' => $comment->author_name,
                    'rating' => $comment->rating,
                    'content' => $comment->content,
                    'status' => $comment->status?->value ?? $comment->getRawOriginal('status'),
                    'published_at' => $comment->published_at,
                    'created_at' => $comment->created_at,
                    'images' => $comment->getMedia('images')
                        ->map(fn (Media $media): string => $media->getUrl())
                        ->values()
                        ->all(),
                    'replies' => $this->branch($grouped, (string) $comment->getKey()),
                ];
            })
            ->all();
    }
}
