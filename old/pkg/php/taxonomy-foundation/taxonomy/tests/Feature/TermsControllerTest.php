<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Init\Settings\Enums\LocaleStatus;
use Init\Settings\Models\LocaleSetting;
use Init\Taxonomy\Models\Taxonomy;

uses(RefreshDatabase::class);

it('rejects draft locales in the tree api', function () {
    Taxonomy::query()->create([
        'code' => 'topics',
        'ru' => [
            'name' => 'Темы',
            'description' => 'Русское описание',
        ],
    ]);

    LocaleSetting::query()->where('code', 'en')->firstOrFail()->update([
        'status' => LocaleStatus::DRAFT,
    ]);

    $response = $this->getJson('/api/taxonomies/v1/topics/terms/tree?locale=en');

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['locale']);
});
