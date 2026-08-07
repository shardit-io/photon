<?php

namespace Init\Auth\Features\Credentials;

use Illuminate\Http\Request;
use Init\Auth\Features\Credentials\Actions\LoginAction;
use Init\Auth\Features\Credentials\Actions\RegisterAction;
use Init\Auth\Features\Credentials\Actions\RestorePasswordAction;
use Init\Auth\Features\Credentials\Actions\RestoreSendAction;

class CredentialsController
{
    public function login(Request $request): mixed
    {
        return app(LoginAction::class)->execute($request);
    }

    public function register(Request $request): mixed
    {
        return app(RegisterAction::class)->execute($request);
    }

    public function restoreSend(Request $request): mixed
    {
        return app(RestoreSendAction::class)->execute($request);
    }

    public function restorePassword(Request $request): mixed
    {
        return app(RestorePasswordAction::class)->execute($request);
    }
}
