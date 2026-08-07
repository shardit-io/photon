<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicCatalogItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->getKey(),
            'type' => $this->type->value,
            'status' => $this->status->value,
            'sku' => $this->sku,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'public_price_amount' => (int) $this->effective_price_amount,
            'currency' => $this->currency,
            'inventory_mode' => $this->inventory_mode->value,
            'service_duration_minutes' => $this->service_duration_minutes,
            'tracked' => $this->isTracked(),
            'cover_image' => $this->coverImageUrl(),
        ];
    }

    private function coverImageUrl(): ?string
    {
        try {
            $url = $this->getFirstMediaUrl('cover');
        } catch (\Throwable) {
            return null;
        }

        return $url !== '' ? $url : null;
    }
}
