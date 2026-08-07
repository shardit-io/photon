<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Init\Publication\Enums\PublicationStatus;
use Init\Publication\Models\Publication;
use Init\PublicationAi\Actions\CreatePublicationAiGenerationAction;

uses(RefreshDatabase::class);

it('resolves CreatePublicationAiGenerationAction from the container', function () {
    expect(app(CreatePublicationAiGenerationAction::class))->toBeInstanceOf(CreatePublicationAiGenerationAction::class);
});

it('captures a locale-specific source snapshot when creating a generation', function () {
    $publication = Publication::query()->create([
        'entity_code' => 'blog',
        'slug' => 'hello-world',
        'status' => PublicationStatus::DRAFT,
        'ru' => [
            'title' => 'Русский заголовок',
            'excerpt' => 'Русский анонс',
            'content' => [
                'type' => 'doc',
                'content' => [
                    [
                        'type' => 'paragraph',
                        'content' => [
                            ['type' => 'text', 'text' => 'Русский контент'],
                        ],
                    ],
                ],
            ],
        ],
        'en' => [
            'title' => 'English title',
            'excerpt' => 'English excerpt',
            'content' => [
                'type' => 'doc',
                'content' => [
                    [
                        'type' => 'paragraph',
                        'content' => [
                            ['type' => 'text', 'text' => 'English content'],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $generation = app(CreatePublicationAiGenerationAction::class)->handle($publication, [
        'locale' => 'en',
    ]);

    expect($generation->source_snapshot)
        ->toMatchArray([
            'requested_locale' => 'en',
            'resolved_locale' => 'en',
            'title' => 'English title',
            'excerpt' => 'English excerpt',
            'entity_code' => 'blog',
        ])
        ->and(data_get($generation->source_snapshot, 'content_text'))->toContain('English content');
});
