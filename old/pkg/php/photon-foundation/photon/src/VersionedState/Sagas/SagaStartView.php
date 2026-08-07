<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Sagas;

use Illuminate\Database\Eloquent\Model;
use Init\Photon\VersionedState\ReadOnlyProjection;

final class SagaStartView extends Model
{
    use ReadOnlyProjection;

    protected $table = PersistedEventSagaStarter::TABLE;

    protected $guarded = [];

    public $incrementing = false;

    public $timestamps = true;

    protected $primaryKey = 'event_id';

    protected function casts(): array
    {
        return [
            'aggregate_version' => 'integer',
            'retry_count' => 'integer',
            'last_attempted_at' => 'datetime',
            'started_at' => 'datetime',
            'terminal_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function temporalWebUrl(): ?string
    {
        $base = trim((string) config('photon.temporal.web_url', ''));
        $workflowId = trim((string) ($this->started_workflow_id ?? ''));

        if ($base === '' || $workflowId === '') {
            return null;
        }

        $path = '/namespaces/'.urlencode((string) config('photon.versioned_state.temporal.namespace', 'default'))
            .'/workflows/'.urlencode($workflowId);

        if (filled($this->started_run_id)) {
            $path .= '/'.urlencode((string) $this->started_run_id);
        }

        return rtrim($base, '/').$path;
    }

    public function getKey(): mixed
    {
        return $this->event_id.'::'.$this->workflow_class;
    }
}
