<?php

namespace Init\Auth\Features\Google;

use Illuminate\Http\Request;
use Init\Auth\Features\Google\Actions\CallbackAction;
use Init\Auth\Features\Google\Actions\ExchangeCallbackCodeAction;
use Init\Auth\Features\Google\Actions\RedirectAction;

class GoogleController
{
    public function redirect(Request $request): mixed
    {
        return app(RedirectAction::class)->execute($request);
    }

    public function callback(Request $request): mixed
    {
        return app(CallbackAction::class)->execute($request);
    }

    public function exchangeCallbackCode(Request $request): mixed
    {
        return app(ExchangeCallbackCodeAction::class)->execute($request);
    }
}
