<?php

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Init\Auth\Data\AuthData;
use Init\Auth\Features\Credentials\Actions\LoginAction;
use Init\Auth\Features\Credentials\Actions\RegisterAction;
use Init\Auth\Features\Credentials\Actions\RestorePasswordAction;
use Init\Auth\Features\Credentials\Actions\RestoreSendAction;
use Init\Auth\Features\Google\Actions\CallbackAction as GoogleCallbackAction;
use Init\Auth\Features\Google\Actions\ExchangeCallbackCodeAction as GoogleExchangeCallbackCodeAction;
use Init\Auth\Features\Google\Actions\RedirectAction as GoogleRedirectAction;
use Init\Auth\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;

function credentialsRequest(array $data = []): Request
{
    return Request::create('/', 'POST', $data);
}

function fakeGoogleUser(
    string $id = 'google-user-1',
    string $email = 'alice@example.com',
    string $name = 'Alice Cooper',
    bool $emailVerified = true,
): SocialiteUser {
    return (new SocialiteUser())
        ->setRaw([
            'sub' => $id,
            'email' => $email,
            'email_verified' => $emailVerified,
            'name' => $name,
        ])
        ->map([
            'id' => $id,
            'name' => $name,
            'email' => $email,
            'avatar' => null,
        ]);
}

function mockGoogleRedirectProvider(string $redirectUrl = 'https://accounts.google.com/mock'): void
{
    $provider = Mockery::mock(GoogleProvider::class);
    $provider->shouldReceive('scopes')
        ->once()
        ->with(['openid', 'profile', 'email'])
        ->andReturnSelf();
    $provider->shouldReceive('stateless')
        ->once()
        ->andReturnSelf();
    $provider->shouldReceive('with')
        ->once()
        ->andReturnSelf();
    $provider->shouldReceive('redirect')
        ->once()
        ->andReturn(new RedirectResponse($redirectUrl));

    Socialite::shouldReceive('buildProvider')
        ->once()
        ->andReturn($provider);
}

function mockGoogleCallbackProvider(SocialiteUser|\Closure $response): void
{
    $provider = Mockery::mock(GoogleProvider::class);
    $provider->shouldReceive('scopes')
        ->once()
        ->with(['openid', 'profile', 'email'])
        ->andReturnSelf();
    $provider->shouldReceive('stateless')
        ->once()
        ->andReturnSelf();

    if ($response instanceof Closure) {
        $provider->shouldReceive('user')
            ->once()
            ->andReturnUsing($response);
    } else {
        $provider->shouldReceive('user')
            ->once()
            ->andReturn($response);
    }

    Socialite::shouldReceive('buildProvider')
        ->once()
        ->andReturn($provider);
}

function googleCallbackCodeFromRedirect(RedirectResponse $response): string
{
    parse_str((string) parse_url($response->getTargetUrl(), PHP_URL_QUERY), $query);

    expect($query['code'] ?? null)->toBeString();

    return (string) $query['code'];
}

it('registers a user through register action', function () {
    $result = app(RegisterAction::class)->execute(credentialsRequest([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]));

    expect($result)->toBeInstanceOf(AuthData::class)
        ->and($result->user->email)->toBe('alice@example.com')
        ->and($result->token)->not->toBeEmpty();

    $user = User::query()->where('email', 'alice@example.com')->firstOrFail();

    expect(Hash::check('password123', $user->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(1);

    $this->assertDatabaseHas('auth_providers', [
        'user_id' => $user->id,
        'provider' => 'credentials',
        'provider_id' => $user->id,
    ]);
});

it('fails register action on invalid payload', function () {
    app(RegisterAction::class)->execute(credentialsRequest([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => 'short',
        'password_confirmation' => 'different',
    ]));
})->throws(ValidationException::class);

it('logs a user in through login action', function () {
    User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => Hash::make('password123'),
    ]);

    $result = app(LoginAction::class)->execute(credentialsRequest([
        'email' => 'alice@example.com',
        'password' => 'password123',
    ]));

    expect($result)->toBeInstanceOf(AuthData::class)
        ->and($result->user->email)->toBe('alice@example.com')
        ->and($result->token)->not->toBeEmpty();
});

