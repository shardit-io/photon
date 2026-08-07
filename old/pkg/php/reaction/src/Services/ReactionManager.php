<?php

namespace Init\Reaction\Services;

use Illuminate\Database\Eloquent\Model;
use Init\Reaction\Enums\ReactionType;
use Init\Reaction\Models\Reaction;
use Init\VisitorSession\Support\ResolvedActor;

class ReactionManager
{
    public function set(Model|string $subject, string $subjectId, ResolvedActor $actor, ?ReactionType $value): ?Reaction
    {
        $subjectType = $subject instanceof Model ? $subject::class : $subject;
        $subjectId = $subject instanceof Model ? (string) $subject->getKey() : $subjectId;

        $reaction = Reaction::query()->firstOrNew([
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'actor_type' => $actor->type,
            'actor_id' => $actor->id,
        ]);

        if ($value === null) {
            if ($reaction->exists) {
                $reaction->delete();
            }

            return null;
        }

        $reaction->fill([
            'value' => $value,
        ])->save();

        return $reaction->refresh();
    }

    /**
     * @return array{likes_count:int, dislikes_count:int, current_reaction:null|string}
     */
    public function summary(Model|string $subject, string $subjectId, ?ResolvedActor $actor = null): array
    {
        $subjectType = $subject instanceof Model ? $subject::class : $subject;
        $subjectId = $subject instanceof Model ? (string) $subject->getKey() : $subjectId;

        $rows = Reaction::query()
            ->toBase()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->selectRaw('value, COUNT(*) as aggregate')
            ->groupBy('value')
            ->pluck('aggregate', 'value');

        $currentReaction = null;

        if ($actor !== null) {
            $currentReaction = Reaction::query()
                ->toBase()
                ->where('subject_type', $subjectType)
                ->where('subject_id', $subjectId)
                ->where('actor_type', $actor->type)
                ->where('actor_id', $actor->id)
                ->value('value');
        }

        return [
            'likes_count' => (int) ($rows['like'] ?? 0),
            'dislikes_count' => (int) ($rows['dislike'] ?? 0),
            'current_reaction' => $currentReaction !== null ? (string) $currentReaction : null,
        ];
    }
}
