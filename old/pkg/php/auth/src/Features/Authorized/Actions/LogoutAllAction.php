<?php

namespace Init\Auth\Features\Authorized\Actions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LogoutAllAction
{
    public function execute(Request $request): JsonResponse
    {
        $request->user()->tokens()->delete();

        return response()->json(['message' => 'Logged out all']);
    }
}
