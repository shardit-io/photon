<?php

namespace Init\Auth\Features\Credentials\Actions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Init\Auth\Actions\MakeAuthDataAction;
use Init\Auth\Actions\SyncUserRoleAction;
use Init\Auth\Actions\SyncAuthProviderAction;
use Init\Auth\Data\AuthData;
use Init\Auth\Enums\AuthProviderType;
use Init\Auth\Helpers\AuthHelper;
use Init\Auth\Models\User;
use RuntimeException;

class LoginAction
{
    public function execute(Request $request): AuthData|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['nullable', 'string', 'in:partner,parent'],
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        /** @var array{email: string, password: string, role?: string|null} $data */
        $data = $validator->validated();

        /** @var User|null $user */
        $user = AuthHelper::userClass()::query()->where('email', $data['email'])->first();

        if (! $user) {
            return response()->json(['message' => 'User not found'], 401);
        }

        if (blank($user->password)) {
            return response()->json(['message' => 'Password login is not available for this account'], 401);
        }

        if (! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Invalid password'], 401);
        }

        app(SyncAuthProviderAction::class)->execute(
            $user,
            AuthProviderType::Credentials,
            (string) $user->getKey(),
        );

        if (filled($data['role'] ?? null)) {
            try {
                $user = app(SyncUserRoleAction::class)->execute($user, (string) $data['role']);
            } catch (RuntimeException $exception) {
                return response()->json(['message' => $exception->getMessage()], 409);
            }
        }

        return app(MakeAuthDataAction::class)->execute($user);
    }
}
