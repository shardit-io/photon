<?php

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Init\Auth\Models\AuthProvider;
use Init\Auth\Models\Role;
use Init\Auth\Models\User;
use Init\Core\FeatureManager\FeatureStatus;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\Support\TestFeatureManager;

const AUTH_PREFIX = '/api/auth/v1';

function fakeGoogleRouteUser(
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

function mockGoogleRouteRedirectProvider(string $redirectUrl = 'https://accounts.google.com/mock'): void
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

function mockGoogleRouteCallbackProvider(SocialiteUser|\Closure $response): void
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

function googleRouteCallbackCodeFromRedirect(mixed $response): string
{
    $targetUrl = $response instanceof RedirectResponse
        ? $response->getTargetUrl()
        : (string) $response->headers->get('Location');

    parse_str((string) parse_url($targetUrl, PHP_URL_QUERY), $query);

    expect($query['code'] ?? null)->toBeString();

    return (string) $query['code'];
}

it('registers through the register route', function () {
    $response = $this->postJson(AUTH_PREFIX . '/register', [
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertCreated()
        ->assertJsonPath('user.email', 'alice@example.com')
        ->assertJsonStructure([
            'token',
            'user' => ['id', 'name', 'email', 'role', 'permissions'],
            'roles',
        ]);

    $this->assertDatabaseHas('users', [
        'email' => 'alice@example.com',
    ]);
    $user = User::query()->where('email', 'alice@example.com')->firstOrFail();
    $this->assertDatabaseHas('auth_providers', [
        'user_id' => $user->id,
        'provider' => 'credentials',
        'provider_id' => $user->id,
    ]);
});

it('returns validation errors from the register route', function () {
    $response = $this->postJson(AUTH_PREFIX . '/register', [
        'name' => 'Alice',
        'email' => 'bad-email',
        'password' => 'short',
        'password_confirmation' => 'nope',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['email', 'password']);
});

it('logs in through the login route when feature is active', function () {
    User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => Hash::make('password123'),
    ]);

    $response = $this->postJson(AUTH_PREFIX . '/login', [
        'email' => 'alice@example.com',
        'password' => 'password123',
    ]);

    $response->assertCreated()
        ->assertJsonPath('user.email', 'alice@example.com')
        ->assertJsonStructure([
            'token',
            'user' => ['id', 'name', 'email', 'role', 'permissions'],
            'roles',
        ]);

    $user = User::query()->where('email', 'alice@example.com')->firstOrFail();
    $this->assertDatabaseHas('auth_providers', [
        'user_id' => $user->id,
        'provider' => 'credentials',
        'provider_id' => $user->id,
    ]);
});

it('rejects password login for passwordless account', function () {
    User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => null,
    ]);

    $response = $this->postJson(AUTH_PREFIX . '/login', [
        'email' => 'alice@example.com',
        'password' => 'password123',
    ]);

    $response->assertStatus(401)
        ->assertExactJson([
            'message' => 'Password login is not available for this account',
        ]);
});

it('returns google redirect route response', function () {
    mockGoogleRouteRedirectProvider();

    $response = $this->get(AUTH_PREFIX . '/google/redirect?redirect_url=' . urlencode('https://frontend.test/auth/callback'));

    $response->assertRedirect('https://accounts.google.com/mock');
});

it('rejects external google redirect route callback targets', function (string $redirectUrl) {
    $response = $this->get(AUTH_PREFIX . '/google/redirect?redirect_url=' . urlencode($redirectUrl));

    $response->assertSessionHasErrors('redirect_url');
})->with([
    'external' => ['https://evil.example/callback'],
    'protocol-relative' => ['//evil.example/callback'],
    'encoded external' => ['https%3A%2F%2Fevil.example%2Fcallback'],
]);

it('handles google callback route and links provider', function () {
    mockGoogleRouteCallbackProvider(fakeGoogleRouteUser());

    User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => Hash::make('password123'),
    ]);

    $state = Crypt::encryptString(json_encode([
        'redirect_url' => 'https://frontend.test/auth/callback',
    ], JSON_THROW_ON_ERROR));

    $response = $this->get(AUTH_PREFIX . '/google/callback?state=' . urlencode($state) . '&code=google-code');

    $response->assertRedirect();
    expect($response->getTargetUrl())
        ->toContain('https://frontend.test/auth/callback?code=')
        ->not->toContain('token=');

    $user = User::query()->where('email', 'alice@example.com')->firstOrFail();

    expect($user->name)->toBe('Alice Cooper');

    $this->assertDatabaseHas('auth_providers', [
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-user-1',
    ]);
});

