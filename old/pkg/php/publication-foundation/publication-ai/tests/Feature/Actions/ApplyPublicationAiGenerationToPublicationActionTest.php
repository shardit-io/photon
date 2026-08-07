<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Init\Publication\Enums\PublicationStatus;
use Init\Publication\Models\Publication;
use Init\PublicationAi\Actions\ApplyPublicationAiGenerationToPublicationAction;
use Init\PublicationAi\Enums\PublicationAiGenerationStatus;
use Init\PublicationAi\Models\PublicationAiGeneration;
use Init\PublicationAi\Models\PublicationAiGenerationSection;

uses(RefreshDatabase::class);

it('resolves ApplyPublicationAiGenerationToPublicationAction from the container', function () {
    expect(app(ApplyPublicationAiGenerationToPublicationAction::class))->toBeInstanceOf(ApplyPublicationAiGenerationToPublicationAction::class);
});

it('applies completed generation content into the generation locale without changing the slug', function () {
    $publication = Publication::query()->create([
        'entity_code' => 'blog',
        'slug' => 'one-slug',
        'status' => PublicationStatus::DRAFT,
        'ru' => [
            'title' => 'Русский заголовок',
            'excerpt' => 'Русский анонс',
            'content' => [
                'type' => 'doc',
                'content' => [],
            ],
        ],
    ]);

    $generation = PublicationAiGeneration::query()->create([
        'publication_id' => $publication->getKey(),
        'status' => PublicationAiGenerationStatus::COMPLETED,
        'outline_target' => 'openai:gpt-5.4-mini',
        'section_target' => 'openai:gpt-5.4-mini',
        'parameters' => [
            'locale' => 'en',
            'outline_target' => 'openai:gpt-5.4-mini',
            'section_target' => 'openai:gpt-5.4-mini',
        ],
        'outline' => [
            'title' => 'English generated title',
            'excerpt' => 'English generated excerpt',
        ],
    ]);

    PublicationAiGenerationSection::query()->create([
        'generation_id' => $generation->getKey(),
        'position' => 1,
        'title' => 'Overview',
        'summary' => 'Section summary',
        'body' => "First paragraph.\n\nSecond paragraph.",
    ]);

    app(ApplyPublicationAiGenerationToPublicationAction::class)->handle($generation);

    $publication->refresh();
    $translation = $publication->getTranslation('en', false);

    expect($publication->slug)->toBe('one-slug')
        ->and($translation)->not->toBeNull()
        ->and($translation?->title)->toBe('English generated title')
        ->and($translation?->excerpt)->toBe('English generated excerpt')
        ->and(data_get($translation?->content, 'content.0.type'))->toBe('heading')
        ->and(data_get($translation?->content, 'content.0.content.0.text'))->toBe('Overview');
});
