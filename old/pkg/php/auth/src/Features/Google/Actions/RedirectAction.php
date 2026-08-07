<?php

namespace Init\Auth\Features\Google\Actions;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Init\Auth\Actions\BuildGoogleProviderAction;
use Init\Auth\Features\Google\Support\GoogleCallbackRedirects;

class RedirectAction
{
    public function execute(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'redirect_url' => ['required', 'string', 'max:2048'],
            'role' => ['nullable', 'string', 'in:partner,parent'],
        ]);

        if ($validator->fails()) {
            throw new \Illuminate\Validation\ValidationException($validator);
        }

        /** @var array{redirect_url: string, role?: string|null} $data */
        $data = $validator->validated();
        $redirectUrl = GoogleCallbackRedirects::normalizeAllowedRedirectUrl($data['redirect_url']);

        if ($redirectUrl === null) {
            throw ValidationException::withMessages([
                'redirect_url' => 'The selected redirect url is invalid.',
            ]);
        }

        $state = Crypt::encryptString(json_encode([
            'redirect_url' => $redirectUrl,
            'role' => $data['role'] ?? null,
        ], JSON_THROW_ON_ERROR));

        return app(BuildGoogleProviderAction::class)
            ->execute()
            ->with([
                'state' => $state,
                'access_type' => 'offline',
                'prompt' => 'select_account',
            ])
            ->redirect();
    }
}
