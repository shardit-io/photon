<?php

declare(strict_types=1);

namespace Init\Photon\Authorization;

use Illuminate\Support\Facades\Auth;

final class CurrentActorResolver
{
    public function resolve(): ?string
    {
        return self::standardize(Auth::user());
    }

    public static function standardize(mixed $principal): ?string
    {
        $shape = self::shape($principal);

        if ($shape === null) {
            return null;
        }

        return json_encode($shape, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Canonical actor payload shape used by commands and audit logs.
     *
     * Merges the optional explicit input with the resolved current principal,
     * falling back to a 'system' actor when neither yields a value. Callers
     * that build command payloads should use this method instead of hand-
     * rolling the `['id','type','label']` shape — it is the single source
     * of truth for the actor shape across the codebase.
     *
     * @param  array<string, mixed>  $explicit  optional overrides; keys win over the resolved principal
     * @return array{id: string, type: string, label: string}
     */
    public function payload(array $explicit = []): array
    {
        $resolved = [];

        if ($explicit === []) {
            $standardized = $this->resolve();

            if (is_string($standardized) && $standardized !== '') {
                $decoded = json_decode($standardized, true);

                if (is_array($decoded)) {
                    $resolved = $decoded;
                }
            }
        } else {
            $resolved = $explicit;
        }

        return [
            'id' => is_scalar($resolved['id'] ?? null) ? (string) $resolved['id'] : 'system',
            'type' => is_scalar($resolved['type'] ?? null) ? (string) $resolved['type'] : 'system',
            'label' => is_scalar($resolved['label'] ?? null) ? (string) $resolved['label'] : 'System',
        ];
    }

    /**
     * @return array{type: string, id: string, label: string}|null
     */
    private static function shape(mixed $principal): ?array
    {
        if (! is_object($principal)) {
            return null;
        }

        $id = self::resolveIdentifier($principal);

        if ($id === null || $id === '') {
            return null;
        }

        return [
            'type' => class_basename($principal),
            'id' => (string) $id,
            'label' => (string) (self::attribute($principal, 'name') ?? self::attribute($principal, 'email') ?? $id),
        ];
    }

    private static function resolveIdentifier(object $principal): mixed
    {
        if (method_exists($principal, 'getAuthIdentifier')) {
            $identifier = $principal->getAuthIdentifier();

            if ($identifier !== null && $identifier !== '') {
                return $identifier;
            }
        }

        return self::attribute($principal, 'id');
    }

    private static function attribute(object $principal, string $key): mixed
    {
        if (method_exists($principal, 'offsetExists')) {
            if ($principal->offsetExists($key)) {
                if (method_exists($principal, 'getAttribute')) {
                    return $principal->getAttribute($key);
                }
            } elseif (isset($principal->{$key}) || property_exists($principal, $key)) {
                return $principal->{$key};
            } else {
                return null;
            }
        } elseif (method_exists($principal, 'getAttribute')) {
            $value = $principal->getAttribute($key);

            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        if (isset($principal->{$key}) || property_exists($principal, $key)) {
            return $principal->{$key};
        }

        return null;
    }
}
