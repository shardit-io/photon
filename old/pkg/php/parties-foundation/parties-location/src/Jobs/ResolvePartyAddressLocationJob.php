<?php

namespace Init\Parties\Location\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Init\Parties\Location\Actions\ResolvePartyAddressLocationAction;
use Init\Parties\Location\Actions\UpsertPartyAddressLocationAction;

class ResolvePartyAddressLocationJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $addressId,
    ) {
        $this->onQueue(config('parties-location.resolve_party_address_location_queue'));
    }

    public function handle(
        ResolvePartyAddressLocationAction $resolvePartyAddressLocation,
        UpsertPartyAddressLocationAction $upsertPartyAddressLocation,
    ): void
    {
        $location = $resolvePartyAddressLocation->execute($this->addressId);

        if ($location === null) {
            return;
        }

        $upsertPartyAddressLocation->execute($this->addressId, $location);
    }
}
