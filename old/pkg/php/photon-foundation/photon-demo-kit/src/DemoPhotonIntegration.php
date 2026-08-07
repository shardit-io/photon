<?php

namespace Init\Photon\DemoKit;

use Init\Photon\Contracts\PhotonIntegration;

class DemoPhotonIntegration implements PhotonIntegration
{
    public function module(): string
    {
        return 'marketing-demo';
    }

    public function label(): string
    {
        return 'Marketing Demo Kit';
    }

    public function blocks(): array
    {
        return [
            [
                'type' => 'hero-spotlight',
                'label' => 'Hero Spotlight',
                'category' => 'Hero',
                'description' => 'Premium split hero with image spotlight.',
            ],
            [
                'type' => 'proof-strip',
                'label' => 'Proof Strip',
                'category' => 'Evidence',
                'description' => 'Compact social proof and metrics ribbon.',
            ],
            [
                'type' => 'feature-grid',
                'label' => 'Feature Grid',
                'category' => 'System',
                'description' => 'Feature matrix for builder capabilities.',
            ],
            [
                'type' => 'media-frame',
                'label' => 'Media Frame',
                'category' => 'Media',
                'description' => 'Sticky-friendly visual rail block with image and caption.',
            ],
            [
                'type' => 'media-gallery',
                'label' => 'Media Gallery',
                'category' => 'Media',
                'description' => 'Uploadable gallery block for editorial grids and proof sections.',
            ],
            [
                'type' => 'rich-text',
                'label' => 'Rich Text',
                'category' => 'Content',
                'description' => 'Pure rich text section with headings, paragraphs, lists and quotes.',
            ],
            [
                'type' => 'publication-spotlight',
                'label' => 'Publication Spotlight',
                'category' => 'Content',
                'description' => 'Domain-style editorial content block.',
            ],
            [
                'type' => 'command-center-cta',
                'label' => 'Command Center CTA',
                'category' => 'Conversion',
                'description' => 'Closing conversion block for the framework narrative.',
            ],
        ];
    }
}
