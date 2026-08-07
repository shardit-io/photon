<?php

namespace Init\PublicationPhoton;

use Init\Photon\Contracts\PhotonIntegration;

class PublicationPhotonIntegration implements PhotonIntegration
{
    public function module(): string
    {
        return 'publication-photon';
    }

    public function label(): string
    {
        return 'Publication Photon';
    }

    public function blocks(): array
    {
        return [
            [
                'type' => 'publication-archive-feed',
                'label' => 'Publication Archive Feed',
                'category' => 'Publication',
                'description' => 'Archive grid with entity-bound publication cards and template-owned intro copy.',
            ],
            [
                'type' => 'publication-article-shell',
                'label' => 'Publication Article Shell',
                'category' => 'Publication',
                'description' => 'Single publication surface where content edits write back to the current record.',
            ],
        ];
    }
}
