<?php

namespace Init\Qdrant\Dtos\Collection\Create;

use Spatie\LaravelData\Data;

class CreateCollectionParams extends Data
{
    /**
     * @param array<VectorParams> $vectorParams
     */
    public function __construct(
        public readonly array $vectorParams,
    ) {}

    /**
     * @param VectorParams[] $vectorParams
     */
    public static function new(array $vectorParams): self
    {
        return new self(
            vectorParams: array_map(
                static fn (VectorParams|array $vectorParam): VectorParams => $vectorParam instanceof VectorParams
                    ? $vectorParam
                    : VectorParams::from($vectorParam),
                $vectorParams,
            ),
        );
    }

    /**
     * @return array<string, array{size:int, distance:string}>
     */
    public function vectorParamsToArray(): array
    {
        $result = [];
        foreach ($this->vectorParams as $vp) {
            $result[$vp->name] = [
                'size' => $vp->size,
                'distance' => $vp->distance->value,
            ];
        }

        return $result;
    }
}