it('returns 401 from login action for invalid password', function () {
    User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => Hash::make('password123'),
    ]);

    $response = app(LoginAction::class)->execute(credentialsRequest([
        'email' => 'alice@example.com',
        'password' => 'wrong-pass',
    ]));

    expect($response)->toBeInstanceOf(JsonResponse::class)
        ->and($response->getStatusCode())->toBe(401)
        ->and($response->getData(true))->toMatchArray([
            'message' => 'Invalid password',
        ]);
});

it('returns 401 from login action for passwordless account', function () {
    User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => null,
    ]);

    $response = app(LoginAction::class)->execute(credentialsRequest([
        'email' => 'alice@example.com',
        'password' => 'password123',
    ]));

    expect($response)->toBeInstanceOf(JsonResponse::class)
        ->and($response->getStatusCode())->toBe(401)
        ->and($response->getData(true))->toMatchArray([
            'message' => 'Password login is not available for this account',
        ]);
});

it('returns google redirect response with provider url', function () {
    mockGoogleRedirectProvider();

    $response = app(GoogleRedirectAction::class)->execute(credentialsRequest([
        'redirect_url' => 'https://frontend.test/auth/callback',
    ]));

    expect($response)->toBeInstanceOf(RedirectResponse::class)
        ->and($response->getTargetUrl())->toBe('https://accounts.google.com/mock');
});

it('rejects unapproved google callback redirect urls', function (string $redirectUrl) {
    app(GoogleRedirectAction::class)->execute(credentialsRequest([
        'redirect_url' => $redirectUrl,
    ]));
})->with([
    'external' => ['https://evil.example/callback'],
    'protocol-relative' => ['//evil.example/callback'],
    'encoded external' => ['https%3A%2F%2Fevil.example%2Fcallback'],
])->throws(ValidationException::class);

it('handles google callback and links provider by email', function () {
    mockGoogleCallbackProvider(fakeGoogleUser());

    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => Hash::make('password123'),
    ]);

    $state = Crypt::encryptString(json_encode([
        'redirect_url' => 'https://frontend.test/auth/callback',
    ], JSON_THROW_ON_ERROR));

    $result = app(GoogleCallbackAction::class)->execute(credentialsRequest([
        'state' => $state,
        'code' => 'google-code',
    ]));

    expect($result)->toBeInstanceOf(RedirectResponse::class)
        ->and($result->getTargetUrl())->toContain('https://frontend.test/auth/callback?code=')
        ->and($result->getTargetUrl())->not->toContain('token=');

    $user->refresh();

    expect($user->name)->toBe('Alice Cooper');

    $this->assertDatabaseHas('auth_providers', [
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-user-1',
    ]);
});

it('exchanges google callback code once for the bound approved redirect url', function () {
    mockGoogleCallbackProvider(fakeGoogleUser());

    $state = Crypt::encryptString(json_encode([
        'redirect_url' => 'https://frontend.test/auth/callback?requestId=req-1&oauthState=nonce-1',
    ], JSON_THROW_ON_ERROR));

    $result = app(GoogleCallbackAction::class)->execute(credentialsRequest([
        'state' => $state,
        'code' => 'google-code',
    ]));

    expect($result)->toBeInstanceOf(RedirectResponse::class);

    $code = googleCallbackCodeFromRedirect($result);
    $exchange = app(GoogleExchangeCallbackCodeAction::class)->execute(credentialsRequest([
        'code' => $code,
        'redirect_url' => 'https://frontend.test/auth/callback?requestId=req-1&oauthState=nonce-1',
    ]));

    expect($exchange->getStatusCode())->toBe(200)
        ->and($exchange->getData(true)['token'] ?? null)->toBeString();

    $replay = app(GoogleExchangeCallbackCodeAction::class)->execute(credentialsRequest([
        'code' => $code,
        'redirect_url' => 'https://frontend.test/auth/callback?requestId=req-1&oauthState=nonce-1',
    ]));

    expect($replay->getStatusCode())->toBe(400);
});

