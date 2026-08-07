<?php

namespace Init\Auth\Features\Credentials\Actions;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Init\Auth\Actions\MakeAuthDataAction;
use Init\Auth\Actions\SyncUserRoleAction;
use Init\Auth\Actions\SyncAuthProviderAction;
use Init\Auth\Data\AuthData;
use Init\Auth\Enums\AuthProviderType;
use Init\Auth\Helpers\AuthHelper;
use Init\Auth\Models\User;
use RuntimeException;

class RegisterAction
{
    public function execute(Request $request): AuthData
    {
        $data = $this->resolveRequestData($request);
        $user = $this->createUser($data);

        if (filled($data['role'] ?? null)) {
            try {
                $user = app(SyncUserRoleAction::class)->execute($user, (string) $data['role']);
            } catch (RuntimeException $exception) {
                throw new \Illuminate\Validation\ValidationException(
                    Validator::make([], []),
                    response()->json(['message' => $exception->getMessage()], 409),
                );
            }
        }

        return $this->respondWithToken($user);
    }

    protected function resolveRequestData(Request $request): array|\Spatie\LaravelData\Data
    {
        $validator = $this->validateRequest($request);
        if ($validator->fails()) {
            throw new \Illuminate\Validation\ValidationException($validator);
        }

        return $validator->validated();
    }

    protected function createUser(array|\Spatie\LaravelData\Data $data): User
    {
        $payload = is_array($data) ? $data : $data->toArray();
        unset($payload['role']);

        /** @var User $user */
        $user = AuthHelper::userClass()::create([
            ...$payload,
            'password' => Hash::make($payload['password']),
        ]);

        app(SyncAuthProviderAction::class)->execute(
            $user,
            AuthProviderType::Credentials,
            (string) $user->getKey(),
        );

        return $user;
    }

    protected function respondWithToken(User $user): AuthData
    {
        return app(MakeAuthDataAction::class)->execute($user);
    }

    protected function validateRequest(Request $request): \Illuminate\Validation\Validator
    {
        return Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique(AuthHelper::userClass())],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['nullable', 'string', 'in:partner,parent'],
        ]);
    }
}
