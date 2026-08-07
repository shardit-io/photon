<?php

namespace Init\Seo\Data;

final readonly class SeoExtraFields
{
    /**
     * @param array<int, SeoExtraField> $data
     */
    public function __construct(public array $data = [])
    {
    }

    public static function fromFields(SeoExtraField ...$fields): self
    {
        return new self($fields);
    }

    /**
     * @return array<string, string|int|float|array|bool|null>
     */
    public function toKeyValue(): array
    {
        $result = [];

        foreach ($this->data as $field) {
            $result[$field->key] = $field->value;
        }

        return $result;
    }
}
