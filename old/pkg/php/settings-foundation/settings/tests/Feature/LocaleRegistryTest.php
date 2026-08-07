<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Init\Settings\Enums\LocaleStatus;
use Init\Settings\Models\LocaleSetting;
use Init\Settings\Support\LocaleRegistry;
use Init\Settings\Support\TranslatableLocales;

beforeEach(function (): void {
    Schema::dropIfExists('settings_locales');

    Schema::create('settings_locales', function (Blueprint $table): void {
        $table->string('code')->primary();
        $table->string('label');
        $table->string('status');
        $table->boolean('is_default')->default(false);
        $table->unsignedInteger('sort_order')->default(0);
        $table->timestamps();
    });

    LocaleSetting::query()->insert([
        [
            'code' => 'ru',
            'label' => 'Russian',
            'status' => LocaleStatus::ACTIVE->value,
            'is_default' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'code' => 'en',
            'label' => 'English',
            'status' => LocaleStatus::ACTIVE->value,
            'is_default' => false,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'code' => 'kk',
            'label' => 'Kazakh',
            'status' => LocaleStatus::ACTIVE->value,
            'is_default' => false,
            'sort_order' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);
});

it('bootstraps locale projections from the shared registry', function () {
    LocaleSetting::query()->where('code', 'en')->firstOrFail()->update([
        'label' => 'English',
        'status' => LocaleStatus::DRAFT,
        'is_default' => false,
        'sort_order' => 1,
    ]);

    LocaleSetting::query()->where('code', 'kk')->firstOrFail()->update([
        'label' => 'Kazakh',
        'status' => LocaleStatus::INACTIVE,
        'is_default' => false,
        'sort_order' => 2,
    ]);

    $registry = app(LocaleRegistry::class);

    expect($registry->editableCodes())->toBe(['ru', 'en'])
        ->and($registry->publicCodes())->toBe(['ru'])
        ->and($registry->default()['code'])->toBe('ru')
        ->and(TranslatableLocales::editable())->toBe(['ru', 'en'])
        ->and(TranslatableLocales::publicLocales())->toBe(['ru']);
});

it('forces the default locale to remain active', function () {
    $default = LocaleSetting::query()->where('code', 'ru')->firstOrFail();

    $default->update([
        'status' => LocaleStatus::DRAFT,
        'is_default' => true,
    ]);

    expect($default->fresh()->status)->toBe(LocaleStatus::ACTIVE);
});

it('replaces locales and bootstraps application config', function () {
    $registry = app(LocaleRegistry::class);

    $registry->replace([
        [
            'code' => 'kk',
            'label' => 'Kazakh',
            'status' => LocaleRegistry::STATUS_DRAFT,
            'isDefault' => true,
            'sortOrder' => 10,
        ],
        [
            'code' => 'ru',
            'label' => 'Russian',
            'status' => LocaleRegistry::STATUS_ACTIVE,
            'isDefault' => false,
            'sortOrder' => 20,
        ],
    ]);

    expect(LocaleSetting::query()->count())->toBe(2);
    expect(config('app.locale'))->toBe('ru');
    expect(config('app.fallback_locale'))->toBe('kk');
    expect(config('translatable.locales'))->toBe(['kk', 'ru']);
});

it('preserves the current editable locale while refreshing locale projections', function () {
    $registry = app(LocaleRegistry::class);

    config([
        'app.locale' => 'en',
        'app.fallback_locale' => 'ru',
    ]);

    $registry->bootstrapApplicationLocales();

    expect(config('app.locale'))->toBe('en')
        ->and(config('app.fallback_locale'))->toBe('ru')
        ->and(config('translatable.locales'))->toBe(['ru', 'en', 'kk']);
});

it('flattens nested translatable locale config when locale storage is unavailable', function () {
    Schema::dropIfExists('settings_locales');

    config([
        'app.locale' => 'en',
        'app.fallback_locale' => 'es-mx',
        'translatable.locale_separator' => '-',
        'translatable.locales' => [
            'en',
            'es' => ['MX', 'CO'],
        ],
    ]);

    $definitions = app(LocaleRegistry::class)->all();

    expect(array_column($definitions, 'code'))->toBe(['es-mx', 'en', 'es', 'es-co'])
        ->and(config('translatable.locales'))->toBe(['es-mx', 'en', 'es', 'es-co']);
});
