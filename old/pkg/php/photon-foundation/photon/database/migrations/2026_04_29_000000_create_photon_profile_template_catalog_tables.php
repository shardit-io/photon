<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photon_profile_template_families', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('summary')->nullable();
            $table->json('meta')->nullable();
            $table->unsignedInteger('position')->default(0)->index();
            $table->timestamps();
        });

        Schema::create('photon_profile_color_schemes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug')->unique();
            $table->string('name');
            $table->json('tokens');
            $table->json('meta')->nullable();
            $table->unsignedInteger('position')->default(0)->index();
            $table->timestamps();
        });

        Schema::create('photon_profile_design_presets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug')->unique();
            $table->string('name');
            $table->json('tokens');
            $table->json('meta')->nullable();
            $table->unsignedInteger('position')->default(0)->index();
            $table->timestamps();
        });

        Schema::create('photon_profile_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug');
            $table->string('locale')->default('*');
            $table->string('family_slug')->nullable()->index();
            $table->string('color_scheme_slug')->nullable()->index();
            $table->string('design_preset_slug')->nullable()->index();
            $table->string('name');
            $table->string('summary')->nullable();
            $table->json('structure');
            $table->json('copy')->nullable();
            $table->json('meta')->nullable();
            $table->unsignedInteger('position')->default(0)->index();
            $table->timestamps();

            $table->unique(['slug', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photon_profile_templates');
        Schema::dropIfExists('photon_profile_design_presets');
        Schema::dropIfExists('photon_profile_color_schemes');
        Schema::dropIfExists('photon_profile_template_families');
    }
};
