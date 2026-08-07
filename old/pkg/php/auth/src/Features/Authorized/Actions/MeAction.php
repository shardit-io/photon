<?php

namespace Init\Auth\Features\Authorized\Actions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Init\Auth\Models\User;
use Init\Auth\Data\UserData;

class MeAction
{
    public function execute(Request $request): UserData|JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        return UserData::from(self::payload($user));
    }

    /**
     * @return array<string, mixed>
     */
    public static function payload(User $user): array
    {
        $user->loadMissing(['roles', 'permissions']);

        return [
            'id' => (string) $user->getKey(),
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->getRoleNames()->first(),
            'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
        ];
    }
}
