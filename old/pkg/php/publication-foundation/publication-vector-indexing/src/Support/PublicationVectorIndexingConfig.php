<?php

namespace Init\PublicationVectorIndexing\Support;

class PublicationVectorIndexingConfig
{
    public function publicationsCollection(): string
    {
        return (string) config(
            'publication-vector-indexing.collections.publications',
            'publications',
        );
    }

    public function excerptClip(): int
    {
        return max(0, (int) config('publication-vector-indexing.text.excerpt_clip', 500));
    }

    public function contentClip(): int
    {
        return max(0, (int) config('publication-vector-indexing.text.content_clip', 4000));
    }
}
