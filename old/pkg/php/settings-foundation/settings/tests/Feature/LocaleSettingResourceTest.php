<?php

use Init\Settings\Filament\Resources\Locales\LocaleSettingResource;

it('exposes the locale settings resource', function () {
    expect(LocaleSettingResource::getModel())->toBe(\Init\Settings\Models\LocaleSetting::class);
});
