<?php

use Init\Settings\Support\SettingsPayload;

it('derives fallback locale items from nested translatable locale config', function (): void {
    config([
        'app.locale' => 'en',
        'app.fallback_locale' => 'es-mx',
        'translatable.locale_separator' => '-',
        'translatable.locales' => [
            'en',
            'es' => ['MX', 'CO'],
        ],
    ]);

    $items = SettingsPayload::defaults()['locales']['items'];

    expect(array_column($items, 'code'))->toBe(['es-mx', 'en', 'es', 'es-co'])
        ->and($items[0]['isDefault'])->toBeTrue()
        ->and($items[0]['status'])->toBe('active');
});
