<?php

namespace Init\Auth\Features\Google\Support;

class GoogleCallbackRedirects
{
    /**
     * @return list<string>
     */
    public static function allowedRedirects(): array
    {
        $configured = config('init-auth.google.allowed_callback_redirects', []);

        if (is_string($configured)) {
            $configured = explode(',', $configured);
        }

        if (! is_array($configured)) {
            $configured = [];
        }

        $allowed = array_values(array_filter(
            array_map(static fn (mixed $value): ?string => is_string($value) ? trim($value) : null, $configured),
            static fn (?string $value): bool => is_string($value) && $value !== '',
        ));

        if ($allowed !== [] || app()->environment('production')) {
            return $allowed;
        }

        return [
            'https://frontend.test/auth/callback',
            'http://localhost:3000/auth/google/callback',
            'http://localhost:3100/auth/google/callback',
            'http://127.0.0.1:3000/auth/google/callback',
            'http://127.0.0.1:3100/auth/google/callback',
        ];
    }

    public static function normalizeAllowedRedirectUrl(string $redirectUrl): ?string
    {
        $redirectUrl = trim($redirectUrl);

        if ($redirectUrl === '' || preg_match('/[\x00-\x1F\x7F]/', $redirectUrl) === 1) {
            return null;
        }

        if (str_starts_with($redirectUrl, '//')) {
            return null;
        }

        $parts = parse_url($redirectUrl);

        if (! is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || $path === '') {
            return null;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $originAndPath = self::originAndPath($parts);

        foreach (self::allowedRedirects() as $allowedRedirect) {
            $allowedParts = parse_url($allowedRedirect);

            if (! is_array($allowedParts) || self::originAndPath($allowedParts) !== $originAndPath) {
                continue;
            }

            return $redirectUrl;
        }

        return null;
    }

    /**
     * @param array<string, int|string> $parts
     */
    private static function originAndPath(array $parts): string
    {
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $port = isset($parts['port']) ? ':' . (string) $parts['port'] : '';
        $path = (string) ($parts['path'] ?? '/');

        return "{$scheme}://{$host}{$port}{$path}";
    }
}
