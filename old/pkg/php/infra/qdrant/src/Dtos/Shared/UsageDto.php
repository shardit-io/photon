<?php

namespace Init\Qdrant\Dtos\Shared;

use Spatie\LaravelData\Data;

class UsageDto extends Data
{
    public function __construct(
        public int $cpu,
        public int $payload_io_read,
        public int $payload_io_write,
        public int $payload_index_io_read,
        public int $payload_index_io_write,
        public int $vector_io_read,
        public int $vector_io_write,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            cpu: (int) ($data['cpu'] ?? 0),
            payload_io_read: (int) ($data['payload_io_read'] ?? 0),
            payload_io_write: (int) ($data['payload_io_write'] ?? 0),
            payload_index_io_read: (int) ($data['payload_index_io_read'] ?? 0),
            payload_index_io_write: (int) ($data['payload_index_io_write'] ?? 0),
            vector_io_read: (int) ($data['vector_io_read'] ?? 0),
            vector_io_write: (int) ($data['vector_io_write'] ?? 0),
        );
    }
}
