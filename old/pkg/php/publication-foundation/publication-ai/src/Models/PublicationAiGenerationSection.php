<?php

namespace Init\PublicationAi\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Init\PublicationAi\Enums\PublicationAiSectionStatus;

class PublicationAiGenerationSection extends Model
{
    use HasUuids;

    protected $table = 'publication_ai_generation_sections';

    protected $fillable = [
        'generation_id',
        'status',
        'position',
        'title',
        'summary',
        'goal',
        'target_words',
        'body',
        'usage',
        'costs',
        'error',
        'started_at',
        'completed_at',
        'failed_at',
    ];

    protected $casts = [
        'status' => PublicationAiSectionStatus::class,
        'usage' => 'array',
        'costs' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    public function generation(): BelongsTo
    {
        return $this->belongsTo(PublicationAiGeneration::class, 'generation_id', 'id');
    }
}
