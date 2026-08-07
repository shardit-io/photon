<?php

namespace Init\Auth\Features\Google\Actions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Init\Auth\Actions\BuildGoogleProviderAction;
use Init\Auth\Actions\MakeAuthDataAction;
use Init\Auth\Actions\ResolveGoogleAuthUserAction;
use Init\Auth\Actions\SyncUserRoleAction;
use Init\Auth\Features\Google\Support\GoogleCallbackRedirects;
use Laravel\Socialite\Two\User as SocialiteUser;
use RuntimeException;
use Illuminate\Support\Str;

class CallbackAction
{
    private const CALLBACK_CODE_CACHE_PREFIX = 'init-auth:google-callback-code:';
    private const CALLBACK_CODE_TTL_SECONDS = 300;

    public function execute(Request $request): JsonResponse|RedirectResponse
    {
        $result = $this->resolveStatePayload($request);

        if ($result instanceof JsonResponse) {
            return $result;
        }
        $redirectUrl = $result['redirect_url'];

        try {
            /** @var SocialiteUser $googleUser */
            $googleUser = app(BuildGoogleProviderAction::class)->execute()->user();
        } catch (\Throwable) {
            return $this->redirectWithError($redirectUrl, 'invalid_google_auth');
        }

        $email = $googleUser->getEmail();
        $providerId = $googleUser->getId();
        $raw = $googleUser->getRaw();
        $emailVerified = (bool) ($raw['email_verified'] ?? $raw['verified_email'] ?? false);

        if (blank($email) || blank($providerId)) {
            return $this->redirectWithError($redirectUrl, 'invalid_google_user');
        }

        if (! $emailVerified) {
            return $this->redirectWithError($redirectUrl, 'google_email_not_verified');
        }

        $user = app(ResolveGoogleAuthUserAction::class)->execute($googleUser);

        if (filled($result['role'] ?? null)) {
            try {
                $user = app(SyncUserRoleAction::class)->execute($user, (string) $result['role']);
            } catch (RuntimeException $exception) {
                return $this->redirectWithError(
                    $redirectUrl,
                    'role_conflict',
                    $exception->getMessage(),
                );
            }
        }

        $auth = app(MakeAuthDataAction::class)->execute($user);
        $code = Str::random(64);

        Cache::put(
            self::CALLBACK_CODE_CACHE_PREFIX . $code,
            [
                'token' => $auth->token,
                'redirect_url' => $redirectUrl,
            ],
            now()->addSeconds(self::CALLBACK_CODE_TTL_SECONDS),
        );

        return redirect()->away($this->appendQuery($redirectUrl, [
            'code' => $code,
        ]));
    }

    /**
     * @return array{redirect_url: string, role?: string|null}|JsonResponse
     */
    protected function resolveStatePayload(Request $request): array|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'state' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Invalid Google state'], 400);
        }

        try {
            /** @var array{redirect_url?: string, role?: string|null} $payload */
            $payload = json_decode(
                Crypt::decryptString((string) $request->input('state')),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
        } catch (\Throwable) {
            return response()->json(['message' => 'Invalid Google state'], 400);
        }

        $redirectUrl = $payload['redirect_url'] ?? null;

        if (! is_string($redirectUrl) || GoogleCallbackRedirects::normalizeAllowedRedirectUrl($redirectUrl) === null) {
            return response()->json(['message' => 'Invalid Google state'], 400);
        }

        return [
            'redirect_url' => $redirectUrl,
            'role' => $payload['role'] ?? null,
        ];
    }

    protected function redirectWithError(
        string $redirectUrl,
        string $error,
        ?string $message = null,
    ): RedirectResponse
    {
        return redirect()->away($this->appendQuery(
            $redirectUrl,
            array_filter([
                'error' => $error,
                'message' => $message,
            ], static fn (mixed $value): bool => is_string($value) && $value !== ''),
        ));
    }

    /**
     * @param array<string, string> $query
     */
    protected function appendQuery(string $url, array $query): string
    {
        $fragment = parse_url($url, PHP_URL_FRAGMENT);
        $baseUrl = $fragment ? substr($url, 0, -strlen('#' . $fragment)) : $url;
        $separator = str_contains($baseUrl, '?') ? '&' : '?';
        $finalUrl = $baseUrl . $separator . http_build_query($query);

        if ($fragment) {
            $finalUrl .= '#' . $fragment;
        }

        return $finalUrl;
    }
}
