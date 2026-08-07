<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Support;

use Illuminate\Support\Facades\Auth;
use Init\Photon\Authorization\CurrentActorResolver;

final class ActorFromAuth
{
    public static function resolve(): string
    {
        try {
            if (class_exists(\Filament\Facades\Filament::class) && \Filament\Facades\Filament::auth()->check()) {
                return self::standardize(\Filament\Facades\Filament::auth()->user());
            }
        } catch (\Throwable) {
            // Filament might not be fully initialized or no default panel set during tests.
        }

        return self::standardize(Auth::user());
    }

    public static function standardize(mixed $user): string
    {
        return CurrentActorResolver::standardize($user) ?? 'System';
    }
}
