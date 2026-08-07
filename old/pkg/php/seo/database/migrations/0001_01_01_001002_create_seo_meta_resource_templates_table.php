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
        Schema::create('seo_meta_resource_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('resource_type')->nullable()->index();
            $table->string('code')->nullable()->index();
            $table->string('name')->nullable();
            $table->foreignUuid('seo_meta_global_template_id')->nullable()->index();
            $table->boolean('is_default')->default(false);
            $this->addSeoColumns($table);
            $table->timestamps();
        });

        Schema::table('seo_meta', function (Blueprint $table): void {
            $table->foreign('seo_meta_resource_template_id', 'seo_meta_template_fk')
                ->references('id')
                ->on('seo_meta_resource_templates')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('seo_meta', function (Blueprint $table): void {
            $table->dropForeign('seo_meta_template_fk');
        });

        Schema::dropIfExists('seo_meta_resource_templates');
    }
};
