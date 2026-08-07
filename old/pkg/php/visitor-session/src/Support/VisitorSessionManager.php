<?php

namespace Init\VisitorSession\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Init\VisitorSession\Models\VisitorSession;

class VisitorSessionManager
{
    public function headerName(): string
    {
        return (string) config('visitor-session.header_name', 'X-Visitor-Session');
    }

    public function resolveFromRequest(Request $request): ?VisitorSession
    {
        return $this->resolve((string) $request->headers->get($this->headerName(), ''));
    }

    public function resolve(?string $sessionId): ?VisitorSession
    {
        $sessionId = trim((string) $sessionId);

        if ($sessionId === '' || ! Str::isUuid($sessionId)) {
            return null;
        }

        $session = VisitorSession::query()->find($sessionId);

        if ($session instanceof VisitorSession) {
            $session->forceFill([
                'last_seen_at' => now(),
            ])->save();

            return $session;
        }

        return VisitorSession::query()->create([
            'id' => $sessionId,
            'last_seen_at' => now(),
        ]);
    }
}
