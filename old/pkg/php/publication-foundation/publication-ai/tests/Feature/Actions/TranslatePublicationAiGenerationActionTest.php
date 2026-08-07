<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Init\Publication\Enums\PublicationStatus;
use Init\Publication\Models\Publication;
use Init\PublicationAi\Actions\TranslatePublicationAiGenerationAction;
use Init\PublicationAi\Data\PublicationAiTranslatedPublicationData;
use Init\PublicationAi\Support\PublicationAiTranslator;

uses(RefreshDatabase::class);

it('translates publication content into target locales without changing the slug', function () {
    config()->set('translatable.locales', ['ru', 'en', 'kk']);

    $publication = Publication::query()->create([
        'entity_code' => 'blog',
        'slug' => 'canonical-slug',
        'status' => PublicationStatus::PUBLISHED,
        'ru' => [
            'title' => 'Русский заголовок',
            'excerpt' => 'Русский анонс',
            'content' => [
                'type' => 'doc',
                'content' => [
                    [
                        'type' => 'heading',
                        'attrs' => ['level' => 2],
                        'content' => [
                            ['type' => 'text', 'text' => 'Введение'],
                        ],
                    ],
                    [
                        'type' => 'paragraph',
                        'content' => [
                            ['type' => 'text', 'text' => 'Русский контент'],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $translator = Mockery::mock(PublicationAiTranslator::class);
    $translator->shouldReceive('translate')
        ->once()
        ->withArgs(function (array $source, string $sourceLocale, string $targetLocale): bool {
            return $sourceLocale === 'ru'
                && $targetLocale === 'en'
                && $source['title'] === 'Русский заголовок';
        })
        ->andReturn(PublicationAiTranslatedPublicationData::fromArray([
            'title' => 'English title',
            'excerpt' => 'English excerpt',
            'sections' => [
                [
                    'title' => 'Introduction',
                    'body' => 'English content',
                ],
            ],
        ]));

    app()->instance(PublicationAiTranslator::class, $translator);

    $translatedLocales = app(TranslatePublicationAiGenerationAction::class)->handle(
        publication: $publication,
        sourceLocale: 'ru',
        targetLocales: ['en'],
        generation: null,
        targetKey: 'openai:gpt-5.4-mini',
    );

    $publication->refresh();
    $translation = $publication->getTranslation('en', false);

    expect($translatedLocales)->toBe(['en'])
        ->and($publication->slug)->toBe('canonical-slug')
        ->and($translation)->not->toBeNull()
        ->and($translation?->title)->toBe('English title')
        ->and($translation?->excerpt)->toBe('English excerpt')
        ->and(data_get($translation?->content, 'content.0.content.0.text'))->toBe('Introduction');
});

it('rejects locales that are not editable', function () {
    config()->set('translatable.locales', ['ru', 'en']);

    $publication = Publication::query()->create([
        'entity_code' => 'blog',
        'slug' => 'canonical-slug',
        'status' => PublicationStatus::PUBLISHED,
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
    ]);

    app()->instance(PublicationAiTranslator::class, Mockery::mock(PublicationAiTranslator::class));

    expect(fn () => app(TranslatePublicationAiGenerationAction::class)->handle(
        publication: $publication,
        sourceLocale: 'ru',
        targetLocales: ['kk'],
        generation: null,
        targetKey: 'openai:gpt-5.4-mini',
    ))->toThrow(RuntimeException::class, 'Inactive locales cannot be translated');
});
