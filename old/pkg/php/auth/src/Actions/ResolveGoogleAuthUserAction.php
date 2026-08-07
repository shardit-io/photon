<?php

namespace Init\Auth\Actions;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Init\Auth\Enums\AuthProviderType;
use Init\Auth\Helpers\AuthHelper;
use Init\Auth\Models\AuthProvider;
use Init\Auth\Models\User;
use Laravel\Socialite\Two\User as SocialiteUser;

/**
 * 
 * @package Init\Auth\Actions
 */
class ResolveGoogleAuthUserAction
{
    public function execute(SocialiteUser $googleUser): User
    {
        try {
            /** @var User $user */
            $user = DB::transaction(fn (): User => $this->resolveUser($googleUser));

            return $user;
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }

            /** @var User $user */
            $user = DB::transaction(fn (): User => $this->resolveUser($googleUser));

            return $user;
        }
    }

    protected function resolveUser(SocialiteUser $googleUser): User
    {
        $email = $googleUser->getEmail();
        $providerId = $googleUser->getId();
        $name = $googleUser->getName() ?: $email;

        /** @var AuthProvider|null $authProvider */
        $authProvider = AuthProvider::query()
            ->with('user')
            ->where('provider', AuthProviderType::Google->value)
            ->where('provider_id', $providerId)
            ->lockForUpdate()
            ->first();

        /** @var User|null $user */
        $user = $authProvider?->user;

        // В случае если провайдер не был создан ранее, пытаемся найти пользователя по email.
        if (! $user) {
            $user = AuthHelper::userClass()::query()
                ->where('email', $email)
                ->lockForUpdate()
                ->first();
        }

        // Если google пользователь не привязан к пользователю в системе и в системе не найден пользователь с таким email, создаем нового пользователя в системе. 
        if (! $user) {
            /** @var User $user */
            $user = AuthHelper::userClass()::query()->create([
                'name' => $name,
                'email' => $email,
                'email_verified_at' => now(),
                'password' => null,
            ]);
        }

        $this->syncUserProfile($user, $name);

        // Синхронизируем провайдер с пользователем. Создаст / привяжет провайдер к пользователю.
        app(SyncAuthProviderAction::class)->execute(
            $user,
            AuthProviderType::Google,
            $providerId,
        );

        return $user;
    }

    protected function syncUserProfile(?User $user, string $name): void
    {
        if (! $user) {
            return;
        }

        $attributes = [];

        if ($name !== '' && $user->name !== $name) {
            $attributes['name'] = $name;
        }

        if (! $user->email_verified_at) {
            $attributes['email_verified_at'] = now();
        }

        if ($attributes !== []) {
            $user->forceFill($attributes)->save();
        }
    }

    protected function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $code = (string) $exception->getCode();
        $message = strtolower($exception->getMessage());

        return in_array($code, ['23000', '23505'], true)
            || str_contains($message, 'unique constraint')
            || str_contains($message, 'duplicate entry')
            || str_contains($message, 'duplicate key');
    }
}
