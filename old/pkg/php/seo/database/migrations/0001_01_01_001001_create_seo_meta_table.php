<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Init\Seo\Database\Concerns\HasSeoMetaColumns;

return new class extends Migration
{
    use HasSeoMetaColumns;

    public function up(): void
    {
        Schema::create('seo_meta', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuidMorphs('seoable');
            $table->string('locale', 8)->nullable();
            $table->foreignUuid('seo_meta_resource_template_id')->nullable()->index();
            $this->addSeoColumns($table);
            $table->timestamps();

            $table->unique(['seoable_type', 'seoable_id', 'locale'], 'seo_meta_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_meta');
    }
};
