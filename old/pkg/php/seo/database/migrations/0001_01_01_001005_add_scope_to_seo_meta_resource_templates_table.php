<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seo_meta_resource_templates', function (Blueprint $table): void {
            $table->string('scope_key')->nullable()->after('resource_type');
            $table->string('scope_value')->nullable()->after('scope_key');

            $table->index(
                ['resource_type', 'scope_key', 'scope_value'],
                'seo_meta_templates_scope_lookup_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::table('seo_meta_resource_templates', function (Blueprint $table): void {
            $table->dropIndex('seo_meta_templates_scope_lookup_idx');
            $table->dropColumn(['scope_key', 'scope_value']);
        });
    }
};
