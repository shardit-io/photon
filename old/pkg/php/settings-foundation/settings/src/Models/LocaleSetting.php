<?php

namespace Init\Settings\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Init\Settings\Enums\LocaleStatus;
use Init\Settings\Support\LocaleDefinition;
use Init\Settings\Support\LocaleRegistry;

/**
 * @deprecated When ES settings are active, LocaleRegistry reads from SettingsView.payload.locales.
 *             Writes to this table become a runtime no-op. Manage locales through the SaveSettings
 *             command instead. This model remains for legacy migration scaffolding only.
 */
class LocaleSetting extends Model
{
    protected $table = 'settings_locales';

    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'code',
        'label',
        'status',
        'is_default',
        'sort_order',
    ];

    protected $casts = [
        'status' => LocaleStatus::class,
        'is_default' => 'boolean',
        'sort_order' => 'integer',
    ];

    public static function booted(): void
    {
        static::saving(static function (self $locale): void {
            $locale->code = Str::lower(str_replace('_', '-', trim((string) $locale->code)));
            $locale->label = trim((string) $locale->label);
            $locale->sort_order = (int) $locale->sort_order;
            $locale->status = $locale->is_default
                ? LocaleStatus::ACTIVE->value
                : ($locale->status instanceof LocaleStatus ? $locale->status->value : (string) $locale->status);

            if (! $locale->is_default && ! $locale->hasAnyDefaultLocaleExceptSelf()) {
                throw ValidationException::withMessages([
                    'is_default' => 'Должна быть хотя бы одна основная локаль.',
                ]);
            }
        });

        static::saved(static function (self $locale): void {
            if ($locale->is_default) {
                static::query()
                    ->whereKeyNot($locale->getKey())
                    ->where('is_default', true)
                    ->update([
                        'is_default' => false,
                        'updated_at' => now(),
                    ]);
            }

            app(LocaleRegistry::class)->flush();
            app(LocaleRegistry::class)->bootstrapApplicationState();
        });

        static::deleted(static function (self $locale): void {
            app(LocaleRegistry::class)->flush();
            app(LocaleRegistry::class)->bootstrapApplicationState();
        });

        static::deleting(static function (self $locale): void {
            if ($locale->is_default && ! $locale->hasAnyDefaultLocaleExceptSelf()) {
                throw ValidationException::withMessages([
                    'is_default' => 'Должна быть хотя бы одна основная локаль.',
                ]);
            }
        });
    }

    public function toDefinition(): LocaleDefinition
    {
        return LocaleDefinition::fromModel($this);
    }

    public function scopeEditable($query)
    {
        return $query->whereIn('status', [
            LocaleStatus::ACTIVE->value,
            LocaleStatus::DRAFT->value,
        ]);
    }

    public function scopePublic($query)
    {
        return $query->where('status', LocaleStatus::ACTIVE->value);
    }

    protected function hasAnyDefaultLocaleExceptSelf(): bool
    {
        $query = static::query()->where('is_default', true);

        if ($this->exists) {
            $query->whereKeyNot($this->getKey());
        }

        return $query->exists();
    }
}
