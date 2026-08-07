<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parties', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type')->index(); // organization | person
            $table->string('status')->index();
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('party_person_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('party_id')->unique()->index()->constrained('parties')->cascadeOnDelete();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('middle_name')->nullable();
            $table->date('birth_date')->nullable();
            $table->string('citizenship_country_code')->nullable();
            $table->json('meta')->nullable();
            $table->string('gender')->nullable();
            $table->timestamps();
        });

        Schema::create('party_organization_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('party_id')->unique()->index()->constrained('parties')->cascadeOnDelete();
            $table->string('organization_type');
            $table->text('short_name')->nullable();
            $table->text('full_legal_name');
            $table->string('country_code')->nullable();

            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('party_capabilities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('party_id')->index()->constrained('parties')->cascadeOnDelete();
            $table->string('capability')->index();
            $table->string('status')->index();
            $table->timestamp('enabled_at')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['party_id', 'capability']);
            $table->unique(['party_id', 'capability']);
        });

        Schema::create('party_contacts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('party_id')->index()->constrained('parties')->cascadeOnDelete();
            $table->string('type'); // email | phone | whatsapp | telegram | website | other
            $table->string('label')->nullable(); // work | personal | support | sales | primary
            $table->text('value');
            $table->text('normalized_value');
            $table->boolean('is_primary')->default(false);
            $table->unsignedInteger('sort_order')->default(0);

            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['party_id', 'type']);
            $table->unique(['party_id', 'type', 'value']);
            $table->unique(['party_id', 'type', 'normalized_value']);
        });

        Schema::create('party_addresses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('party_id')->index()->constrained('parties')->cascadeOnDelete();
            $table->string('type'); // legal | actual | mailing | billing | shipping | office | other
            $table->boolean('is_primary')->default(false);
            $table->string('label')->nullable(); // HQ | warehouse_1 | branch_office | home
            $table->unsignedInteger('sort_order')->default(0);

            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            $table->string('geo_country')->nullable();
            $table->string('geo_country_code')->nullable();
            $table->string('geo_region')->nullable();
            $table->string('geo_city')->nullable();

            // Более мелкий населенный пункт: village / hamlet / settlement.
            // Используется, когда это не полноценный city.
            $table->string('geo_settlement')->nullable()->comment('Village/hamlet/settlement from geocoder');

            $table->string('geo_district')->nullable();
            $table->string('geo_microdistrict')->nullable();
            $table->string('geo_street')->nullable();
            $table->string('geo_house')->nullable();
            $table->string('geo_building')->nullable();
            $table->string('geo_apartment')->nullable();
            $table->string('geo_postal_code')->nullable();
            $table->text('geo_formatted_address')->nullable();

            $table->string('custom_country')->nullable();
            $table->string('custom_country_code')->nullable();
            $table->string('custom_region')->nullable();
            $table->string('custom_city')->nullable();
            $table->string('custom_settlement')->nullable()->comment('Village/hamlet/settlement from geocoder');
            $table->string('custom_district')->nullable();
            $table->string('custom_microdistrict')->nullable();
            $table->string('custom_street')->nullable();
            $table->string('custom_house')->nullable();
            $table->string('custom_building')->nullable();
            $table->string('custom_apartment')->nullable();
            $table->string('custom_postal_code')->nullable();
            $table->text('custom_formatted_address')->nullable();

            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['party_id', 'type']);
        });

        Schema::create('party_identifiers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('party_id')->index()->constrained('parties')->cascadeOnDelete();
            $table->string('type'); //bin | iin | vat | registration_number | passport | external_id | other
            $table->string('value');
            $table->string('normalized_value');
            $table->string('country_code')->nullable();
            $table->string('issuer')->nullable();
            $table->date('issued_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['type', 'value']);
            $table->index(['type', 'normalized_value']);
            $table->unique(['party_id', 'type', 'value']);
        });

        Schema::create('party_relationships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('from_party_id')->constrained('parties')->cascadeOnDelete();
            $table->foreignUuid('to_party_id')->index()->constrained('parties')->cascadeOnDelete();
            $table->string('type')->index(); // organization_employs_person | organization_has_contact_person | parent_of | other
            $table->string('status')->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['from_party_id', 'type', 'status']);
            $table->index(['to_party_id', 'type', 'status']);
            $table->index(['from_party_id', 'to_party_id', 'type']);
        });

        Schema::create('party_tags', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code')->unique();
            $table->string('name');
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('party_tag_assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->foreignUuid('tag_id')->constrained('party_tags')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['party_id', 'tag_id']);
            $table->index(['party_id', 'tag_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('party_tag_assignments');
        Schema::dropIfExists('party_tags');
        Schema::dropIfExists('party_relationships');
        Schema::dropIfExists('party_identifiers');
        Schema::dropIfExists('party_addresses');
        Schema::dropIfExists('party_contacts');
        Schema::dropIfExists('party_capabilities');
        Schema::dropIfExists('party_organization_profiles');
        Schema::dropIfExists('party_person_profiles');
        Schema::dropIfExists('parties');
    }
};
