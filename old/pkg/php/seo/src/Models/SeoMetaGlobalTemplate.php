<?php

namespace Init\Seo\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Init\Seo\Enums\SeoArrayAction;
use Init\Seo\Enums\SeoMediaAction;
use Init\Seo\Enums\SeoValueAction;
use Init\Seo\Models\Concerns\HasSeoMediaCollections;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class SeoMetaGlobalTemplate extends Model implements HasMedia
{
    use HasUuids;
    use InteractsWithMedia;
    use HasSeoMediaCollections;

    protected $guarded = [];

    protected $casts = [
        'keywords' => 'array',
        'json_ld' => 'array',
        'title_action' => SeoValueAction::class,
        'description_action' => SeoValueAction::class,
        'canonical_url_action' => SeoValueAction::class,
        'robots_action' => SeoValueAction::class,
        'og_title_action' => SeoValueAction::class,
        'og_description_action' => SeoValueAction::class,
        'og_type_action' => SeoValueAction::class,
        'og_url_action' => SeoValueAction::class,
        'twitter_title_action' => SeoValueAction::class,
        'twitter_description_action' => SeoValueAction::class,
        'priority_action' => SeoValueAction::class,
        'keywords_action' => SeoArrayAction::class,
        'json_ld_action' => SeoArrayAction::class,
        'og_image_action' => SeoMediaAction::class,
        'twitter_image_action' => SeoMediaAction::class,
        'is_default' => 'bool',
    ];

    public function templatable(): MorphTo
    {
        return $this->morphTo();
    }

    public function resourceTemplates(): HasMany
    {
        return $this->hasMany(SeoMetaResourceTemplate::class, 'seo_meta_global_template_id');
    }

    public function registerMediaCollections(): void
    {
        $this->registerSeoMediaCollections();
    }
}
