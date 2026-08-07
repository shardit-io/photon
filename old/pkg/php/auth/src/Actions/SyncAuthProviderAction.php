<?php

namespace Init\Auth\Actions;

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Init\Auth\Enums\AuthProviderType;
use Init\Auth\Models\AuthProvider;
use Init\Auth\Models\User;

/**
 * Синхронизирует провайдер с пользователем. 
 * Выбрасывает исключение, если провайдер уже привязан к другому пользователю. 
 * @package Init\Auth\Actions
 */
class SyncAuthProviderAction
{
    public function execute(User $user, AuthProviderType $providerType, string $providerId): AuthProvider
    {
        $linkedProvider = AuthProvider::query()
            ->where('provider', $providerType->value)
            ->where('provider_id', $providerId)
            ->lockForUpdate()
            ->first();

        if ($linkedProvider && $linkedProvider->user_id !== $user->getKey()) {
            throw new \LogicException('Auth provider already linked to another user.');
        }

        $providerModel = AuthProvider::query()
            ->where('user_id', $user->getKey())
            ->where('provider', $providerType->value)
            ->lockForUpdate()
            ->first();

        if ($providerModel) {
            if ($providerModel->provider_id !== $providerId) {
                $providerModel->forceFill([
                    'provider_id' => $providerId,
                ])->save();
            }

            return $providerModel;
        }

        try {
            return AuthProvider::query()->create([
                'user_id' => (string) $user->getKey(),
                'provider' => $providerType->value,
                'provider_id' => $providerId,
                'created_at' => Carbon::now(),
            ]);
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }

            return $this->resolveProviderAfterUniqueRace($user, $providerType, $providerId);
        }
    }

    private function resolveProviderAfterUniqueRace(
        User $user,
        AuthProviderType $providerType,
        string $providerId,
    ): AuthProvider {
        $linkedProvider = AuthProvider::query()
            ->where('provider', $providerType->value)
            ->where('provider_id', $providerId)
            ->first();

        if ($linkedProvider) {
            if ($linkedProvider->user_id !== $user->getKey()) {
                throw new \LogicException('Auth provider already linked to another user.');
            }

            return $linkedProvider;
        }

        $providerModel = AuthProvider::query()
            ->where('user_id', $user->getKey())
            ->where('provider', $providerType->value)
            ->first();

        if ($providerModel) {
            if ($providerModel->provider_id !== $providerId) {
                $providerModel->forceFill([
                    'provider_id' => $providerId,
                ])->save();
            }

            return $providerModel;
        }

        throw new \LogicException('Unable to resolve auth provider after unique constraint race.');
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $code = (string) $exception->getCode();
        $message = strtolower($exception->getMessage());

        return in_array($code, ['23000', '23505'], true)
            || str_contains($message, 'unique constraint')
            || str_contains($message, 'duplicate entry')
            || str_contains($message, 'duplicate key');
    }
}
