<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('commerce_catalog_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type', 32);
            $table->string('status', 32);
            $table->string('sku')->unique();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->bigInteger('base_price_amount');
            $table->char('currency', 3);
            $table->bigInteger('manual_price_amount')->nullable();
            $table->bigInteger('effective_price_amount')->default(0);
            $table->string('pricing_source', 32)->default('base');
            $table->string('inventory_mode', 32)->default('tracked');
            $table->unsignedInteger('service_duration_minutes')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['status', 'type']);
            $table->index('effective_price_amount');
            $table->index('inventory_mode');
        });

        Schema::create('commerce_catalog_price_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('priority')->default(100);
            $table->string('item_type', 32)->nullable();
            $table->char('currency', 3)->nullable();
            $table->bigInteger('min_base_price_amount')->nullable();
            $table->bigInteger('max_base_price_amount')->nullable();
            $table->string('markup_type', 32);
            $table->bigInteger('markup_value');
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'priority']);
        });

        Schema::create('commerce_catalog_variants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('parent_catalog_item_id')
                ->constrained('commerce_catalog_items')
                ->cascadeOnDelete();
            $table->foreignUuid('variant_catalog_item_id')
                ->constrained('commerce_catalog_items')
                ->cascadeOnDelete();
            $table->string('code')->nullable();
            $table->string('name');
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->json('attribute_snapshot')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(
                ['parent_catalog_item_id', 'variant_catalog_item_id'],
                'commerce_catalog_variants_parent_variant_unique'
            );
            $table->index(['parent_catalog_item_id', 'sort_order']);
        });

        Schema::create('commerce_catalog_option_groups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('catalog_item_id')
                ->constrained('commerce_catalog_items')
                ->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('selection_mode', 32)->default('single');
            $table->boolean('is_required')->default(false);
            $table->unsignedInteger('min_selectable')->default(0);
            $table->unsignedInteger('max_selectable')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(
                ['catalog_item_id', 'code'],
                'commerce_catalog_option_groups_catalog_item_code_unique'
            );
            $table->index(['catalog_item_id', 'sort_order']);
        });

        Schema::create('commerce_catalog_options', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('option_group_id')
                ->constrained('commerce_catalog_option_groups')
                ->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('sku')->nullable();
            $table->bigInteger('price_adjustment_amount')->default(0);
            $table->integer('duration_adjustment_minutes')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['option_group_id', 'code'], 'commerce_catalog_options_group_code_unique');
            $table->index(['option_group_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_catalog_options');
        Schema::dropIfExists('commerce_catalog_option_groups');
        Schema::dropIfExists('commerce_catalog_variants');
        Schema::dropIfExists('commerce_catalog_price_rules');
        Schema::dropIfExists('commerce_catalog_items');
    }
};
