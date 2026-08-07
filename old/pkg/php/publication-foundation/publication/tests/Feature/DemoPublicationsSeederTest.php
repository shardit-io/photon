<?php

use Init\Publication\Actions\SyncPublicationTaxonomiesAction;
use Init\Publication\Database\Seeders\DemoPublicationsSeeder;
use Init\Publication\Enums\PublicationStatus;
use Init\Publication\Models\Publication;
use Init\Settings\Models\LocaleSetting;

it('seeds publication translations for every locale from settings, including inactive ones', function () {
    LocaleSetting::query()->delete();

    LocaleSetting::query()->create([
        'code' => 'ru',
        'label' => 'Russian',
        'status' => 'active',
        'is_default' => true,
        'sort_order' => 0,
    ]);

    LocaleSetting::query()->create([
        'code' => 'en',
        'label' => 'English',
        'status' => 'draft',
        'is_default' => false,
        'sort_order' => 1,
    ]);

    LocaleSetting::query()->create([
        'code' => 'kz',
        'label' => 'Kazakh',
        'status' => 'inactive',
        'is_default' => false,
        'sort_order' => 2,
    ]);

    app(SyncPublicationTaxonomiesAction::class)->handle();
    $this->seed(DemoPublicationsSeeder::class);

    $publication = Publication::query()
        ->where('entity_code', 'blog')
        ->where('slug', 'blog-1')
        ->firstOrFail();

    expect($publication->slug)->toBe('blog-1')
        ->and($publication->translate('ru')?->title)->toContain('обзор')
        ->and($publication->translate('en')?->title)->toContain('brief')
        ->and($publication->translate('kz')?->title)->toContain('материал')
        ->and($publication->status)->toBe(PublicationStatus::PUBLISHED)
        ->and($publication->categories()->count())->toBeGreaterThan(0)
        ->and($publication->tags()->count())->toBeGreaterThan(0)
        ->and($publication->translations()->pluck('locale')->sort()->values()->all())
        ->toBe(['en', 'kz', 'ru']);
});
