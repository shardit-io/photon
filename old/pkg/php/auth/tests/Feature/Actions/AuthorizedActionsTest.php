<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Init\Auth\Data\UserData;
use Init\Auth\Features\Authorized\Actions\LogoutAction;
use Init\Auth\Features\Authorized\Actions\LogoutAllAction;
use Init\Auth\Features\Authorized\Actions\MeAction;
use Init\Auth\Models\User;

function authorizedRequest(?User $user = null): Request
{
    $request = Request::create('/', 'POST');

    $request->setUserResolver(static fn () => $user);

    return $request;
}

it('returns authenticated user from me action', function () {
    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => Hash::make('password123'),
    ]);

    $result = app(MeAction::class)->execute(authorizedRequest($user));

    expect($result)->toBeInstanceOf(UserData::class)
        ->and($result->email)->toBe('alice@example.com');
});

it('returns 401 from me action for guest request', function () {
    $response = app(MeAction::class)->execute(authorizedRequest());

    expect($response)->toBeInstanceOf(JsonResponse::class)
        ->and($response->getStatusCode())->toBe(401)
        ->and($response->getData(true))->toMatchArray([
            'message' => 'Unauthorized',
        ]);
});

it('deletes current access token through logout action', function () {
    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => Hash::make('password123'),
    ]);
    $plainTextToken = $user->createToken('auth_token')->plainTextToken;
    [, $token] = explode('|', $plainTextToken, 2);
    $tokenModel = $user->tokens()->where('token', hash('sha256', $token))->firstOrFail();

    $user->withAccessToken($tokenModel);

    $response = app(LogoutAction::class)->execute(authorizedRequest($user));

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getData(true))->toMatchArray([
            'message' => 'Logged out',
        ])
        ->and($user->tokens()->count())->toBe(0);
});

it('deletes all access tokens through logout all action', function () {
    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => Hash::make('password123'),
    ]);
    $user->createToken('first');
    $user->createToken('second');

    $response = app(LogoutAllAction::class)->execute(authorizedRequest($user));

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getData(true))->toMatchArray([
            'message' => 'Logged out all',
        ])
        ->and($user->tokens()->count())->toBe(0);
});
