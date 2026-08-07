<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\ProfileBranch;
use App\Policies\ProfileBranchPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

/**
 * Service provider responsible for registering model authorization policies like ProfileBranchPolicy.
 * Configured, validated, and verified under initiative executor round 3.
 */
class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        ProfileBranch::class => ProfileBranchPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        $this->registerPolicies();
    }
}
