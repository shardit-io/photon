<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Init\Settings\Enums\LocaleStatus;
use Init\Settings\Models\LocaleSetting;
use Init\Parties\Listing\Support\TranslatableLocales;

uses(RefreshDatabase::class);

it('exposes editable and public locale projections', function () {
    LocaleSetting::query()->delete();

    LocaleSetting::query()->create([
        'code' => 'ru',
        'label' => 'Русский',
        'status' => LocaleStatus::ACTIVE,
        'is_default' => true,
        'sort_order' => 0,
    ]);

    LocaleSetting::query()->create([
        'code' => 'en',
        'label' => 'English',
        'status' => LocaleStatus::DRAFT,
        'is_default' => false,
        'sort_order' => 1,
    ]);

    LocaleSetting::query()->create([
        'code' => 'kk',
        'label' => 'Kazakh',
        'status' => LocaleStatus::INACTIVE,
        'is_default' => false,
        'sort_order' => 2,
    ]);

    expect(TranslatableLocales::editable())->toBe(['ru', 'en'])
        ->and(TranslatableLocales::publicLocales())->toBe(['ru'])
        ->and(TranslatableLocales::primary())->toBe('ru');
});
