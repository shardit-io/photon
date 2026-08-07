<?php

namespace Init\Qdrant\Dtos\Indexes;

use Init\Qdrant\Dtos\Shared\PayloadFieldIndexSchema;
use Spatie\LaravelData\Data;

class PayloadFieldIndex extends Data
{
    public function __construct(
        public readonly string $field_name,
        public readonly PayloadFieldIndexSchema $field_schema,
    ) {}

    public static function new(string $fieldName, PayloadFieldIndexSchema $fieldSchema): self
    {
        return self::from([
            'field_name' => $fieldName,
            'field_schema' => $fieldSchema,
        ]);
    }

    public function toArray(): array
    {
        return [
            'field_name' => $this->field_name,
            'field_schema' => $this->field_schema->value,
        ];
    }
}
