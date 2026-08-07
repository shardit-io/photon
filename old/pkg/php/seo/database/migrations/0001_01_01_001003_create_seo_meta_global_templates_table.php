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
        Schema::create('seo_meta_global_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->nullableUuidMorphs('templatable');
            $table->string('code')->unique();
            $table->string('name')->nullable();
            $table->boolean('is_default')->default(false);
            $this->addSeoColumns($table);
            $table->timestamps();
        });

        Schema::table('seo_meta_resource_templates', function (Blueprint $table): void {
            $table->foreign('seo_meta_global_template_id', 'seo_resource_template_global_fk')
                ->references('id')
                ->on('seo_meta_global_templates')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('seo_meta_resource_templates', function (Blueprint $table): void {
            $table->dropForeign('seo_resource_template_global_fk');
        });

        Schema::dropIfExists('seo_meta_global_templates');
    }
};
