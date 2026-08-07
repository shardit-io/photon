<?php

namespace Init\Seo\Database\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Init\Seo\Enums\SeoArrayAction;
use Init\Seo\Enums\SeoMediaAction;
use Init\Seo\Enums\SeoValueAction;

trait HasSeoMetaColumns
{
    protected function addSeoColumns(Blueprint $table): void
    {
        foreach ($this->textualSeoColumns() as $column) {
            $table->text($column)->nullable();
            $table->string("{$column}_action")->default(SeoValueAction::Embedded->value);
        }

        $table->string('description_max_length')->nullable()->after('description');
        $table->json('keywords')->nullable();
        $table->string('keywords_action')->default(SeoArrayAction::Add->value);
        $table->json('json_ld')->nullable();
        $table->string('json_ld_action')->default(SeoArrayAction::Add->value);
        $table->string('og_image_action')->default(SeoMediaAction::ResourceOrEmbedded->value);
        $table->string('twitter_image_action')->default(SeoMediaAction::ResourceOrEmbedded->value);
    }

    /**
     * @return array<int, string>
     */
    protected function textualSeoColumns(): array
    {
        return [
            'title',
            'description',
            'canonical_url',
            'robots',
            'og_title',
            'og_description',
            'og_type',
            'og_url',
            'twitter_title',
            'twitter_description',
            'priority',
        ];
    }
}