it('handles google callback route and syncs an already linked provider user profile', function () {
    mockGoogleRouteCallbackProvider(fakeGoogleRouteUser());

    $user = User::query()->create([
        'name' => 'Stale Name',
        'email' => 'alice@example.com',
        'password' => null,
        'email_verified_at' => null,
    ]);

    AuthProvider::query()->create([
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-user-1',
        'created_at' => now(),
    ]);

    $state = Crypt::encryptString(json_encode([
        'redirect_url' => 'https://frontend.test/auth/callback',
    ], JSON_THROW_ON_ERROR));

    $response = $this->get(AUTH_PREFIX . '/google/callback?state=' . urlencode($state) . '&code=google-code');

    $response->assertRedirect();

    $user->refresh();

    expect($user->name)->toBe('Alice Cooper')
        ->and($user->email_verified_at)->not->toBeNull();
});

it('exchanges google callback route code once for the bound redirect url', function () {
    mockGoogleRouteCallbackProvider(fakeGoogleRouteUser());

    $state = Crypt::encryptString(json_encode([
        'redirect_url' => 'https://frontend.test/auth/callback?requestId=req-1&oauthState=nonce-1',
    ], JSON_THROW_ON_ERROR));

    $callback = $this->get(AUTH_PREFIX . '/google/callback?state=' . urlencode($state) . '&code=google-code');
    $callback->assertRedirect();

    $code = googleRouteCallbackCodeFromRedirect($callback);

    $this->postJson(AUTH_PREFIX . '/google/callback-code', [
        'code' => $code,
        'redirect_url' => 'https://frontend.test/auth/callback?requestId=req-1&oauthState=nonce-1',
    ])
        ->assertOk()
        ->assertJsonStructure(['token']);

    $this->postJson(AUTH_PREFIX . '/google/callback-code', [
        'code' => $code,
        'redirect_url' => 'https://frontend.test/auth/callback?requestId=req-1&oauthState=nonce-1',
    ])->assertStatus(400);
});

it('rejects google callback route code exchange for unbound redirect url', function () {
    mockGoogleRouteCallbackProvider(fakeGoogleRouteUser());

    $state = Crypt::encryptString(json_encode([
        'redirect_url' => 'https://frontend.test/auth/callback?requestId=req-2&oauthState=nonce-2',
    ], JSON_THROW_ON_ERROR));

    $callback = $this->get(AUTH_PREFIX . '/google/callback?state=' . urlencode($state) . '&code=google-code');
    $callback->assertRedirect();

    $this->postJson(AUTH_PREFIX . '/google/callback-code', [
        'code' => googleRouteCallbackCodeFromRedirect($callback),
        'redirect_url' => 'https://frontend.test/auth/callback?requestId=req-2&oauthState=different',
    ])->assertStatus(400);
});

it('returns 403 from the google redirect route when feature is locked', function () {
    TestFeatureManager::set('google.login', FeatureStatus::Locked);

    $response = $this->get(AUTH_PREFIX . '/google/redirect?redirect_url=' . urlencode('https://frontend.test/auth/callback'));

    $response->assertStatus(403)
        ->assertExactJson([
            'message' => 'Not allowed',
        ]);
});

it('returns redirect with error from google callback route for invalid auth', function () {
    mockGoogleRouteCallbackProvider(function () {
        throw new RuntimeException('bad auth');
    });

    $state = Crypt::encryptString(json_encode([
        'redirect_url' => 'https://frontend.test/auth/callback',
    ], JSON_THROW_ON_ERROR));

    $response = $this->get(AUTH_PREFIX . '/google/callback?state=' . urlencode($state) . '&code=bad-code');

    $response->assertRedirect('https://frontend.test/auth/callback?error=invalid_google_auth');
});

