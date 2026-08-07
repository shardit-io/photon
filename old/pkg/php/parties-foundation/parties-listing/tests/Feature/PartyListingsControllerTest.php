<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Init\Settings\Enums\LocaleStatus;
use Init\Settings\Models\LocaleSetting;

uses(RefreshDatabase::class);

it('rejects draft locales in the public listings api', function () {
    LocaleSetting::query()->where('code', 'en')->firstOrFail()->update([
        'status' => LocaleStatus::DRAFT,
    ]);

    $response = $this->getJson('/api/party-listings/v1?locale=en');

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['locale']);
});
