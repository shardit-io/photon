<?php

namespace Init\Settings\Support;

use Init\Settings\Enums\LocaleStatus;
use Init\Settings\Models\LocaleSetting;

final class LocaleDefinition
{
    public function __construct(
        public readonly string $code,
        public readonly string $label,
        public readonly LocaleStatus $status,
        public readonly bool $isDefault,
        public readonly int $sortOrder,
    ) {
    }

    public static function fromModel(LocaleSetting $setting): self
    {
        return new self(
            code: (string) $setting->code,
            label: (string) $setting->label,
            status: $setting->status instanceof LocaleStatus
                ? $setting->status
                : LocaleStatus::from((string) $setting->status),
            isDefault: (bool) $setting->is_default,
            sortOrder: (int) $setting->sort_order,
        );
    }

    /**
     * @param array<string, mixed> $definition
     */
    public static function fromArray(array $definition): self
    {
        return new self(
            code: (string) $definition['code'],
            label: (string) $definition['label'],
            status: $definition['status'] instanceof LocaleStatus
                ? $definition['status']
                : LocaleStatus::from((string) $definition['status']),
            isDefault: (bool) $definition['is_default'],
            sortOrder: (int) $definition['sort_order'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'label' => $this->label,
            'status' => $this->status->value,
            'is_default' => $this->isDefault,
            'sort_order' => $this->sortOrder,
        ];
    }

    public function isEditable(): bool
    {
        return $this->status->isEditable();
    }

    public function isPublic(): bool
    {
        return $this->status->isPublic();
    }
}
