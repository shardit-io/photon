<?php

namespace Init\Auth\Features\Credentials\Actions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Init\Auth\Features\Credentials\Emails\RestorePassword;
use Init\Auth\Helpers\AuthHelper;
use Init\Auth\Models\User;

class RestoreSendAction
{
    public function execute(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email'],
            'url' => ['required', 'url'],
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        /** @var array{email: string, url: string} $data */
        $data = $validator->validated();

        /** @var User|null $user */
        $user = AuthHelper::userClass()::query()->where('email', $data['email'])->first();

        if (! $user) {
            return response()->json(['message' => 'User not found'], 401);
        }

        $token = Password::createToken($user);

        Mail::to($data['email'])->send(new RestorePassword($user, $token, $data['url']));

        return response()->json(['message' => 'Password reset link has been sent to your email']);
    }
}
