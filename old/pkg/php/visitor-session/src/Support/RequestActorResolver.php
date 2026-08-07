<?php

namespace Init\VisitorSession\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;
use Throwable;

class RequestActorResolver
{
    public function __construct(
        private readonly VisitorSessionManager $visitorSessionManager,
        private readonly AuthFactory $auth,
    ) {}

    public function resolve(Request $request, bool $allowVisitorSession = true): ?ResolvedActor
    {
        $user = $this->resolveAuthenticatedUser($request);

        if ($user instanceof Authenticatable && filled($user->getAuthIdentifier())) {
            return new ResolvedActor(
                type: $user::class,
                id: (string) $user->getAuthIdentifier(),
                authenticated: true,
            );
        }

        if (! $allowVisitorSession) {
            return null;
        }

        $session = $this->visitorSessionManager->resolveFromRequest($request);

        if ($session === null) {
            return null;
        }

        return new ResolvedActor(
            type: $session::class,
            id: (string) $session->getKey(),
            authenticated: false,
        );
    }

    private function resolveAuthenticatedUser(Request $request): ?Authenticatable
    {
        $user = $request->user();

        if ($user instanceof Authenticatable) {
            return $user;
        }

        foreach ((array) config('visitor-session.auth_guards', []) as $guard) {
            if (! is_string($guard) || trim($guard) === '') {
                continue;
            }

            try {
                $guardUser = $this->auth->guard($guard)->user();
            } catch (Throwable) {
                continue;
            }

            if ($guardUser instanceof Authenticatable) {
                return $guardUser;
            }
        }

        return null;
    }
}
