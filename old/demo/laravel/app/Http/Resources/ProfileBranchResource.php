<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ProfileBranch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Init\Photon\Profile\Support\ProfileWorkspacePayloadBuilder;

/**
 * Resource class for transforming read-only ProfileBranch projection data into a standard JSON payload format.
 */
class ProfileBranchResource extends JsonResource
{
    private static ?ProfileWorkspacePayloadBuilder $payloadBuilder = null;

    /**
     * Get or create the shared builder instance.
     */
    private static function getPayloadBuilder(): ProfileWorkspacePayloadBuilder
    {
        if (self::$payloadBuilder === null) {
            self::$payloadBuilder = app(ProfileWorkspacePayloadBuilder::class);
        }

        return self::$payloadBuilder;
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ProfileBranch $resource */
        $resource = $this->resource;

        // Map using the statically cached payload builder to avoid redundant instantiations
        return self::getPayloadBuilder()->branchPayloadFromLegacy($resource);
    }
}
