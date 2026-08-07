<?php

use Init\Qdrant\Dtos\Collection\CheckExists\CheckCollectionExistsResponse;
use Init\Qdrant\Dtos\Collection\Create\CreateCollectionParams;
use Init\Qdrant\Dtos\Collection\Create\Distance;
use Init\Qdrant\Dtos\Collection\Create\VectorParams;
use Init\Qdrant\Dtos\Points\Scroll\QdrantScrollPointsResponse;
use Init\Qdrant\Dtos\Shared\QdrantConfigData;
use Init\Qdrant\Dtos\Shared\UsageDto;

it('hydrates usage data from api payload', function () {
    $usage = UsageDto::fromArray([
        'cpu' => 1,
        'payload_io_read' => 2,
        'payload_io_write' => 3,
        'payload_index_io_read' => 4,
        'payload_index_io_write' => 5,
        'vector_io_read' => 6,
        'vector_io_write' => 7,
    ]);

    expect($usage->vector_io_write)->toBe(7);
});

it('builds collection params payload from vector data collection', function () {
    $params = CreateCollectionParams::new([
        VectorParams::new('content', 768, Distance::DOT),
        VectorParams::new('metadata', 32, Distance::COSINE),
    ]);

    expect($params->vectorParamsToArray())->toBe([
        'content' => ['size' => 768, 'distance' => 'Dot'],
        'metadata' => ['size' => 32, 'distance' => 'Cosine'],
    ])->and($params->vectorParams)->toHaveCount(2);
});

it('hydrates check exists response and keeps convenience helpers', function () {
    $response = CheckCollectionExistsResponse::fromArray([
        'status' => 'ok',
        'time' => 0.02,
        'usage' => ['cpu' => 1],
        'result' => ['exists' => true],
    ]);

    expect($response->isOk())->toBeTrue()
        ->and($response->result->exists)->toBeTrue()
        ->and($response->usage?->cpu)->toBe(1);
});

it('hydrates scroll responses with nullable result', function () {
    $response = QdrantScrollPointsResponse::fromArray([
        'status' => 'ok',
        'time' => 0.03,
        'result' => null,
    ]);

    expect($response->result)->toBeNull();
});

it('builds client config from laravel config', function () {
    config()->set('services.qdrant.url', 'http://localhost:6333');
    config()->set('services.qdrant.prefix', 'dev_');

    $config = QdrantConfigData::fromConfig();

    expect($config->url)->toBe('http://localhost:6333')
        ->and($config->prefix)->toBe('dev_');
});
