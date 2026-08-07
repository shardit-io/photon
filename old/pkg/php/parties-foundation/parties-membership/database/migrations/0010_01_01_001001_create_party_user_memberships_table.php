<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Init\Parties\Membership\Enums\PartyUserMembershipStatus;
use Init\Parties\Membership\Support\PartyMembershipUserConfig;

return new class extends Migration
{
    public function up(): void
    {
        $userModel = PartyMembershipUserConfig::modelClass();
        $user = new $userModel();
        $userTable = $user->getTable();
        $userKeyName = $user->getKeyName();

        Schema::create('party_user_memberships', function (Blueprint $table) use ($userModel, $userKeyName, $userTable) {
            $table->uuid('id')->primary();
            $table->foreignUuid('party_id')->index()->constrained('parties')->cascadeOnDelete();
            $table->foreignIdFor($userModel, 'user_id')->index()->constrained($userTable, $userKeyName)->cascadeOnDelete();
            $table->string('role')->index();
            $table->string('status')->default(PartyUserMembershipStatus::ACTIVE->value)->index();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['party_id', 'user_id']);
            $table->index(['party_id', 'role']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('party_user_memberships');
    }
};
