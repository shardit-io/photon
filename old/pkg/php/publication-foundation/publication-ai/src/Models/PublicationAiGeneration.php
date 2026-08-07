<?php

namespace Init\PublicationAi\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Init\Publication\Models\Publication;
use Init\PublicationAi\Enums\PublicationAiGenerationStatus;

class PublicationAiGeneration extends Model
{
    use HasUuids;

    protected $table = 'publication_ai_generations';

    protected $fillable = [
        'publication_id',
        'status',
        'outline_target',
        'section_target',
        'parameters',
        'source_snapshot',
        'outline',
        'usage',
        'costs',
        'rich_content',
        'compiled_content',
        'batch_id',
        'error',
        'outline_generated_at',
        'outline_approved_at',
        'generation_started_at',
        'completed_at',
        'failed_at',
    ];

    protected $casts = [
        'status' => PublicationAiGenerationStatus::class,
        'parameters' => 'array',
        'source_snapshot' => 'array',
        'outline' => 'array',
        'usage' => 'array',
        'costs' => 'array',
        'rich_content' => 'array',
        'outline_generated_at' => 'datetime',
        'outline_approved_at' => 'datetime',
        'generation_started_at' => 'datetime',
        'completed_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class, 'publication_id', 'id');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(PublicationAiGenerationSection::class, 'generation_id', 'id')
            ->orderBy('position');
    }
}
