<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Audit;

final readonly class AuditActorFilter
{
    public function __construct(
        public ?string $value = null,
        public ?string $type = null,
        public ?string $id = null,
        public ?string $label = null,
        public ?string $mode = null,
    ) {}

    public static function match(
        ?string $value = null,
        ?string $type = null,
        ?string $id = null,
        ?string $label = null,
    ): self {
        return new self(
            value: $value,
            type: $type,
            id: $id,
            label: $label,
            mode: 'match',
        );
    }

    public static function system(): self
    {
        return new self(mode: 'system');
    }

    /**
     * @return list<string>
     */
    public function tokens(): array
    {
        if ($this->isSystem()) {
            return [];
        }

        $tokens = [];

        foreach ([$this->value, $this->type, $this->id, $this->label] as $token) {
            $token = $this->normalized($token);

            if ($token === null) {
                continue;
            }

            $tokens[] = $token;
        }

        return array_values(array_unique($tokens));
    }

    public function isEmpty(): bool
    {
        return ! $this->isSystem() && $this->tokens() === [];
    }

    public function isSystem(): bool
    {
        return $this->mode === 'system';
    }

    public function normalizedValue(): ?string
    {
        return $this->normalized($this->value);
    }

    public function normalizedType(): ?string
    {
        return $this->normalized($this->type);
    }

    public function normalizedId(): ?string
    {
        return $this->normalized($this->id);
    }

    public function normalizedLabel(): ?string
    {
        return $this->normalized($this->label);
    }

    private function normalized(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
