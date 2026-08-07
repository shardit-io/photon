<?php

use Illuminate\Support\Facades\Schema;
use Init\Photon\Profile\Views\ProfileView;
use Tests\TestCase;

uses(TestCase::class);

it('can rebuild and seed the application database from scratch', function (): void {
    $this->artisan('migrate:fresh', [
        '--force' => true,
        '--seed' => true,
    ])->assertSuccessful();

    expect(Schema::hasTable('photon_profile_views'))->toBeTrue()
        ->and(ProfileView::query()->where('key', 'aurora-current')->exists())->toBeTrue();
});
