<?php

namespace Init\Seo\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Init\Seo\Traits\HasSeoMeta;

class SeoPage extends Model
{
    use HasUuids;
    use HasSeoMeta;

    protected $table = 'seo_pages';

    protected $fillable = [
        'path',
        'include_in_sitemap',
    ];

    protected $casts = [
        'include_in_sitemap' => 'bool',
    ];
}
