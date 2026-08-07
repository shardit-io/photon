<?php

namespace Init\Auth\Actions;

use Init\Auth\Helpers\AuthHelper;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;

class BuildGoogleProviderAction
{
    public function execute(): GoogleProvider
    {
        /** @var GoogleProvider $provider */
        $provider = Socialite::buildProvider(GoogleProvider::class, [
            'client_id' => AuthHelper::googleClientId(),
            'client_secret' => AuthHelper::googleClientSecret(),
            'redirect' => AuthHelper::googleRedirectUrl(),
        ]);

        return $provider->scopes(AuthHelper::googleScopes())->stateless();
    }
}
