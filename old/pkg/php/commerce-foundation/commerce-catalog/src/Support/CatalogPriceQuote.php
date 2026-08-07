<?php

namespace Init\Commerce\Catalog\Support;

readonly class CatalogPriceQuote
{
    public function __construct(
        public string $currency,
        public int $baseAmount,
        public int $publicAmount,
        public int $marginAmount,
        public string $source,
        public ?string $appliedRuleId,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'currency' => $this->currency,
            'base_amount' => $this->baseAmount,
            'public_amount' => $this->publicAmount,
            'margin_amount' => $this->marginAmount,
            'source' => $this->source,
            'applied_rule_id' => $this->appliedRuleId,
        ];
    }
}