it('rejects google callback code exchange for an unbound redirect url', function () {
    mockGoogleCallbackProvider(fakeGoogleUser());

    $state = Crypt::encryptString(json_encode([
        'redirect_url' => 'https://frontend.test/auth/callback?requestId=req-2&oauthState=nonce-2',
    ], JSON_THROW_ON_ERROR));

    $result = app(GoogleCallbackAction::class)->execute(credentialsRequest([
        'state' => $state,
        'code' => 'google-code',
    ]));

    expect($result)->toBeInstanceOf(RedirectResponse::class);

    $exchange = app(GoogleExchangeCallbackCodeAction::class)->execute(credentialsRequest([
        'code' => googleCallbackCodeFromRedirect($result),
        'redirect_url' => 'https://frontend.test/auth/callback?requestId=req-2&oauthState=different',
    ]));

    expect($exchange->getStatusCode())->toBe(400);
});

it('creates a passwordless user through google callback', function () {
    mockGoogleCallbackProvider(fakeGoogleUser());

    $state = Crypt::encryptString(json_encode([
        'redirect_url' => 'https://frontend.test/auth/callback',
    ], JSON_THROW_ON_ERROR));

    $result = app(GoogleCallbackAction::class)->execute(credentialsRequest([
        'state' => $state,
        'code' => 'google-code',
    ]));

    expect($result)->toBeInstanceOf(RedirectResponse::class)
        ->and($result->getTargetUrl())->toContain('https://frontend.test/auth/callback?code=')
        ->and($result->getTargetUrl())->not->toContain('token=');

    $user = User::query()->where('email', 'alice@example.com')->firstOrFail();

    expect($user->password)->toBeNull()
        ->and($user->email_verified_at)->not->toBeNull();

    $this->assertDatabaseHas('auth_providers', [
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-user-1',
    ]);
});

it('returns redirect with error from google callback for invalid auth', function () {
    mockGoogleCallbackProvider(function () {
        throw new RuntimeException('bad auth');
    });

    $state = Crypt::encryptString(json_encode([
        'redirect_url' => 'https://frontend.test/auth/callback',
    ], JSON_THROW_ON_ERROR));

    $response = app(GoogleCallbackAction::class)->execute(credentialsRequest([
        'state' => $state,
        'code' => 'bad-code',
    ]));

    expect($response)->toBeInstanceOf(RedirectResponse::class)
        ->and($response->getTargetUrl())->toBe('https://frontend.test/auth/callback?error=invalid_google_auth');
});

it('sends password restore email through restore send action', function () {
    Mail::fake();

    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => Hash::make('password123'),
    ]);

    $response = app(RestoreSendAction::class)->execute(credentialsRequest([
        'email' => $user->email,
        'url' => 'https://frontend.test/reset',
    ]));

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getData(true))->toMatchArray([
            'message' => 'Password reset link has been sent to your email',
        ]);

    Mail::assertSent(\Init\Auth\Features\Credentials\Emails\RestorePassword::class, 1);
    expect(Password::getRepository()->exists($user, Password::createToken($user)))->toBeTrue();
});

it('resets password through restore password action', function () {
    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => Hash::make('password123'),
    ]);
    $token = Password::createToken($user);

    $response = app(RestorePasswordAction::class)->execute(credentialsRequest([
        'email' => $user->email,
        'token' => $token,
        'password' => 'new-password123',
        'password_confirmation' => 'new-password123',
    ]));

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getData(true))->toMatchArray([
            'message' => 'Password reset successfully',
        ]);

    $user->refresh();
    expect(Hash::check('new-password123', $user->password))->toBeTrue();
});

it('returns 401 from restore password action for invalid token', function () {
    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => Hash::make('password123'),
    ]);

    $response = app(RestorePasswordAction::class)->execute(credentialsRequest([
        'email' => $user->email,
        'token' => 'invalid-token',
        'password' => 'new-password123',
        'password_confirmation' => 'new-password123',
    ]));

    expect($response->getStatusCode())->toBe(401)
        ->and($response->getData(true))->toMatchArray([
            'message' => 'Invalid token',
        ]);
});
