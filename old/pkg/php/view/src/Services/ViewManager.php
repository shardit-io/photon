<?php

namespace Init\View\Services;

use Illuminate\Database\Eloquent\Model;
use Init\View\Models\View;
use Init\VisitorSession\Support\ResolvedActor;

class ViewManager
{
    public function record(Model|string $subject, string $subjectId, ResolvedActor $actor): View
    {
        $subjectType = $subject instanceof Model ? $subject::class : $subject;
        $subjectId = $subject instanceof Model ? (string) $subject->getKey() : $subjectId;

        $view = View::query()->firstOrNew([
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'actor_type' => $actor->type,
            'actor_id' => $actor->id,
        ]);

        $now = now();

        if (! $view->exists) {
            $view->fill([
                'first_viewed_at' => $now,
                'last_viewed_at' => $now,
                'visits_count' => 1,
            ])->save();

            return $view->refresh();
        }

        $view->forceFill([
            'last_viewed_at' => $now,
            'visits_count' => (int) $view->visits_count + 1,
        ])->save();

        return $view->refresh();
    }

    public function count(Model|string $subject, string $subjectId): int
    {
        $subjectType = $subject instanceof Model ? $subject::class : $subject;
        $subjectId = $subject instanceof Model ? (string) $subject->getKey() : $subjectId;

        return View::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->count();
    }
}
