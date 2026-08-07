<?php

namespace Init\Auth\Features\Authorized\Actions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Init\Auth\Actions\SyncUserRoleAction;
use RuntimeException;

class CompleteRoleAction
{
    public function execute(Request $request): array|JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $validator = Validator::make($request->all(), [
            'role' => ['required', 'string', 'in:partner,parent'],
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        /** @var array{role: string} $data */
        $data = $validator->validated();

        try {
            $user = app(SyncUserRoleAction::class)->execute($user, $data['role']);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return [
            'message' => 'Role updated',
            'user' => MeAction::payload($user),
        ];
    }
}
