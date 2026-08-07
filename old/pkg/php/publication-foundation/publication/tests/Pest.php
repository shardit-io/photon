<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Init\Photon\Authorization\CurrentActorResolver;
use Init\Photon\Authorization\RequestPhotonMutationAccess;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');

/**
 * @template T
 * @param \Closure(): T $work
 * @return T
 */
function withPublicationMutationAccess(\Closure $work, string $actor = 'PublicationTestUser:user-1|Editor Jane'): mixed
{
    $app = app();
    $previousAccess = $app->make(PhotonMutationAccess::class);

    $app->instance(PhotonMutationAccess::class, new class($actor) implements PhotonMutationAccess
    {
        public function __construct(private readonly string $actor) {}

        public function authorize(string $documentKey): string
        {
            if ($documentKey === 'publications' || str_starts_with($documentKey, 'publications.')) {
                return $this->actor;
            }

            throw new AuthorizationException(sprintf(
                'You are not allowed to manage [%s].',
                $documentKey,
            ));
        }
    });

    try {
        return $work();
    } finally {
        $app->instance(PhotonMutationAccess::class, $previousAccess);
    }
}

/**
 * @template T
 * @param \Closure(): T $work
 * @return T
 */
function withPublicationRequestMutationAccess(\Closure $work, bool $allowed, ?Authenticatable $user = null): mixed
{
    return withPublicationRequestMutationAuthorizer(
        $work,
        static fn (string $documentKey): bool => $allowed,
        $user,
    );
}

/**
 * @template T
 * @param \Closure(): T $work
 * @param \Closure(string): bool $authorizer
 * @return T
 */
function withPublicationRequestMutationAuthorizer(\Closure $work, \Closure $authorizer, ?Authenticatable $user = null): mixed
{
    $app = app();
    $previousAccess = $app->make(PhotonMutationAccess::class);
    $previousAuthorizer = $app->make(PhotonAuthorizer::class);
    $previousRequest = $app->make(Request::class);
    $guard = Auth::guard();
    $previousUser = $guard->user();

    $request = Request::create('/publication-test', 'POST');

    $app->instance('request', $request);
    $app->instance(Request::class, $request);
    $app->instance(PhotonAuthorizer::class, new class($authorizer) implements PhotonAuthorizer
    {
        public function __construct(private readonly \Closure $authorizer) {}

        public function canManage(Request $request, string $documentKey): bool
        {
            return ($this->authorizer)($documentKey);
        }
    });

    if ($user !== null && method_exists($guard, 'setUser')) {
        $guard->setUser($user);
    } elseif (method_exists($guard, 'logout')) {
        $guard->logout();
    }

    $app->forgetInstance(RequestPhotonMutationAccess::class);
    $app->instance(PhotonMutationAccess::class, $app->make(RequestPhotonMutationAccess::class));

    try {
        return $work();
    } finally {
        if ($previousUser !== null && method_exists($guard, 'setUser')) {
            $guard->setUser($previousUser);
        } elseif (method_exists($guard, 'logout')) {
            $guard->logout();
        }

        $app->instance(PhotonMutationAccess::class, $previousAccess);
        $app->instance(PhotonAuthorizer::class, $previousAuthorizer);
        $app->instance('request', $previousRequest);
        $app->instance(Request::class, $previousRequest);
    }
}

/**
 * @template T
 * @param \Closure(): T $work
 * @param \Closure(string): bool $authorizer
 * @return T
 */
function withPublicationDocumentAccess(\Closure $work, \Closure $authorizer, ?Authenticatable $user = null): mixed
{
    $app = app();
    $previousAccess = $app->make(PhotonMutationAccess::class);
    $previousAuthorizer = $app->make(PhotonAuthorizer::class);
    $guard = Auth::guard();
    $previousUser = $guard->user();

    $app->instance(PhotonAuthorizer::class, new class($authorizer) implements PhotonAuthorizer
    {
        public function __construct(private readonly \Closure $authorizer) {}

        public function canManage(Request $request, string $documentKey): bool
        {
            return ($this->authorizer)($documentKey);
        }
    });

    if ($user !== null && method_exists($guard, 'setUser')) {
        $guard->setUser($user);
    } elseif (method_exists($guard, 'logout')) {
        $guard->logout();
    }

    $app->forgetInstance(PhotonMutationAccess::class);
    $app->forgetInstance(RequestPhotonMutationAccess::class);
    $app->instance(PhotonMutationAccess::class, $app->make(RequestPhotonMutationAccess::class));

    try {
        return $work();
    } finally {
        if ($previousUser !== null && method_exists($guard, 'setUser')) {
            $guard->setUser($previousUser);
        } elseif (method_exists($guard, 'logout')) {
            $guard->logout();
        }

        $app->instance(PhotonMutationAccess::class, $previousAccess);
        $app->instance(PhotonAuthorizer::class, $previousAuthorizer);
    }
}

function publicationRequestActor(
    string $id = 'user-1',
    string $name = 'Editor Jane',
    string $email = 'editor@example.test',
): Authenticatable {
    return new PublicationTestRequestActor($id, $name, $email);
}

function publicationActorString(Authenticatable $user): string
{
    return CurrentActorResolver::standardize($user)
        ?? throw new AuthorizationException('Test request actor could not be standardized.');
}

final class PublicationTestRequestActor implements Authenticatable
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $email,
    ) {}

    public function getAuthIdentifierName(): string
    {
        return 'id';
    }

    public function getAuthIdentifier(): string
    {
        return $this->id;
    }

    public function getAuthPasswordName(): string
    {
        return 'password';
    }

    public function getAuthPassword(): string
    {
        return '';
    }

    public function getRememberToken(): ?string
    {
        return null;
    }

    public function setRememberToken($value): void {}

    public function getRememberTokenName(): string
    {
        return 'remember_token';
    }
}
