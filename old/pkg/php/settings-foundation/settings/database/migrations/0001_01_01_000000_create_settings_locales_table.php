<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Settings\Enums\LocaleStatus;
use Init\Settings\Support\ConfiguredLocaleCodes;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings_locales', function (Blueprint $table): void {
            $table->string('code', 64)->primary();
            $table->string('label');
            $table->string('status', 16)->index();
            $table->boolean('is_default')->default(false)->index();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->timestamps();
        });

        DB::table('settings_locales')->insert($this->seedRows());
        $this->flushLocaleCache();
    }

    public function down(): void
    {
        Schema::dropIfExists('settings_locales');
        $this->flushLocaleCache();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function seedRows(): array
    {
        $defaultLocale = $this->defaultLocale();
        $locales = $this->configuredLocales();

        if (! in_array($defaultLocale, $locales, true)) {
            array_unshift($locales, $defaultLocale);
        }

        $locales = array_values(array_unique($locales));

        return array_map(
            static function (string $locale, int $index) use ($defaultLocale): array {
                return [
                    'code' => $locale,
                    'label' => Str::upper($locale),
                    'status' => LocaleStatus::ACTIVE->value,
                    'is_default' => $locale === $defaultLocale,
                    'sort_order' => $index,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            },
            $locales,
            array_keys($locales),
        );
    }

    /**
     * @return array<int, string>
     */
    protected function configuredLocales(): array
    {
        $separator = (string) config('translatable.locale_separator', '-');
        $raw = env('TRANSLATABLE_LOCALES');

        if (is_string($raw) && trim($raw) !== '') {
            return ConfiguredLocaleCodes::from($raw, $separator);
        }

        $locales = [];
        $configured = (array) config('translatable.locales', []);

        foreach ($configured as $key => $value) {
            if (is_int($key) && is_string($value)) {
                $locales[] = $this->normalizeLocale($value);
                continue;
            }

            if (is_string($key) && is_array($value)) {
                $locales[] = $this->normalizeLocale($key);

                foreach ($value as $country) {
                    $locales[] = $this->normalizeLocale($key . $separator . $country);
                }
            }
        }

        $locales[] = $this->normalizeLocale($this->defaultLocale());

        return array_values(array_unique(array_filter($locales)));
    }

    protected function defaultLocale(): string
    {
        return $this->normalizeLocale((string) config('app.locale', config('app.fallback_locale', 'en')));
    }

    protected function normalizeLocale(string $locale): string
    {
        return Str::lower(str_replace('_', '-', trim($locale)));
    }

    protected function flushLocaleCache(): void
    {
        $cacheKey = (string) config('settings.cache_key', 'settings.locales');
        $cacheStore = config('settings.cache_store');

        if (is_string($cacheStore) && trim($cacheStore) !== '') {
            Cache::store($cacheStore)->forget($cacheKey);

            return;
        }

        Cache::forget($cacheKey);
    }
};
