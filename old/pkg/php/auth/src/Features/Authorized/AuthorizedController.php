<?php

namespace Init\Auth\Features\Authorized;

use Illuminate\Http\Request;
use Init\Auth\Features\Authorized\Actions\CompleteRoleAction;
use Init\Auth\Features\Authorized\Actions\LogoutAction;
use Init\Auth\Features\Authorized\Actions\LogoutAllAction;
use Init\Auth\Features\Authorized\Actions\MeAction;

class AuthorizedController
{
    public function me(Request $request): mixed
    {
        return app(MeAction::class)->execute($request);
    }

    public function completeRole(Request $request): mixed
    {
        return app(CompleteRoleAction::class)->execute($request);
    }

    public function logout(Request $request): mixed
    {
        return app(LogoutAction::class)->execute($request);
    }

    public function logoutAll(Request $request): mixed
    {
        return app(LogoutAllAction::class)->execute($request);
    }
}