it('returns 403 from the login route when feature is locked', function () {
    TestFeatureManager::set('credentials.login', FeatureStatus::Locked);

    $response = $this->postJson(AUTH_PREFIX . '/login', [
        'email' => 'alice@example.com',
        'password' => 'password123',
    ]);

    $response->assertStatus(403)
        ->assertExactJson([
            'message' => 'Not allowed',
        ]);
});

it('sends restore password email through the restore send route', function () {
    Mail::fake();

    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => Hash::make('password123'),
    ]);

    $response = $this->postJson(AUTH_PREFIX . '/restore-send', [
        'email' => $user->email,
        'url' => 'https://frontend.test/reset',
    ]);

    $response->assertOk()
        ->assertExactJson([
            'message' => 'Password reset link has been sent to your email',
        ]);

    Mail::assertSent(\Init\Auth\Features\Credentials\Emails\RestorePassword::class, 1);
});

it('resets password through the restore password route', function () {
    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => Hash::make('password123'),
    ]);
    $token = Password::createToken($user);

    $response = $this->postJson(AUTH_PREFIX . '/restore-password', [
        'email' => $user->email,
        'token' => $token,
        'password' => 'new-password123',
        'password_confirmation' => 'new-password123',
    ]);

    $response->assertOk()
        ->assertJsonPath('message', 'Password reset successfully');

    $user->refresh();
    expect(Hash::check('new-password123', $user->password))->toBeTrue();
});

it('returns current user through the me route', function () {
    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => Hash::make('password123'),
    ]);

    $response = $this->actingAs($user, 'sanctum')->getJson(AUTH_PREFIX . '/me');

    $response->assertOk()
        ->assertJsonPath('email', 'alice@example.com')
        ->assertJsonPath('name', 'Alice')
        ->assertJsonPath('role', null)
        ->assertJsonPath('permissions', []);
});

it('assigns partner role during register when requested', function () {
    $response = $this->postJson(AUTH_PREFIX . '/register', [
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'role' => 'partner',
    ]);

    $response->assertCreated()
        ->assertJsonPath('user.role', 'partner')
        ->assertJsonPath('user.permissions.0', 'partner');
});

it('rejects partner login when account already has another role', function () {
    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => Hash::make('password123'),
    ]);

    $role = Role::query()->firstOrCreate([
        'name' => 'parent',
        'guard_name' => 'web',
    ], [
        'label' => 'Родитель',
    ]);

    $user->assignRole($role);

    $response = $this->postJson(AUTH_PREFIX . '/login', [
        'email' => 'alice@example.com',
        'password' => 'password123',
        'role' => 'partner',
    ]);

    $response->assertStatus(409)
        ->assertJsonPath(
            'message',
            'Этот аккаунт нельзя использовать для добавления компании. У него уже есть роль родителя, а этот сценарий доступен только партнёрам.',
        );
});

it('completes user role through the private route', function () {
    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => Hash::make('password123'),
    ]);

    $response = $this
        ->actingAs($user, 'sanctum')
        ->postJson(AUTH_PREFIX . '/complete-role', [
            'role' => 'parent',
        ]);

    $response->assertOk()
        ->assertJsonPath('user.role', 'parent');
});

it('returns 401 for guest access to the me route', function () {
    $this->getJson(AUTH_PREFIX . '/me')->assertUnauthorized();
});

it('logs out current token through the logout route', function () {
    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => Hash::make('password123'),
    ]);

    $token = $user->createToken('auth_token');
    $plainTextToken = $token->plainTextToken;

    $response = $this
        ->withHeader('Authorization', 'Bearer ' . $plainTextToken)
        ->postJson(AUTH_PREFIX . '/logout');

    $response->assertOk()
        ->assertExactJson([
            'message' => 'Logged out',
        ]);

    expect($user->fresh()->tokens()->count())->toBe(0);
});

it('logs out all tokens through the logout all route', function () {
    $user = User::query()->create([
        'name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => Hash::make('password123'),
    ]);

    $first = $user->createToken('first');
    $user->createToken('second');

    $response = $this
        ->withHeader('Authorization', 'Bearer ' . $first->plainTextToken)
        ->postJson(AUTH_PREFIX . '/logout-all');

    $response->assertOk()
        ->assertExactJson([
            'message' => 'Logged out all',
        ]);

    expect($user->fresh()->tokens()->count())->toBe(0);
});
