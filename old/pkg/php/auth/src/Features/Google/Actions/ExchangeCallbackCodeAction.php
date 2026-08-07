<?php

namespace Init\Auth\Features\Google\Actions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Init\Auth\Features\Google\Support\GoogleCallbackRedirects;

class ExchangeCallbackCodeAction
{
    private const CALLBACK_CODE_CACHE_PREFIX = 'init-auth:google-callback-code:';

    public function execute(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'code' => ['required', 'string', 'size:64'],
            'redirect_url' => ['required', 'string', 'max:2048'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Invalid Google callback code'], 400);
        }

        /** @var array{code: string, redirect_url: string} $data */
        $data = $validator->validated();
        $redirectUrl = GoogleCallbackRedirects::normalizeAllowedRedirectUrl($data['redirect_url']);

        if ($redirectUrl === null) {
            return response()->json(['message' => 'Invalid Google callback code'], 400);
        }

        $cacheKey = self::CALLBACK_CODE_CACHE_PREFIX . $data['code'];
        $payload = Cache::pull($cacheKey);

        if (
            ! is_array($payload) ||
            ! is_string($payload['token'] ?? null) ||
            $payload['token'] === '' ||
            ! is_string($payload['redirect_url'] ?? null) ||
            $payload['redirect_url'] !== $redirectUrl
        ) {
            return response()->json(['message' => 'Invalid Google callback code'], 400);
        }

        return response()->json(['token' => $payload['token']]);
    }
}
